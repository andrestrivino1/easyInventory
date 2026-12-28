@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php
    $money = fn ($v) => '$ ' . number_format((int) $v, 0, ',', '.');
    $perMil = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
@endphp

<div class="ei-page" style="max-width:1400px;">
    <x-page-header title="Fletes por facturar"
        subtitle="Viajes con manifiesto y su factura en Siigo. Marque los manifiestos que ya facturó; una factura puede llevar varios." />

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="ei-card" style="margin-bottom:16px;">
        <div class="ei-stats">
            <div class="ei-stat ei-stat-highlight"><div class="ei-stat-label">Manifiestos por facturar</div><div class="ei-stat-value">{{ $resumen['pendientes'] }}</div></div>
            <div class="ei-stat"><div class="ei-stat-label">Valor de fletes por facturar</div><div class="ei-stat-value">{{ $money($resumen['valor_pendiente']) }}</div></div>
            <div class="ei-stat"><div class="ei-stat-label">Viajes sin número de manifiesto</div><div class="ei-stat-value">{{ $resumen['sin_manifiesto'] }}</div></div>
        </div>
        @if($resumen['sin_manifiesto'] > 0)
            <div class="ei-cell-sub" style="padding:8px 16px; border-top:1px solid var(--ei-border);">
                <i class="bi bi-exclamation-triangle text-warning"></i>
                Hay {{ $resumen['sin_manifiesto'] }} viaje(s) en estas fechas sin número de manifiesto (vacío o "NO APLICA"): no aparecen aquí hasta que se les ponga en Liquidación de Viajes.
            </div>
        @endif
    </div>

    <div class="ei-card">
        <form method="GET" class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border); flex-wrap:wrap;">
            <div class="ei-field">
                <select name="estado" class="ei-select" onchange="this.form.submit()">
                    <option value="pendientes" {{ $estado === 'pendientes' ? 'selected' : '' }}>Por facturar</option>
                    <option value="facturadas" {{ $estado === 'facturadas' ? 'selected' : '' }}>Facturados</option>
                    <option value="todas" {{ $estado === 'todas' ? 'selected' : '' }}>Todos</option>
                </select>
            </div>
            <div class="ei-field ei-grow" style="max-width:340px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" name="q" class="ei-input" placeholder="Manifiesto, transportadora, placa o factura" value="{{ $q }}">
                </div>
            </div>
            <div class="ei-field"><input type="date" name="desde" class="ei-input" value="{{ $desde }}" title="Viajes desde"></div>
            <div class="ei-field"><input type="date" name="hasta" class="ei-input" value="{{ $hasta }}" title="Viajes hasta"></div>
            <div class="ei-toolbar-actions"><button type="submit" class="ei-btn ei-btn-secondary">Buscar</button></div>
        </form>

        <div class="ei-table-wrap">
            <table class="ei-table">
                <thead>
                    <tr>
                        <th style="width:32px;">
                            @if($estado !== 'facturadas')
                                <input type="checkbox" id="checkAll" title="Seleccionar todos">
                            @endif
                        </th>
                        <th>Fecha viaje</th>
                        <th>Manifiesto</th>
                        <th>Transportadora / ruta</th>
                        <th>Placa / conductor</th>
                        <th class="text-end">Flete</th>
                        <th class="text-end">Retefuente 1 %</th>
                        <th class="text-end">ReteICA (por mil)</th>
                        <th class="text-end">Total a pagar</th>
                        <th>Factura Siigo</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($fletes as $flete)
                        <tr>
                            <td>
                                @unless($flete->isFacturada())
                                    <input type="checkbox" class="flete-check" name="ids[]" value="{{ $flete->id }}" form="facturarForm"
                                        data-flete="{{ $flete->valor_flete }}" data-mfto="{{ $flete->numero_mfto }}">
                                @endunless
                            </td>
                            <td class="ei-nowrap">{{ $flete->fecha_inicio?->format('d/m/Y') }}</td>
                            <td class="ei-nowrap">
                                <span class="ei-cell-main">{{ $flete->numero_mfto }}</span>
                                @if($flete->hasManifiesto())
                                    <a href="{{ route('fletes.manifiesto', $flete) }}" target="_blank" title="Ver PDF del manifiesto"><i class="bi bi-file-earmark-pdf"></i></a>
                                @endif
                                @if($flete->isBorrador())
                                    <div class="ei-cell-sub">Liquidación en borrador</div>
                                @endif
                            </td>
                            <td>{{ $flete->transportadora }}<div class="ei-cell-sub">{{ $flete->route->name ?? '' }}</div></td>
                            <td>{{ $flete->vehicle_plate }}<div class="ei-cell-sub">{{ $flete->driver->name ?? '—' }}</div></td>
                            <td class="text-end ei-nowrap">{{ $money($flete->valor_flete) }}</td>
                            <td class="text-end ei-nowrap">{{ $money($flete->retefuente()) }}</td>
                            <td class="text-end ei-nowrap">
                                @if($flete->isFacturada())
                                    {{ $perMil($flete->reteica_por_mil) }} ‰
                                @else
                                    <form method="POST" action="{{ route('fletes.reteica', $flete) }}" class="d-inline-flex align-items-center gap-1">
                                        @csrf
                                        <input type="number" name="reteica_por_mil" value="{{ $perMil($flete->reteica_por_mil) }}" step="0.01" min="0" max="20"
                                            class="ei-input" style="width:72px; text-align:right;" title="ReteICA como lo trae el manifiesto"
                                            onchange="this.form.submit()">
                                        <span>‰</span>
                                    </form>
                                @endif
                                <div class="ei-cell-sub">{{ $money($flete->reteica()) }}</div>
                            </td>
                            <td class="text-end ei-nowrap ei-cell-main">{{ $money($flete->totalAPagar()) }}</td>
                            <td class="ei-nowrap">
                                @if($flete->isFacturada())
                                    <span class="ei-badge ei-badge-success">{{ $flete->factura_numero }}</span>
                                    <div class="ei-cell-sub">{{ $flete->facturada_at?->format('d/m/Y') }} · {{ $flete->facturador->nombre_completo ?? '' }}</div>
                                    <form method="POST" action="{{ route('fletes.desmarcar', $flete) }}"
                                        onsubmit="return confirm('¿Quitar la factura {{ $flete->factura_numero }} del manifiesto {{ $flete->numero_mfto }}?');">
                                        @csrf
                                        <button type="submit" class="ei-btn ei-btn-ghost ei-btn-sm" style="padding:0;">Quitar factura</button>
                                    </form>
                                @else
                                    <span class="ei-badge ei-badge-warning">Por facturar</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="ei-empty"><i class="bi bi-receipt-cutoff"></i>
                            {{ $estado === 'pendientes' ? 'No hay manifiestos por facturar en estas fechas.' : 'No hay viajes con estos filtros.' }}
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="ei-table-footer">
            <span>{{ $fletes->total() }} manifiesto(s)</span>
            {{ $fletes->links() }}
        </div>
    </div>

    @if($estado !== 'facturadas')
        <form method="POST" action="{{ route('fletes.facturar') }}" id="facturarForm" class="ei-card"
            style="position:sticky; bottom:12px; margin-top:16px; padding:12px 16px; display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end;">
            @csrf
            <div style="flex:1; min-width:220px;">
                <div class="ei-cell-main" id="selInfo">Seleccione los manifiestos que van en la factura.</div>
                <div class="ei-cell-sub" id="selObs"></div>
            </div>
            <div class="ei-field">
                <label class="ei-cell-sub d-block">N.º factura Siigo</label>
                <input type="text" name="factura_numero" class="ei-input" placeholder="FV-2-511" maxlength="30" required value="{{ old('factura_numero') }}">
            </div>
            <div class="ei-field">
                <label class="ei-cell-sub d-block">Fecha de la factura</label>
                <input type="date" name="facturada_at" class="ei-input" required max="{{ now()->toDateString() }}" value="{{ old('facturada_at', now()->toDateString()) }}">
            </div>
            <button type="submit" class="ei-btn ei-btn-primary" id="btnFacturar" disabled><i class="bi bi-check2-circle"></i> Marcar como facturado</button>
        </form>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const checks = () => Array.from(document.querySelectorAll('.flete-check'));
    const all = document.getElementById('checkAll');
    const info = document.getElementById('selInfo');
    const obs = document.getElementById('selObs');
    const btn = document.getElementById('btnFacturar');
    if (!info) return;
    const fmt = n => '$ ' + n.toLocaleString('es-CO');
    function refresh() {
        const sel = checks().filter(c => c.checked);
        btn.disabled = sel.length === 0;
        if (!sel.length) { info.textContent = 'Seleccione los manifiestos que van en la factura.'; obs.textContent = ''; return; }
        const total = sel.reduce((s, c) => s + parseInt(c.dataset.flete || 0, 10), 0);
        info.textContent = sel.length + ' manifiesto(s) seleccionado(s) · flete ' + fmt(total);
        obs.textContent = 'Para observaciones en Siigo: MANIFIESTO - ' + sel.map(c => c.dataset.mfto).join(', ');
    }
    checks().forEach(c => c.addEventListener('change', refresh));
    if (all) all.addEventListener('change', () => { checks().forEach(c => c.checked = all.checked); refresh(); });
    refresh();
});
</script>
@endsection
