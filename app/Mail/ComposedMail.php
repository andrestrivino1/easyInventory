<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * Correo escrito en el módulo Correo. El cuerpo es texto plano (lo que se
 * escribe en el formulario). Guarda el mensaje SwiftMailer construido para
 * copiarlo después a la carpeta Enviados del buzón.
 */
class ComposedMail extends Mailable
{
    use Queueable;

    public string $body;
    private array $files;
    private ?string $inReplyTo;
    public ?\Swift_Message $built = null;

    /**
     * @param array<int, array{name:string, mime:string, content:string}> $files
     */
    public function __construct(string $subject, string $body, array $files = [], ?string $inReplyTo = null)
    {
        $this->subject = $subject;
        $this->body = $body;
        $this->files = $files;
        $this->inReplyTo = $inReplyTo;
    }

    public function build()
    {
        $this->text('mail.composed-text');

        foreach ($this->files as $file) {
            $this->attachData($file['content'], $file['name'], ['mime' => $file['mime']]);
        }

        return $this->withSwiftMessage(function (\Swift_Message $message) {
            if ($this->inReplyTo) {
                $message->getHeaders()->addTextHeader('In-Reply-To', $this->inReplyTo);
                $message->getHeaders()->addTextHeader('References', $this->inReplyTo);
            }
            $this->built = $message;
        });
    }
}
