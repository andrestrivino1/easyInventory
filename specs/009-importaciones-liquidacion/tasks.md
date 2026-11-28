---
description: "Task list for Importaciones por producto, bodegas y Liquidación de importación"
---

# Tasks: Importaciones por producto, bodegas y Liquidación de importación

**Input**: [spec.md](spec.md), [plan.md](plan.md), [data-model.md](data-model.md)
**Tests**: INCLUIDOS (PHPUnit 9.5, Feature tests sobre MySQL `easy_inventory_test`). Escribir el test de cada historia antes de implementarla.

## Format: `[ID] [P?] [Story] Description`
- **[P]**: se puede hacer en paralelo (archivo distinto, sin dependencias pendientes)

---

## Phase 1: Foundational — migraciones y modelos

- [X] T001 Migración `2026_11_27_000001_add_liquidation_fields_to_import_containers`: `container_number`, `freight_usd`, `insurance_usd` (ver data-model §1).
- [X] T002 Migración `2026_11_27_000002_create_import_container_items_table` (data-model §2).
- [X] T003 Migración `2026_11_27_000003_create_import_container_allocations_table` (data-model §3).
- [X] T004 Migración `2026_11_27_000004_create_import_liquidations_table` (data-model §4).
- [X] T005 [P] Modelo `app/Models/ImportContainerItem.php` (fillable, `product()`, `container()`, `allocations()`, accessor `total_sheets`).
- [X] T006 [P] Modelo `app/Models/ImportContainerAllocation.php`.
- [X] T007 [P] Modelo `app/Models/ImportLiquidation.php` (casts decimal, `calculated_snapshot` → array, SoftDeletes, `import()`, `preparedBy()`).
- [X] T008 Ampliar `ImportContainer` (fillable nuevos, `items()`, `total_boxes`, `total_sheets`, `isPendingAllocation()`) e `Import` (`liquidation()`, `containerItems()`, `pendingAllocationContainersCount()`).

---

## Phase 2: US2 — Bugs ITR y Pagar (P1, desplegable solo)

- [X] T009 [US2] Test `tests/Feature/ImportAdminConfirmItrTest.php`: confirmar como admin crea ITR; confirmar dos veces no duplica; `updateArrival` sigue creando ITR.
- [X] T010 [US2] Crear `app/Services/ItrService.php` con `ensureForImport(Import $import): Itr` (mover la lógica de `ImportController@updateArrival` L1936–1950; `fecha_llegada = actual_arrival_date ?? arrival_date ?? now()`).
- [X] T011 [US2] Usar `ItrService` en `ImportController@updateArrival` y **agregar la llamada en `ImportController@adminConfirm`** (L2005).
- [X] T012 [US2] `SyncItrsFromImports`: usar `ItrService` e incluir importaciones con `admin_confirmed_at` no nulo además de `actual_arrival_date`.
- [X] T013 [US2] Test `tests/Feature/ImportPayButtonTest.php`: importación confirmada por admin con `credit_time` y `credit_paid = false` muestra el botón Pagar (`imports.mark-credit-paid`); con `credit_paid = true` no.
- [X] T014 [US2] `resources/views/imports/index.blade.php` ~L727: dentro de `@if($isAdminConfirmed)` agregar el formulario Pagar (misma condición `credit_time && !credit_paid`, solo admin). Revisar si el mismo patrón existe en `funcionario-index`/`viewer-index`.
- [ ] T015 [US2] Al desplegar: `php artisan itr:sync-from-imports` para crear los ITR faltantes.

---

## Phase 3: US1 — Contenedores con productos (P1)

- [X] T016 [US1] Test `tests/Feature/ImportContainerItemsTest.php`: crear importación con 1 contenedor `MSKU123` y 3 referencias (6/2/2 cajas) → 3 items, total 10 cajas; editar y quitar una referencia; importación vieja con `reference` se muestra.
- [X] T017 [US1] Partial `resources/views/imports/partials/container-items.blade.php`: por contenedor → "Número de contenedor", botón "Agregar referencia", filas con selector de producto (búsqueda; reutilizar el select de productos que ya se usa en contenedores/transferencias), "Cajas", "Láminas por caja" (prellenado con `unidades_por_caja`), total láminas calculado (JS), botón quitar.
- [X] T018 [US1] Usar el partial en `imports/create.blade.php` y `imports/edit.blade.php`, reemplazando el input "Referencia". Si el contenedor tiene `reference` antiguo y no tiene items, mostrarlo como "Referencia (anterior)" solo lectura.
- [X] T019 [US1] `ImportController@store` (L277) y `@update` (L437): validación `containers.*.container_number`, `containers.*.items.*.product_id|boxes|sheets_per_box`; guardar items en transacción; en update, sincronizar (crear/actualizar/borrar) items. Cambiar la regla "solo si tienen referencia" por "si tiene número de contenedor o al menos un item".
- [X] T020 [US1] Pasar `$products` (id, código, nombre, medidas, unidades_por_caja) a las vistas `create`/`edit`.
- [X] T021 [US1] [P] Mostrar número de contenedor y referencias (producto, cajas, láminas) en el listado/detalle y en `imports/report.blade.php`.

---

## Phase 4: US3 — Orden por llegada y alertas (P2)

- [X] T022 [US3] Test `tests/Feature/ImportListOrderTest.php`: llegadas a 3, 8 y 20 días → orden 3, 8, 20; niveles red/orange/null; confirmadas por admin al final.
- [X] T023 [US3] `Import`: constantes `ALERT_ORANGE_DAYS = 10`, `ALERT_RED_DAYS = 5`; método `arrivalAlertLevel(): ?string` (null si ya tiene `actual_arrival_date`/`received_at`; red si faltan ≤5 días o la fecha ya pasó; orange si ≤10).
- [X] T024 [US3] `ImportController@sortImportsByProgress` (L1461): pendientes ordenados por `arrival_date` ascendente (nulls al final) en vez de progreso; completadas y confirmadas igual que hoy.
- [X] T025 [US3] [P] CSS + clase de fila (`row-alert-orange`, `row-alert-red`) en `index`, `funcionario-index`, `viewer-index` y `provider-index`, con leyenda pequeña de colores.

---

## Phase 5: US4 — Datos del ITR en la importación (P3)

- [X] T026 [US4] En el detalle/listado de la importación (y en `report.blade.php`) mostrar del ITR: fecha de retiro, vaciado y devolución del contenedor y links a `evidencia_tiquete_retiro_pdf`, `evidencia_tiquete_devolucion_pdf` y `evidencia_fotos_pdf` (eager load `itr`).

---

## Phase 6: US5 — Asignación a bodegas (P2) — reemplazada por T050–T055 (Phase 9)

- [X] T027 [US5] Test `tests/Feature/ImportAllocationTest.php`: repartir 4+2 cajas de una referencia en 2 bodegas → 2 `containers` de stock con `container_product` correcto; exceder cajas → error de validación; bodega que no es de Buenaventura → rechazada; editar la asignación no duplica stock.
- [X] T028 [US5] `app/Services/ImportAllocationService.php`: `allocate(ImportContainer, array $rows, User)` en transacción; crea/actualiza `Container` (`reference = container_number`, `warehouse_id`) y `products()` con `boxes` y `sheets_per_box`; guarda `import_container_allocations` con `container_id`.
- [X] T029 [US5] `ImportAllocationController` + rutas `GET/POST imports/{id}/asignar-bodega` (admin y funcionario); vista `imports/allocate.blade.php`: por contenedor y referencia, filas "Bodega (solo Buenaventura) | Cajas", con el saldo pendiente calculado.
- [X] T030 [US5] Badge "N contenedores pendientes por asignar bodega" en los listados y botón "Asignar bodega" en acciones.
- [X] T031 [US5] Verificar que el usuario de una bodega (pivote `user_warehouse`) solo ve los contenedores de su bodega en `ContainerController@index` (ya existe el alcance; agregar test).

---

## Phase 7: US6 — Liquidación de importación (P1)

- [X] T032 [US6] Test unitario `tests/Unit/ImportLiquidationCalculatorTest.php` con los datos del ejemplo `VJP26 0 COLOR`:
  - flete 13.450 USD, cajas 6/2/2 → 8.070 / 2.690 / 2.690
  - gastos 43.366.780, 1 contenedor de 10 cajas → por caja 4.336.678; Espejo 3 mm (6 cajas, 492 láminas) → nacionalización por lámina 52.886
  - 3 contenedores → por contenedor 14.455.593, por caja 1.445.559
  - contenedor con una sola referencia → 100 %
  - CIF ignora flete y seguro; CFR ignora flete
  - 0 cajas / 0 láminas → sin división por cero
- [X] T033 [US6] `app/Services/ImportLiquidationCalculator.php` con las fórmulas de spec US6 (función pura; entrada: incoterm, trm, gastos, contenedores[ {freight, insurance, items[ {boxes, sheets, fob} ]} ]; salida: por referencia flete_r, seguro_r, mercancia_r, mercancia_lamina_r, nacional_lamina_r, valor_final_lamina_r, total_r; y totales).
- [X] T034 [US6] `ImportLiquidationController` + rutas (admin; `import_viewer` solo ver/PDF):
  - `GET imports/{id}/liquidacion` → edit (crea el registro si no existe)
  - `PUT imports/{id}/liquidacion` → guarda liquidación, `freight_usd`/`insurance_usd` por contenedor y `fob_usd` por item; guarda `calculated_snapshot` y `calculated_at`
  - `GET imports/{id}/liquidacion/pdf` → PDF
- [X] T035 [US6] Vista `resources/views/imports/liquidation/edit.blade.php` con el formato del Excel: encabezado (VIDRIOS JYP SAS, NIT 901.701.161-4, FORMATO LIQUIDACION IMPORTACION, BODEGA, DO, FECHA, ELABORÓ); tabla material (material, láminas, metros, FOB, total, valor final, contenedor); bloque proveedor / tipo de negociación / FOB / flete / seguro / TRM / pesos; gastos de nacionalización; valor final por lámina; BL y contenedores. Campos de flete/seguro se muestran según el incoterm. Recalcular en vivo con JS (mismas fórmulas).
- [X] T036 [US6] Vista `resources/views/imports/liquidation/pdf.blade.php` (dompdf, patrón `LiquidacionPdfController`), carta horizontal, con firmas PRESENTACIÓN / RECEPCIÓN.
- [X] T037 [US6] Menú: opción "Liquidación importación" (admin) en `layouts/app.blade.php` con listado de importaciones y estado de su liquidación (sin liquidar / liquidada / cambió desde la última liquidación); botón "Liquidación" en las acciones del listado de importaciones.
- [X] T038 [US6] Aviso "la importación cambió desde la última liquidación" comparando `calculated_snapshot` con el cálculo actual.

---

## Phase 8: Pulido

- [ ] T039 Prueba manual end-to-end con los datos de `VJP26 0 COLOR`: crear importación → referencias → confirmar (ITR creado, Pagar visible) → asignar bodega → liquidar → PDF. Comparar con el Excel.
- [ ] T040 Confirmar con Pablo los pendientes P-1 (flete en USD), P-2 (reparto del seguro) y P-3 (FOB por referencia) de spec.md y ajustar el cálculo si cambia.
- [ ] T041 Actualizar `README.md` (módulo Liquidación importación) y desplegar: `php artisan migrate` + `php artisan itr:sync-from-imports`.

---

## Phase 9: Segunda revisión con Pablo (2026-11-27)

> T027–T031 (asignación desde la importación) quedan **reemplazadas** por T050–T055: la asignación pasa al módulo Contenedores.

### Fundacional
- [X] T042 Migración `2026_11_27_000006_add_freight_trm_to_import_liquidations` (`freight_trm`) + calculador, formulario y PDF con TRM del flete aparte.
- [X] T043 Migración `2026_11_27_000007_liquidation_subheadings_fraction_reception_yard` (data-model §5): `import_liquidations.number/subheading` y unique (`import_id`,`number`); `import_container_items.liquidation_number`; `import_containers.fraction/has_subheadings`; `imports.reception_yard`; limpieza de las bodegas de `000005`.
- [X] T044 Modelos: `Import::RECEPTION_YARDS`, `liquidations()`, `liquidationNumbers()`; `ImportContainer` fillable/casts `fraction`, `has_subheadings`; `ImportContainerItem.liquidation_number`; `ImportLiquidation` `number`, `subheading`, `title`, `calculatorInput(Import)` filtrado por número, `signature(Import, number)`, `statusFor(Import, number)`; `Warehouse::clientAllocationWarehouses()` (quitar `ALLOCATION_WAREHOUSES`).

### US8 — Medio contenedor
- [X] T045 [US8] Test en `tests/Unit/ImportLiquidationCalculatorTest.php`: caso "COLOR FL" (3×10 + 1 medio de 5 cajas, $61.195.927 → 3,5 equivalentes, $17.484.550 por contenedor, $1.748.455 por caja) y contenedor repartido entre dos liquidaciones.
- [X] T046 [US8] `ImportLiquidationCalculator`: `fraction` y `boxes` (totales del contenedor) en la entrada; `equivalent_containers` en la salida; JS de `liquidation/edit` con las mismas fórmulas.
- [X] T047 [US8] Formulario de importación: "Tipo: Completo / Medio" por contenedor (`ImportContainerSync` valida `in:1,0.5`).

### US7 — Subpartidas
- [X] T048 [US7] Formulario de importación: casilla "Viene con subpartida" por contenedor; si está marcada, selector "Liquidación 1…5" por referencia (si no, todas en la 1). Guardar en `ImportContainerSync`.
- [X] T049 [US7] `ImportLiquidationController` y rutas `imports/{id}/liquidacion/{number?}`: edit/update/pdf por número; índice con una fila por liquidación (estado propio); pestañas entre liquidaciones en `edit`; campo "Subpartida". Test en `tests/Feature/ImportLiquidationTest.php`: dos liquidaciones con gastos distintos, cada una solo con sus referencias.

### US5 revisada — Bodega de recepción y asignación a clientes
- [X] T050 [US5] Selector "Bodega de recepción" (`Import::RECEPTION_YARDS`) en `imports/create|edit`; validación en `store`/`update`; se imprime como BODEGA en `liquidation/edit` y `pdf` (respaldo: `warehouse_label` anterior).
- [X] T051 [US5] `Warehouse::clientAllocationWarehouses()` y `ImportAllocationService` validando contra esa lista; nota del contenedor de stock con DO y bodega de recepción.
- [X] T052 [US5] `ContainerController@importAllocation` / `@importAllocationUpdate` + rutas `containers/importados/{importContainer}/asignar` (admin y funcionario); vista `containers/import-allocate.blade.php` (por referencia: filas "Cliente | Cajas", saldo pendiente).
- [X] T053 [US5] `containers/index`: bloque "Contenedores importados pendientes por asignar" (bodega vacía, DO, recepción, cajas pendientes) con botón "Asignar bodega / clientes".
- [X] T054 [US5] Quitar `ImportAllocationController`, `imports/allocate.blade.php`, rutas `imports.allocate*` y el botón "Asignar bodega" de Importaciones; el badge de pendientes enlaza a Contenedores.
- [X] T055 [US5] Test `tests/Feature/ImportAllocationTest.php` adaptado: asignar desde Contenedores 4+2 cajas a dos clientes; exceder → error; bodega de recepción o fuera de Buenaventura → rechazada; reasignar no duplica stock; pendientes visibles en Contenedores.

- [X] T057 [US7] Corrección de Pablo: en la importación solo se indica la cantidad de subpartidas (`import_containers.subheading_count`, migración `000008`) con el aviso "Se harán N liquidaciones"; se quita el selector por referencia. El reparto pasa a Liquidación importación (`PUT imports/{id}/liquidacion/referencias`, bloque "Referencias por liquidación"). `Import::liquidationNumbers()` = 1..máx. de subpartidas declaradas.

- [X] T058 [US7] Ajuste de Pablo (reemplaza T048 y T057): sin casilla ni cantidad de subpartidas; selector "Liquidación 1/2/3" en cada referencia (por defecto 1, máximo 3). `Import::liquidationNumbers()` = números en uso. Migración `000010` quita `has_subheadings`/`subheading_count`; se quita el reparto desde Liquidación importación.

### Pendientes por confirmar
- [ ] T056 Confirmar con Pablo P-4 (cuarta bodega de recepción), P-5 (nombre del cliente del ejemplo), P-6 (gastos por subpartida separados o repartidos) y P-7 (TRM del seguro).

## Dependencias

- Phase 1 bloquea todo lo demás, **excepto** Phase 2 (bugs), que no necesita migraciones y puede ir primero.
- US5 (bodegas) y US6 (liquidación) dependen de US1 (items).
- US3 y US4 son independientes entre sí.

## Notas de implementación (2026-11-27)

- Pruebas: 175 (segunda revisión), con 14 fallas previas (Breeze `Auth/*` y `ExampleTest`). MariaDB de XAMPP en el puerto 3307 (`DB_PORT=3307`).
- T015 y T041: README actualizado; falta desplegar (`php artisan migrate` + `php artisan itr:sync-from-imports`).
- T039: flujo cubierto por pruebas automáticas, JavaScript y PDF verificados en Edge sin interfaz con los datos del ejemplo; falta la prueba manual comparando contra el Excel.
- T040: pendiente de Pablo.
- T034: abrir la liquidación no crea el registro; se crea al guardar.
- T028: `containers.reference` es único, así que la segunda bodega recibe `MSKU123 (Nombre bodega)`.
- Segunda revisión (T042–T055): las liquidaciones guardadas antes conservan su estado "Liquidada" si todo va a la Liquidación 1 y los contenedores son completos (huella anterior aceptada). Error previo encontrado: crear una importación sin fecha de salida da 500 (la validación la permite vacía y la columna `departure_date` no acepta NULL).
- Despliegue 2026-11-27: el FTP de GoDaddy cortó la conexión a mitad del primer despliegue; se completó por SSH (archivo del commit 2f820b7, composer, 11 migraciones). `public/index.php` tenía la regla de subcarpeta solo para vidriosjyp.com y producción es vidriosjyp.com.co (404): corregido. El flujo de GitHub pasa a rsync por SSH. Falta `php artisan itr:sync-from-imports` (T015).

## Phase 10: Ajustes de Pablo del 28-nov

- [X] T059 Liquidaciones ligadas a la importación: `ImportLiquidationSync` las crea al guardar la importación (Liquidación 1/2/3 según las referencias) y al abrirlas; nunca borra ni toca costos.
- [X] T060 Bug VJP26-058 (metros): los metros se copiaban del producto al guardar la importación. Ahora la liquidación usa `currentSquareMeters()` (producto actual) y al editar un producto se recalculan sus referencias. Botón "Actualizar desde la importación".
- [X] T061 Soportes de pago: tabla `import_liquidation_attachments`, módulo `soportes-pago` (admin y asistente contable suben; import_viewer ve), sección en la liquidación, lista en el PDF y "PDF con soportes" (une PDF y fotos).
- [X] T062 Pruebas `tests/Feature/ImportLiquidationSyncTest.php` (3) y consecutivo del DO con cambio de año en `DoCodeConsecutiveTest`.
