<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Liquidación de importación {{ $import->do_code }}</title>
    <style>
        @page { margin: 24px 28px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #222; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { border: 1px solid #555; padding: 3px 5px; vertical-align: top; }
        th { background: #dbe7f5; text-align: left; }
        .num { text-align: right; white-space: nowrap; }
        .final { font-weight: bold; background: #e8f5e9; }
        .layout > tbody > tr > td, .layout > tr > td { border: none; padding: 0 4px 0 0; width: 50%; }
        .sign td { border: none; text-align: center; padding-top: 38px; }
        .line { border-top: 1px solid #000; margin: 0 40px; padding-top: 3px; }
    </style>
</head>
<body>
@php
    $cop = fn ($v) => $v === null ? '—' : '$ ' . number_format($v, 0, ',', '.');
    $usd = fn ($v) => number_format($v, 2, ',', '.');
    $results = collect($result['containers'])->flatMap(fn ($c) => $c['items'])->keyBy('id');
    $incoterm = $liquidation->incoterm;
    $items = $rows->flatMap(fn ($row) => $row['items']->map(fn ($item) => ['item' => $item, 'container' => $row['container']]));
@endphp

<table>
    <tr>
        <td rowspan="2" style="width:28%; text-align:center; vertical-align:middle;">
            @if(is_file(public_path('logo-pdf.jpg')))
                <img src="data:image/jpeg;base64,{{ base64_encode(file_get_contents(public_path('logo-pdf.jpg'))) }}" alt="VIDRIOS J&P S.A.S." style="width:190px;">
            @else
                <strong style="font-size:13px;">VIDRIOS JYP SAS</strong><br>NIT 901.701.161-4
            @endif
        </td>
        <th colspan="4" style="text-align:center; font-size:12px;">{{ ($preliminary ?? false) ? 'FORMATO PRE-LIQUIDACIÓN IMPORTACIÓN' : 'FORMATO LIQUIDACION IMPORTACION' }}<br><span style="font-size:10px;">{{ mb_strtoupper($liquidation->title) }}</span></th>
    </tr>
    <tr>
        <td>BODEGA<br><strong>{{ $import->reception_yard ?: ($liquidation->warehouse_label ?: '-') }}</strong></td>
        <td>DO<br><strong>{{ $import->do_code }}</strong></td>
        <td>FECHA<br><strong>{{ optional($liquidation->liquidation_date)->format('d/m/Y') ?: '-' }}</strong></td>
        <td>ELABORÓ<br><strong>{{ $liquidation->preparedBy->nombre_completo ?? $liquidation->preparedBy->name ?? '-' }}</strong></td>
    </tr>
</table>

@if($preliminary ?? false)
    <p style="color:#b45309; font-weight:bold;">PRE-LIQUIDACIÓN: valores preliminares, pendientes de confirmar con los precios y gastos reales.</p>
@endif
@if($changed)
    <p style="color:#b00;">La importación cambió desde la última liquidación guardada; los valores usan las cantidades actuales.</p>
@endif

<table>
    <thead>
        <tr><th>MATERIAL</th><th>LÁMINAS</th><th>METROS</th><th>FOB (USD)</th><th>TOTAL</th><th>VALOR FINAL LÁMINA</th><th>CONTENEDOR</th></tr>
    </thead>
    <tbody>
        @foreach($items as ['item' => $item, 'container' => $container])
                <tr>
                    <td>{{ $item->product->nombre ?? '-' }} {{ $item->product->medidas ?? '' }}</td>
                    <td class="num">{{ $item->total_sheets }}</td>
                    <td class="num">{{ $item->currentSquareMeters() === null ? '—' : number_format($item->currentSquareMeters(), 2, ',', '.') }}</td>
                    <td class="num">{{ $usd($item->fob_usd) }}</td>
                    <td class="num">{{ $cop($results[$item->id]['total']) }}</td>
                    <td class="num final">{{ $cop($results[$item->id]['final_per_sheet']) }}</td>
                    <td>{{ $container->label }} ({{ $container->fraction_label }})</td>
                </tr>
        @endforeach
        <tr>
            <th>TOTAL</th>
            <th class="num">{{ $result['totals']['sheets'] }}</th>
            <th class="num">{{ number_format($items->sum(fn ($row) => $row['item']->currentSquareMeters()), 2, ',', '.') }}</th>
            <th class="num">{{ $usd($result['totals']['fob']) }}</th>
            <th class="num">{{ $cop($result['totals']['total']) }}</th>
            <th></th><th></th>
        </tr>
    </tbody>
</table>

<table class="layout">
    <tr>
        <td>
            <table>
                <tr><th>PROVEEDOR</th><td>{{ $import->user->nombre_completo ?? $import->user->email ?? '-' }}</td></tr>
                @if($liquidation->subheading)
                    <tr><th>SUBPARTIDA</th><td>{{ $liquidation->subheading }}</td></tr>
                @endif
                <tr><th>NEGOCIACIÓN</th><td>{{ $incoterm }}</td></tr>
                <tr><th>FOB (USD)</th><td class="num">{{ $usd($result['totals']['fob']) }}</td></tr>
                @if($incoterm === 'FOB')
                    <tr><th>FLETE (USD)</th><td class="num">{{ $usd($result['totals']['freight']) }}</td></tr>
                @endif
                @if($incoterm !== 'CIF')
                    <tr><th>SEGURO (USD)</th><td class="num">{{ $usd($result['totals']['insurance']) }}</td></tr>
                @endif
                <tr><th>TRM MERCANCÍA</th><td class="num">{{ $usd($liquidation->trm) }}</td></tr>
                @if($incoterm === 'FOB')
                    <tr><th>TRM FLETE</th><td class="num">{{ $usd($liquidation->freight_trm ?: $liquidation->trm) }}</td></tr>
                @endif
                <tr><th>PESOS</th><td class="num">{{ $cop($result['totals']['merchandise']) }}</td></tr>
                <tr><th>BL</th><td>{{ $import->bl_number ?: '-' }}</td></tr>
                <tr><th>CONTENEDORES</th><td>{{ $rows->map(fn ($row) => $row['container']->label . ' (' . $row['container']->fraction_label . ')')->implode(', ') }}</td></tr>
            </table>
        </td>
        <td>
            <table>
                @php
                    $split = count($import->liquidationNumbers()) > 1;
                    $share = $liquidation->costShare($import);
                    $doEquivalent = \App\Models\ImportLiquidation::doEquivalent($import);
                    $eqText = fn ($v) => rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
                @endphp
                @if($split)
                    <tr><th>GASTOS DE NACIONALIZACIÓN</th><th>TOTAL DO</th><th>ESTA LIQ.</th></tr>
                @else
                    <tr><th colspan="2">GASTOS DE NACIONALIZACIÓN</th></tr>
                @endif
                @foreach(\App\Models\ImportLiquidation::COST_FIELDS as $field => $label)
                    @php $shared = in_array($field, \App\Models\ImportLiquidation::SHARED_COST_FIELDS, true); @endphp
                    <tr><td>{{ $label }}</td><td class="num">{{ $cop($liquidation->{$field}) }}</td>
                        @if($split)<td class="num">{{ $cop((float) $liquidation->{$field} * ($shared ? $share : 1)) }}</td>@endif
                    </tr>
                @endforeach
                @if($split)
                    <tr><td colspan="3" style="font-size:9px;">Gastos del DO repartidos por contenedores: a esta liquidación le tocan {{ $eqText($result['equivalent_containers']) }} de {{ $eqText($doEquivalent) }} ({{ $eqText($share * 100) }} %). Impuestos: de esta subpartida.</td></tr>
                @endif
                <tr><th>TOTAL</th><th class="num" @if($split) colspan="2" @endif>{{ $cop($result['costs']) }}</th></tr>
                <tr><td>CONTENEDORES EQUIVALENTES</td><td class="num" @if($split) colspan="2" @endif>{{ $eqText($result['equivalent_containers']) }}</td></tr>
                <tr><td>POR CONTENEDOR</td><td class="num" @if($split) colspan="2" @endif>{{ $cop($result['cost_per_container']) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table>
    <tr><th>MATERIAL</th><th>CONTENEDOR</th><th>VALOR FINAL LÁMINA</th></tr>
    @foreach($items as ['item' => $item, 'container' => $container])
        <tr>
            <td>{{ $item->product->nombre ?? '-' }} {{ $item->product->medidas ?? '' }}</td>
            <td>{{ $container->label }}</td>
            <td class="num final">{{ $cop($results[$item->id]['final_per_sheet']) }}</td>
        </tr>
    @endforeach
</table>

@if($liquidation->notes)
    <p><strong>Notas:</strong> {{ $liquidation->notes }}</p>
@endif

@if($liquidation->attachments->isNotEmpty())
    <table>
        <tr><th colspan="3">SOPORTES DE PAGO</th></tr>
        <tr><th>CONCEPTO</th><th>ARCHIVO</th><th>SUBIDO</th></tr>
        @foreach($liquidation->attachments as $file)
            <tr>
                <td>{{ $file->concept_label }}</td>
                <td>{{ $file->original_name }}</td>
                <td>{{ $file->created_at->format('d/m/Y') }} · {{ optional($file->uploadedBy)->nombre_completo ?: optional($file->uploadedBy)->name }}</td>
            </tr>
        @endforeach
    </table>
@endif

<table class="sign">
    <tr>
        <td><div class="line">PRESENTACIÓN</div></td>
        <td><div class="line">RECEPCIÓN</div></td>
    </tr>
</table>
</body>
</html>
