<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * Correo escrito en el módulo Correo (spec 010). Se envía en HTML (lo que se
 * escribe en el editor, ya saneado) con una versión en texto plano. Si la firma
 * trae logo, la imagen va incrustada en el correo (cid), no como enlace.
 * Guarda el mensaje SwiftMailer construido para copiarlo a Enviados.
 */
class ComposedMail extends Mailable
{
    use Queueable;

    private string $bodyHtml;
    private array $files;
    private ?string $inReplyTo;
    private ?string $logoPath;
    private ?string $logoUrl;
    public ?\Swift_Message $built = null;

    /**
     * @param array<int, array{name:string, mime:string, content:string}> $files
     * @param string|null $logoPath archivo del logo de la firma
     * @param string|null $logoUrl  URL con que el logo aparece en $html (se cambia por el cid)
     */
    public function __construct(string $subject, string $html, array $files = [], ?string $inReplyTo = null, ?string $logoPath = null, ?string $logoUrl = null)
    {
        $this->subject = $subject;
        $this->bodyHtml = $html;
        $this->files = $files;
        $this->inReplyTo = $inReplyTo;
        $this->logoPath = $logoPath && is_file($logoPath) ? $logoPath : null;
        $this->logoUrl = $logoUrl;
    }

    public function build()
    {
        $this->view('mail.composed-html', [
            'html' => $this->bodyHtml,
            'logoPath' => $this->logoPath,
            'logoUrl' => $this->logoUrl,
        ])->text('mail.composed-text', ['body' => self::toText($this->bodyHtml)]);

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

    /** Message-ID con que salió el correo ("<...>"), para responder en el mismo hilo. */
    public function messageId(): ?string
    {
        return $this->built ? '<' . $this->built->getId() . '>' : null;
    }

    /** Versión en texto plano del HTML del editor. */
    public static function toText(string $html): string
    {
        $text = preg_replace('#<br\s*/?>#i', "\n", $html);
        $text = preg_replace('#</(p|div|li|h[1-6]|tr|blockquote)>#i', "\n", $text);
        $text = preg_replace('#<li[^>]*>#i', '- ', $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+\n/", "\n", $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }
}
