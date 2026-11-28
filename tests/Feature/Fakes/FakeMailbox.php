<?php

namespace Tests\Feature\Fakes;

use App\Services\Mail\Mailbox;
use App\Services\Mail\MailboxException;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

/** Buzón en memoria para las pruebas del módulo Correo. */
class FakeMailbox implements Mailbox
{
    public bool $configured = true;
    public ?string $failWith = null;
    public array $appended = [];
    public array $seen = [];
    public array $messages = [];

    public function __construct()
    {
        $this->messages = [
            7 => [
                'uid' => 7, 'subject' => 'Proforma VJP26-060', 'from_name' => 'Rider Glass', 'from_email' => 'sales@rider.test',
                'date' => Carbon::parse('2026-11-27 09:30'), 'seen' => false, 'flagged' => false, 'has_attachments' => true,
                'to' => ['Importaciones <importaciones@jyp.test>'], 'cc' => ['Ana <ana@jyp.test>'], 'reply_to' => [],
                'message_id' => '<abc@rider.test>',
                'html' => '<p onclick="steal()">Hola <b>Pablo</b></p><script>alert(1)</script><img src="https://tracker.test/p.gif"><a href="javascript:alert(2)">x</a><img src="cid:logo1">',
                'text' => "Hola Pablo\nAdjunto la proforma.",
                'attachments' => [
                    0 => ['name' => 'proforma.pdf', 'mime' => 'application/pdf', 'size' => 2048, 'inline' => false, 'content_id' => null],
                    1 => ['name' => 'logo.png', 'mime' => 'image/png', 'size' => 10, 'inline' => true, 'content_id' => 'logo1'],
                ],
            ],
            5 => [
                'uid' => 5, 'subject' => 'Llegada contenedor', 'from_name' => '', 'from_email' => 'naviera@ship.test',
                'date' => Carbon::parse('2026-11-20 15:00'), 'seen' => true, 'flagged' => true, 'has_attachments' => false,
                'to' => [], 'cc' => [], 'reply_to' => [], 'message_id' => '', 'html' => null, 'text' => 'Llega el lunes.', 'attachments' => [],
            ],
        ];
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function folders(): array
    {
        $this->guard();

        return [['path' => 'INBOX', 'name' => 'INBOX'], ['path' => 'INBOX.Sent', 'name' => 'Sent'], ['path' => 'INBOX.Trash', 'name' => 'Trash'], ['path' => 'INBOX.Archive', 'name' => 'Archive']];
    }

    public function messages(string $folder, int $page, ?string $search = null): LengthAwarePaginator
    {
        $this->guard();
        $items = collect($this->messages)
            ->filter(fn ($m) => ! $search || stripos($m['subject'] . ' ' . $m['from_email'] . ' ' . $m['text'], $search) !== false)
            ->map(fn ($m) => array_intersect_key($m, array_flip(['uid', 'subject', 'from_name', 'from_email', 'date', 'seen', 'flagged', 'has_attachments'])))
            ->values();

        return new LengthAwarePaginator($items, $items->count(), 25, $page);
    }

    public function message(string $folder, int $uid): array
    {
        $this->guard();
        if (! isset($this->messages[$uid])) {
            throw new MailboxException('No existe el mensaje.');
        }
        $this->seen[] = $uid;

        return $this->messages[$uid];
    }

    public function attachment(string $folder, int $uid, int $index): array
    {
        $this->guard();
        $meta = $this->messages[$uid]['attachments'][$index] ?? null;
        if (! $meta) {
            throw new MailboxException('El adjunto no existe.');
        }

        return ['name' => $meta['name'], 'mime' => $meta['mime'], 'content' => 'CONTENIDO-' . $meta['name']];
    }

    public int $refreshed = 0;
    public array $moved = [];

    public function setFlag(string $folder, array $uids, string $flag, bool $on): void
    {
        $this->guard();
        foreach ($uids as $uid) {
            if (isset($this->messages[$uid])) {
                $this->messages[$uid][$flag === 'seen' ? 'seen' : 'flagged'] = $on;
            }
        }
    }

    public function move(string $folder, array $uids, string $target): void
    {
        $this->guard();
        foreach ($uids as $uid) {
            $this->moved[] = [$uid, $target];
            unset($this->messages[$uid]);
        }
    }

    public function latestUnread(int $limit = 5): array
    {
        return collect($this->messages)->where('seen', false)->take($limit)
            ->map(fn ($m) => array_intersect_key($m, array_flip(['uid', 'subject', 'from_name', 'from_email', 'date', 'seen', 'flagged', 'has_attachments'])))
            ->values()->all();
    }

    public function unreadByFolder(): array
    {
        return ['INBOX' => $this->unreadCount(), 'INBOX.Sent' => 0];
    }

    public function unreadCount(): int
    {
        $this->guard();

        return collect($this->messages)->where('seen', false)->count();
    }

    public function refresh(): void
    {
        $this->refreshed++;
    }

    public function appendToSent(string $raw): void
    {
        $this->guard();
        $this->appended[] = $raw;
    }

    public function test(): void
    {
        $this->guard();
    }

    private function guard(): void
    {
        if ($this->failWith) {
            throw new MailboxException($this->failWith);
        }
    }
}
