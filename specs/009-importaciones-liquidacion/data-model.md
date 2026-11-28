# Data Model: 009-importaciones-liquidacion

Laravel 8 / MySQL. Migraciones nuevas con prefijo `2026_11_27_*`. Todas reversibles (`down()`).

## 1. `import_containers` (existente — se amplía)

| Columna | Tipo | Notas |
|---|---|---|
| `container_number` | string(30) nullable | ej. `MSKU123`. Nuevo. |
| `freight_usd` | decimal(14,2) nullable | Flete del contenedor (lo ingresa Pablo en la liquidación). |
| `insurance_usd` | decimal(14,2) nullable | Seguro del contenedor. |
| `reference` | string, ahora nullable | **Se conserva** como "Referencia (anterior)" para datos viejos; ya no se usa en formularios nuevos. |

Relaciones nuevas en `ImportContainer`: `items()` hasMany `ImportContainerItem`; accessors `total_boxes` (Σ items.boxes), `total_sheets` (Σ items.total_sheets), `pending_allocation` (bool).

## 2. `import_container_items` (nueva)

| Columna | Tipo | Notas |
|---|---|---|
| `id` | bigIncrements | |
| `import_container_id` | FK → import_containers, cascade delete | |
| `product_id` | FK → products, restrict | |
| `boxes` | unsignedInteger | Cajas de esta referencia en el contenedor |
| `sheets_per_box` | unsignedInteger | Láminas por caja (default: `products.unidades_por_caja`) |
| `square_meters` | decimal(12,2) nullable | Metros (columna METROS del Excel); se puede calcular con alto×ancho del producto |
| `fob_usd` | decimal(14,2) nullable | Valor FOB de la referencia |
| timestamps | | |

Accessor `total_sheets = boxes × sheets_per_box`.

## 3. `import_container_allocations` (nueva)

| Columna | Tipo | Notas |
|---|---|---|
| `id` | bigIncrements | |
| `import_container_item_id` | FK → import_container_items, cascade | |
| `warehouse_id` | FK → warehouses, cascade | Bodega del cliente: Buenaventura sin las de recepción (validado en el servicio) |
| `boxes` | unsignedInteger | Cajas asignadas |
| `container_id` | unsignedBigInteger nullable, **sin FK** | Contenedor de stock. Sin FK para que sobreviva al reinicio/restauración de inventario (008); si no existe, las cajas cuentan como pendientes |
| `assigned_by_user_id` | FK → users nullable | |
| timestamps | | |

Regla: Σ `allocations.boxes` por item ≤ `items.boxes`. Contenedor "pendiente por asignar bodega" ⇔ algún item con cajas sin asignar.

## 4. `import_liquidations` (nueva) — una por importación y subpartida (ver §5)

| Columna | Tipo | Notas |
|---|---|---|
| `id` | bigIncrements | |
| `import_id` | FK → imports (unique junto con `number`, §5) | |
| `incoterm` | enum('FOB','CFR','CIF') default 'FOB' | |
| `trm` | decimal(10,2) nullable | TRM única, digitada |
| `liquidation_date` | date nullable | FECHA |
| `prepared_by_user_id` | FK → users nullable | ELABORÓ |
| `warehouse_label` | string nullable | Solo datos anteriores: la BODEGA ahora sale de `imports.reception_yard` |
| `taxes` | decimal(16,2) default 0 | IMPUESTOS |
| `port` | decimal(16,2) default 0 | PUERTO |
| `destination_costs` | decimal(16,2) default 0 | G DESTINO |
| `warehouse_cost` | decimal(16,2) default 0 | BODEGA |
| `jyp_cost` | decimal(16,2) default 0 | JYP |
| `bank_costs` | decimal(16,2) default 0 | G BANCARIOS |
| `customs_agency` | decimal(16,2) default 0 | AGENCIA |
| `land_freight` | decimal(16,2) default 0 | FLETE TERRESTRE |
| `other_costs` | decimal(16,2) default 0 | OTROS GASTOS |
| `notes` | text nullable | |
| `calculated_snapshot` | json nullable | Resultado del cálculo al guardar (para el PDF y detectar cambios) |
| `calculated_at` | timestamp nullable | |
| timestamps, softDeletes | | |

El flete y el seguro **por contenedor** viven en `import_containers.freight_usd/insurance_usd`, y el FOB **por referencia** en `import_container_items.fob_usd`; el formulario de liquidación los edita.

## 5. Segunda revisión (2026-11-27): TRM del flete, subpartidas, medio contenedor y bodega de recepción

Migraciones `2026_11_27_000006` (TRM del flete) y `2026_11_27_000007` (resto).

| Tabla | Columna | Tipo | Notas |
|---|---|---|---|
| `import_liquidations` | `freight_trm` | decimal(12,2) nullable | TRM del flete; vacía = `trm` |
| `import_liquidations` | `number` | unsignedTinyInteger default 1 | Liquidación 1, 2… de la importación |
| `import_liquidations` | `subheading` | string(60) nullable | Número de subpartida arancelaria |
| `import_liquidations` | índice | **unique(`import_id`, `number`)** | Reemplaza el unique de `import_id`: ahora hay **varias por importación** |
| `import_container_items` | `liquidation_number` | unsignedTinyInteger default 1 | Liquidación 1, 2 o 3 de la referencia, elegida en el formulario de importación (US7). Las liquidaciones de la importación son los números en uso |
| `import_containers` | `fraction` | decimal(3,2) default 1.00 | Tipo: 1.00 completo, 0.50 medio (US8) |
| `imports` | `reception_yard` | string(60) nullable | Bodega de recepción (US5a); valores de `Import::RECEPTION_YARDS` |

La referencia se liga a su liquidación por `(import_id, liquidation_number)` ↔ `(import_id, number)` y no por FK: las liquidaciones se crean al guardarlas por primera vez, mientras que el número se elige al crear la importación.

Limpieza: las bodegas `OPERACIONES JC` y `CARGA EXPRESS` que creó `000005` (nunca desplegada) se borran si no tienen contenedores, usuarios ni productos. `000005` queda sin efecto.

## 6. Sin cambios de esquema

- `itrs` (ya tiene fechas de retiro/vaciado/devolución y evidencias).
- `warehouses`, `user_warehouse`, `containers`, `container_product`. Los contenedores de stock se crean **al asignar** a un cliente (no hay contenedores de stock con bodega vacía).

## Relaciones nuevas

- `Import::liquidations()` hasMany `ImportLiquidation` (ordenadas por `number`); `Import::liquidationNumbers()` números en uso por sus referencias.
- `Import::containerItems()` hasManyThrough `ImportContainerItem`.
- `Import::pendingAllocationContainersCount()` helper.

Nota: `import_containers.has_subheadings` (000007) y `subheading_count` (000008) se eliminaron en `000010` tras el ajuste de Pablo.
