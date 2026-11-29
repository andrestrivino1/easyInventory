<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Remisión {{ $remission->code }}</title>
<style>
    @page { margin: 34px 38px 40px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #111; }
    table { border-collapse: collapse; width: 100%; }
    .box td, .box th { border: 1px solid #9ca3af; padding: 3px 6px; }
    .label { font-weight: bold; width: 70px; }
    .head-company { text-align: center; font-size: 8px; line-height: 1.35; }
    .head-company strong { font-size: 8.5px; }
    .doc-box { border: 1px solid #9ca3af; text-align: center; padding: 10px 6px; font-size: 11px; }
    .doc-box strong { font-size: 10.5px; }
    .items th { border: 1px solid #9ca3af; padding: 6px 5px; font-size: 8px; }
    .items td { border-left: 1px solid #9ca3af; border-right: 1px solid #9ca3af; padding: 5px 5px; vertical-align: top; }
    .items tr.line td { border-bottom: 1px solid #9ca3af; }
    .items tr.filler td { border-bottom: 1px solid #9ca3af; }
    .num { text-align: right; white-space: nowrap; }
    .totals td { border: 1px solid #9ca3af; padding: 6px 8px; }
    .annulled { position: fixed; top: 330px; left: 0; right: 0; text-align: center; font-size: 90px; color: rgba(185, 28, 28, .18); transform: rotate(-30deg); font-weight: bold; }
    .footer { position: fixed; bottom: -22px; right: 0; font-size: 8px; }
</style>
</head>
<body>
@if($remission->isAnnulled())<div class="annulled">ANULADA</div>@endif

{{-- Encabezado: logo, datos de la empresa y número --}}
<table>
    <tr>
        <td style="width:34%; vertical-align:middle;">
            @if($logo)<img src="{{ $logo }}" alt="{{ $company['name'] }}" style="width:190px;">@else<strong style="font-size:14px;">{{ $company['name'] }}</strong>@endif
        </td>
        <td style="width:32%; vertical-align:bottom;" class="head-company">
            <strong>{{ $company['name'] }}</strong><br>
            NIT {{ $company['nit'] }}<br>
            {{ $company['address'] }}<br>
            Tel: {{ $company['phone'] }}<br>
            {{ $company['city'] }}<br>
            <span style="color:#1d4ed8; text-decoration:underline;">{{ $company['email'] }}</span>
        </td>
        <td style="width:34%; vertical-align:top; padding-left:24px;">
            <div class="doc-box">Remisión<br><strong>No. {{ $remission->code }}</strong></div>
        </td>
    </tr>
</table>

{{-- Cliente y datos de elaboración --}}
<table style="margin-top:18px;">
    <tr>
        <td style="width:66%; vertical-align:top; padding-right:12px;">
            <table class="box">
                <tr><td class="label">Señores</td><td colspan="3">{{ $remission->customer_name }}</td></tr>
                <tr><td class="label">NIT</td><td>{{ $remission->customer_nit }}</td><td class="label">Teléfono</td><td>{{ $remission->customer_phone }}</td></tr>
                <tr><td class="label">Dirección</td><td>{{ $remission->customer_address }}</td><td class="label">Ciudad</td><td>{{ $remission->customer_city }}</td></tr>
            </table>
        </td>
        <td style="width:34%; vertical-align:top;">
            <table class="box">
                <tr><td class="label">Fecha Elaboración</td><td style="text-align:center;">{{ $remission->issued_on->format('d/m/Y') }}</td></tr>
                <tr><td class="label">Vendedor</td><td>{{ $remission->seller_name }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- Productos --}}
@php $filler = max(40, 440 - $remission->items->count() * 26); @endphp
<table class="items" style="margin-top:6px;">
    <thead>
        <tr>
            <th style="width:26px;">Ítem</th>
            <th>Descripción</th>
            <th style="width:90px;">Producto</th>
            <th style="width:90px;">Cantidad</th>
            <th style="width:150px;">Vr. Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach($remission->items as $item)
            <tr class="line">
                <td style="text-align:center;">{{ $item->position }}</td>
                <td>{{ $item->description }}</td>
                <td>{{ $item->product_code }}</td>
                <td class="num">{{ number_format($item->quantity, 2, ',', '.') }}</td>
                <td class="num">{{ \App\Models\Remission::money($item->total) }}</td>
            </tr>
        @endforeach
        <tr class="filler"><td style="height:{{ $filler }}px;"></td><td></td><td></td><td></td><td></td></tr>
    </tbody>
</table>

{{-- Observaciones (reglamentarias, siempre) y totales --}}
<table style="margin-top:22px;">
    <tr>
        <td style="width:62%; vertical-align:top; padding-right:16px;">
            <div style="font-weight:bold; font-size:10px; margin-bottom:10px;">Observaciones:</div>
            <div style="padding-left:8px; line-height:1.4;">
                @foreach($observations as $line){{ $line }}<br>@endforeach
                @if($remission->notes)<div style="margin-top:6px;">{!! nl2br(e($remission->notes)) !!}</div>@endif
            </div>
        </td>
        <td style="width:38%; vertical-align:top;">
            <table class="totals">
                <tr><td style="font-weight:bold;">Total Bruto</td><td class="num" style="font-size:10px;">{{ \App\Models\Remission::money($remission->total) }}</td></tr>
                <tr><td style="font-weight:bold;">Total a Pagar</td><td class="num" style="font-size:10px;">{{ \App\Models\Remission::money($remission->total) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- Firmas --}}
<table style="margin-top:90px;">
    <tr>
        <td style="width:50%; padding-left:30px;">Entregado<br>&nbsp;&nbsp;&nbsp;&nbsp;por: ____________________________</td>
        <td style="width:50%; padding-left:30px;">Recibido<br>&nbsp;&nbsp;&nbsp;&nbsp;por: ____________________________</td>
    </tr>
</table>

<div class="footer">1/1</div>
</body>
</html>
