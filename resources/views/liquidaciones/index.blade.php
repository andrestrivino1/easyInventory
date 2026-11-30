@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

@php
    $estados = [
        'borrador' => ['Borrador', 'neutral'],
        'cerrada' => ['Cerrada', 'success'],
        'anulada' => ['Anulada', 'danger'],
    ];
    $money = fn ($v) => number_format($v ?? 0, 0, ',', '.');
    $hasFilters = collect($filters ?? [])->except('estado')->filter()->isNotEmpty()
        || (($filters['estado'] ?? 'all') !== 'all');
@endphp

<div class="ei-page">
    <x-page-header title="Liquidación de viajes" subtitle="Fletes, gastos, peajes y ganancia de cada viaje.">
        @can('viewAny', App\Models\LiquidacionRoute::class)
            <a href="{{ route('liquidaciones.routes.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-signpost-split"></i> Rutas</a>
        @endcan
        @can('liquidaciones.gastos.access')
            <a href="{{ route('liquidaciones.gastos.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-cash-stack"></i> Gastos mensuales</a>
        @endcan
        <a href="{{ route('liquidaciones.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Nueva liquidación</a>
    </x-page-header>

    {{-- Filtros --}}
    <form method="GET" class="ei-card ei-toolbar">
        <div class="ei-field" style="max-width:160px;">
            <label for="f-desde">Desde</label>
            <input type="date" id="f-desde" name="fecha_desde" class="ei-input" value="{{ $filters['fecha_desde'] ?? '' }}">
        </div>
        <div class="ei-field" style="max-width:160px;">
            <label for="f-hasta">Hasta</label>
            <input type="date" id="f-hasta" name="fecha_hasta" class="ei-input" value="{{ $filters['fecha_hasta'] ?? '' }}">
        </div>
        <div class="ei-field" style="max-width:130px;">
            <label for="f-placa">Placa</label>
            <input type="text" id="f-placa" name="placa" class="ei-input text-uppercase" value="{{ $filters['placa'] ?? '' }}" placeholder="ABC123">
        </div>
        <div class="ei-field">
            <label for="f-driver">Conductor</label>
            <select id="f-driver" name="driver_id" class="ei-select">
                <option value="">Todos</option>
                @foreach ($drivers as $d)
                    <option value="{{ $d->id }}" {{ ($filters['driver_id'] ?? null) == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="ei-field">
            <label for="f-route">Ruta</label>
            <select id="f-route" name="route_id" class="ei-select">
                <option value="">Todas</option>
                @foreach ($routes as $r)
                    <option value="{{ $r->id }}" {{ ($filters['route_id'] ?? null) == $r->id ? 'selected' : '' }}>{{ $r->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="ei-field">
            <label for="f-transporte">Transporte</label>
            <input type="text" id="f-transporte" name="transportadora" class="ei-input" value="{{ $filters['transportadora'] ?? '' }}" placeholder="Empresa">
        </div>
        <div class="ei-field" style="max-width:160px;">
            <label for="f-estado">Estado</label>
            <select id="f-estado" name="estado" class="ei-select">
                <option value="all">Todos</option>
                <option value="borrador" {{ ($filters['estado'] ?? null) === 'borrador' ? 'selected' : '' }}>Borrador</option>
                <option value="cerrada" {{ ($filters['estado'] ?? null) === 'cerrada' ? 'selected' : '' }}>Cerrada</option>
                <option value="anulada" {{ ($filters['estado'] ?? null) === 'anulada' ? 'selected' : '' }}>Anulada</option>
            </select>
        </div>
        <label class="d-flex align-items-center gap-2" style="font-size:13px; margin:0 0 9px; white-space:nowrap;">
            <input type="checkbox" class="form-check-input" style="margin:0;" name="agrupar_por_mes" value="1" {{ request()->boolean('agrupar_por_mes') ? 'checked' : '' }}>
            Consolidado por mes
        </label>
        <div class="ei-toolbar-actions">
            <button type="submit" class="ei-btn ei-btn-primary"><i class="bi bi-funnel"></i> Filtrar</button>
            @if($hasFilters || request()->boolean('agrupar_por_mes'))
                <a href="{{ route('liquidaciones.index') }}" class="ei-btn ei-btn-ghost">Limpiar</a>
            @endif
        </div>
    </form>

    {{-- Consolidado del periodo --}}
    @include('liquidaciones.partials._consolidado-panel', ['c' => $consolidado, 'title' => 'Consolidado del periodo (sin anuladas)'])

    {{-- Consolidado por mes --}}
    @if ($consolidadoMensual && $consolidadoMensual->count() > 0)
        <h2 class="ei-card-title" style="margin:20px 0 10px; font-size:15px !important;">Desglose por mes</h2>
        @foreach ($consolidadoMensual as $mes)
            @include('liquidaciones.partials._consolidado-panel', ['c' => $mes, 'title' => 'Mes ' . $mes['periodo']])
        @endforeach
    @endif

    {{-- Listado --}}
    <div class="ei-card">
        <div class="ei-table-wrap">
            <table class="ei-table" id="liquidaciones-table">
                <thead>
                    <tr>
                        <th>Viaje</th>
                        <th>Ruta</th>
                        <th>Conductor</th>
                        <th>Fechas</th>
                        <th class="ei-num">Gastos</th>
                        <th class="ei-num">Peajes</th>
                        <th class="ei-num">Saldo</th>
                        <th class="ei-num">Ganancia</th>
                        <th>A favor</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($liquidaciones as $liq)
                        @php [$estadoLabel, $estadoTone] = $estados[$liq->estado] ?? [ucfirst($liq->estado), 'neutral']; @endphp
                        <tr style="{{ $liq->estado === 'anulada' ? 'opacity:.6;' : '' }}">
                            <td class="ei-nowrap">
                                <a href="{{ route('liquidaciones.show', $liq) }}" class="ei-cell-main" style="text-decoration:none;">{{ $liq->vehicle_plate }}</a>
                                <div><span class="ei-badge ei-badge-{{ $estadoTone }}">{{ $estadoLabel }}</span></div>
                            </td>
                            <td class="ei-wide-cell" style="min-width:200px;">
                                <div>{{ $liq->route->name ?? '—' }}</div>
                                <div class="ei-cell-sub">{{ $liq->transportadora }}</div>
                            </td>
                            <td>{{ $liq->driver->name ?? '—' }}</td>
                            <td class="ei-nowrap">
                                <div>{{ $liq->fecha_inicio?->format('d/m/Y') }}</div>
                                <div class="ei-cell-sub">a {{ $liq->fecha_fin?->format('d/m/Y') }}</div>
                            </td>
                            {{-- "Gastos" = igual que "Sumatoria de gastos" del detalle: operativos + descuento + peaje que paga el conductor --}}
                            <td class="ei-num">{{ $money($liq->sumatoria_gastos_operativos + $liq->descuentos + $liq->sumatoria_peajes_conductor) }}</td>
                            <td class="ei-num">{{ $money($liq->sumatoria_peajes) }}</td>
                            <td class="ei-num" style="font-weight:600; color: {{ $liq->saldo_viaje >= 0 ? 'var(--ei-success)' : 'var(--ei-danger)' }};">{{ $money($liq->saldo_viaje) }}</td>
                            <td class="ei-num" style="font-weight:600; color: {{ $liq->ganancia_viaje >= 0 ? 'var(--ei-success)' : 'var(--ei-danger)' }};">{{ $money($liq->ganancia_viaje) }}</td>
                            <td><span class="ei-badge ei-badge-{{ strtolower($liq->a_favor_de) === 'empresa' ? 'primary' : 'warning' }}">{{ ucfirst(strtolower($liq->a_favor_de)) }}</span></td>
                            <td>
                                <div class="ei-actions">
                                    <a href="{{ route('liquidaciones.show', $liq) }}" class="ei-icon-btn" title="Ver detalle"><i class="bi bi-eye"></i></a>
                                    <a href="{{ route('liquidaciones.pdf', $liq) }}" target="_blank" class="ei-icon-btn" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="ei-empty"><i class="bi bi-truck"></i>No hay liquidaciones que coincidan con los filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="ei-table-footer">
            <span>{{ $liquidaciones->total() }} liquidación(es)</span>
            {{ $liquidaciones->appends(request()->query())->links() }}
        </div>
    </div>
</div>
@endsection
