@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php
    $import = $container->import;
    $warehouseOptions = $warehouses->map(fn ($w) => ['id' => $w->id, 'name' => $w->nombre])->values();
@endphp

<style>
    .ia-row { display:grid; grid-template-columns: 1fr 120px 36px; gap:8px; margin-bottom:6px; }
    .ia-item { border:1px solid var(--ei-border); border-radius:10px; padding:14px 16px; margin-bottom:12px; }
    .ia-item-head { display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap; margin-bottom:10px; }
    .ia-pending.is-over { color: var(--ei-danger); }
    .ia-pending.is-done { color: var(--ei-success); }
</style>

<div class="ei-page" style="max-width:980px;">
    <x-page-header :title="'Asignar bodega / clientes · ' . $container->label"
        :subtitle="'Importación ' . $import->do_code . ' · Recepción ' . ($import->reception_yard ?: 'sin definir') . ' · ' . $container->fraction_label">
        <a href="{{ route('containers.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-arrow-left"></i> Contenedores</a>
    </x-page-header>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="ei-card" style="padding:16px 18px; margin-bottom:14px;">
        <p style="margin:0; font-size:13px; color:var(--ei-text-soft);">
            Reparta las cajas de cada referencia entre las bodegas de los clientes (Buenaventura). Al guardar, cada cliente recibe
            el stock en su bodega; las cajas sin asignar siguen pendientes. Puede volver a esta pantalla para cambiar el reparto:
            solo se aplica la diferencia.
        </p>
    </div>

    <form method="POST" action="{{ route('containers.import-allocation.update', $container) }}" class="ei-card" style="padding:16px 18px;">
        @csrf

        @foreach($container->items as $item)
            @php
                $rows = old('allocations.' . $item->id)
                    ?? $item->allocations->filter(fn ($a) => $a->stockContainer !== null)
                        ->map(fn ($a) => ['warehouse_id' => $a->warehouse_id, 'boxes' => $a->boxes])->values()->all();
                $rows = $rows ?: [['warehouse_id' => '', 'boxes' => '']];
            @endphp
            <input type="hidden" name="items[]" value="{{ $item->id }}">
            <div class="ia-item" data-item="{{ $item->id }}" data-boxes="{{ $item->boxes }}">
                <div class="ia-item-head">
                    <div>
                        <div class="ei-cell-main">{{ $item->product->nombre ?? 'Referencia' }}</div>
                        <div class="ei-cell-sub">
                            {{ $item->product->codigo ?? '' }} · {{ $item->boxes }} cajas × {{ $item->sheets_per_box }} láminas
                            · Liquidación {{ $item->liquidation_number ?: 1 }}
                        </div>
                    </div>
                    <div class="ia-pending" style="font-size:13px; font-weight:600;">Pendientes: <span class="ia-pending-count">{{ $item->pendingBoxes() }}</span></div>
                </div>

                <div class="ia-rows">
                    @foreach($rows as $n => $row)
                        <div class="ia-row">
                            <select class="ei-select" name="allocations[{{ $item->id }}][{{ $n }}][warehouse_id]">
                                <option value="">Cliente / bodega…</option>
                                @foreach($warehouses as $w)
                                    <option value="{{ $w->id }}" {{ (string) ($row['warehouse_id'] ?? '') === (string) $w->id ? 'selected' : '' }}>{{ $w->nombre }}</option>
                                @endforeach
                            </select>
                            <input type="number" min="0" step="1" class="ei-input ia-boxes" placeholder="Cajas"
                                name="allocations[{{ $item->id }}][{{ $n }}][boxes]" value="{{ $row['boxes'] ?? '' }}">
                            <button type="button" class="ei-icon-btn ei-danger ia-remove" title="Quitar fila"><i class="bi bi-x-lg"></i></button>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="ei-btn ei-btn-ghost ei-btn-sm ia-add"><i class="bi bi-plus-lg"></i> Otro cliente</button>
            </div>
        @endforeach

        <div class="ei-actions" style="justify-content:flex-end; margin-top:6px;">
            <a href="{{ route('containers.index') }}" class="ei-btn ei-btn-ghost">Cancelar</a>
            <button type="submit" class="ei-btn ei-btn-primary"><i class="bi bi-check-lg"></i> Guardar asignación</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const warehouses = @json($warehouseOptions);
    let next = Date.now();

    function refresh(item) {
        const total = Number(item.dataset.boxes);
        let assigned = 0;
        item.querySelectorAll('.ia-boxes').forEach(i => assigned += parseInt(i.value, 10) || 0);
        const pending = total - assigned;
        const label = item.querySelector('.ia-pending');
        label.querySelector('.ia-pending-count').textContent = pending < 0 ? pending + ' (excede)' : pending;
        label.classList.toggle('is-over', pending < 0);
        label.classList.toggle('is-done', pending === 0);
    }

    document.querySelectorAll('.ia-item').forEach(function (item) {
        item.addEventListener('input', () => refresh(item));
        item.addEventListener('click', function (e) {
            if (e.target.closest('.ia-add')) {
                const n = next++;
                const row = document.createElement('div');
                row.className = 'ia-row';
                const select = document.createElement('select');
                select.className = 'ei-select';
                select.name = 'allocations[' + item.dataset.item + '][' + n + '][warehouse_id]';
                select.add(new Option('Cliente / bodega…', ''));
                warehouses.forEach(w => select.add(new Option(w.name, w.id)));
                const boxes = document.createElement('input');
                Object.assign(boxes, { type: 'number', min: 0, step: 1, placeholder: 'Cajas', className: 'ei-input ia-boxes' });
                boxes.name = 'allocations[' + item.dataset.item + '][' + n + '][boxes]';
                const remove = document.createElement('button');
                Object.assign(remove, { type: 'button', className: 'ei-icon-btn ei-danger ia-remove', title: 'Quitar fila', innerHTML: '<i class="bi bi-x-lg"></i>' });
                row.append(select, boxes, remove);
                item.querySelector('.ia-rows').appendChild(row);
            } else if (e.target.closest('.ia-remove')) {
                e.target.closest('.ia-row').remove();
            }
            refresh(item);
        });
        refresh(item);
    });
});
</script>
@endsection
