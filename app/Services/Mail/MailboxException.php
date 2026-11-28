<?php

namespace App\Services\Mail;

use RuntimeException;

/** Falla de conexión o lectura del buzón: se muestra como aviso, no como error 500. */
class MailboxException extends RuntimeException
{
}
