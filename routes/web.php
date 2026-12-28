<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\TransferOrderController;
use Illuminate\Support\Facades\Auth;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Language switching - Available for all users including importers
Route::get('language/{locale}', [App\Http\Controllers\LanguageController::class, 'switchLanguage'])->name('language.switch');

Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('home');
    }
    return view('auth.login');
});
Route::resource('products', ProductController::class);
Route::resource('warehouses', WarehouseController::class);
Route::resource('transfer-orders', TransferOrderController::class);
// Transferencia entre clientes: cajas de una bodega de cliente a otra en Buenaventura, al instante (pedido de Pablo, 11-dic).
Route::middleware(['auth'])->prefix('transferencias-clientes')->group(function () {
    Route::get('/', [App\Http\Controllers\ClientTransferController::class, 'index'])->name('client-transfers.index');
    Route::post('/', [App\Http\Controllers\ClientTransferController::class, 'store'])->name('client-transfers.store');
    Route::post('{clientTransfer}/anular', [App\Http\Controllers\ClientTransferController::class, 'void'])->name('client-transfers.void');
});

// IMPORTS MODULE
use App\Http\Controllers\ImportController;
Route::middleware(['auth'])->group(function () {
    // ADMIN: see all imports
    Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
    // IMPORT_VIEWER: see all imports (read-only)
    Route::get('imports-viewer', [ImportController::class, 'viewerIndex'])->name('imports.viewer-index');
    // PROVIDER: see own imports
    Route::get('my-imports', [ImportController::class, 'providerIndex'])->name('imports.provider-index');
    Route::get('imports/create', [ImportController::class, 'create'])->name('imports.create');
    Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
    Route::get('imports/{id}/edit', [ImportController::class, 'edit'])->name('imports.edit');
    Route::put('imports/{id}', [ImportController::class, 'update'])->name('imports.update');
    Route::delete('imports/{id}', [ImportController::class, 'destroy'])->name('imports.destroy');
    Route::get('imports/{id}/view/{file}', [ImportController::class, 'viewFile'])->name('imports.view');
    Route::get('imports/{id}/download/{file}', [ImportController::class, 'downloadFile'])->name('imports.download');
    // ADMIN: Export all DO reports (debe ir ANTES de la ruta con parámetro {id})
    Route::get('imports/export-all-reports', [ImportController::class, 'exportAllReports'])->name('imports.export-all-reports');
    // ADMIN: Export to Excel
    Route::get('imports/export-excel', [ImportController::class, 'exportExcel'])->name('imports.export-excel');
    Route::post('imports/clear-omitted-info', [ImportController::class, 'clearOmittedInfo'])->name('imports.clear-omitted-info');
    // ADMIN: Mark import as nationalized
    Route::post('imports/{id}/nationalize', [ImportController::class, 'markAsNationalized'])->name('imports.nationalize');
    // ADMIN: Mark credit as paid
    Route::post('imports/{id}/mark-credit-paid', [ImportController::class, 'markCreditAsPaid'])->name('imports.mark-credit-paid');
    Route::get('imports/{id}/report', [ImportController::class, 'report'])->name('imports.report');
    // Enviar documentos del DO a la agencia de aduanas (admin y funcionario)
    Route::get('imports/{id}/enviar-agencia', [App\Http\Controllers\ImportAgencyMailController::class, 'create'])->name('imports.agency-mail');
    Route::post('imports/{id}/enviar-agencia', [App\Http\Controllers\ImportAgencyMailController::class, 'send'])->name('imports.agency-mail.send');
    Route::post('agencia-aduanas/destinatarios', [App\Http\Controllers\ImportAgencyMailController::class, 'addRecipient'])->name('imports.agency-mail.recipients.store');
    Route::delete('agencia-aduanas/destinatarios/{recipient}', [App\Http\Controllers\ImportAgencyMailController::class, 'removeRecipient'])->name('imports.agency-mail.recipients.destroy');
    // FUNCIONARIO routes
    Route::get('imports-funcionario', [ImportController::class, 'funcionarioIndex'])->name('imports.funcionario-index');
    Route::post('imports/{id}/update-arrival', [ImportController::class, 'updateArrival'])->name('imports.update-arrival');
    Route::post('imports/{id}/corregir-arribo', [ImportController::class, 'correctArrival'])->name('imports.correct-arrival');
    Route::post('imports/{id}/update-estimated-arrival', [ImportController::class, 'updateEstimatedArrival'])->name('imports.update-estimated-arrival');
    Route::post('imports/{id}/deliver-to-transport', [ImportController::class, 'deliverToTransport'])->name('imports.deliver-to-transport');
    Route::post('imports/{id}/proceso', [ImportController::class, 'updateProcess'])->name('imports.update-process');
    Route::get('imports/{id}/recordatorio-nacionalizacion', [App\Http\Controllers\NationalizationReminderController::class, 'create'])->name('imports.nationalization-reminder');
    Route::post('imports/{id}/recordatorio-nacionalizacion', [App\Http\Controllers\NationalizationReminderController::class, 'send'])->name('imports.nationalization-reminder.send');
    Route::post('imports/{id}/admin-confirm', [ImportController::class, 'adminConfirm'])->name('imports.admin-confirm');
});

// LIQUIDACIÓN DE IMPORTACIÓN (admin edita; import_viewer ve e imprime)
Route::middleware(['auth'])->group(function () {
    $liquidation = \App\Http\Controllers\ImportLiquidationController::class;
    Route::get('import-liquidations', [$liquidation, 'index'])->name('import-liquidations.index');
    // {number}: liquidación de la subpartida (1 por defecto).
    Route::post('imports/{id}/liquidacion/{number}/actualizar', [$liquidation, 'refresh'])->where('number', '[1-9]')->name('import-liquidations.refresh');
    Route::post('imports/{id}/liquidacion/{number}/confirmar', [$liquidation, 'confirm'])->where('number', '[1-9]')->name('import-liquidations.confirm');
    // Reabrir pide la contraseña: se limitan los intentos.
    Route::post('imports/{id}/liquidacion/{number}/reabrir', [$liquidation, 'reopen'])->where('number', '[1-9]')->middleware('throttle:5,1')->name('import-liquidations.reopen');
    Route::get('imports/{id}/liquidacion/pdf/{number?}', [$liquidation, 'pdf'])->where('number', '[1-9]')->name('import-liquidations.pdf');
    Route::get('imports/{id}/liquidacion/{number?}', [$liquidation, 'edit'])->where('number', '[1-9]')->name('import-liquidations.edit');
    Route::put('imports/{id}/liquidacion/{number?}', [$liquidation, 'update'])->where('number', '[1-9]')->name('import-liquidations.update');
});

// SOPORTES DE PAGO de las liquidaciones de importación (admin y asistente contable suben; import_viewer ve)
Route::middleware(['auth'])->prefix('soportes-pago')->name('payment-supports.')->group(function () {
    $supports = \App\Http\Controllers\PaymentSupportController::class;
    Route::get('/', [$supports, 'index'])->name('index');
    Route::get('liquidacion/{liquidation}', [$supports, 'show'])->name('show');
    Route::post('liquidacion/{liquidation}', [$supports, 'store'])->name('store');
    Route::get('archivo/{attachment}', [$supports, 'download'])->name('download');
    Route::delete('archivo/{attachment}', [$supports, 'destroy'])->name('destroy');
});

// FLETES POR FACTURAR: manifiestos de los viajes y su factura en Siigo (admin y asistente contable)
Route::middleware(['auth'])->prefix('fletes')->name('fletes.')->group(function () {
    $fletes = \App\Http\Controllers\FleteFacturacionController::class;
    Route::get('/', [$fletes, 'index'])->name('index');
    Route::post('facturar', [$fletes, 'facturar'])->name('facturar');
    Route::post('{liquidacion}/desmarcar', [$fletes, 'desmarcar'])->name('desmarcar');
    Route::post('{liquidacion}/reteica', [$fletes, 'reteica'])->name('reteica');
    Route::get('{liquidacion}/manifiesto', [$fletes, 'manifiesto'])->name('manifiesto');
});

// REMISIONES: consecutivo VDS-n y clientes con RUT (pedido de Pablo, 29-nov; solo admin)
Route::middleware(['auth'])->prefix('remisiones')->group(function () {
    $customers = \App\Http\Controllers\RemissionCustomerController::class;
    Route::get('clientes', [$customers, 'index'])->name('remission-customers.index');
    Route::get('clientes/nuevo', [$customers, 'create'])->name('remission-customers.create');
    Route::post('clientes', [$customers, 'store'])->name('remission-customers.store');
    Route::get('clientes/{customer}/editar', [$customers, 'edit'])->name('remission-customers.edit');
    Route::put('clientes/{customer}', [$customers, 'update'])->name('remission-customers.update');
    Route::delete('clientes/{customer}', [$customers, 'destroy'])->name('remission-customers.destroy');
    Route::get('clientes/{customer}/rut', [$customers, 'rut'])->name('remission-customers.rut');

    $remissions = \App\Http\Controllers\RemissionController::class;
    Route::get('/', [$remissions, 'index'])->name('remissions.index');
    Route::get('nueva', [$remissions, 'create'])->name('remissions.create');
    Route::post('/', [$remissions, 'store'])->name('remissions.store');
    Route::get('{remission}', [$remissions, 'show'])->name('remissions.show');
    Route::get('{remission}/descargar', [$remissions, 'download'])->name('remissions.download');
    Route::post('{remission}/anular', [$remissions, 'annul'])->name('remissions.annul');
});

// CORREO → BUZONES: registro y asignación de buzones (spec 011; solo admin)
Route::middleware(['auth'])->prefix('correo/buzones')->name('mailboxes.')->group(function () {
    $boxes = \App\Http\Controllers\MailboxAdminController::class;
    Route::get('/', [$boxes, 'index'])->name('index');
    Route::get('nuevo', [$boxes, 'create'])->name('create');
    Route::post('/', [$boxes, 'store'])->name('store');
    Route::get('{mailbox}/editar', [$boxes, 'edit'])->name('edit');
    Route::put('{mailbox}', [$boxes, 'update'])->name('update');
    Route::delete('{mailbox}', [$boxes, 'destroy'])->name('destroy');
    Route::post('{mailbox}/probar', [$boxes, 'test'])->name('test');
});

// CORREO: buzones de GoDaddy por IMAP/SMTP (specs 010 y 011; admin y funcionario con buzones)
Route::middleware(['auth'])->prefix('correo')->name('mail.')->group(function () {
    $mail = \App\Http\Controllers\MailController::class;
    Route::get('/', [$mail, 'index'])->name('index');
    Route::get('redactar', [$mail, 'compose'])->name('compose');
    Route::post('enviar', [$mail, 'send'])->name('send');
    Route::get('probar', [$mail, 'test'])->name('test');
    Route::get('actualizar', [$mail, 'refresh'])->name('refresh');
    Route::get('no-leidos', [$mail, 'unread'])->name('unread');
    Route::post('acciones', [$mail, 'bulk'])->name('bulk');
    Route::get('firma', [$mail, 'signature'])->name('signature');
    Route::post('firma', [$mail, 'signatureUpdate'])->name('signature.update');
    Route::get('firma/logo', [$mail, 'signatureLogo'])->name('signature.logo');
    Route::get('mensaje/{uid}', [$mail, 'show'])->whereNumber('uid')->name('show');
    Route::get('mensaje/{uid}/cuerpo', [$mail, 'body'])->whereNumber('uid')->name('body');
    Route::get('mensaje/{uid}/adjunto/{index}', [$mail, 'attachment'])->whereNumber('uid')->whereNumber('index')->name('attachment');
});

// ITR MODULE (admin, funcionario, proveedor_itr)
use App\Http\Controllers\ItrController;
Route::middleware(['auth'])->group(function () {
    Route::get('itrs', [ItrController::class, 'index'])->name('itrs.index');
    Route::post('itrs/{id}/update-date', [ItrController::class, 'updateDate'])->name('itrs.update-date');
    Route::post('itrs/{itr}/upload-evidence', [ItrController::class, 'uploadEvidence'])->name('itrs.upload-evidence');
    Route::get('itrs/{itr}/download-evidence/{type}', [ItrController::class, 'downloadEvidence'])->name('itrs.download-evidence');
    Route::get('itrs/{id}/date-history/{field}', [ItrController::class, 'dateHistory'])->name('itrs.date-history');
});

Route::resource('salidas', App\Http\Controllers\SalidaController::class);
Route::resource('users', \App\Http\Controllers\UserController::class);
// Rutas específicas deben ir ANTES de la ruta resource para evitar conflictos
// Seguridad social a los puertos: un correo por nómina con Excel, cédulas y planillas (29-nov).
Route::middleware(['auth'])->group(function () {
    Route::get('drivers/seguridad-social', [App\Http\Controllers\SocialSecurityMailController::class, 'create'])->name('drivers.social-security');
    Route::get('drivers/seguridad-social/excel', [App\Http\Controllers\SocialSecurityMailController::class, 'excel'])->name('drivers.social-security.excel');
    Route::post('drivers/seguridad-social/enviar', [App\Http\Controllers\SocialSecurityMailController::class, 'send'])->name('drivers.social-security.send');
    Route::post('drivers/seguridad-social/destinatarios', [App\Http\Controllers\SocialSecurityMailController::class, 'addRecipient'])->name('drivers.social-security.recipients.store');
    Route::delete('drivers/seguridad-social/destinatarios/{recipient}', [App\Http\Controllers\SocialSecurityMailController::class, 'removeRecipient'])->name('drivers.social-security.recipients.destroy');
    Route::get('drivers/{driver}/cedula', [App\Http\Controllers\DriverController::class, 'viewIdentityDocument'])->name('drivers.identity-document');
});
Route::get('drivers/{driver}/social-security-pdf', [App\Http\Controllers\DriverController::class, 'viewSocialSecurityPdf'])->name('drivers.social-security-pdf');
Route::get('drivers/{driver}/photo', [App\Http\Controllers\DriverController::class, 'viewPhoto'])->name('drivers.photo');
Route::get('drivers/{driver}/vehicle-photo', [App\Http\Controllers\DriverController::class, 'viewVehiclePhoto'])->name('drivers.vehicle-photo');
Route::resource('drivers', App\Http\Controllers\DriverController::class);
// ADMIN/FUNCIONARIO: repartir las cajas de un contenedor importado entre bodegas de clientes (spec 009, US5b).
// Antes del resource para que "importados" no se tome como {container}.
Route::middleware(['auth'])->group(function () {
    Route::get('containers/importados/{importContainer}/asignar', [App\Http\Controllers\ContainerController::class, 'importAllocation'])->name('containers.import-allocation');
    Route::post('containers/importados/{importContainer}/asignar', [App\Http\Controllers\ContainerController::class, 'importAllocationUpdate'])->name('containers.import-allocation.update');
});
Route::resource('containers', App\Http\Controllers\ContainerController::class);

// Fix for logout via GET
// Fix for logout via GET triggering proper logout
Route::get('logout', function () {
    Auth::logout();
    session()->invalidate();
    session()->regenerateToken();
    return redirect()->route('login')->with('error', 'Tu sesión ha cerrado correctamente.');
});

Auth::routes();
Route::get('transfer-orders/{transferOrder}/export', [TransferOrderController::class, 'export'])->name('transfer-orders.export');
Route::get('transfer-orders/{transferOrder}/print', [TransferOrderController::class, 'print'])->name('transfer-orders.print');
Route::get('salidas/{salida}/export', [App\Http\Controllers\SalidaController::class, 'export'])->name('salidas.export');
Route::get('salidas/{salida}/print', [App\Http\Controllers\SalidaController::class, 'print'])->name('salidas.print');
Route::get('transfer-orders/{transferOrder}/confirm', [TransferOrderController::class, 'showConfirmForm'])->name('transfer-orders.confirm');
Route::post('transfer-orders/{transferOrder}/confirm', [TransferOrderController::class, 'confirmReceived'])->name('transfer-orders.confirm.store');
Route::get('transfer-orders/get-products/{warehouseId}', [TransferOrderController::class, 'getProductsForWarehouse'])->name('transfer-orders.get-products');
Route::get('salidas/get-products/{warehouseId}', [App\Http\Controllers\SalidaController::class, 'getProductsForWarehouse'])->name('salidas.get-products');
Route::get('containers/{container}/export', [App\Http\Controllers\ContainerController::class, 'export'])->name('containers.export');
Route::get('containers/{container}/print', [App\Http\Controllers\ContainerController::class, 'print'])->name('containers.print');
Route::get('stock', [App\Http\Controllers\StockController::class, 'index'])->name('stock.index');
Route::get('stock/export-pdf', [App\Http\Controllers\StockController::class, 'exportPdf'])->name('stock.export-pdf');
Route::get('stock/export-excel', [App\Http\Controllers\StockController::class, 'exportExcel'])->name('stock.export-excel');
Route::get('stock/export-excel-products', [App\Http\Controllers\StockController::class, 'exportExcelProducts'])->name('stock.export-excel-products');
Route::get('stock/export-excel-containers', [App\Http\Controllers\StockController::class, 'exportExcelContainers'])->name('stock.export-excel-containers');
Route::get('stock/export-excel-transfers', [App\Http\Controllers\StockController::class, 'exportExcelTransfers'])->name('stock.export-excel-transfers');
Route::get('stock/export-excel-salidas', [App\Http\Controllers\StockController::class, 'exportExcelSalidas'])->name('stock.export-excel-salidas');
Route::get('traceability', [App\Http\Controllers\TraceabilityController::class, 'index'])->name('traceability.index');
Route::get('traceability/export-pdf', [App\Http\Controllers\TraceabilityController::class, 'exportPdf'])->name('traceability.export-pdf');
Route::get('traceability/export-excel', [App\Http\Controllers\TraceabilityController::class, 'exportExcel'])->name('traceability.export-excel');

Auth::routes();

Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');

/*
|--------------------------------------------------------------------------
| Liquidación de Viajes (módulo admin)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'can:liquidaciones.access'])
    ->prefix('liquidaciones')
    ->name('liquidaciones.')
    ->group(function () {
        // Helpers AJAX (antes del resource para no chocar con wildcards)
        Route::get('drivers/{driver}/info', [App\Http\Controllers\LiquidacionController::class, 'driverInfo'])->name('drivers.info');
        Route::get('duplicate-check', [App\Http\Controllers\LiquidacionController::class, 'duplicateCheck'])->name('duplicate-check');

        // Catálogo de Rutas + Peajes (sub-CRUD dentro del módulo)
        Route::get('rutas/{route}/peajes', [App\Http\Controllers\LiquidacionRouteController::class, 'peajes'])->name('routes.peajes');
        Route::post('rutas/{route}/toggle-active', [App\Http\Controllers\LiquidacionRouteController::class, 'toggleActive'])->name('routes.toggle-active');
        Route::resource('rutas', App\Http\Controllers\LiquidacionRouteController::class)->parameters(['rutas' => 'route'])->names('routes');

        // Gastos mensuales (solo administradores) — antes del wildcard {liquidacion}
        Route::middleware('can:liquidaciones.gastos.access')->group(function () {
            Route::get('gastos', [App\Http\Controllers\MonthlyExpenseController::class, 'index'])->name('gastos.index');
            Route::get('gastos/anio', [App\Http\Controllers\MonthlyExpenseController::class, 'year'])->name('gastos.year');
            Route::post('gastos/anio', [App\Http\Controllers\MonthlyExpenseController::class, 'saveYear'])->name('gastos.year.save');
            Route::delete('gastos/{gasto}', [App\Http\Controllers\MonthlyExpenseController::class, 'destroy'])->name('gastos.destroy');
        });

        // Informes / Analítica (solo administradores) — antes del wildcard {liquidacion}
        Route::middleware('can:liquidaciones.reportes.access')->group(function () {
            Route::get('reportes', [App\Http\Controllers\LiquidacionReportController::class, 'index'])->name('reportes.index');
            Route::post('reportes/pdf', [App\Http\Controllers\LiquidacionReportController::class, 'pdf'])->name('reportes.pdf');
        });

        // Manifiesto PDF de la liquidación
        Route::get('{liquidacion}/manifiesto', [App\Http\Controllers\LiquidacionController::class, 'manifiesto'])->name('manifiesto');
        Route::delete('{liquidacion}/manifiesto', [App\Http\Controllers\LiquidacionController::class, 'destroyManifiesto'])->name('manifiesto.destroy');

        // PDF
        Route::get('{liquidacion}/pdf', [App\Http\Controllers\LiquidacionPdfController::class, 'download'])->name('pdf');

        // Transiciones de estado
        Route::post('{liquidacion}/cerrar', [App\Http\Controllers\LiquidacionController::class, 'cerrar'])->name('cerrar');
        Route::post('{liquidacion}/reabrir', [App\Http\Controllers\LiquidacionController::class, 'reabrir'])->name('reabrir');
        Route::post('{liquidacion}/anular', [App\Http\Controllers\LiquidacionController::class, 'anular'])->name('anular');

        // CRUD principal
        Route::get('/',                [App\Http\Controllers\LiquidacionController::class, 'index'])->name('index');
        Route::get('create',           [App\Http\Controllers\LiquidacionController::class, 'create'])->name('create');
        Route::post('/',               [App\Http\Controllers\LiquidacionController::class, 'store'])->name('store');
        Route::get('{liquidacion}',    [App\Http\Controllers\LiquidacionController::class, 'show'])->name('show');
        Route::get('{liquidacion}/edit',[App\Http\Controllers\LiquidacionController::class, 'edit'])->name('edit');
        Route::put('{liquidacion}',    [App\Http\Controllers\LiquidacionController::class, 'update'])->name('update');
        Route::delete('{liquidacion}', [App\Http\Controllers\LiquidacionController::class, 'destroy'])->name('destroy');
    });
