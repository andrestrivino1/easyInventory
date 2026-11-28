# Feature Specification: Importaciones por producto, bodegas y Liquidación de importación

**Feature Branch**: `009-importaciones-liquidacion`
**Created**: 2026-11-27
**Status**: Draft
**Input**: Reunión con Pablo Rojas (Vidrios JYP) del 2026-11-27 (grabación de 37 min) + archivo `MODELO_LIQUIDACION_NUEVO.xlsx` (pestaña modelo: `VJP26 0 COLOR`).

## Contexto

Hoy el módulo de Importaciones registra contenedores con un campo de texto libre `reference` (`import_containers.reference`), donde Pablo escribía el material ("Incoloro 10 mm"). El costo final de cada lámina se calcula por fuera, en Excel (una hoja por DO), con fórmulas manuales y valores digitados a mano. Esta feature:

1. Asocia cada contenedor a **productos reales** con cajas y láminas.
2. Corrige dos bugs del flujo de confirmación (ITR y botón Pagar).
3. Reordena el listado por fecha de llegada con alertas de color.
4. Agrega la **asignación de contenedores a bodegas** (Buenaventura).
5. Crea el módulo **Liquidación de importación**, que reemplaza el Excel y calcula el valor final por lámina.

> La "Liquidación de importación" es un módulo distinto de la liquidación de viajes (`Liquidacion`, specs 002/004/005/007). No reutilizar sus tablas.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Contenedores asociados a productos (Priority: P1)

Al crear o editar una importación, por cada contenedor se escribe el **número de contenedor** (ej. `MSKU123`) y se agregan una o varias **referencias**. Cada referencia se escoge de un selector de **Productos** (con búsqueda) y lleva **cantidad de cajas** y **láminas por caja**. Un contenedor trae normalmente 10–12 cajas y cada caja entre 30 y 80 láminas; puede traer 3–4 referencias distintas.

**Why this priority**: Todo lo demás (bodegas, stock y liquidación) depende de saber qué producto y cuántas cajas/láminas trae cada contenedor.

**Independent Test**: Crear una importación con 1 contenedor `MSKU123` con 3 referencias (Espejo 3 mm 6 cajas, Espejo gris 4 mm 2 cajas, Espejo pink 4 mm 2 cajas) y verificar que al editarla se ven las 3 referencias con sus cantidades y que el contenedor suma 10 cajas.

**Acceptance Scenarios**:

1. **Given** el formulario de crear importación, **When** el usuario agrega un contenedor, **Then** ve el campo "Número de contenedor" y un botón "Agregar referencia" que despliega un selector de productos con búsqueda, "Cajas" y "Láminas por caja".
2. **Given** una referencia con 6 cajas de 82 láminas, **When** se guarda, **Then** el total de láminas de la referencia es 492 y se muestra calculado (no se digita).
3. **Given** un contenedor con varias referencias, **When** se guarda, **Then** el contenedor muestra el total de cajas (suma de sus referencias) y el total de láminas.
4. **Given** importaciones antiguas que solo tienen `reference` en texto, **When** se abren, **Then** se sigue mostrando ese texto como "Referencia (anterior)" sin perder datos.
5. Los campos **número de commercial invoice** y **proforma** se **siguen escribiendo a mano** (sin cambios en esta feature).

---

### User Story 2 - Bugs de confirmación: ITR y botón Pagar (Priority: P1)

**Bug A – ITR**: al confirmar una importación no se crea el ITR.
**Causa encontrada**: el ITR solo se crea en `ImportController@updateArrival` (cuando el funcionario confirma el arribo, línea ~1936). El botón **Confirmar** del admin llama a `ImportController@adminConfirm` (línea ~2005), que solo guarda `admin_confirmed_at` y **no crea el ITR**. Tampoco lo cubre `itr:sync-from-imports`, que solo mira `actual_arrival_date`.

**Bug B – Pagar**: después de confirmar, desaparece el botón **Pagar**.
**Causa encontrada**: en `resources/views/imports/index.blade.php` (línea ~727) el bloque `@if($isAdminConfirmed)` solo muestra "Confirmada por admin" y "Reporte"; el formulario `imports.mark-credit-paid` está únicamente en el `@else`.
**Regla acordada**: se puede confirmar sin haber pagado (se compra a crédito), pero el botón Pagar debe seguir visible mientras `credit_paid = false`.

**Independent Test**: Confirmar como admin una importación con crédito sin pagar → existe su registro en `itrs` y en el listado sigue apareciendo "Pagar"; al pagar, desaparece.

**Acceptance Scenarios**:

1. **Given** una importación sin ITR, **When** el admin pulsa Confirmar, **Then** se crea su ITR (una sola vez) con `fecha_llegada = actual_arrival_date ?? arrival_date`, `dias_libres` y `fecha_vencimiento` con la misma regla actual.
2. **Given** una importación que ya tiene ITR, **When** se confirma o se confirma el arribo, **Then** no se crea un segundo ITR.
3. **Given** una importación confirmada por admin con `credit_time` y `credit_paid = false`, **When** se ve el listado, **Then** aparece el botón Pagar.
4. **Given** importaciones ya confirmadas antes del fix sin ITR, **When** se ejecuta `php artisan itr:sync-from-imports`, **Then** se les crea el ITR.

---

### User Story 3 - Listado por fecha de llegada con alertas (Priority: P2)

El listado de importaciones se ordena por **fecha de llegada**: lo que está próximo a llegar arriba, lo que más se demora abajo. Las confirmadas por admin siguen al final.

**Alertas de color** (según días que faltan para `arrival_date`):
- **Naranja**: faltan **10 días o menos** (y más de 5).
- **Rojo**: faltan **5 días o menos**, o ya pasó la fecha sin confirmar arribo.
- Sin color: faltan más de 10 días, o ya se confirmó el arribo.

**Acceptance Scenarios**:

1. **Given** importaciones con llegadas en 3, 8 y 20 días, **When** se abre el listado, **Then** aparecen en ese orden (3, 8, 20), la de 3 en rojo, la de 8 en naranja y la de 20 sin color.
2. **Given** una importación confirmada por admin, **When** se ordena, **Then** sigue al final como hoy.
3. El orden y los colores aplican a todos los listados que usan `sortImportsByProgress` (admin, viewer, proveedor, funcionario).

---

### User Story 4 - Datos de la confirmación visibles en la importación (Priority: P3)

Cuando el proveedor ITR / funcionario del puerto registra el retiro, vaciado y devolución del contenedor con sus evidencias (fotos y tiquetes; ya existen en `itrs`), esa información debe **verse desde la importación** (detalle/listado y reporte), no solo desde el módulo ITR.

**Acceptance Scenarios**:

1. **Given** un ITR con fechas de retiro, vaciado y devolución y su PDF de fotos, **When** el admin abre la importación, **Then** ve esas fechas y puede abrir las evidencias.

---

### User Story 5 - Bodega de recepción y asignación a clientes (Priority: P2)

> **Revisada el 2026-11-27 (segunda revisión con Pablo).** Reemplaza la versión anterior, que asignaba desde la importación a 3 bodegas fijas. Hay **dos asignaciones distintas**.

**a) Importación → "Bodega de recepción"** (patio/agencia donde se descarga el contenedor). Se elige de una **lista fija de 4**: Operaciones JC, Sábana Cargo y Logiser 365. Estas 4 **solo** aparecen en Importación; no son bodegas de clientes ni aparecen en el módulo Bodegas. Es el valor del campo **BODEGA** del formato de liquidación.

**b) Contenedores → "Asignar bodega / clientes"**. Al importar, el contenedor aparece en el módulo Contenedores **con bodega vacía** ("Pendiente por asignar") y sin entrar al inventario de nadie. Desde ahí se reparte **por producto** (cajas de cada referencia) entre una o varias **bodegas de clientes**: las bodegas de Buenaventura del módulo Bodegas, sin contar las de recepción. Al asignar se crea el stock (`containers` + `container_product`) en la bodega del cliente.

En el inventario se ve el cliente, la bodega de recepción y la importación. Ejemplo: "Vidrio Master tiene en Operaciones JC 10 cajas de la referencia X de la importación VJP26-056".

**Acceptance Scenarios**:

1. **Given** el formulario de importación, **When** se elige la bodega de recepción, **Then** solo se ofrecen las bodegas de recepción y el valor sale como BODEGA en la liquidación y su PDF.
2. **Given** una importación con referencias, **When** se abre Contenedores, **Then** sus contenedores aparecen como "Pendiente por asignar" con bodega vacía, y el listado de importaciones muestra "N contenedores pendientes por asignar bodega".
3. **Given** el contenedor MSKU123 con Espejo 3 mm (6 cajas), **When** desde Contenedores se asignan 4 cajas al cliente A y 2 al cliente B, **Then** cada bodega de cliente recibe un contenedor de stock con esas cajas y sus láminas por caja, y la nota indica la importación y la bodega de recepción.
4. **Given** un intento de asignar más cajas de las que trae la referencia, **When** se guarda, **Then** se rechaza con un mensaje claro.
5. **Given** el selector de clientes, **When** se abre, **Then** lista bodegas de Buenaventura y no las de recepción.
6. **Given** una asignación guardada, **When** se edita o se vuelve a guardar, **Then** no se duplica stock (solo se aplica la diferencia; ver fix `845d3ef`).
7. **Given** un usuario asociado a la bodega A, **When** entra a contenedores, **Then** ve los contenedores asignados a A y no los de B.

---

### User Story 7 - Subpartidas arancelarias: varias liquidaciones por importación (Priority: P1)

Contenedores del mismo BL pueden ir con **subpartidas arancelarias distintas** (ej. arancel 5 % y 10 %), y los impuestos cambian según la subpartida. La subpartida va **por referencia**, no por contenedor: un contenedor puede traer 1 a 3 subpartidas (lo normal, mínimo 2). Ejemplos: de 5 contenedores, 3 van con una subpartida y 2 con otra; o un contenedor reparte 5 cajas en una subpartida y 5 en otra.

- Al crear/editar la importación, **cada referencia** del contenedor tiene un selector **"Liquidación 1 / Liquidación 2 / Liquidación 3"** (máximo 3 subpartidas). Por defecto, Liquidación 1. No hay casilla "¿Viene con subpartida?" (ajuste de Pablo, 2026-11-27).
- Las liquidaciones se crean y asignan **automáticamente** según lo elegido: si todas las referencias están en la Liquidación 1, la importación tiene una sola liquidación.
- Una importación puede tener **varias liquidaciones**. Cada una tiene su **número de subpartida** (texto), incluye **solo sus referencias** y tiene **sus propios gastos de nacionalización**, TRM y tipo de negociación.
- El flete y el seguro siguen siendo del contenedor y se reparten por cajas entre todas sus referencias, vayan a la liquidación que vayan.

**Acceptance Scenarios**:

1. **Given** un contenedor con subpartida y referencias en Liquidación 1 y 2, **When** se abre Liquidación importación, **Then** la importación muestra dos liquidaciones, cada una con sus referencias.
2. **Given** dos liquidaciones de la misma importación, **When** se guardan gastos distintos, **Then** cada una calcula su valor final por lámina con sus propios gastos.
3. **Given** una importación sin subpartidas, **When** se liquida, **Then** funciona como antes (una sola liquidación).

---

### User Story 8 - Contenedor completo o medio contenedor (Priority: P1)

Los gastos de nacionalización se reparten por **contenedores equivalentes**: un contenedor puede ser **Completo (1)** o **Medio (0,5)**, de modo que el total puede ser 3,5. No se deduce de las cajas (un completo trae 10–12 cajas; el material pequeño trae menos). Cada contenedor de la importación tiene el campo **"Tipo: Completo / Medio"**.

```
contenedores_equivalentes = Σ fraccion_c            (contenedores de esa liquidación)
gastos_por_contenedor     = gastos_nac / contenedores_equivalentes
gastos_contenedor_c       = gastos_por_contenedor × fraccion_c
gastos_por_caja_c         = gastos_contenedor_c / cajas_c
nacional_lamina_r         = (gastos_por_caja_c × cajas_r) / laminas_r
```

Si un contenedor reparte sus cajas entre varias liquidaciones, en cada una cuenta la parte proporcional: `fraccion_c × cajas del contenedor en esa liquidación / cajas_c` (ver P-6).

**Acceptance Scenarios**:

1. **Caso "COLOR FL"** — **Given** 3 contenedores completos de 10 cajas y 1 medio de 5 cajas (35 cajas) y gastos de $61.195.927, **When** se calcula, **Then** contenedores equivalentes = 3,5, gastos por contenedor = **$17.484.550** y gastos por caja = **$1.748.455** en todos los contenedores (con ÷4 daba $15.298.981, incorrecto).
2. **Given** contenedores ya existentes, **When** se migra, **Then** quedan como Completo y la liquidación no cambia.

---

### User Story 6 - Liquidación de importación (Priority: P1)

Nuevo módulo **"Liquidación importación"** por importación (DO). Trae automáticamente la importación, sus contenedores y referencias (producto, cajas, láminas, metros). Pablo **ingresa a mano** los costos y el sistema calcula el **valor final por lámina** de cada referencia. Se ve con el mismo formato que el Excel y se puede **imprimir/descargar en PDF**.

**Datos que ingresa Pablo** (ningún valor es obligatorio; vacío = 0):

| Nivel | Campo |
|---|---|
| Importación | Tipo de negociación: **FOB** (el proveedor vende en China), **CFR** (vende puesto en Colombia sin seguro), **CIF** (vende puesto en Colombia con seguro) |
| Liquidación | **TRM de la mercancía** (se digita, no se consulta) y **TRM del flete** (el flete se paga otro día; vacía = la de la mercancía) |
| Liquidación | Fecha, Elaboró (usuario), número de subpartida, BL. La BODEGA sale de la bodega de recepción de la importación (US5) |
| Referencia | **Valor FOB (USD)** de la referencia |
| Contenedor | **Flete (USD)** del contenedor — solo si la negociación es FOB |
| Contenedor | **Seguro (USD)** del contenedor — si la negociación es FOB o CFR |
| Importación | Gastos de nacionalización (COP): Impuestos, Puerto, Gastos destino, Bodega, JYP, Gastos bancarios, Agencia de aduanas, Flete terrestre, Otros gastos |

**Fórmulas** (para cada referencia `r` del contenedor `c`):

```
cajas_c              = Σ cajas de las referencias del contenedor c
peso_r               = cajas_r / cajas_c

flete_r (USD)        = flete_c × peso_r
seguro_r (USD)       = seguro_c × peso_r
mercancia_r (COP)    = (fob_r + seguro_r) × TRM + flete_r × TRM_flete
mercancia_lamina_r   = mercancia_r / laminas_r

gastos_nac (COP)     = impuestos + puerto + g_destino + bodega + jyp + g_bancarios
                       + agencia + flete_terrestre + otros
gastos_por_cont      = gastos_nac / contenedores_equivalentes_de_la_liquidacion   (US8)
gastos_por_caja_c    = gastos_por_cont × fraccion_c / cajas_c
nacional_lamina_r    = (gastos_por_caja_c × cajas_r) / laminas_r

VALOR FINAL LÁMINA_r = mercancia_lamina_r + nacional_lamina_r
TOTAL_r              = laminas_r × VALOR FINAL LÁMINA_r
```

**Acceptance Scenarios**:

1. **Reparto del flete** — **Given** el contenedor MSKU123 con flete 13.450 USD y referencias de 6, 2 y 2 cajas, **When** se calcula, **Then** el flete por referencia es 8.070 / 2.690 / 2.690.
2. **Nacionalización con 1 contenedor** — **Given** gastos que suman $43.366.780 (30.000.000 + 4.000.000 + 2.500.000 + 3.000.000 + 3.000.000 + 266.780 + 600.000), 1 contenedor de 10 cajas, **When** se calcula, **Then** gastos por caja = $4.336.678 y la nacionalización por lámina del Espejo 3 mm (6 cajas, 492 láminas) = **$52.886**.
3. **Nacionalización con varios contenedores** — **Given** los mismos gastos y 3 contenedores de 10 cajas, **When** se calcula, **Then** gastos por contenedor = $14.455.593 y por caja = $1.445.559.
4. **Contenedor de una sola referencia** — **Given** un contenedor con una única referencia, **When** se calcula, **Then** esa referencia lleva el 100 % del flete, seguro y gastos de su contenedor.
5. **Tipo de negociación** — **Given** una importación CIF, **When** se abre la liquidación, **Then** no se piden flete ni seguro; CFR solo pide seguro; FOB pide ambos.
6. **Impresión** — **Given** una liquidación, **When** se pulsa Imprimir/PDF, **Then** sale el formato del Excel: encabezado (VIDRIOS JYP SAS, NIT 901.701.161-4, "FORMATO LIQUIDACION IMPORTACION", BODEGA, DO, FECHA, ELABORÓ), tabla de material (material, láminas, metros, FOB, total, valor final, contenedor), bloque proveedor/FOB/flete/TRM/pesos, bloque de gastos de nacionalización, valor final por lámina por referencia, BL y contenedores, y firmas "PRESENTACIÓN / RECEPCIÓN".
7. **Recalcular** — **Given** una liquidación guardada, **When** se cambia la TRM o un gasto, **Then** todos los valores se recalculan al instante en pantalla y al guardar.

### Edge Cases

- Contenedor con 0 cajas o referencia con 0 láminas → no dividir por cero; mostrar "—" y aviso "faltan cantidades".
- Importación sin contenedores → no se puede abrir la liquidación (mensaje "agregue contenedores y referencias primero").
- Se elimina/edita una referencia después de liquidar → la liquidación recalcula con los datos actuales y muestra aviso "la importación cambió desde la última liquidación".
- Importación eliminada (soft delete) → su liquidación no aparece en listados.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: Cada contenedor de importación DEBE tener número de contenedor y 0..N referencias (producto, cajas, láminas por caja, FOB USD opcional).
- **FR-002**: El selector de referencia DEBE listar los productos existentes (`products`) con búsqueda por código/nombre/medidas.
- **FR-003**: Las láminas totales por referencia y las cajas totales por contenedor DEBEN calcularse, no digitarse.
- **FR-004**: `adminConfirm` DEBE crear el ITR si no existe (lógica compartida con `updateArrival` en un único servicio).
- **FR-005**: El botón Pagar DEBE mostrarse en importaciones confirmadas por admin mientras `credit_time` esté definido y `credit_paid = false`.
- **FR-006**: Los listados DEBEN ordenar las importaciones no confirmadas por `arrival_date` ascendente y aplicar alertas naranja (≤10 días) y roja (≤5 días o vencida sin arribo).
- **FR-007**: La importación DEBE mostrar las fechas y evidencias de su ITR.
- **FR-008**: Los contenedores sin asignación DEBEN aparecer en el módulo Contenedores como "Pendiente por asignar" (bodega vacía) y contarse en el listado de importaciones.
- **FR-009**: La asignación DEBE hacerse desde Contenedores y permitir repartir las cajas de cada referencia entre varias bodegas de clientes de Buenaventura (sin las de recepción), sin exceder las cajas disponibles y sin duplicar stock, creando `containers` + `container_product`.
- **FR-010**: DEBE existir el módulo Liquidación importación, con **una o varias liquidaciones por importación** (una por subpartida, US7), con los campos y fórmulas de la US6 y US8; TRM de mercancía y de flete digitadas a mano.
- **FR-013**: Cada importación DEBE tener una bodega de recepción elegida de la lista fija (US5a), que se imprime como BODEGA en la liquidación.
- **FR-014**: Cada contenedor DEBE tener tipo Completo (1) o Medio (0,5); los gastos de nacionalización se reparten por contenedores equivalentes.
- **FR-015**: Cada referencia DEBE pertenecer a una liquidación (por defecto la 1); un contenedor con subpartida permite elegir la liquidación de cada referencia.
- **FR-011**: La liquidación DEBE poder imprimirse/descargarse en PDF con el formato del Excel.
- **FR-012**: Solo el rol `admin` puede crear/editar liquidaciones; `import_viewer` puede verlas e imprimirlas.

### Key Entities

- **Import** (existente, se amplía): bodega de recepción.
- **ImportContainer** (existente, se amplía): número de contenedor, flete USD, seguro USD, tipo (fracción 1 / 0,5), si viene con subpartida.
- **ImportContainerItem** (nueva): referencia de un contenedor — producto, cajas, láminas por caja, FOB USD, número de liquidación.
- **ImportContainerAllocation** (nueva): cajas de una referencia asignadas a una bodega de cliente.
- **ImportLiquidation** (nueva): una por importación **y subpartida** — número, subpartida, tipo de negociación, TRM (mercancía y flete), gastos de nacionalización, metadatos del formato.
- **Itr** (existente): sin cambios de esquema.

## Success Criteria *(mandatory)*

- **SC-001**: Pablo liquida una importación completa sin usar Excel y obtiene el valor final por lámina de cada referencia.
- **SC-002**: Con los datos del ejemplo `VJP26 0 COLOR` (1 contenedor), el sistema reproduce el flete 8.070/2.690/2.690 y la nacionalización por lámina $52.886 del Espejo 3 mm.
- **SC-003**: El 100 % de las importaciones confirmadas por admin tienen ITR.
- **SC-004**: Ninguna importación con crédito pendiente pierde el botón Pagar.

## Pendientes por confirmar con Pablo

- **P-1 Flete en pesos del ejemplo**: en la hoja `VJP26 0 COLOR` el flete en pesos de cada referencia está digitado a mano (`F7 = E7×TRM + 12.648.000`), y no coincide con 8.070 USD × 3.400 = 27.438.000. La spec usa la regla explicada (flete del contenedor en USD repartido por cajas y convertido con la TRM). Confirmar que el flete se ingresa en **USD**.
- **P-2 Reparto del seguro**: se asume igual que el flete (por contenedor y por cajas).
- **P-3 FOB por referencia**: se asume que se digita el FOB USD de cada referencia (como en la columna FOB del Excel).
- **P-4 Cuarta bodega de recepción**: el usuario indicó (2026-11-27) que es "SÁBANA CARGO", que ya estaba en la lista; quedan 3 (OPERACIONES JC, SÁBANA CARGO, LOGISER 365). Si aparece otra, se agrega en `Import::RECEPTION_YARDS`.
- **P-5 Nombre del cliente del ejemplo**: en el audio se entiende "Vidrio Master" (existe la bodega `VIDRIO MASTER OPERACIONES JC`).
- **P-6 Gastos por subpartida**: se implementa que cada liquidación (subpartida) tiene sus propios gastos digitados. Confirmar que no se reparten de un total común. Si un contenedor se reparte entre dos liquidaciones, se asume que cuenta proporcional a sus cajas en cada una.
- **P-7 TRM del seguro**: se convierte con la TRM de la mercancía; solo el flete tiene TRM propia.
