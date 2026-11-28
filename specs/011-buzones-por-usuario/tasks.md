# Tasks: Varios buzones por usuario

- [X] T001 Migración `2026_11_28_000003_create_mailboxes_table`: `mailboxes`, `mailbox_user`, `email_logs.mailbox_id`; registra el buzón del `.env` y lo asigna a los admin.
- [X] T002 Modelo `Mailbox` (contraseña `encrypted`, `visibleTo`, `connectionConfig`) y `MailboxManager` (una conexión por buzón).
- [X] T003 [US2] `MailController`: buzón activo por `?buzon=` o sesión, 403 si no es visible; admin y funcionario; sin buzones, aviso.
- [X] T004 [US3] Envío con remitente = buzón activo; copia en sus Enviados; `email_logs.mailbox_id`.
- [X] T005 [US4] Campana: suma de buzones visibles y panel con el buzón de cada correo.
- [X] T006 [US1] `MailboxAdminController` + vistas `mailboxes/index|form` (correo, nombre, contraseña opcional al editar, "para todos", usuarios admin/funcionario, servidor opcional, probar, eliminar).
- [X] T007 Selector de buzones en el menú lateral, "De" en la ventana de redactar, buzón en enlaces y formularios.
- [X] T008 Pruebas en `tests/Feature/MailModuleTest.php` (12): visibilidad por usuario, "para todos", buzón ajeno 403, remitente, campana, registro cifrado.
- [ ] T009 Registrar en producción `importaciones@` (Gheidy + compartido), `info@` (para todos) y `asisadmonycontable@` (Yuly, cuando tenga usuario). Lo hace el admin: lleva las contraseñas.
