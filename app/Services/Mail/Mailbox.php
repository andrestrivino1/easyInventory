<?php

namespace App\Services\Mail;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Buzón de correo leído por IMAP (spec 010). Los controladores solo usan esta
 * interfaz: si el correo resulta ser Microsoft 365, se cambia la implementación
 * (Microsoft Graph) sin tocar pantallas.
 *
 * Los mensajes se identifican por su UID IMAP, que es estable en la carpeta.
 */
interface Mailbox
{
    /** Hay host, usuario y contraseña en el .env. */
    public function isConfigured(): bool;

    /** @return array<int, array{path:string, name:string}> */
    public function folders(): array;

    /**
     * Resúmenes, del más reciente al más antiguo, sin cuerpos ni adjuntos.
     * Cada elemento: uid, subject, from_name, from_email, date (?Carbon), seen, has_attachments.
     */
    public function messages(string $folder, int $page, ?string $search = null): LengthAwarePaginator;

    /**
     * Mensaje completo y lo marca como leído. Claves: uid, subject, from_name, from_email,
     * to, cc, reply_to (listas de "Nombre <correo>"), date, message_id, html, text,
     * attachments [index => {name, mime, size, inline, content_id}].
     */
    public function message(string $folder, int $uid): array;

    /** @return array{name:string, mime:string, content:string} */
    public function attachment(string $folder, int $uid, int $index): array;

    /**
     * Pone o quita una marca en varios correos: 'seen' (leído) o 'flagged' (destacado).
     * @param int[] $uids
     */
    public function setFlag(string $folder, array $uids, string $flag, bool $on): void;

    /** Mueve correos a otra carpeta (archivar, eliminar = Papelera). @param int[] $uids */
    public function move(string $folder, array $uids, string $target): void;

    /** No leídos por carpeta: [ruta => cantidad] (para el menú lateral). */
    public function unreadByFolder(): array;

    /** Últimos correos sin leer de Recibidos (resúmenes como los de messages()), para el panel de la campana. */
    public function latestUnread(int $limit = 5): array;

    /** Correos sin leer en Recibidos (para la campana de notificaciones). */
    public function unreadCount(): int;

    /** Olvida lo guardado en caché (carpetas, no leídos) para ver lo último del servidor. */
    public function refresh(): void;

    /** Guarda una copia (MIME completo) en la carpeta de enviados. */
    public function appendToSent(string $raw): void;

    /** Conecta y abre la bandeja; lanza MailboxException si falla. */
    public function test(): void;
}
