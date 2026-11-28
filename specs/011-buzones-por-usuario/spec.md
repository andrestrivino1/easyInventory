# Feature Specification: Varios buzones de correo por usuario

**Feature Branch**: `011-buzones-por-usuario` (se trabaja sobre la rama actual)
**Created**: 2026-11-28
**Status**: Draft
**Input**: "¿Puedo agregar los demás correos que están configurados en GoDaddy para que usuarios del sistema vean sus correos aquí como gerencia?" Decisiones del usuario: el admin registra los buzones; `importaciones@` es compartido; `info@` es para todos; roles admin y funcionario.

## Contexto

El módulo Correo (spec 010) lee un solo buzón (`gerencia@`, definido en el `.env`) y solo lo usa el rol admin. Vidrios JYP tiene en GoDaddy (Professional Email) cuatro buzones `@vidriosjyp.com.co`:

| Buzón | Usuarios |
|---|---|
| `gerencia@` | Pablo Rojas (admin) |
| `importaciones@` | Compartido: Gheidy Isaza (funcionario) y quien el admin asigne |
| `asisadmonycontable@` | Yuly Paola Pinilla (aún sin usuario en el sistema) |
| `info@` | Todos los admin y funcionarios |

## User Scenarios & Testing *(mandatory)*

### User Story 1 - El admin registra y asigna buzones (Priority: P1)

En **Correo → Buzones** (solo admin) se registra cada buzón con dirección, nombre visible y contraseña. Los servidores IMAP y SMTP toman por defecto los del `.env`. Cada buzón se asigna a uno o varios usuarios admin o funcionario, o se marca **"Para todos"**. La contraseña se guarda cifrada, nunca se muestra y solo se cambia escribiendo una nueva. Un botón **Probar** verifica la conexión.

**Acceptance Scenarios**:
1. **Given** el formulario de buzón, **When** el admin guarda `importaciones@` asignado a Gheidy y a otro funcionario, **Then** ambos lo ven en su Correo.
2. **Given** `info@` marcado "Para todos", **When** entra cualquier admin o funcionario, **Then** lo ve sin asignación individual.
3. **Given** un buzón guardado, **When** se edita sin escribir contraseña, **Then** conserva la anterior.
4. **Given** el listado de usuarios a asignar, **When** se abre, **Then** solo muestra admin y funcionarios.

### User Story 2 - Cada usuario ve sus buzones (Priority: P1)

Un usuario admin o funcionario con al menos un buzón entra a **Correo** y ve en el menú lateral sus buzones, cada uno con sus no leídos. Elige uno y trabaja con él igual que hoy (bandeja, lectura, acciones, redactar). Sin buzones, el módulo no aparece en el menú.

**Acceptance Scenarios**:
1. **Given** Gheidy con `importaciones@` e `info@`, **When** entra a Correo, **Then** ve esos dos buzones y no `gerencia@`.
2. **Given** un usuario sin acceso a un buzón, **When** intenta abrirlo por URL, **Then** recibe 403.
3. **Given** un rol distinto de admin o funcionario, **When** intenta entrar, **Then** recibe 403.

### User Story 3 - Enviar desde el buzón elegido (Priority: P1)

Al redactar, el remitente es el buzón activo (selector **De** si el usuario tiene varios). Solo se puede enviar como un buzón al que el usuario tiene acceso. La copia queda en Enviados de ese buzón. La firma sigue siendo del usuario.

**Acceptance Scenarios**:
1. **Given** Gheidy en `importaciones@`, **When** envía, **Then** el remitente es `importaciones@vidriosjyp.com.co` y la copia queda en Enviados de ese buzón.
2. **Given** un envío con un buzón ajeno manipulado en el formulario, **When** se procesa, **Then** se rechaza (403).

### User Story 4 - Campana por usuario (Priority: P2)

La campana suma los no leídos de **todos** los buzones del usuario. El panel muestra los últimos no leídos de cada buzón, indicando a cuál pertenecen.

### Migración del buzón actual

Si hay `IMAP_*` en el `.env` y aún no hay buzones registrados, la migración crea ese buzón (`gerencia@`) y lo asigna a los admin. Así nada se pierde al desplegar.

## Requirements *(mandatory)*

- **FR-001**: Tabla de buzones con contraseña cifrada (`encrypted` de Laravel, con `APP_KEY`); nunca se expone en vistas ni respuestas.
- **FR-002**: Asignación muchos a muchos buzón–usuario, más la marca "Para todos".
- **FR-003**: Acceso al módulo para admin y funcionario con al menos un buzón visible.
- **FR-004**: Todas las rutas del módulo reciben el buzón y verifican acceso.
- **FR-005**: Remitente = buzón elegido, validado contra los permitidos.
- **FR-006**: Cachés y registro de envíos (`email_logs.mailbox_id`) por buzón.
- **FR-007**: Gestión de buzones solo para admin.

## Pendientes

- **P-1**: Crear el usuario de Yuly Paola Pinilla (rol funcionario) para asignarle `asisadmonycontable@`.
- **P-2**: Los funcionarios de prueba (`test funcionario`, `PRUEBNA`) verían `info@` por ser "Para todos": borrarlos o cambiarles el rol.
- **P-3**: Las contraseñas de cada buzón las escribe el admin en la pantalla Buzones (Claude no las maneja).
