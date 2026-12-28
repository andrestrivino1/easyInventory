{{--
    Tabla de importaciones para todos los roles (admin, funcionario, visualizador
    y proveedor). Columnas esenciales a la vista, el resto en un detalle
    desplegable, y una acción principal según la etapa y el rol.

    Las acciones del funcionario (confirmar arribo, entregado a transporte,
    actualizar fecha) llaman a los modales definidos en funcionario-index.
--}}
@php
    $role = Auth::user()->rol;
    $isAdmin = $role === 'admin';
    $isFuncionario = $role === 'funcionario';
    $isViewer = $role === 'import_viewer';
    $isImporter = $role === 'importer';
    // El funcionario y el proveedor no ven información de precios ni crédito.
    $showCredit = !$isFuncionario;
    $showLiquidation = $isAdmin || $isViewer;
    $canReport = $isAdmin || $isFuncionario || $isViewer;
    $columns = $showCredit ? 8 : 7;
@endphp

<style>
    .imp-toggle { border: none; background: none; color: var(--ei-primary); padding: 0 4px; font-size: 16px; line-height: 1; cursor: pointer; }
    .imp-toggle i { display: inline-block; transition: transform .15s; }
    .imp-toggle[aria-expanded="true"] i { transform: rotate(90deg); }
    .imp-progress { background: var(--ei-neutral-soft); border-radius: 6px; height: 6px; margin-top: 6px; width: 110px; overflow: hidden; }
    .imp-progress > div { height: 100%; background: var(--ei-success); }
    .ei-table tr.row-admin-confirmed > td { color: var(--ei-muted); }
    .imp-detail > td { background: #fafbfd !important; padding: 14px 18px 18px 46px !important; }
    .imp-detail-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 10px 20px; margin: 0 0 12px; }
    .imp-detail-grid dt { font-size: 11px; color: var(--ei-muted); font-weight: 600; text-transform: uppercase; letter-spacing: .3px; }
    .imp-detail-grid dd { margin: 0; font-size: 13px; word-break: break-word; }
    .imp-detail h6 { font-size: 11px; font-weight: 700; color: var(--ei-text-soft); text-transform: uppercase; letter-spacing: .3px; margin: 10px 0 6px; }
    .imp-files { display: flex; flex-wrap: wrap; gap: 6px; }
    .imp-files a { background: var(--ei-primary-soft); color: var(--ei-primary); border-radius: 6px; padding: 3px 9px; font-size: 12px; text-decoration: none; }
    .imp-files a:hover { background: #d6e4f8; }
    /* Contenedores en una línea; el detalle va en la fila desplegable. */
    .imp-container-line { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; font-size: 12px; line-height: 1.35; }
    .imp-container-label { font-weight: 600; color: var(--ei-text); }
    .imp-container-meta { color: var(--ei-text-soft); white-space: nowrap; }
    .imp-container-pending { background: #ffc107; color: #212529; border-radius: 4px; padding: 0 6px; font-size: 11px; font-weight: 600; white-space: nowrap; }
    .imp-containers-detail { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 10px 20px; }
    .imp-credit-inline { display: none; margin-top: 6px; }
    .imp-process { display: flex; flex-wrap: wrap; gap: 6px; list-style: none; padding: 0; margin: 0 0 12px; }
    .imp-process li { border: 1px solid var(--ei-border, #e3e7ee); border-radius: 6px; padding: 5px 10px; font-size: 12px; background: #fff; color: var(--ei-muted); }
    .imp-process li span { display: block; font-weight: 600; }
    .imp-process li.is-done { border-color: #a7dcb9; background: #ecfdf3; color: var(--ei-text); }
    #imports-table { min-width: 860px; } /* si no cabe, se desplaza hacia el lado en vez de aplastarse */
    @media (max-width: 1200px) { #imports-table { min-width: 760px; } #imports-table td { max-width: 200px; } }
    #imports-table .ei-actions { flex-wrap: nowrap; }
    /* Laptops: el crédito entra en la columna Estado y los botones quedan solo con ícono. */
    @media (max-width: 1440px) {
        #imports-table .imp-col-credit { display: none; }
        #imports-table .imp-credit-inline { display: block; }
        #imports-table .imp-btn-text:not(.imp-btn-keep) { display: none; }
        #imports-table .ei-actions .ei-btn { padding-left: 10px; padding-right: 10px; }
        #imports-table td, #imports-table th { padding-left: 10px; padding-right: 10px; }
    }
</style>

<div class="ei-card">
    <div class="ei-table-wrap">
        <table class="ei-table" id="imports-table">
            <thead>
                <tr>
                    <th style="width:30px;"></th>
                    <th>DO</th>
                    <th>Proveedor</th>
                    <th>Llegada</th>
                    <th>Estado</th>
                    @if($showCredit)<th class="imp-col-credit">Crédito</th>@endif
                    <th>Contenedores</th>
                    <th style="text-align:right;">Acciones</th>
                </tr>
            </thead>
            <tbody>
            @forelse($imports as $import)
                @php
                    $departureDate = $import->departure_date ? \Carbon\Carbon::parse($import->departure_date) : null;
                    $arrivalDate = $import->arrival_date ? \Carbon\Carbon::parse($import->arrival_date) : null;
                    $progress = 0;
                    if ($departureDate && $arrivalDate) {
                        $totalDays = $departureDate->diffInDays($arrivalDate);
                        if ($totalDays > 0) {
                            $progress = min(100, max(0, $departureDate->diffInDays(now(), false) / $totalDays * 100));
                        }
                    }
                    $isAdminConfirmed = $import->admin_confirmed_at !== null;
                    $alert = $import->arrivalAlertLevel();
                    // Ya arribó: alerta de nacionalización (naranja desde el día 3, roja desde el 5).
                    $nationalizationAlert = $import->nationalizationAlertLevel();
                    $alert = $alert ?? ['reminder' => 'orange', 'overdue' => 'red'][$nationalizationAlert] ?? null;
                    // Salida física: en rojo hasta entregarla a transporte o que el admin la confirme.
                    $physicalRelease = $import->hasPendingPhysicalRelease();
                    $alert = $alert ?? ($physicalRelease ? 'red' : null);
                    $daysSinceArrival = $import->daysSinceArrival();
                    $canProcess = ($isAdmin || $isFuncionario) && $import->actual_arrival_date;
                    $processData = $canProcess ? [
                        'url' => route('imports.update-process', $import->id),
                        'do' => $import->do_code,
                        'arrival' => \Carbon\Carbon::parse($import->actual_arrival_date)->toDateString(),
                        'bl' => $import->bl_released_at?->toDateString(),
                        'nationalized' => $import->nationalized_at?->toDateString(),
                        'type' => $import->customs_release_type,
                        'released' => $import->customs_released_at?->toDateString(),
                    ] : null;
                    $hasItems = $import->containers->flatMap->items->isNotEmpty();
                    // Varias liquidaciones (subpartidas): manda la peor.
                    $liquidationStatus = $hasItems ? \App\Models\ImportLiquidation::importStatus($import) : null;
                    $firstPendingLiquidation = collect($hasItems ? $import->liquidationNumbers() : [1])
                        ->first(fn ($n) => \App\Models\ImportLiquidation::statusFor($import, $n) !== 'liquidada') ?? 1;
                    $daysLeft = $arrivalDate ? now()->startOfDay()->diffInDays($arrivalDate->copy()->startOfDay(), false) : null;
                    $canNationalize = $isAdmin && $import->status === 'completed' && $progress >= 100 && !$import->isNationalized() && !$canProcess;
                    // Admin y funcionario pueden corregir siempre; el proveedor solo antes de la confirmación del admin.
                    $canEdit = $isAdmin || $isFuncionario || ($isImporter && !$isAdminConfirmed);
                    // Ya arribó si el funcionario confirmó el arribo, el admin confirmó la importación o está nacionalizada.
                    $arrivalPending = !$import->hasArrived();
                    $deliveryPending = $import->status === 'recibido' && !$import->delivered_to_transport_at;

                    // Acción principal: lo siguiente que le toca hacer a este rol.
                    $primary = null;
                    if ($isAdmin) {
                        // La asignación a clientes se hace desde Contenedores (spec 009, US5b).
                        if ($hasItems && $liquidationStatus !== 'liquidada') {
                            $primary = 'liquidate';
                        } elseif (!$isAdminConfirmed) {
                            $primary = 'confirm';
                        }
                    } elseif ($isFuncionario) {
                        if ($arrivalPending) {
                            $primary = 'arrival';
                        } elseif ($canProcess && $import->isAwaitingNationalization()) {
                            $primary = 'process';
                        } elseif ($deliveryPending) {
                            $primary = 'deliver';
                        }
                    } elseif ($isViewer && $hasItems && $liquidationStatus !== 'pendiente') {
                        $primary = 'view-liquidation';
                    } elseif ($canEdit) {
                        $primary = 'edit';
                    }

                    $statusLabels = [
                        'pending' => ['Pendiente', 'warning'],
                        'completed' => ['Completado', 'success'],
                        'in_transit' => ['En tránsito', 'info'],
                        'recibido' => ['Arribo confirmado', 'primary'],
                        'pendiente_por_confirmar' => ['Pendiente por confirmar', 'warning'],
                    ];
                    [$statusText, $statusTone] = $statusLabels[$import->status] ?? [ucfirst($import->status), 'neutral'];
                    // Confirmada por el admin = la carga ya llegó, aunque nadie marcara el arribo.
                    if ($isAdminConfirmed && in_array($import->status, ['pending', 'in_transit', 'pendiente_por_confirmar'], true)) {
                        [$statusText, $statusTone] = $statusLabels['recibido'];
                    }

                    // El funcionario no ve los documentos con precios (proforma e invoice completas).
                    $documentFields = [
                        'proforma_pdf' => 'Proforma',
                        'proforma_invoice_low_pdf' => 'Proforma Low',
                        'invoice_pdf' => 'Invoice',
                        'commercial_invoice_low_pdf' => 'Invoice Low',
                        'packing_list_pdf' => 'Packing List',
                        'bl_pdf' => 'BL',
                        'apostillamiento_pdf' => 'Apostillamiento',
                        'other_documents_pdf' => 'Otros',
                    ];
                    if ($isFuncionario) {
                        unset($documentFields['proforma_pdf'], $documentFields['invoice_pdf']);
                    }
                    $documents = array_filter($documentFields, fn ($label, $field) => !empty($import->{$field}), ARRAY_FILTER_USE_BOTH);

                    $menu = [];
                    if ($canEdit && $primary !== 'edit') $menu[] = 'edit';
                    if ($showLiquidation && $hasItems && !in_array($primary, ['liquidate', 'view-liquidation'])) $menu[] = 'liquidation';
                    // Mientras no haya llegado, el funcionario puede correr la fecha estimada si se atrasa.
                    if ($isFuncionario && $arrivalPending) $menu[] = 'estimated';
                    if ($canProcess && $primary !== 'process') $menu[] = 'process';
                    if ($canProcess && !$import->arrivalCorrectionBlock()) $menu[] = 'correct-arrival';
                    if ($canProcess && $nationalizationAlert) $menu[] = 'reminder';
                    if ($isFuncionario && $deliveryPending && $primary !== 'deliver') $menu[] = 'deliver';
                    if ($canReport) $menu[] = 'report';
                    if ($isAdmin || $isFuncionario) $menu[] = 'agency';
                    if ($isAdmin && !$isAdminConfirmed && $primary !== 'confirm') $menu[] = 'confirm';
                    if ($canNationalize && !$isAdminConfirmed) $menu[] = 'nationalize';
                    if ($isAdmin && !$isAdminConfirmed) $menu[] = 'delete';
                @endphp
                <tr class="imp-row {{ $alert ? 'row-alert-' . $alert : '' }} {{ $isAdminConfirmed ? 'row-admin-confirmed' : '' }}">
                    <td>
                        <button type="button" class="imp-toggle" aria-expanded="false" aria-controls="imp-detail-{{ $import->id }}" title="Ver detalle">
                            <i class="bi bi-chevron-right"></i>
                        </button>
                    </td>
                    <td class="ei-nowrap">
                        <div class="ei-cell-main">{{ $import->do_code }}</div>
                        @include('imports.partials.pending-badge')
                    </td>
                    <td style="max-width:220px;">
                        <div>{{ $import->user->nombre_completo ?? $import->user->email ?? '—' }}</div>
                        <div class="ei-cell-sub">{{ $import->origin ?? '—' }} → {{ $import->destination ?? 'Colombia' }}</div>
                    </td>
                    <td class="ei-nowrap">
                        <div>{{ $arrivalDate ? $arrivalDate->format('d/m/Y') : '—' }}</div>
                        @if($import->actual_arrival_date)
                            <div class="ei-cell-sub">Llegó {{ \Carbon\Carbon::parse($import->actual_arrival_date)->format('d/m/Y') }}</div>
                        @elseif($daysLeft !== null && !$isAdminConfirmed)
                            <div class="ei-cell-sub">{{ $daysLeft > 0 ? "en {$daysLeft} días" : ($daysLeft === 0 ? 'hoy' : 'hace ' . abs($daysLeft) . ' días') }}</div>
                        @endif
                    </td>
                    <td>
                        <span class="ei-badge ei-badge-{{ $statusTone }}">{{ $statusText }}</span>
                        @if($import->isNationalized())
                            <div><span class="ei-badge ei-badge-success" style="margin-top:4px;"><i class="bi bi-flag"></i> Nacionalizada{{ $import->nationalized_at ? ' ' . $import->nationalized_at->format('d/m') : '' }}</span></div>
                            @if($physicalRelease)
                                <div><span class="ei-badge ei-badge-danger" style="margin-top:4px;" title="Salió con revisión física; sigue en rojo hasta entregarla a transporte"><i class="bi bi-box-arrow-right"></i> Salió físico{{ $import->customs_released_at ? ' ' . $import->customs_released_at->format('d/m') : '' }}</span></div>
                            @elseif($import->customs_release_type)
                                <div class="ei-cell-sub" style="margin-top:4px;"><i class="bi bi-box-arrow-right"></i> Salió {{ mb_strtolower(\App\Models\Import::CUSTOMS_RELEASE_TYPES[$import->customs_release_type] ?? $import->customs_release_type) }}{{ $import->customs_released_at ? ' ' . $import->customs_released_at->format('d/m') : '' }}</div>
                            @endif
                        @elseif($nationalizationAlert === 'overdue')
                            <div><span class="ei-badge ei-badge-danger" style="margin-top:4px;" title="Arribó hace {{ $daysSinceArrival }} días calendario y la agencia no la ha nacionalizado"><i class="bi bi-exclamation-octagon"></i> Sin nacionalizar · {{ $daysSinceArrival }} días</span></div>
                        @elseif($nationalizationAlert === 'reminder')
                            <div><span class="ei-badge ei-badge-warning" style="margin-top:4px;" title="La agencia tiene 3 días para nacionalizar; a los 5 se vence"><i class="bi bi-hourglass-split"></i> Por nacionalizar · día {{ $daysSinceArrival }}</span></div>
                        @elseif($import->isAwaitingNationalization())
                            <div class="ei-cell-sub" style="margin-top:4px;"><i class="bi bi-hourglass"></i> Por nacionalizar · día {{ $daysSinceArrival }}</div>
                        @endif
                        @if($import->bl_released_at && !$import->isNationalized())
                            <div class="ei-cell-sub" style="margin-top:4px;"><i class="bi bi-unlock"></i> BL liberado {{ $import->bl_released_at->format('d/m') }}</div>
                        @endif
                        @if($isAdminConfirmed)
                            <div class="ei-cell-sub" style="margin-top:4px;"><i class="bi bi-check-circle-fill"></i> Confirmada por admin</div>
                        @elseif($arrivalDate && !$import->actual_arrival_date)
                            <div class="imp-progress" title="{{ round($progress) }}% del tránsito"><div style="width: {{ $progress }}%;"></div></div>
                        @endif
                        @if($import->delivered_to_transport_at)
                            <div class="ei-cell-sub" style="margin-top:4px;"><i class="bi bi-truck"></i> Entregada a transporte {{ $import->delivered_to_transport_at->format('d/m') }}</div>
                        @endif
                        @if($showCredit)
                            <div class="imp-credit-inline">@include('imports.partials.credit-info')</div>
                        @endif
                        @if($showLiquidation && $liquidationStatus === 'liquidada')
                            <div class="ei-cell-sub" style="margin-top:4px; color:var(--ei-success);"><i class="bi bi-lock-fill"></i> Liquidada</div>
                        @elseif($showLiquidation && $liquidationStatus === 'preliquidada')
                            <div class="ei-cell-sub" style="margin-top:4px; color:var(--ei-warning);"><i class="bi bi-calculator"></i> Pre-liquidada</div>
                        @elseif($showLiquidation && $liquidationStatus === 'cambio')
                            <div class="ei-cell-sub" style="margin-top:4px; color:var(--ei-warning);"><i class="bi bi-exclamation-triangle"></i> Liquidación desactualizada</div>
                        @endif
                    </td>
                    @if($showCredit)
                        <td class="ei-nowrap imp-col-credit">
            @include('imports.partials.credit-info')
                        </td>
                    @endif
                    <td style="min-width:170px; max-width:260px;">
                        @forelse($import->containers as $container)
                            <div style="margin-bottom:4px;">@include('imports.partials.container-summary', ['compact' => true])</div>
                        @empty
                            <span class="ei-cell-sub">Sin contenedores</span>
                        @endforelse
                    </td>
                    <td>
                        <div class="ei-actions">
                            @switch($primary)
                                @case('liquidate')
                                    <a href="{{ route('import-liquidations.edit', [$import->id, $firstPendingLiquidation]) }}" class="ei-btn ei-btn-primary ei-btn-sm" title="Liquidación de la importación"><i class="bi bi-calculator"></i> <span class="imp-btn-text">{{ $liquidationStatus === 'cambio' ? 'Revisar liquidación' : ($liquidationStatus === 'preliquidada' ? 'Pre-liquidada' : 'Liquidar') }}</span></a>
                                    @break
                                @case('view-liquidation')
                                    <a href="{{ route('import-liquidations.edit', $import->id) }}" class="ei-btn ei-btn-secondary ei-btn-sm" title="Ver liquidación"><i class="bi bi-calculator"></i> <span class="imp-btn-text">Liquidación</span></a>
                                    @break
                                @case('confirm')
                                    <form action="{{ route('imports.admin-confirm', $import->id) }}" method="POST" class="admin-confirm-form" data-do-code="{{ $import->do_code }}">
                                        @csrf
                                        <button type="submit" class="ei-btn ei-btn-primary ei-btn-sm" title="Confirmar importación (irá al final del listado)"><i class="bi bi-check-circle"></i> <span class="imp-btn-text">Confirmar</span></button>
                                    </form>
                                    @break
                                @case('arrival')
                                    <button type="button" class="ei-btn ei-btn-primary ei-btn-sm" title="Confirmar arribo" onclick="openUpdateModal({{ $import->id }}, '{{ $import->do_code }}')"><i class="bi bi-box-arrow-in-down"></i> <span class="imp-btn-text imp-btn-keep">Confirmar arribo</span></button>
                                    @break
                                @case('process')
                                    <button type="button" class="ei-btn ei-btn-primary ei-btn-sm" title="Fechas de liberación del BL, nacionalización y salida" onclick="openProcessModal(this)" data-process='@json($processData)'><i class="bi bi-flag"></i> <span class="imp-btn-text imp-btn-keep">Nacionalización</span></button>
                                    @break
                                @case('deliver')
                                    <button type="button" class="ei-btn ei-btn-primary ei-btn-sm" title="Entregado a transporte" onclick="openDeliverTransportModal({{ $import->id }}, '{{ $import->do_code }}')"><i class="bi bi-truck"></i> <span class="imp-btn-text">Entregado a transporte</span></button>
                                    @break
                                @case('edit')
                                    <a href="{{ route('imports.edit', $import->id) }}" class="ei-btn ei-btn-secondary ei-btn-sm" title="Editar"><i class="bi bi-pencil"></i> <span class="imp-btn-text">{{ __('common.editar') }}</span></a>
                                    @break
                            @endswitch

                            @include('imports.partials.pay-button')

                            @if($menu)
                                <div class="dropdown">
                                    <button class="ei-btn ei-btn-secondary ei-btn-sm ei-btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                                        data-bs-popper-config='{"strategy":"fixed"}' title="Más acciones">
                                        <i class="bi bi-three-dots"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end ei-menu">
                                        @foreach($menu as $item)
                                            @switch($item)
                                                @case('edit')
                                                    <li><a class="dropdown-item" href="{{ route('imports.edit', $import->id) }}"><i class="bi bi-pencil"></i> Editar</a></li>
                                                    @break
                                                @case('liquidation')
                                                    <li><a class="dropdown-item" href="{{ route('import-liquidations.edit', $import->id) }}"><i class="bi bi-calculator"></i> Liquidación</a></li>
                                                    @break
                                                @case('estimated')
                                                    <li><button type="button" class="dropdown-item" onclick="openUpdateEstimatedModal({{ $import->id }}, '{{ $import->do_code }}', '{{ $arrivalDate ? $arrivalDate->format('Y-m-d') : '' }}')"><i class="bi bi-calendar-event"></i> Actualizar fecha estimada</button></li>
                                                    @break
                                                @case('process')
                                                    <li><button type="button" class="dropdown-item" onclick="openProcessModal(this)" data-process='@json($processData)'><i class="bi bi-flag"></i> Proceso: BL, nacionalización y salida</button></li>
                                                    @break
                                                @case('correct-arrival')
                                                    <li><button type="button" class="dropdown-item" onclick="openCorrectArrivalModal(this)" data-url="{{ route('imports.correct-arrival', $import->id) }}" data-do="{{ $import->do_code }}" data-arrival="{{ $processData['arrival'] }}" data-eta="{{ $arrivalDate ? $arrivalDate->format('Y-m-d') : '' }}"><i class="bi bi-calendar-x"></i> Corregir arribo</button></li>
                                                    @break
                                                @case('reminder')
                                                    <li><a class="dropdown-item" href="{{ route('imports.nationalization-reminder', $import->id) }}"><i class="bi bi-envelope-exclamation"></i> Recordatorio de nacionalización</a></li>
                                                    @break
                                                @case('deliver')
                                                    <li><button type="button" class="dropdown-item" onclick="openDeliverTransportModal({{ $import->id }}, '{{ $import->do_code }}')"><i class="bi bi-truck"></i> Entregado a transporte</button></li>
                                                    @break
                                                @case('agency')
                                                    <li><a class="dropdown-item" href="{{ route('imports.agency-mail', $import->id) }}"><i class="bi bi-send"></i> Enviar a la agencia</a></li>
                                                    @break
                                                @case('report')
                                                    <li><a class="dropdown-item" href="{{ route('imports.report', $import->id) }}" target="_blank"><i class="bi bi-file-earmark-pdf"></i> Reporte PDF</a></li>
                                                    @break
                                                @case('confirm')
                                                    <li>
                                                        <form action="{{ route('imports.admin-confirm', $import->id) }}" method="POST" class="admin-confirm-form" data-do-code="{{ $import->do_code }}">
                                                            @csrf
                                                            <button type="submit" class="dropdown-item"><i class="bi bi-check-circle"></i> Confirmar</button>
                                                        </form>
                                                    </li>
                                                    @break
                                                @case('nationalize')
                                                    <li>
                                                        <form action="{{ route('imports.nationalize', $import->id) }}" method="POST">
                                                            @csrf
                                                            <button type="submit" class="dropdown-item" onclick="return confirm('¿Deseas marcar esta importación como nacionalizada?');"><i class="bi bi-flag"></i> Nacionalizar</button>
                                                        </form>
                                                    </li>
                                                    @break
                                                @case('delete')
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li>
                                                        <form action="{{ route('imports.destroy', $import->id) }}" method="POST" class="ei-confirm-delete" data-name="importación {{ $import->do_code }}">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="dropdown-item text-danger"><i class="bi bi-trash"></i> Eliminar</button>
                                                        </form>
                                                    </li>
                                                    @break
                                            @endswitch
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    </td>
                </tr>
                <tr class="imp-detail" id="imp-detail-{{ $import->id }}" hidden>
                    <td colspan="{{ $columns }}">
                        <dl class="imp-detail-grid">
                            <div><dt>Comercial invoice</dt><dd>{{ $import->commercial_invoice_number ?? '—' }}</dd></div>
                            <div><dt>Proforma invoice</dt><dd>{{ $import->proforma_invoice_number ?? '—' }}</dd></div>
                            <div><dt>Bill of lading</dt><dd>{{ $import->bl_number ?? '—' }}</dd></div>
                            <div><dt>Bodega de recepción</dt><dd>{{ $import->reception_yard ?? '—' }}</dd></div>
                            <div><dt>Naviera / agencia</dt><dd>{{ $import->shipping_company ?? '—' }}</dd></div>
                            <div><dt>Fecha salida</dt><dd>{{ $departureDate ? $departureDate->format('d/m/Y') : '—' }}</dd></div>
                            <div><dt>Días libres destino</dt><dd>{{ $import->free_days_at_dest ?? '—' }}</dd></div>
                            <div><dt>Creada</dt><dd>{{ $import->created_at ? $import->created_at->format('d/m/Y H:i') : '—' }}</dd></div>
                            <div><dt>Avance del tránsito</dt><dd>{{ round($progress) }}%</dd></div>
                        </dl>

                        @if($import->actual_arrival_date)
                            @php
                                $releaseLabel = $import->customs_release_type
                                    ? 'Salió ' . mb_strtolower(\App\Models\Import::CUSTOMS_RELEASE_TYPES[$import->customs_release_type] ?? $import->customs_release_type)
                                    : 'Salida (automática o física)';
                                $processSteps = [
                                    ['Arribo', \Carbon\Carbon::parse($import->actual_arrival_date)],
                                    ['Liberación del BL', $import->bl_released_at],
                                    ['Nacionalización', $import->nationalized_at, $import->isNationalized()],
                                    [$releaseLabel, $import->customs_released_at, (bool) $import->customs_release_type],
                                    ['Entrega a transporte', $import->delivered_to_transport_at],
                                ];
                            @endphp
                            <h6>Proceso en puerto</h6>
                            <ol class="imp-process">
                                @foreach($processSteps as $step)
                                    @php $done = $step[1] || ($step[2] ?? false); @endphp
                                    <li class="{{ $done ? 'is-done' : '' }}">
                                        <span>{{ $step[0] }}</span>
                                        <small>{{ $step[1] ? $step[1]->format('d/m/Y') : ($done ? 'sin fecha' : '—') }}</small>
                                    </li>
                                @endforeach
                            </ol>
                        @endif

                        @if($import->containers->isNotEmpty())
                            <h6>Contenedores</h6>
                            <div class="imp-containers-detail" style="margin-bottom:12px;">
                                @foreach($import->containers as $container)
                                    <div>@include('imports.partials.container-summary', ['compact' => false])</div>
                                @endforeach
                            </div>
                        @endif

                        @if($documents)
                            <h6>Documentos</h6>
                            <div class="imp-files">
                                @foreach($documents as $field => $label)
                                    <a href="{{ route('imports.view', [$import->id, $field]) }}" target="_blank"><i class="bi bi-file-earmark-pdf"></i> {{ $label }}</a>
                                @endforeach
                            </div>
                        @endif

                        @if($import->containers->contains(fn ($c) => $c->pdf_path || $c->image_pdf_path))
                            <h6>PDF de contenedores</h6>
                            <div class="imp-files">
                                @foreach($import->containers as $container)
                                    @if($container->pdf_path)
                                        <a href="{{ route('imports.view', [$import->id, 'container_'.$container->id.'_pdf']) }}" target="_blank"><i class="bi bi-file-earmark-pdf"></i> {{ $container->label }} · Info</a>
                                    @endif
                                    @if($container->image_pdf_path)
                                        <a href="{{ route('imports.view', [$import->id, 'container_'.$container->id.'_image_pdf']) }}" target="_blank"><i class="bi bi-file-earmark-pdf"></i> {{ $container->label }} · Imágenes</a>
                                    @endif
                                @endforeach
                            </div>
                        @endif

                        @unless($isImporter)
                            @include('imports.partials.itr-info')
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $columns }}" class="ei-empty"><i class="bi bi-upload"></i>No hay importaciones registradas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if(method_exists($imports, 'links'))
        <div class="ei-table-footer">
            <span>{{ $imports->total() }} importación(es)</span>
            {{ $imports->appends(request()->query())->links() }}
        </div>
    @endif
</div>

<script>
document.addEventListener('click', function (e) {
    const toggle = e.target.closest('.imp-toggle');
    if (!toggle) return;
    const detail = document.getElementById(toggle.getAttribute('aria-controls'));
    const open = toggle.getAttribute('aria-expanded') !== 'true';
    toggle.setAttribute('aria-expanded', open);
    detail.hidden = !open;
});
</script>

@if($isAdmin || $isFuncionario)
{{-- Proceso en puerto: fechas manuales de liberación del BL, nacionalización y salida (pedido de Heidy, 21-dic). --}}
<div class="modal fade" id="processModal" tabindex="-1" aria-labelledby="processModalTitle">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="processForm">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="processModalTitle">Proceso en puerto</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="ei-cell-sub" style="margin-top:0;">Arribó el <strong id="processArrival"></strong>. La agencia tiene 3 días para nacionalizar; a los 5 días calendario la importación sale en rojo. Deje en blanco lo que aún no ha pasado.</p>
                    <div class="mb-3">
                        <label class="form-label" for="process_bl">Liberación del BL</label>
                        <input type="date" class="form-control" name="bl_released_at" id="process_bl" max="{{ now()->toDateString() }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="process_nationalized">Nacionalización</label>
                        <input type="date" class="form-control" name="nationalized_at" id="process_nationalized" max="{{ now()->toDateString() }}">
                    </div>
                    <div class="mb-3">
                        <span class="form-label d-block">Salida del puerto</span>
                        @foreach(\App\Models\Import::CUSTOMS_RELEASE_TYPES as $value => $label)
                            <label class="me-3"><input type="radio" name="customs_release_type" value="{{ $value }}"> {{ $label }}</label>
                        @endforeach
                        <label class="me-3"><input type="radio" name="customs_release_type" value=""> Aún no sale</label>
                    </div>
                    <div class="mb-1">
                        <label class="form-label" for="process_released">Fecha de salida</label>
                        <input type="date" class="form-control" name="customs_released_at" id="process_released" max="{{ now()->toDateString() }}">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="ei-btn ei-btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="ei-btn ei-btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
function openProcessModal(button) {
    const d = JSON.parse(button.dataset.process);
    const form = document.getElementById('processForm');
    const fmt = (iso) => iso ? iso.split('-').reverse().join('/') : '';
    form.action = d.url;
    document.getElementById('processModalTitle').textContent = 'Proceso en puerto · ' + d.do;
    document.getElementById('processArrival').textContent = fmt(d.arrival);
    ['process_bl', 'process_nationalized', 'process_released'].forEach(id => document.getElementById(id).min = d.arrival);
    document.getElementById('process_bl').value = d.bl || '';
    document.getElementById('process_nationalized').value = d.nationalized || '';
    document.getElementById('process_released').value = d.released || '';
    form.querySelectorAll('input[name="customs_release_type"]').forEach(r => r.checked = r.value === (d.type || ''));
    bootstrap.Modal.getOrCreateInstance(document.getElementById('processModal')).show();
}
</script>

{{-- Corregir un arribo confirmado por error o con otra fecha (pedido de Heidy, 28-dic). --}}
<div class="modal fade" id="correctArrivalModal" tabindex="-1" aria-labelledby="correctArrivalTitle">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="correctArrivalForm">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="correctArrivalTitle">Corregir arribo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <label class="d-block mb-2"><input type="radio" name="correction" value="no_ha_llegado" required> La carga todavía no ha llegado</label>
                    <div class="mb-3 ps-4" data-correction="no_ha_llegado">
                        <label class="form-label" for="correct_eta">Nueva fecha estimada de llegada</label>
                        <input type="date" class="form-control" name="arrival_date" id="correct_eta" min="{{ now()->toDateString() }}" required>
                        <p class="ei-cell-sub" style="margin:6px 0 0;">Se quita el arribo, la importación vuelve a pendiente y se borra el ITR que se creó al confirmarlo.</p>
                    </div>
                    <label class="d-block mb-2"><input type="radio" name="correction" value="fecha" required> Sí llegó, pero en otra fecha</label>
                    <div class="mb-1 ps-4" data-correction="fecha">
                        <label class="form-label" for="correct_arrival">Fecha real de llegada</label>
                        <input type="date" class="form-control" name="actual_arrival_date" id="correct_arrival" max="{{ now()->toDateString() }}" required>
                        <p class="ei-cell-sub" style="margin:6px 0 0;">También se actualizan la llegada y el vencimiento del ITR.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="ei-btn ei-btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="ei-btn ei-btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
// Solo se ve y se envía la fecha de la opción elegida.
function syncCorrectArrival() {
    const form = document.getElementById('correctArrivalForm');
    const chosen = form.querySelector('input[name="correction"]:checked')?.value;
    form.querySelectorAll('[data-correction]').forEach(box => {
        box.hidden = box.dataset.correction !== chosen;
        box.querySelector('input').disabled = box.hidden;
    });
}
document.querySelectorAll('#correctArrivalForm input[name="correction"]').forEach(r => r.addEventListener('change', syncCorrectArrival));
function openCorrectArrivalModal(button) {
    const d = button.dataset;
    const eta = document.getElementById('correct_eta');
    document.getElementById('correctArrivalForm').action = d.url;
    document.getElementById('correctArrivalTitle').textContent = 'Corregir arribo · ' + d.do;
    document.getElementById('correct_arrival').value = d.arrival;
    eta.value = d.eta >= eta.min ? d.eta : '';
    document.querySelectorAll('#correctArrivalForm input[name="correction"]').forEach(r => r.checked = false);
    syncCorrectArrival();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('correctArrivalModal')).show();
}
</script>
@endif
