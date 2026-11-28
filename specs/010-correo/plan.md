# Implementation Plan: Módulo de correo

**Spec**: [spec.md](spec.md) | **Date**: 2026-11-27

## Technical Context

- Laravel 8.75 (PHP 8.3 en cPanel, 8.4 en local). El envío usa el Mailer de Laravel (SwiftMailer en Laravel 8) por SMTP.
- Recepción: **`webklex/php-imap`**. Es IMAP en PHP puro, sin depender de la extensión `ext-imap`, que salió del núcleo en PHP 8.4 y suele faltar en cPanel. Se instala con Composer: hay que confirmar la versión compatible con Laravel 8 y PHP 8.3 al instalar.
- Sin tablas para los mensajes: la bandeja se lee del servidor IMAP en cada página (es la fuente de verdad y lo que ve el webmail). Solo se guarda el registro de envíos.

## Decisiones

1. **Un buzón compartido configurado en `.env`** (versión 1). Variables nuevas: `IMAP_HOST`, `IMAP_PORT=993`, `IMAP_ENCRYPTION=ssl`, `IMAP_USERNAME`, `IMAP_PASSWORD`, `IMAP_SENT_FOLDER=INBOX.Sent`. El envío reutiliza `MAIL_*`. Varios buzones o uno por usuario requiere guardar credenciales cifradas en BD: queda para después (P-2).
2. **Servicio `App\Services\Mail\Mailbox`**: envuelve el cliente IMAP con `folders()`, `messages(folder, page, search)`, `message(folder, uid)`, `attachment(folder, uid, index)`, `markSeen()`, `appendToSent(raw)`. Los controladores no usan la librería directamente, lo que permite cambiarla por Microsoft Graph si P-1 resulta ser Microsoft 365.
3. **Identificación por UID IMAP** (estable), no por número de secuencia.
4. **HTML seguro**: el cuerpo se sirve desde una ruta propia (`mail/{folder}/{uid}/body`) con la cabecera `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data: cid:` (y `https:` solo con `?images=1`), y se muestra en `<iframe sandbox>` sin `allow-scripts`. Además se quitan `<script>`, `on*=` y `javascript:` en el servidor.
5. **Enviar**: `Mail::send` con un Mailable `ComposedMail`; luego `appendToSent` con el mensaje MIME para que aparezca en Enviados. Si el append falla, el correo igual se considera enviado y se anota la advertencia en el registro.
6. **Tiempo de espera** de 15 s en IMAP; los errores de conexión se muestran como aviso, no como error 500.
7. **Acceso**: middleware de rol `admin` en el grupo de rutas `mail.*`; agregar las rutas a `BlockImporterAccess` solo si luego se habilita a otros roles.

## Estructura

```
app/
├── Services/Mail/Mailbox.php          # IMAP (listar, leer, adjuntos, append a Enviados)
├── Mail/ComposedMail.php              # Mailable del formulario
├── Models/EmailLog.php
└── Http/Controllers/MailController.php  # index, show, body, attachment, compose, send, test
resources/views/mail/{index,show,compose,test}.blade.php
database/migrations/2026_11_28_000001_create_email_logs_table.php
config/mailbox.php                     # lee IMAP_* del .env
```

## Data model

`email_logs`: `id`, `user_id` (FK users, null on delete), `to` (text), `cc` (text null), `subject`, `attachments` (json: nombres y tamaños), `in_reply_to` (string null), `status` enum(`enviado`,`fallido`), `error` (text null), `context` (string null, ej. `import_liquidation:43:1`), timestamps.

## Riesgos

- **Microsoft 365** (P-1): no sirve con usuario y contraseña; necesitaría OAuth2 con Microsoft Graph y permisos de administrador del tenant, que GoDaddy restringe.
- **Rendimiento**: IMAP en cada página. Si se vuelve lento, se agrega caché corta de la lista o sincronización por cron.
- **Hosting compartido**: algunos planes bloquean conexiones salientes a puertos de correo de otros servidores. Con el correo del mismo cPanel no aplica.
