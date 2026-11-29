<?php

namespace App\Services\Mail;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\Header;
use Webklex\PHPIMAP\IMAP;
use Webklex\PHPIMAP\Message;

/** Implementación IMAP (webklex/php-imap) para correo de cPanel o Professional Email de GoDaddy. */
class ImapMailbox implements Mailbox
{
    private array $config;
    private ?Client $client = null;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['host']) && ! empty($this->config['username']) && ! empty($this->config['password']);
    }

    public function folders(): array
    {
        // Las carpetas casi nunca cambian: se guardan 10 minutos.
        return Cache::remember($this->cacheKey('folders'), 600, fn () => $this->attempt(function () {
            return $this->client()->getFolders(false)
                ->reject(fn (Folder $folder) => $folder->no_select)
                ->map(fn (Folder $folder) => ['path' => $folder->path, 'name' => $folder->full_name ?: $folder->name])
                ->values()
                ->all();
        }));
    }

    /**
     * Lista paginada pidiendo al servidor solo los encabezados y marcas de la
     * página, en dos órdenes IMAP. No se usa el armado de mensajes de la
     * librería: con "dejar sin leer" envía una orden por cada correo no leído
     * y la lista tardaba ~20 s con GoDaddy.
     */
    public function messages(string $folder, int $page, ?string $search = null): LengthAwarePaginator
    {
        $perPage = (int) $this->config['per_page'];
        $page = max(1, $page);

        // La página se guarda 1 minuto: volver a la bandeja tras leer un correo es inmediato.
        // Abrir, marcar, mover, enviar o "Actualizar" cambian la versión y la lista se vuelve a pedir.
        $key = $this->cacheKey('list:' . $this->listVersion() . ':' . md5($folder . '|' . $page . '|' . $search));
        [$items, $total] = Cache::remember($key, 60, fn () => $this->attempt(function () use ($folder, $page, $search, $perPage) {
            // Sin búsqueda: UID SEARCH directo (la consulta de la librería tardaba ~5 veces más).
            $uids = $search
                ? $this->folder($folder)->messages()->whereText($search)->search()->all()
                : $this->select($folder)->getConnection()->search(['ALL'], IMAP::ST_UID)->validatedData();
            $uids = collect($uids)->map(fn ($uid) => (int) $uid)->sortDesc()->values();

            return [$this->summaries($folder, $uids->forPage($page, $perPage)->values()->all()), $uids->count()];
        }));

        return new LengthAwarePaginator($items, $total, $perPage, $page);
    }

    public function latestUnread(int $limit = 5): array
    {
        return Cache::remember($this->cacheKey('latest_unread'), 60, fn () => $this->attempt(function () use ($limit) {
            $uids = collect($this->select('INBOX')->getConnection()->search(['UNSEEN'], IMAP::ST_UID)->validatedData())
                ->map(fn ($uid) => (int) $uid)->sortDesc()->take($limit)->values()->all();

            return $this->summaries('INBOX', $uids);
        }));
    }

    /** Resúmenes de varios correos con dos órdenes IMAP (marcas y encabezados). */
    private function summaries(string $path, array $uids): array
    {
        if (! $uids) {
            return [];
        }

        $client = $this->select($path);
        $connection = $client->getConnection();
        $flags = $connection->flags($uids, IMAP::ST_UID)->validatedData();
        $headers = $connection->headers($uids, 'RFC822', IMAP::ST_UID)->validatedData();
        $items = [];

        foreach ($uids as $uid) {
            if (isset($headers[$uid])) {
                $items[] = $this->headerSummary($uid, new Header($headers[$uid], $client->getConfig()), $flags[$uid] ?? []);
            }
        }

        return $items;
    }

    public function message(string $folder, int $uid): array
    {
        // Lo piden la ficha y el iframe del cuerpo: se descarga una sola vez.
        $key = $this->cacheKey("message:{$folder}:{$uid}");
        if ($cached = Cache::get($key)) {
            return $cached;
        }

        $message = $this->fetchMessage($folder, $uid);
        Cache::put($key, $message, 600);

        return $message;
    }

    private function fetchMessage(string $folder, int $uid): array
    {
        return $this->attempt(function () use ($folder, $uid) {
            $message = $this->folder($folder)->query()->getMessageByUid($uid);
            $message->setFlag('Seen');
            Cache::forget($this->cacheKey('unread')); // la campana baja al abrirlo
            Cache::forget($this->cacheKey('unread_by_folder'));
            Cache::forget($this->cacheKey('latest_unread'));
            $this->bumpListVersion(); // en la lista ya sale como leído

            $attachments = [];
            foreach ($message->getAttachments()->values() as $index => $attachment) {
                $attachments[$index] = [
                    'name' => $attachment->getName() ?: 'adjunto-' . ($index + 1),
                    'mime' => $attachment->getMimeType() ?: 'application/octet-stream',
                    'size' => (int) $attachment->getSize(),
                    'inline' => $attachment->getDisposition() === 'inline',
                    'content_id' => $attachment->getId() ? trim($attachment->getId(), '<>') : null,
                ];
            }

            return $this->summary($message) + [
                'to' => $this->addresses($message->getTo()),
                'cc' => $this->addresses($message->getCc()),
                'reply_to' => $this->addresses($message->getReplyTo()),
                'message_id' => (string) $message->getMessageId(),
                'html' => $message->hasHTMLBody() ? $message->getHTMLBody() : null,
                'text' => $message->getTextBody(),
                'attachments' => $attachments,
            ];
        });
    }

    public function attachment(string $folder, int $uid, int $index): array
    {
        return $this->attempt(function () use ($folder, $uid, $index) {
            $message = $this->folder($folder)->query()->leaveUnread()->getMessageByUid($uid);
            $attachment = $message->getAttachments()->values()->get($index);

            if (! $attachment) {
                throw new MailboxException('El adjunto no existe.');
            }

            return [
                'name' => $attachment->getName() ?: 'adjunto-' . ($index + 1),
                'mime' => $attachment->getMimeType() ?: 'application/octet-stream',
                'content' => (string) $attachment->getContent(),
            ];
        });
    }

    public function setFlag(string $folder, array $uids, string $flag, bool $on): void
    {
        $imapFlag = ['seen' => '\\Seen', 'flagged' => '\\Flagged'][$flag] ?? null;
        if (! $imapFlag || ! $uids) {
            return;
        }

        $this->attempt(function () use ($folder, $uids, $imapFlag, $on) {
            $client = $this->select($folder);
            foreach (array_map('intval', $uids) as $uid) {
                $client->getConnection()->store([$imapFlag], $uid, $uid, $on ? '+' : '-', true, IMAP::ST_UID);
                Cache::forget($this->cacheKey("message:{$folder}:{$uid}"));
            }
        });
        $this->refresh();
    }

    public function move(string $folder, array $uids, string $target): void
    {
        if (! $uids || $folder === $target) {
            return;
        }

        $this->attempt(function () use ($folder, $uids, $target) {
            $client = $this->select($folder);
            $this->folder($target); // valida que exista
            $client->getConnection()->moveManyMessages(array_map('intval', $uids), $target, IMAP::ST_UID)->validatedData();
        });
        $this->refresh();
    }

    public function unreadByFolder(): array
    {
        // Cada STATUS es una ida y vuelta al servidor (~0,2 s en Gmail): solo se cuentan
        // las carpetas donde los no leídos importan, y se guarda 2 minutos.
        return Cache::remember($this->cacheKey('unread_by_folder'), 120, fn () => $this->attempt(function () {
            $connection = $this->client()->getConnection();
            $counts = [];
            foreach ($this->folders() as $folder) {
                if (self::skipsUnreadCount($folder['path'])) {
                    $counts[$folder['path']] = 0;
                    continue;
                }
                try {
                    $counts[$folder['path']] = (int) ($connection->folderStatus($folder['path'], ['UNSEEN'])->validatedData()['unseen'] ?? 0);
                } catch (Throwable $e) {
                    $counts[$folder['path']] = 0;
                }
            }

            return $counts;
        }));
    }

    /** Carpetas sin contador de no leídos: enviados, borradores, papelera y las vistas de Gmail. */
    public static function skipsUnreadCount(string $path): bool
    {
        $name = strtolower(trim(preg_replace('/^(INBOX[.\/]|\[(Gmail|Google Mail)\]\/)/i', '', $path)));

        return in_array($name, [
            'sent', 'sent items', 'sent messages', 'sent mail', 'enviados', 'correo enviado',
            'drafts', 'borradores', 'trash', 'bin', 'papelera', 'deleted items', 'deleted messages',
            'all mail', 'todos', 'todos los correos', 'important', 'importantes', 'starred', 'destacados',
        ], true);
    }

    /** Una sola orden IMAP (STATUS); se guarda 1 minuto para no conectarse en cada página. */
    public function unreadCount(): int
    {
        return (int) Cache::remember($this->cacheKey('unread'), 60, fn () => $this->attempt(
            fn () => (int) ($this->client()->getConnection()->folderStatus('INBOX', ['UNSEEN'])->validatedData()['unseen'] ?? 0)
        ));
    }

    public function refresh(): void
    {
        Cache::forget($this->cacheKey('unread'));
        Cache::forget($this->cacheKey('unread_by_folder'));
        Cache::forget($this->cacheKey('latest_unread'));
        Cache::forget($this->cacheKey('folders'));
        $this->bumpListVersion();
    }

    public function appendToSent(string $raw): void
    {
        $this->attempt(function () use ($raw) {
            $this->folder($this->config['sent_folder'])->appendMessage($raw, ['\\Seen']);
        });
        $this->bumpListVersion();
    }

    /** Versión de las listas en caché; al subirla, las páginas guardadas dejan de usarse. */
    private function listVersion(): int
    {
        return (int) Cache::get($this->cacheKey('list_version'), 0);
    }

    private function bumpListVersion(): void
    {
        Cache::forever($this->cacheKey('list_version'), $this->listVersion() + 1);
    }

    /**
     * Selecciona la carpeta sin pedir al servidor la lista completa de carpetas
     * (getFolderByPath la pide cada vez): se valida contra la lista en caché.
     */
    private function select(string $path): Client
    {
        if ($path !== 'INBOX' && ! collect($this->folders())->contains('path', $path)) {
            $this->folder($path); // la pide al servidor; lanza si no existe
        }

        $client = $this->client();
        $client->openFolder($path);

        return $client;
    }

    public function test(): void
    {
        $this->attempt(fn () => $this->folder('INBOX'));
    }

    private function client(): Client
    {
        if (! $this->isConfigured()) {
            throw new MailboxException('El correo no está configurado: faltan IMAP_HOST, IMAP_USERNAME o IMAP_PASSWORD en el .env.');
        }

        if (! $this->client) {
            $this->client = (new ClientManager())->make([
                'host' => $this->config['host'],
                'port' => $this->config['port'],
                'encryption' => $this->config['encryption'] === 'false' ? false : $this->config['encryption'],
                'validate_cert' => $this->config['validate_cert'],
                'username' => $this->config['username'],
                'password' => $this->config['password'],
                'protocol' => 'imap',
                'timeout' => $this->config['timeout'],
            ]);
            $this->client->connect();
        }

        return $this->client;
    }

    private function folder(string $path): Folder
    {
        $folder = $this->client()->getFolderByPath($path);

        if (! $folder) {
            throw new MailboxException("La carpeta \"{$path}\" no existe en el buzón.");
        }

        return $folder;
    }

    private function summary(Message $message): array
    {
        $from = $message->getFrom()->first();
        $date = $message->getDate()->first();

        return [
            'uid' => (int) $message->getUid(),
            'subject' => self::decodeMime((string) $message->getSubject()) ?: '(sin asunto)',
            'from_name' => self::decodeMime((string) ($from->personal ?? '')),
            'from_email' => $from->mail ?? '',
            'date' => $date ? \Carbon\Carbon::instance($date)->setTimezone(config('app.timezone')) : null,
            'seen' => $message->getFlags()->has('seen'),
            'flagged' => $message->getFlags()->has('flagged'),
            'has_attachments' => $message->hasAttachments(),
        ];
    }

    /** Resumen para la lista a partir del encabezado crudo (sin descargar el cuerpo). */
    private function headerSummary(int $uid, Header $header, array $rawFlags): array
    {
        $from = $header->get('from')->first();
        $date = $header->get('date')->first();
        $type = strtolower((string) $header->get('content_type')->first());
        $flags = array_map(fn ($f) => strtolower(ltrim((string) $f, '\\')), $rawFlags);

        return [
            'uid' => $uid,
            'subject' => self::decodeMime((string) $header->get('subject')) ?: '(sin asunto)',
            'from_name' => self::decodeMime((string) ($from->personal ?? '')),
            'from_email' => $from->mail ?? '',
            'date' => $date ? \Carbon\Carbon::instance($date)->setTimezone(config('app.timezone')) : null,
            'seen' => in_array('seen', $flags, true),
            'flagged' => in_array('flagged', $flags, true),
            // Aproximación sin bajar el cuerpo: "multipart/mixed" suele traer adjuntos.
            'has_attachments' => str_contains($type, 'multipart/mixed'),
        ];
    }

    /**
     * Decodifica encabezados MIME ("=?UTF-8?Q?Andr=C3=A9s?=") que el parseo rápido
     * deja tal cual, y quita las comillas de los nombres ("Ana Pérez").
     */
    public static function decodeMime(string $value): string
    {
        if (str_contains($value, '=?')) {
            // Palabras codificadas seguidas se unen sin el espacio intermedio (RFC 2047).
            $value = preg_replace('/\?=\s+=\?/', '?==?', $value);
            $decoded = function_exists('iconv_mime_decode')
                ? @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')
                : false;
            $value = $decoded !== false ? $decoded : mb_decode_mimeheader($value);
        }

        return trim(trim($value), "\"' ");
    }

    /** Claves de caché por buzón, para que un cambio de cuenta no mezcle datos. */
    private function cacheKey(string $suffix): string
    {
        return 'mailbox:' . md5((string) $this->config['host'] . '|' . (string) $this->config['username']) . ':' . $suffix;
    }

    private function addresses($attribute): array
    {
        return collect($attribute ? $attribute->all() : [])
            ->map(fn ($a) => trim(($a->personal ? self::decodeMime($a->personal) . ' ' : '') . '<' . $a->mail . '>'))
            ->values()
            ->all();
    }

    /** Traduce cualquier falla de la librería a MailboxException, sin exponer la contraseña. */
    private function attempt(callable $callback)
    {
        try {
            return $callback();
        } catch (MailboxException $e) {
            throw $e;
        } catch (Throwable $e) {
            $message = str_replace((string) $this->config['password'], '***', $e->getMessage());

            throw new MailboxException('No se pudo conectar con el correo: ' . $message, 0, $e);
        }
    }
}
