@php
    $title = $title ?? 'Consolidado del periodo';
    $c = $c ?? $consolidado;
    $money = fn ($v) => number_format($v ?? 0, 0, ',', '.');
    $tone = fn ($v) => ($v ?? 0) >= 0 ? 'is-positive' : 'is-negative';
    $stats = [
        ['Flete', $money($c['sum_flete']), ''],
        ['Gastos operativos', $money($c['sum_gastos_operativos']), ''],
        ['Peajes', $money($c['sum_peajes']), ''],
        ['Gastos totales', $money($c['sum_gastos_totales']), ''],
        ['Anticipos', $money($c['sum_anticipos']), ''],
        ['Descuentos (empresa)', $money($c['sum_descuentos'] ?? 0), ($c['sum_descuentos'] ?? 0) > 0 ? 'is-negative' : ''],
        ['Saldo', $money($c['sum_saldo']), $tone($c['sum_saldo'])],
        ['Ganancia', $money($c['sum_ganancia']), $tone($c['sum_ganancia'])],
        ['Promedio ganancia/viaje', $money($c['avg_ganancia']), ''],
        ['Margen del periodo', $c['margen_pct'] . ' %', ''],
    ];
    if (isset($c['sum_gastos_mensuales'])) {
        $stats[] = ['Gastos mensuales', $money($c['sum_gastos_mensuales']), $c['sum_gastos_mensuales'] > 0 ? 'is-negative' : ''];
    }
@endphp
<div class="ei-card" style="margin-bottom:16px; overflow:hidden;">
    <div style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border-bottom:1px solid var(--ei-border);">
        <span class="ei-card-title" style="margin:0;">{{ $title }}</span>
        <span class="ei-badge ei-badge-primary">{{ $c['count'] }} viaje{{ $c['count'] === 1 ? '' : 's' }}</span>
    </div>
    <div class="ei-stats">
        @foreach($stats as [$label, $value, $class])
            <div class="ei-stat">
                <div class="ei-stat-label">{{ $label }}</div>
                <div class="ei-stat-value {{ $class }}">{{ $value }}</div>
            </div>
        @endforeach
    </div>
    @isset($c['utilidad_final'])
        <div class="ei-stat-highlight">
            <span class="ei-stat-label" style="font-size:13px;">UTILIDAD FINAL <span style="font-weight:400;">(ganancia &minus; gastos mensuales)</span></span>
            <span class="ei-stat-value {{ $tone($c['utilidad_final']) }}">{{ $money($c['utilidad_final']) }}</span>
        </div>
    @endisset
</div>
