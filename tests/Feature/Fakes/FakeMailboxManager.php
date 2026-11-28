<?php

namespace Tests\Feature\Fakes;

use App\Models\Mailbox as MailboxAccount;
use App\Services\Mail\Mailbox;
use App\Services\Mail\MailboxManager;

/** Gestor de buzones para pruebas: un FakeMailbox por buzón registrado. */
class FakeMailboxManager extends MailboxManager
{
    /** @var array<string, FakeMailbox> por correo del buzón */
    public array $boxes = [];

    public function box(string $email): FakeMailbox
    {
        return $this->boxes[strtolower($email)] ??= new FakeMailbox();
    }

    protected function make(MailboxAccount $account): Mailbox
    {
        return $this->box($account->email);
    }
}
