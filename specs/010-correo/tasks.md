# Tasks: Módulo de correo

**Input**: [spec.md](spec.md), [plan.md](plan.md)
**Tests**: PHPUnit (Feature) con el buzón simulado (`Mailbox` falso en el contenedor) y `Mail::fake()`.

## Phase 1: Base
- [X] T001 Instalar `webklex/php-imap` (versión compatible con Laravel 8 / PHP 8.3). Aprobado; instalada la 6.2.0 con `--ignore-platform-req=php+` (el lock ya traía `iio/libmergepdf`, que declara PHP ^7.1).
- [X] T002 `config/mailbox.php` + variables `IMAP_*` en `.env.example` (sin valores reales).
- [X] T003 Migración `email_logs` + modelo `EmailLog`.
- [X] T004 Servicio `App\Services\Mail\Mailbox` (interfaz + implementación IMAP) registrado en `AppServiceProvider`.

## Phase 2: US1 + US2 — Bandeja y lectura (P1)
- [X] T005 Test: bandeja lista mensajes del buzón falso; sin configuración muestra aviso; solo admin.
- [X] T006 `MailController@index` (carpetas, paginación, búsqueda) + vista `mail/index`.
- [X] T007 `@show`, `@body` (CSP + sanitizado), `@attachment` + vista `mail/show` con iframe sandbox y "Mostrar imágenes".
- [X] T008 Menú "Correo" (admin) en `layouts/app.blade.php`.

## Phase 3: US3 — Redactar, responder, reenviar (P1)
- [X] T009 Test: enviar con adjunto (`Mail::fake`) registra `email_logs` y llama `appendToSent`; error SMTP → `fallido` y conserva el formulario.
- [X] T010 `ComposedMail` + `@compose` (nuevo / responder / responder a todos / reenviar) + `@send`.

## Phase 4: US4 — Documentos del sistema (P2)
- [X] T011 Botón "Enviar por correo" en la liquidación de importación, con el PDF adjunto y el asunto prellenado.

## Phase 5: Pulido
- [X] T012 Página "Probar conexión" (IMAP y SMTP).
- [ ] T013 Confirmar P-1, P-2 y P-3 con Pablo; configurar el `.env` de producción (lo hace el usuario: contiene la contraseña del buzón).

## Phase 6: Segunda iteración (2026-11-28)
- [X] T014 Lista de la bandeja en 2 órdenes IMAP (21 s -> 2,4 s) y caché del correo abierto (10 min) y de las carpetas.
- [X] T015 Envío desde producción por el servidor local (`localhost:25`): GoDaddy bloquea SMTP externo desde el hosting.
- [X] T016 [US5] Marco tipo cliente web: menú lateral con no leídos por carpeta, acciones en lote (`POST correo/acciones`), estrella, archivar, eliminar, Actualizar (`correo/actualizar`).
- [X] T017 [US5] Ventana flotante de redactar con editor HTML, CC/CCO y adjuntos; envío HTML + texto, saneado con `HtmlSanitizer`.
- [X] T018 [US5] Firma por usuario (`users.email_signature`, `email_signature_logo`; `correo/firma`), logo incrustado al enviar.
- [X] T019 [US6] Campana (`partials/mail-bell`, `GET correo/no-leidos`).
- [X] T020 Decodificación de encabezados MIME (nombres y asuntos con tildes) en la lista rápida y en la lectura.

## Notas de implementación (2026-11-27)

- Pruebas: `tests/Feature/MailModuleTest.php` (7) con `Tests\Feature\Fakes\FakeMailbox` y el mailer `array`. Suite: 182 pruebas, solo las 14 fallas previas.
- La búsqueda usa IMAP `TEXT` (remitente, asunto y cuerpo).
- Despliegue: subir `vendor/` o correr `composer install --no-dev --ignore-platform-req=php+` en el servidor; `php artisan migrate`; configurar `IMAP_*` y `MAIL_*` en el `.env` de producción.
