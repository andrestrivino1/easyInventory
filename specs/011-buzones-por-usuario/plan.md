# Implementation Plan: Varios buzones por usuario

**Spec**: [spec.md](spec.md) | **Date**: 2026-11-28

## Data model

`mailboxes`: `id`, `email` (unique), `name` (nullable, nombre del remitente), `password` (text, cast `encrypted`), `imap_host`/`imap_port`/`imap_encryption` (nullable: si faltan, `config('mailbox.*')`), `sent_folder` (nullable), `for_everyone` (bool), `active` (bool), timestamps.

`mailbox_user`: `mailbox_id`, `user_id` (FK cascade, unique juntos).

`email_logs.mailbox_id` (nullable FK, null on delete).

Migración de datos: si `config('mailbox.username')` y `password` existen y no hay buzones, se crea ese buzón y se asigna a los usuarios admin.

## Diseño

1. **`App\Models\Mailbox`**: `users()`, `scopeVisibleTo(User)` (asignados o `for_everyone`, activos), `config()` (arreglo para `ImapMailbox`).
2. **`App\Services\Mail\MailboxFactory`**: `for(Mailbox): Mailbox(servicio)`. Reemplaza el enlace único del `AppServiceProvider`. En pruebas se enlaza una fábrica falsa.
3. **Buzón activo**: parámetro de ruta `?buzon={id}` en todas las URL del módulo; si falta, el último usado (sesión) o el primero visible. Middleware del controlador: rol admin/funcionario + buzón visible, si no 403.
4. **Envío**: `from` = buzón activo (`Mail::...->from($mailbox->email, $mailbox->name)`); el transporte sigue siendo `MAIL_*` (en producción, `localhost:25`). Copia a Enviados del buzón.
5. **Campana**: `GET correo/no-leidos` suma `unreadCount()` de los buzones visibles y junta `latestUnread()` (con el buzón de cada uno), ordenados por fecha, máximo 6.
6. **Menú**: "Correo" visible para admin/funcionario con buzones visibles; "Buzones" (gestión) solo admin.
7. **Gestión** (`MailboxAdminController`): index, create/store, edit/update (contraseña opcional), destroy, test.

## Riesgos

- Contraseñas en la base: cifradas con `APP_KEY`. Si se cambia `APP_KEY`, hay que volver a escribirlas.
- Rendimiento de la campana con varios buzones: un `STATUS` por buzón y caché de 60 s por buzón.
