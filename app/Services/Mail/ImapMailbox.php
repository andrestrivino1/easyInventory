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
        return $this->attempt(function () use ($folder, $page, $search) {
            $box = $this->folder($folder);
            $query = $box->messages();
            $uids = ($search ? $query->whereText($search) : $query->whereAll())->search()
                ->map(fn ($uid) => (int) $uid)->sortDesc()->values();

            $perPage = (int) $this->config['per_page'];
            $page = max(1, $page);
            $pageUids = $uids->forPage($page, $perPage)->values()->all();
            $items = [];

            if ($pageUids) {
                $client = $this->client();
                $client->openFolder($box->path);
                $connection = $client->getConnection();
                $flags = $connection->flags($pageUids, IMAP::ST_UID)->validatedData();
                $headers = $connection->headers($pageUids, 'RFC822', IMAP::ST_UID)->validatedData();

                foreach ($pageUids as $uid) {
                    if (! isset($headers[$uid])) {
                        continue;
                    }
                    $items[] = $this->headerSummary($uid, new Header($headers[$uid], $client->getConfig()), $flags[$uid] ?? []);
                }
            }

            return new LengthAwarePaginator($items, $uids->count(), $perPage, $page);
        });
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

    public function appendToSent(string $raw): void
    {
        $this->attempt(function () use ($raw) {
            $this->folder($this->config['sent_folder'])->appendMessage($raw, ['\\Seen']);
        });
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
            'subject' => trim((string) $message->getSubject()) ?: '(sin asunto)',
            'from_name' => $from->personal ?? '',
            'from_email' => $from->mail ?? '',
            'date' => $date ? \Carbon\Carbon::instance($date)->setTimezone(config('app.timezone')) : null,
            'seen' => $message->getFlags()->has('seen'),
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
            'subject' => trim((string) $header->get('subject')) ?: '(sin asunto)',
            'from_name' => $from->personal ?? '',
            'from_email' => $from->mail ?? '',
            'date' => $date ? \Carbon\Carbon::instance($date)->setTimezone(config('app.timezone')) : null,
            'seen' => in_array('seen', $flags, true),
            // Aproximación sin bajar el cuerpo: "multipart/mixed" suele traer adjuntos.
            'has_attachments' => str_contains($type, 'multipart/mixed'),
        ];
    }

    /** Claves de caché por buzón, para que un cambio de cuenta no mezcle datos. */
    private function cacheKey(string $suffix): string
    {
        return 'mailbox:' . md5((string) $this->config['host'] . '|' . (string) $this->config['username']) . ':' . $suffix;
    }

    private function addresses($attribute): array
    {
        return collect($attribute ? $attribute->all() : [])
            ->map(fn ($a) => trim(($a->personal ? $a->personal . ' ' : '') . '<' . $a->mail . '>'))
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
