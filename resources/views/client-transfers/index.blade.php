@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<style>
    .ct-pick { display:grid; grid-template-columns: 1fr 40px 1fr; gap:10px; align-items:end; }
    .ct-pick .ct-arrow { text-align:center; font-size:22px; color:var(--ei-text-soft); padding-bottom:6px; }
    .ct-pick label { display:block; font-size:12px; font-weight:600; color:var(--ei-text-soft); margin-bottom:4px; text-transform:uppercase; letter-spacing:.03em; }
    .ct-pick select { width:100%; }
    .ct-qty { display:flex; gap:6px; align-items:center; justify-content:flex-end; }
    .ct-qty input { width:80px; text-align:right; }
    .ct-row.is-set { background: rgba(25,135,84,.07); }
    .ct-total { font-size:14px; font-weight:600; }
    #ct-submit:disabled { opacity:.5; cursor:not-allowed; }
    .ct-badge { display:inline-block; font-size:11px; font-weight:600; padding:2px 8px; border-radius:10px; background:#eef2f5; color:#555; }
    .ct-badge.is-void { background:#fdecea; color:#b02a37; }
    .ct-items { margin:0; padding-left:16px; font-size:12.5px; }
    @media (max-width: 720px) { .ct-pick { grid-template-columns: 1fr; } .ct-pick .ct-arrow { transform: rotate(90deg); } }
</style>

<div class="ei-page" style="max-width:1080px;">
    <x-page-header title="Transferencia entre clientes"
        subtitle="Pase cajas de la bodega de un cliente a la de otro en Buenaventura. El cambio es inmediato: no lleva conductor ni confirmación de recibido.">
        <a href="{{ route('transfer-orders.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-arrow-left-right"></i> Transferencias</a>
    </x-page-header>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <form method="GET" action="{{ route('client-transfers.index') }}" id="ct-from-form"></form>

    <form method="POST" action="{{ route('client-transfers.store') }}" class="ei-card" style="padding:18px 20px; margin-bottom:16px;" id="ct-form">
        @csrf
        <div class="ct-pick">
            <div>
                <label for="ct-from">Sale de (cliente)</label>
                <select id="ct-from" name="from" form="ct-from-form" class="ei-input" onchange="this.form.submit()">
                    <option value="">Elija el cliente que entrega…</option>
                    @foreach($warehouses as $w)
                        <option value="{{ $w->id }}" {{ $from && $from->id === $w->id ? 'selected' : '' }}>{{ $w->nombre }}</option>
                    @endforeach
                </select>
                @if($from)
                    <input type="hidden" name="from_warehouse_id" value="{{ $from->id }}">
                @endif
            </div>
            <div class="ct-arrow"><i class="bi bi-arrow-right"></i></div>
            <div>
                <label for="ct-to">Pasa a (cliente)</label>
                <select id="ct-to" name="to_warehouse_id" class="ei-input" {{ $from ? '' : 'disabled' }} required>
                    <option value="">Elija el cliente que recibe…</option>
                    @foreach($warehouses as $w)
                        @continue($from && $from->id === $w->id)
                        <option value="{{ $w->id }}" {{ $toId === $w->id ? 'selected' : '' }}>{{ $w->nombre }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        @if(! $from)
            <p style="margin:16px 0 0; color:var(--ei-text-soft); font-size:13px;">Primero elija el cliente del que salen las cajas: aparecerá lo que tiene en su bodega.</p>
        @elseif($stock->isEmpty())
            <p style="margin:16px 0 0; color:var(--ei-text-soft); font-size:13px;">{{ $from->nombre }} no tiene cajas en su bodega.</p>
        @else
            <div class="ei-table-wrap" style="margin-top:16px;">
                <table class="ei-table">
                    <thead>
                        <tr>
                            <th>Contenedor</th>
                            <th>Referencia</th>
                            <th style="text-align:right;">Láminas x caja</th>
                            <th style="text-align:right;">Cajas que tiene</th>
                            <th style="text-align:right;">Cajas a pasar</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($stock as $i => $row)
                            <tr class="ct-row">
                                <td>
                                    <div class="ei-cell-main">{{ $row->reference }}</div>
                                    @if($row->note)<div class="ei-cell-sub">{{ $row->note }}</div>@endif
                                </td>
                                <td>
                                    <div class="ei-cell-main">{{ $row->product_name }}</div>
                                    @if($row->product_code)<div class="ei-cell-sub">{{ $row->product_code }}</div>@endif
                                </td>
                                <td style="text-align:right;">{{ rtrim(rtrim(number_format((float) $row->sheets_per_box, 2, ',', '.'), '0'), ',') }}</td>
                                <td style="text-align:right;">{{ (int) $row->boxes }}</td>
                                <td>
                                    <input type="hidden" name="lines[{{ $i }}][container_id]" value="{{ $row->container_id }}">
                                    <input type="hidden" name="lines[{{ $i }}][product_id]" value="{{ $row->product_id }}">
                                    <input type="hidden" name="lines[{{ $i }}][sheets_per_box]" value="{{ $row->sheets_per_box }}">
                                    <div class="ct-qty">
                                        <input type="number" class="ei-input ct-boxes" name="lines[{{ $i }}][boxes]" min="0" max="{{ (int) $row->boxes }}"
                                            value="{{ old('lines.' . $i . '.boxes') }}" placeholder="0">
                                        <button type="button" class="ei-btn ei-btn-secondary ct-all" data-max="{{ (int) $row->boxes }}" title="Pasar todas">Todo</button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div style="display:flex; gap:12px; align-items:flex-end; justify-content:space-between; flex-wrap:wrap; margin-top:14px;">
                <div style="flex:1; min-width:240px;">
                    <label for="ct-note" style="display:block; font-size:12px; font-weight:600; color:var(--ei-text-soft); margin-bottom:4px;">Nota (opcional)</label>
                    <input type="text" id="ct-note" name="note" class="ei-input" maxlength="255" value="{{ old('note') }}" placeholder="Ej.: venta a Pablo Rojas">
                </div>
                <div style="display:flex; gap:14px; align-items:center;">
                    <span class="ct-total">Total a pasar: <span id="ct-total">0</span> cajas</span>
                    <button type="submit" class="ei-btn ei-btn-primary" id="ct-submit" disabled><i class="bi bi-check2"></i> Transferir</button>
                </div>
            </div>
        @endif
    </form>

    <div class="ei-card" style="padding:16px 18px;">
        <h3 style="font-size:15px; font-weight:700; margin:0 0 10px;">Últimas transferencias entre clientes</h3>
        @if($history->isEmpty())
            <p style="margin:0; color:var(--ei-text-soft); font-size:13px;">Todavía no hay transferencias entre clientes.</p>
        @else
            <div class="ei-table-wrap">
                <table class="ei-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Fecha</th>
                            <th>De → A</th>
                            <th>Cajas</th>
                            <th>Por</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($history as $t)
                            <tr @if($t->isVoided()) style="opacity:.6;" @endif>
                                <td>{{ $t->id }}</td>
                                <td style="white-space:nowrap;">{{ $t->created_at->format('d/m/Y H:i') }}</td>
                                <td>
                                    <div class="ei-cell-main">{{ $t->from->nombre ?? '—' }} → {{ $t->to->nombre ?? '—' }}</div>
                                    @if($t->note)<div class="ei-cell-sub">{{ $t->note }}</div>@endif
                                </td>
                                <td>
                                    <ul class="ct-items">
                                        @foreach($t->items as $item)
                                            <li>{{ $item->boxes }} × {{ $item->product->nombre ?? 'Referencia' }}
                                                <span style="color:var(--ei-text-soft);">({{ $item->from_container_reference }})</span></li>
                                        @endforeach
                                    </ul>
                                </td>
                                <td style="font-size:12.5px;">{{ $t->user->name ?? '—' }}</td>
                                <td style="text-align:right; white-space:nowrap;">
                                    @if($t->isVoided())
                                        <span class="ct-badge is-void" title="Anulada por {{ $t->voidedBy->name ?? '—' }}">Anulada {{ $t->voided_at->format('d/m') }}</span>
                                    @else
                                        <form method="POST" action="{{ route('client-transfers.void', $t) }}" class="ct-void-form" style="display:inline;" onsubmit="return confirm('¿Anular esta transferencia? Las cajas vuelven al cliente de origen.')">
                                            @csrf
                                            <button type="submit" class="ei-btn ei-btn-secondary" style="color:#b02a37;"><i class="bi bi-arrow-counterclockwise"></i> Anular</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<script>
(function () {
    const inputs = Array.from(document.querySelectorAll('.ct-boxes'));
    const total = document.getElementById('ct-total');
    const submit = document.getElementById('ct-submit');
    const to = document.getElementById('ct-to');

    function refresh() {
        let sum = 0;
        inputs.forEach(function (input) {
            const max = parseInt(input.max, 10) || 0;
            let v = parseInt(input.value, 10) || 0;
            if (v > max) { v = max; input.value = max; }
            if (v < 0) { v = 0; input.value = ''; }
            input.closest('tr').classList.toggle('is-set', v > 0);
            sum += v;
        });
        if (total) total.textContent = sum;
        if (submit) submit.disabled = sum === 0 || !to.value;
    }

    inputs.forEach(function (input) { input.addEventListener('input', refresh); });
    document.querySelectorAll('.ct-all').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const input = btn.parentNode.querySelector('.ct-boxes');
            input.value = input.value == btn.dataset.max ? '' : btn.dataset.max;
            refresh();
        });
    });
    if (to) to.addEventListener('change', refresh);

    const form = document.getElementById('ct-form');
    if (form) form.addEventListener('submit', function () { if (submit) { submit.disabled = true; submit.innerHTML = 'Transfiriendo…'; } });

    refresh();
})();
</script>
@endsection
