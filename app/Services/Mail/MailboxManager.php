<?php

namespace App\Services\Mail;

use App\Models\Mailbox as MailboxAccount;

/** Entrega la conexión (servicio Mailbox) de cada buzón registrado (spec 011). */
class MailboxManager
{
    /** @var array<int, Mailbox> */
    private array $connections = [];

    public function for(MailboxAccount $account): Mailbox
    {
        return $this->connections[$account->id] ??= $this->make($account);
    }

    protected function make(MailboxAccount $account): Mailbox
    {
        return new ImapMailbox($account->connectionConfig());
    }
}
