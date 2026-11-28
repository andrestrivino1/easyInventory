@extends('layouts.app')

@section('content')
@php
    $user = Auth::user();
    $isAdmin = $user && $user->rol === 'admin';
    $isFuncionario = $user && $user->rol === 'funcionario';
    $canExport = $isAdmin; // Solo admin puede descargar
    $hasFilters = $selectedProductId || $selectedWarehouseId || $dateFrom || $dateTo;
@endphp

<div class="ei-page">
    <x-page-header title="Trazabilidad" subtitle="Entradas, transferencias y salidas de cada producto por bodega.">
        @if($canExport)
            <a href="{{ route('traceability.export-pdf', request()->query()) }}" class="ei-btn ei-btn-secondary"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
            <a href="{{ route('traceability.export-excel', request()->query()) }}" class="ei-btn ei-btn-secondary"><i class="bi bi-file-earmark-excel"></i> Excel</a>
        @endif
    </x-page-header>

    <form method="GET" action="{{ route('traceability.index') }}" class="ei-card ei-toolbar">
        <div class="ei-field ei-grow">
            <label for="product_id">Producto</label>
            <select name="product_id" id="product_id" class="ei-select">
                <option value="">Todos los productos</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}" {{ $selectedProductId == $product->id ? 'selected' : '' }}>{{ $product->nombre }} ({{ $product->codigo }})</option>
                @endforeach
            </select>
        </div>

        <div class="ei-field">
            <label for="warehouse_id">Bodega</label>
            @if($isAdmin && !$isFuncionario)
                <select name="warehouse_id" id="warehouse_id" class="ei-select">
                    <option value="">Todas las bodegas</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" {{ $selectedWarehouseId == $warehouse->id ? 'selected' : '' }}>{{ $warehouse->nombre }}</option>
                    @endforeach
                </select>
            @elseif($user->isCliente() && $warehouses->count() > 1)
                <select name="warehouse_id" id="warehouse_id" class="ei-select">
                    <option value="">Todas mis bodegas</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" {{ $selectedWarehouseId == $warehouse->id ? 'selected' : '' }}>{{ $warehouse->nombre }}</option>
                    @endforeach
                </select>
            @else
                <div class="ei-input" style="display:flex; align-items:center; background:var(--ei-neutral-soft);">
                    @if($isFuncionario)
                        Pablo Rojas
                    @elseif($user->isCliente() && $warehouses->count() == 1)
                        {{ $warehouses->first()->nombre }}
                    @else
                        {{ $user->almacen->nombre ?? 'N/A' }}
                    @endif
                </div>
                <input type="hidden" name="warehouse_id" value="{{ $isFuncionario ? 1 : ($user->isCliente() && $warehouses->count() == 1 ? $warehouses->first()->id : $user->almacen_id) }}">
            @endif
        </div>

        <div class="ei-field" style="max-width:170px;">
            <label for="date_from">Desde</label>
            <input type="date" name="date_from" id="date_from" class="ei-input" value="{{ $dateFrom }}">
        </div>
        <div class="ei-field" style="max-width:170px;">
            <label for="date_to">Hasta</label>
            <input type="date" name="date_to" id="date_to" class="ei-input" value="{{ $dateTo }}">
        </div>
        <div class="ei-toolbar-actions">
            <button type="submit" class="ei-btn ei-btn-primary"><i class="bi bi-funnel"></i> Filtrar</button>
            @if($hasFilters)
                <a href="{{ route('traceability.index') }}" class="ei-btn ei-btn-ghost">Limpiar</a>
            @endif
        </div>
    </form>

    <div class="ei-card">
        <div class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:420px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" class="ei-input" placeholder="Buscar en esta página" data-ei-filter="#traceability-table">
                </div>
            </div>
        </div>

        <div class="ei-table-wrap">
            <table class="ei-table" id="traceability-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Movimiento</th>
                        <th>Producto</th>
                        <th class="ei-num">Cajas</th>
                        <th class="ei-num">Láminas</th>
                        <th>Bodega</th>
                        <th>Referencia</th>
                        <th>Observación</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($movements as $movement)
                        <tr>
                            <td class="ei-nowrap">
                                <div>{{ $movement['date']->format('d/m/Y') }}</div>
                                <div class="ei-cell-sub">{{ $movement['date']->format('H:i') }}</div>
                            </td>
                            <td>
                                <span class="ei-badge {{ $movement['type'] === 'entrada' ? 'ei-badge-success' : 'ei-badge-danger' }}">
                                    <i class="bi {{ $movement['type'] === 'entrada' ? 'bi-arrow-down-left' : 'bi-arrow-up-right' }}"></i>
                                    {{ $movement['type_label'] }}
                                </span>
                            </td>
                            <td>
                                <div class="ei-cell-main">{{ $movement['product_name'] }}</div>
                                <div class="ei-cell-sub">{{ $movement['product_code'] }}{{ !empty($movement['product_medidas']) ? ' · ' . $movement['product_medidas'] : '' }}</div>
                            </td>
                            <td class="ei-num">{{ isset($movement['boxes']) && $movement['boxes'] !== null ? number_format($movement['boxes'], 0, ',', '.') : '—' }}</td>
                            <td class="ei-num" style="font-weight:600; color: {{ $movement['quantity'] > 0 ? 'var(--ei-success)' : 'var(--ei-danger)' }};">
                                {{ $movement['quantity'] > 0 ? '+' : '' }}{{ number_format($movement['quantity'], 0, ',', '.') }}
                            </td>
                            <td>
                                <div>{{ $movement['warehouse_name'] }}</div>
                                @if(!empty($movement['destination_warehouse']))
                                    <div class="ei-cell-sub"><i class="bi bi-arrow-right"></i> {{ $movement['destination_warehouse'] }}</div>
                                @endif
                            </td>
                            <td class="ei-nowrap">
                                <div class="ei-cell-main">{{ $movement['reference'] }}</div>
                                <div class="ei-cell-sub">{{ $movement['reference_type'] }}</div>
                            </td>
                            <td style="max-width:240px;">{{ $movement['note'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="ei-empty">
                                <i class="bi bi-diagram-3"></i>
                                @if($hasFilters)
                                    No se encontraron movimientos con los filtros seleccionados.
                                @else
                                    Aún no hay movimientos. Las entradas, transferencias y salidas aparecerán aquí.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="ei-table-footer">
            <span>
                @if($movements->total() > $movements->perPage())
                    Mostrando {{ $movements->firstItem() }}–{{ $movements->lastItem() }} de {{ $movements->total() }} movimientos
                @else
                    {{ $movements->total() }} movimiento(s)
                @endif
            </span>
            {!! $movements->appends(request()->query())->links() !!}
        </div>
    </div>
</div>
@endsection
