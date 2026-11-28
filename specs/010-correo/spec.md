# Feature Specification: Módulo de correo (GoDaddy)

**Feature Branch**: `010-correo` (por crear; hoy se trabaja sobre `009-importaciones-liquidacion`)
**Created**: 2026-11-27
**Status**: Draft
**Input**: "Valida si aquí dentro podemos integrar el correo que brinda GoDaddy, es decir que desde aquí se puedan recibir y enviar emails" → "Ve iniciando con este módulo de email".

## Contexto

Vidrios JYP tiene correo con GoDaddy. Se quiere leer y enviar correos desde el sistema, sin abrir el webmail. GoDaddy ofrece tres tipos de correo y no se sabe aún cuál usan (P-1):

| Tipo | Enviar | Recibir | Notas |
|---|---|---|---|
| Correo de cPanel (`mail.dominio.com`) | SMTP 465/587 | IMAP 993 | Usuario y contraseña del buzón |
| Professional Email (`secureserver.net`) | `smtpout.secureserver.net` 465 | `imap.secureserver.net` 993 | Usuario y contraseña del buzón |
| Microsoft 365 de GoDaddy | OAuth2 | OAuth2 | Microsoft ya no acepta usuario y contraseña; requiere registrar una app en Entra ID. **Fuera de la versión 1** |

La versión 1 funciona con cualquier servidor IMAP/SMTP con usuario y contraseña (las dos primeras filas). Los datos de conexión van en el `.env` del servidor; el sistema nunca muestra la contraseña.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Bandeja de entrada (Priority: P1)

El admin abre **Correo** en el menú y ve la bandeja de entrada del buzón: remitente, asunto, fecha, si tiene adjuntos y si está sin leer, paginada (25 por página) y con búsqueda por remitente o asunto. Puede cambiar de carpeta (Recibidos, Enviados, y las demás del buzón).

**Acceptance Scenarios**:
1. **Given** el buzón configurado, **When** se abre Correo, **Then** se listan los mensajes más recientes primero, con los no leídos resaltados.
2. **Given** el buzón sin configurar o con datos errados, **When** se abre Correo, **Then** se muestra "El correo no está configurado / no se pudo conectar" con el error del servidor, sin la contraseña.
3. **Given** una búsqueda "proforma", **When** se busca, **Then** solo aparecen los mensajes cuyo asunto o remitente la contienen.

### User Story 2 - Leer un correo (Priority: P1)

Al abrir un mensaje se ve remitente, destinatarios, fecha, asunto, cuerpo y adjuntos (descargables). Abrirlo lo marca como leído en el servidor.

**Seguridad**: el HTML del correo se muestra en un `iframe` con `sandbox` (sin scripts ni formularios) y con política de contenido que bloquea imágenes y recursos remotos por defecto (botón "Mostrar imágenes"). Así un correo malicioso no puede ejecutar código dentro del sistema ni saber que se abrió.

**Acceptance Scenarios**:
1. **Given** un correo con un PDF adjunto, **When** se abre y se pulsa el adjunto, **Then** se descarga con su nombre original.
2. **Given** un correo HTML con `<script>` o imágenes remotas, **When** se abre, **Then** el script no se ejecuta y las imágenes remotas no cargan hasta pulsar "Mostrar imágenes".

### User Story 3 - Redactar, responder y reenviar (Priority: P1)

El admin redacta un correo nuevo (para, CC, asunto, cuerpo, adjuntos hasta 20 MB en total), o responde / responde a todos / reenvía uno recibido (con el texto original citado y, al reenviar, sus adjuntos). Se envía por SMTP con el buzón como remitente y se guarda una copia en la carpeta Enviados del servidor, para que se vea también en el webmail.

**Acceptance Scenarios**:
1. **Given** un correo nuevo con un adjunto, **When** se envía, **Then** sale por SMTP, queda registro en el sistema (quién, a quién, asunto, fecha, estado) y aparece en Enviados.
2. **Given** un error del servidor SMTP, **When** se envía, **Then** se muestra el error, el borrador conserva lo escrito y el registro queda como "fallido".
3. **Given** "Responder", **When** se abre el formulario, **Then** viene con el destinatario, "Re: asunto" y el mensaje original citado.

### User Story 4 - Enviar documentos del sistema por correo (Priority: P2)

Desde la liquidación de importación (spec 009) un botón **"Enviar por correo"** abre el formulario de redactar con el PDF de esa liquidación adjunto y un asunto sugerido ("Liquidación VJP26-056 · Liquidación 1").

**Acceptance Scenarios**:
1. **Given** una liquidación guardada, **When** se pulsa "Enviar por correo", **Then** el formulario trae el PDF adjunto y el asunto prellenado.

### User Story 5 - Correo al estilo de un cliente web (Priority: P1)

Pedido el 2026-11-28: "que este módulo de correo sea igual a Gmail" (estilo, no marca).

- Menú lateral con **Redactar** y carpetas con su número de no leídos; búsqueda arriba.
- Bandeja con casillas, seleccionar todo, **Actualizar**, marcar leído/no leído, **destacar** (estrella), **archivar** y **eliminar** (a la Papelera), paginación "1–25 de N".
- Lectura en el mismo marco con avatar, remitente, destinatarios y acciones.
- **Redactar** en ventana flotante (minimizar, ampliar, descartar), con CC/CCO, editor con formato (negrita, cursiva, subrayado, color, listas, cita, enlaces), adjuntos como fichas y envío en HTML con versión en texto.
- **Firma** por usuario (texto con formato + logo). Se inserta sola al redactar, responder y reenviar, se puede quitar por correo, y el logo viaja incrustado (cid).

### User Story 6 - Campana de notificaciones (Priority: P2)

Una campana en la barra superior (admin) muestra los correos sin leer de Recibidos. Se consulta aparte (no frena la página), cada 2 minutos y al volver a la pestaña; se mueve cuando llega algo nuevo. El servidor guarda el número 1 minuto.

### Edge Cases
- Servidor IMAP lento o caído: tiempo de espera de 15 s y mensaje claro; el resto del sistema sigue funcionando.
- Correos muy grandes: la lista no descarga cuerpos ni adjuntos; el adjunto se baja solo al pedirlo.
- Codificaciones raras (ISO-8859-1, asuntos codificados): se muestran en UTF-8.

## Requirements *(mandatory)*

- **FR-001**: La configuración IMAP/SMTP DEBE leerse del `.env` (`MAIL_*` para enviar, `IMAP_*` para recibir) y nunca mostrarse la contraseña.
- **FR-002**: Solo el rol `admin` accede al módulo (versión 1).
- **FR-003**: La bandeja DEBE listar carpetas y mensajes paginados con búsqueda, sin descargar cuerpos completos.
- **FR-004**: El cuerpo HTML DEBE mostrarse aislado (iframe sandbox + CSP) y sin recursos remotos por defecto.
- **FR-005**: Enviar, responder, responder a todos y reenviar, con adjuntos (máx. 20 MB en total) y copia en Enviados.
- **FR-006**: Cada envío DEBE quedar registrado en `email_logs` con estado `enviado` o `fallido`.
- **FR-007**: El PDF de la liquidación de importación DEBE poder enviarse desde su pantalla.
- **FR-008**: Una página "Probar conexión" (admin) DEBE verificar IMAP y SMTP y mostrar el resultado.

## Success Criteria

- **SC-001**: Pablo lee y responde los correos de importaciones sin salir del sistema.
- **SC-002**: Un correo enviado desde el sistema aparece en Enviados del webmail de GoDaddy.

## Pendientes por confirmar

- **P-1** Tipo de correo de GoDaddy (cPanel, Professional Email o Microsoft 365). Si es Microsoft 365, hace falta OAuth2 (otra fase).
- **P-2** Buzones: uno compartido (versión 1, p. ej. `importaciones@`) o uno por usuario.
- **P-3** Qué roles además de admin deben usar el correo.
