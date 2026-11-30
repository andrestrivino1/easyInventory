@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

@php
    // El usuario viene del controlador con las relaciones cargadas
    if (!isset($user)) {
        $user = Auth::user();
    }
    if ($user && in_array($user->rol, ['funcionario', 'clientes', 'cliente_funcionario']) && !$user->relationLoaded('almacenes')) {
        $user->load('almacenes');
    }
    $ID_PABLO_ROJAS = 1;
    $assignedIds = $user && $user->relationLoaded('almacenes') ? $user->almacenes->pluck('id')->all() : [];
    // Admin, funcionario, usuarios de Pablo Rojas o clientes con bodegas asignadas pueden crear transferencias
    $canCreateTransfer = $user &&
        (in_array($user->rol, ['admin', 'funcionario']) ||
         $user->almacen_id == $ID_PABLO_ROJAS ||
         ($user->isCliente() && count($assignedIds) > 0));
    $statuses = [
        'en_transito' => ['En tránsito', 'warning'],
        'recibido' => ['Recibido', 'success'],
    ];
@endphp

<div class="ei-page">
    <x-page-header title="Transferencias" subtitle="Movimientos de mercancía entre bodegas y su recepción.">
        @if($canCreateTransfer)
            <a href="{{ route('transfer-orders.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Nueva transferencia</a>
        @endif
    </x-page-header>

    <div class="ei-card">
        <div class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:420px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" class="ei-input" placeholder="Buscar por orden, bodega, producto o conductor" data-ei-filter="#transfers-main-table">
                </div>
            </div>
        </div>

        <div class="ei-table-wrap">
            <table class="ei-table" id="transfers-main-table">
                <thead>
                    <tr>
                        <th>Orden</th>
                        <th>Ruta</th>
                        <th>Estado</th>
                        <th>Productos</th>
                        <th>Conductor</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transferOrders as $transfer)
                        @php
                            [$statusLabel, $statusTone] = $statuses[$transfer->status] ?? [ucfirst($transfer->status), 'neutral'];
                            // El contenedor ya no se muestra: las transferencias descuentan del total
                            // del producto en la bodega, sin importar de cuál contenedor salga.
                            $lines = $transfer->products->map(function ($prod) use ($transfer) {
                                $received = $transfer->status === 'recibido' && isset($prod->pivot->good_sheets) && isset($prod->pivot->receive_by);
                                return [
                                    'name' => $prod->nombre,
                                    'sub' => $prod->pivot->sheets_per_box ? $prod->pivot->sheets_per_box . ' lám/caja' : null,
                                    'qty' => $received
                                        ? $prod->pivot->good_sheets . ' ' . ($prod->pivot->receive_by === 'cajas' ? 'cajas' : 'láminas')
                                        : $prod->pivot->quantity . ' ' . ($prod->tipo_medida === 'caja' ? 'cajas' : 'unidades'),
                                ];
                            });

                            $canEditTransfer = false;
                            if ($user->rol !== 'funcionario' && in_array($transfer->status, ['en_transito', 'Pending', 'pending'])) {
                                $canEditTransfer = $user->rol == 'admin'
                                    || $user->almacen_id == $transfer->warehouse_from_id
                                    || ($user->isCliente() && in_array($transfer->warehouse_from_id, $assignedIds));
                            }

                            $canConfirmTransfer = false;
                            if ($transfer->status == 'en_transito') {
                                if (in_array($user->rol, ['admin', 'funcionario'])) {
                                    // Admin y funcionario pueden confirmar desde cualquier lugar
                                    $canConfirmTransfer = true;
                                } elseif ($user->isCliente()) {
                                    // Clientes pueden confirmar si la bodega destino está en sus bodegas asignadas
                                    $canConfirmTransfer = in_array($transfer->warehouse_to_id, $assignedIds);
                                } else {
                                    $canConfirmTransfer = $user->almacen_id == $transfer->warehouse_to_id;
                                }
                            }
                        @endphp
                        <tr>
                            <td class="ei-nowrap">
                                <div class="ei-cell-main">{{ $transfer->order_number }}</div>
                                <div class="ei-cell-sub">{{ $transfer->date->setTimezone(config('app.timezone'))->format('d/m/Y H:i') }}</div>
                            </td>
                            <td class="ei-wide-cell" style="min-width:200px;">
                                <div>{{ $transfer->from->nombre ?? '—' }}</div>
                                <div class="ei-cell-sub"><i class="bi bi-arrow-down"></i> {{ $transfer->to->nombre ?? '—' }}</div>
                            </td>
                            <td><span class="ei-badge ei-badge-{{ $statusTone }}">{{ $statusLabel }}</span></td>
                            <td>@include('partials.product-lines', ['lines' => $lines])</td>
                            <td>
                                <div>{{ $transfer->driver_name ?? '—' }}</div>
                                @if($transfer->driver_plate || $transfer->driver_identity)
                                    <div class="ei-cell-sub">
                                        {{ $transfer->driver_plate ? 'Placa ' . $transfer->driver_plate : '' }}
                                        {{ $transfer->driver_identity ? '· C.C. ' . $transfer->driver_identity : '' }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="ei-actions">
                                    @if($canConfirmTransfer)
                                        <a href="{{ route('transfer-orders.confirm', $transfer) }}" class="ei-btn ei-btn-success ei-btn-sm"><i class="bi bi-check2-circle"></i> Recibir</a>
                                    @endif
                                    <a href="{{ route('transfer-orders.print', $transfer) }}" class="ei-icon-btn" title="Imprimir" target="_blank"><i class="bi bi-printer"></i></a>
                                    @if($canEditTransfer)
                                        <a href="{{ route('transfer-orders.edit', $transfer) }}" class="ei-icon-btn" title="Editar"><i class="bi bi-pencil"></i></a>
                                        <form action="{{ route('transfer-orders.destroy', $transfer) }}" method="POST" class="ei-confirm-delete" data-name="transferencia {{ $transfer->order_number }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="ei-icon-btn ei-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="ei-empty"><i class="bi bi-arrow-left-right"></i>No hay transferencias registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="ei-table-footer">
            <span>
                @if($transferOrders->total() > $transferOrders->perPage())
                    Mostrando {{ $transferOrders->firstItem() }}–{{ $transferOrders->lastItem() }} de {{ $transferOrders->total() }} transferencias
                @else
                    {{ $transferOrders->total() }} transferencia(s)
                @endif
            </span>
            {!! $transferOrders->appends(request()->query())->links() !!}
        </div>
    </div>
</div>
@endsection
