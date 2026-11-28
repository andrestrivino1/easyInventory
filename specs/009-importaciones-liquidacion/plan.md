# Implementation Plan: Importaciones por producto, bodegas y Liquidación de importación

**Branch**: `009-importaciones-liquidacion` | **Date**: 2026-11-27 | **Spec**: [spec.md](spec.md)

## Summary

Ampliar el módulo de Importaciones (contenedores → referencias de producto con cajas/láminas), corregir los bugs de ITR y Pagar, ordenar por llegada con alertas, asignar contenedores a bodegas de Buenaventura y crear el módulo Liquidación de importación con cálculo automático del valor final por lámina e impresión en PDF.

## Technical Context

- **Stack**: PHP ^7.4/^8.0, Laravel 8.75, Blade, MySQL, `barryvdh/laravel-dompdf` ^2.2 (ya instalado, usado en `LiquidacionPdfController`).
- **Tests**: PHPUnit 9.5, Feature tests sobre MySQL `easy_inventory_test`.
- **Roles**: `admin`, `import_viewer`, `importer`/proveedor, `funcionario`, `proveedor_itr`, `cliente_funcionario`, `placas`.
- **Despliegue**: cPanel (`.cpanel.yml`), `php artisan migrate` al desplegar.

## Archivos clave existentes

| Archivo | Uso en esta feature |
|---|---|
| `app/Http/Controllers/ImportController.php` (2.173 líneas) | `store`/`update` (contenedores), `adminConfirm` (bug ITR), `updateArrival` (crea ITR), `sortImportsByProgress` (orden) |
| `resources/views/imports/create.blade.php`, `edit.blade.php` | Formulario de contenedores |
| `resources/views/imports/index.blade.php` (~L727) | Bug del botón Pagar; alertas de color |
| `resources/views/imports/funcionario-index.blade.php`, `viewer-index.blade.php`, `provider-index.blade.php` | Orden y alertas |
| `app/Models/Import.php`, `ImportContainer.php`, `Itr.php` | Modelos |
| `app/Console/Commands/SyncItrsFromImports.php` | Backfill de ITR |
| `app/Models/Warehouse.php` → `getBodegasQueRecibenContenedores()` | Bodegas de Buenaventura |
| `app/Http/Controllers/ContainerController.php@store` | Patrón para crear contenedor de stock + `container_product` |
| `app/Http/Controllers/LiquidacionPdfController.php` | Patrón de PDF con dompdf |

## Arquitectura

```
app/
├── Services/
│   ├── ItrService.php                  # ensureForImport(Import): crea ITR si falta (usado por updateArrival, adminConfirm y el comando sync)
│   ├── ImportAllocationService.php     # asignar cajas a bodegas y crear stock
│   └── ImportLiquidationCalculator.php # fórmulas puras (sin BD) → array de resultados por contenedor/referencia
├── Models/
│   ├── ImportContainerItem.php
│   ├── ImportContainerAllocation.php
│   └── ImportLiquidation.php
└── Http/Controllers/
    ├── ContainerController.php         # + importAllocation / importAllocationUpdate (asignar a clientes)
    └── ImportLiquidationController.php # index/edit/update/pdf por importación y número

resources/views/
├── imports/partials/container-items.blade.php  # bloque reutilizable crear/editar
├── imports/liquidation/{index,edit,pdf}.blade.php
└── containers/{import-allocate,partials/pending-imports}.blade.php
```

### Decisiones

1. **Cálculo en un servicio puro** (`ImportLiquidationCalculator::calculate(array $input): array`) para testearlo con los números del Excel sin BD. El controlador arma el input desde los modelos. La vista recalcula en vivo con JS replicando las mismas fórmulas; el servidor es la fuente de verdad al guardar (`calculated_snapshot`).
2. **Redondeo**: calcular con decimales completos y redondear solo al mostrar (COP sin decimales, USD 2 decimales), igual que el Excel.
3. **ITR**: mover la creación a `ItrService` para que `updateArrival`, `adminConfirm` y `itr:sync-from-imports` usen la misma regla (`fecha_vencimiento = llegada + max(0, dias_libres − 4)`). `fecha_llegada = actual_arrival_date ?? arrival_date ?? hoy`.
4. **Orden del listado**: reemplazar el criterio de `sortImportsByProgress` para pendientes por `arrival_date` ascendente (nulls al final); completadas y confirmadas mantienen su lógica actual.
5. **Alertas**: accessor `Import::arrivalAlertLevel(): ?string` (`'orange'|'red'|null`) con constantes `ALERT_ORANGE_DAYS = 10`, `ALERT_RED_DAYS = 5`.
6. **Asignación a bodega**: crea un `Container` de stock por bodega con `reference = container_number` y `products()->attach(product_id, ['boxes', 'sheets_per_box'])`, igual que `ContainerController@store`, para que el stock se calcule como hoy.
7. **Compatibilidad**: `import_containers.reference` se mantiene; las importaciones viejas no se migran automáticamente.

### Decisiones de la segunda revisión (2026-11-27)

8. **Bodega de recepción = lista fija en código, no bodegas** (`Import::RECEPTION_YARDS` + columna `imports.reception_yard`). Se descartó el flag `warehouses.is_reception_yard` porque:
   - Las bodegas de recepción no guardan inventario de nadie; son el patio donde se descarga.
   - `LOGISER 365` ya existe en producción como bodega con stock real (DO26-053). Marcarla y ocultarla del módulo Bodegas escondería ese stock.
   - Los clientes ya tienen bodegas que nombran el patio (`VIDRIO MASTER OPERACIONES JC`, `ARQUIDIAMANTE LOGISER 365`…).

   Bodegas de cliente para asignar: `Warehouse::clientAllocationWarehouses()` = bodegas de Buenaventura (`getBodegasBuenaventura()`) menos las que se llaman igual que una bodega de recepción. La cuarta bodega (P-4) se agrega a la constante.
9. **Asignación desde Contenedores** (`ContainerController@importAllocation` / `@importAllocationUpdate`, rutas `containers/importados/{importContainer}/asignar`). El índice de Contenedores muestra arriba los contenedores importados pendientes (bodega vacía) con el botón "Asignar bodega / clientes". No se crea un `containers` de stock con `warehouse_id` nulo, porque los cálculos de stock, transferencias y salidas suponen bodega. El contenedor de stock nace al asignar, con `ImportAllocationService` (solo aplica diferencias, idempotente). Su nota dice `Importación VJP26-056 · Recepción OPERACIONES JC`. Se eliminan `ImportAllocationController`, `imports/allocate.blade.php` y las rutas `imports/{id}/asignar-bodega`.
10. **Subpartidas**: `import_container_items.liquidation_number` y `import_liquidations.number` (unique con `import_id`). No se usa FK, porque el número se elige al crear la importación y la liquidación se crea al guardarla. Rutas `imports/{id}/liquidacion/{number?}` (por defecto 1). Cada liquidación tiene sus gastos, TRM e incoterm. El flete, el seguro y el FOB se guardan en el contenedor y la referencia, que son compartidos.
11. **Medio contenedor**: `import_containers.fraction` (1.00 / 0.50). El calculador recibe por contenedor `fraction` y `boxes` (cajas de **todo** el contenedor). En cada liquidación:
    - Fracción efectiva = `fraction × cajas_en_liquidación / cajas_contenedor`.
    - El flete y el seguro se reparten por cajas sobre el total del contenedor.
12. **Huella (signature)** por liquidación: incluye sus referencias, la fracción y el total de cajas de cada contenedor, para avisar si la importación cambió.

## Fases

1. Migraciones y modelos.
2. Bugs (ITR, Pagar) — se pueden desplegar solos.
3. Contenedores con productos (crear/editar).
4. Orden y alertas del listado.
5. ITR visible en la importación.
6. Asignación a bodegas.
7. Liquidación de importación (cálculo → formulario → PDF).
8. Pulido y pruebas manuales con los datos de `VJP26 0 COLOR`.
9. Segunda revisión: TRM del flete, medio contenedor, subpartidas, bodega de recepción y asignación desde Contenedores.

## Riesgos

- `ImportController` es muy grande: no refactorizar de más; extraer solo lo necesario a servicios.
- Duplicar stock al asignar: la asignación debe ser idempotente (editar la asignación actualiza el `Container` existente, no crea otro). Recordar el fix previo `845d3ef` (doble descuento en bodegas con contenedores).
