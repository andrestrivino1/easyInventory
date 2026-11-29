@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php
    $oldItems = old('items', [['product_id' => '', 'quantity' => '', 'unit_price' => '']]);
    $customerId = (int) old('remission_customer_id', $selectedCustomer);
    $productOptions = $products->map(fn ($p) => [
        'id' => $p->id,
        'label' => trim(($p->codigo ? $p->codigo . ' — ' : '') . \App\Http\Controllers\RemissionController::describe($p)),
    ])->values();
@endphp

<style>
    .rem-meta { display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:12px; margin-bottom:16px; }
    .rem-meta .ei-input[readonly] { background: var(--ei-neutral-soft); }
    #rem-items td { vertical-align: middle; }
    #rem-items .ei-input, #rem-items .ei-select { margin: 0; }
    .rem-total { font-size: 18px; font-weight: 700; }
    .rem-obs { font-size: 12px; color: var(--ei-text-soft); background: var(--ei-neutral-soft); border-radius: 8px; padding: 10px 12px; }
</style>

<div class="ei-page" style="max-width:1100px;">
    <x-page-header title="Nueva remisión" subtitle="Con los productos creados en el sistema; no descuenta stock.">
        <a href="{{ route('remissions.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-arrow-left"></i> Remisiones</a>
    </x-page-header>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('remissions.store') }}" class="ei-card" style="padding:20px;" id="rem-form">
        @csrf

        <div class="rem-meta">
            <div class="ei-field"><label>Remisión No.</label><input class="ei-input" readonly value="{{ $nextCode }}" title="El número definitivo se asigna al guardar"></div>
            <div class="ei-field"><label>Fecha de elaboración</label><input class="ei-input" readonly value="{{ now()->format('d/m/Y') }}"></div>
            <div class="ei-field"><label>Vendedor</label><input class="ei-input" readonly value="{{ $sellerName }}"></div>
        </div>

        <div class="ei-field" style="margin-bottom:6px;">
            <label for="rem-customer">Cliente</label>
            <div style="display:flex; gap:8px;">
                <select id="rem-customer" name="remission_customer_id" class="ei-select" required style="flex:1;">
                    <option value="">Seleccione el cliente</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}" {{ $customerId === $c->id ? 'selected' : '' }}
                            data-info="NIT {{ $c->nit }}{{ $c->phone ? ' · Tel. ' . $c->phone : '' }}{{ $c->address ? ' · ' . $c->address : '' }}{{ $c->city ? ' · ' . $c->city : '' }}">{{ $c->name }} — {{ $c->nit }}</option>
                    @endforeach
                </select>
                <a href="{{ route('remission-customers.create', ['volver' => 'remision']) }}" class="ei-btn ei-btn-secondary"><i class="bi bi-person-plus"></i> Nuevo cliente</a>
            </div>
            <div class="ei-cell-sub" id="rem-customer-info" style="margin-top:4px;"></div>
        </div>

        <h2 class="ei-card-title" style="margin:18px 0 8px;">Productos</h2>
        <div class="ei-table-wrap">
            <table class="ei-table" id="rem-items">
                <thead>
                    <tr><th style="width:40px;">#</th><th>Producto</th><th style="width:130px;">Cantidad</th><th style="width:170px;">Vr. unitario</th><th style="width:170px; text-align:right;">Vr. total</th><th style="width:44px;"></th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:10px; gap:10px; flex-wrap:wrap;">
            <button type="button" class="ei-btn ei-btn-secondary" id="rem-add"><i class="bi bi-plus-lg"></i> Agregar producto</button>
            <div>Total a pagar: <span class="rem-total" id="rem-total">$ 0,00</span></div>
        </div>

        <div class="ei-field" style="margin-top:18px;">
            <label for="rem-notes">Nota adicional <span class="ei-cell-sub">(opcional; sale debajo de las observaciones)</span></label>
            <textarea id="rem-notes" name="notes" class="ei-input" rows="2" maxlength="1000">{{ old('notes') }}</textarea>
        </div>

        <div style="margin-top:12px;">
            <div style="font-size:13px; font-weight:600; margin-bottom:4px;"><i class="bi bi-lock"></i> Observaciones (siempre salen en la remisión)</div>
            <div class="rem-obs">@foreach(config('remission.observations') as $line)<div>{{ $line }}</div>@endforeach</div>
        </div>

        <div class="ei-actions" style="justify-content:flex-end; margin-top:18px;">
            <a href="{{ route('remissions.index') }}" class="ei-btn ei-btn-ghost">Cancelar</a>
            <button type="submit" class="ei-btn ei-btn-primary"><i class="bi bi-check-lg"></i> Crear remisión</button>
        </div>
    </form>
</div>

<script>
(function () {
    const products = @json($productOptions);
    const oldItems = @json(array_values($oldItems));
    const tbody = document.querySelector('#rem-items tbody');
    const money = v => '$ ' + (Math.round(v * 100) / 100).toLocaleString('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let index = 0;

    function addRow(item) {
        const i = index++;
        const tr = document.createElement('tr');
        const options = products.map(p => `<option value="${p.id}" ${String(item.product_id) === String(p.id) ? 'selected' : ''}>${p.label.replace(/</g, '&lt;')}</option>`).join('');
        tr.innerHTML = `
            <td class="rem-pos"></td>
            <td><select name="items[${i}][product_id]" class="ei-select" required><option value="">Seleccione el producto</option>${options}</select></td>
            <td><input type="number" name="items[${i}][quantity]" class="ei-input rem-qty" step="0.01" min="0.01" required value="${item.quantity ?? ''}"></td>
            <td><input type="number" name="items[${i}][unit_price]" class="ei-input rem-price" step="0.01" min="0" required value="${item.unit_price ?? ''}"></td>
            <td class="rem-line ei-nowrap" style="text-align:right;">$ 0,00</td>
            <td><button type="button" class="ei-icon-btn ei-danger rem-remove" title="Quitar"><i class="bi bi-trash"></i></button></td>`;
        tbody.appendChild(tr);
        refresh();
    }

    function refresh() {
        let total = 0;
        tbody.querySelectorAll('tr').forEach((tr, n) => {
            tr.querySelector('.rem-pos').textContent = n + 1;
            const qty = parseFloat(tr.querySelector('.rem-qty').value) || 0;
            const price = parseFloat(tr.querySelector('.rem-price').value) || 0;
            const line = Math.round(qty * price * 100) / 100;
            tr.querySelector('.rem-line').textContent = money(line);
            total += line;
            tr.querySelector('.rem-remove').disabled = tbody.children.length === 1;
        });
        document.getElementById('rem-total').textContent = money(total);
    }

    tbody.addEventListener('input', refresh);
    tbody.addEventListener('click', e => {
        const btn = e.target.closest('.rem-remove');
        if (btn && tbody.children.length > 1) { btn.closest('tr').remove(); refresh(); }
    });
    document.getElementById('rem-add').addEventListener('click', () => addRow({}));

    const customer = document.getElementById('rem-customer');
    const info = () => { const o = customer.selectedOptions[0]; document.getElementById('rem-customer-info').textContent = o && o.value ? o.dataset.info : ''; };
    customer.addEventListener('change', info);
    info();

    (oldItems.length ? oldItems : [{}]).forEach(addRow);
})();
</script>
@endsection
