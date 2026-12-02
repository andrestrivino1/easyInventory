@extends('layouts.app')

@section('content')
@php
    $cop = fn ($v) => $v === null ? '—' : '$ ' . number_format($v, 0, ',', '.');
    $usd = fn ($v) => number_format($v, 2, ',', '.');
    $results = collect($result['containers'])->flatMap(fn ($c) => $c['items'])->keyBy('id');
    $incoterm = old('incoterm', $liquidation->incoterm);
    $disabled = $readOnly ? 'disabled' : '';
    $items = $rows->flatMap(fn ($row) => $row['items']->map(fn ($item) => ['item' => $item, 'container' => $row['container']]));
    // BODEGA: la bodega de recepción de la importación; las liquidaciones viejas guardaban texto.
    $bodega = $import->reception_yard ?: $liquidation->warehouse_label;
@endphp

<style>
    .liq { background:#fff; border-radius:10px; box-shadow:0 2px 10px rgba(0,0,0,.1); padding:22px; }
    .liq table { width:100%; border-collapse:collapse; margin-bottom:18px; font-size:13px; }
    .liq th, .liq td { border:1px solid #9aa5b1; padding:5px 8px; }
    .liq th { background:#dbe7f5; }
    .liq input, .liq select, .liq textarea { width:100%; border:1px solid #c3ccd6; border-radius:4px; padding:3px 6px; background:#fffbe6; }
    .liq input:disabled, .liq select:disabled, .liq textarea:disabled { background:#f1f3f5; }
    .liq .num { text-align:right; white-space:nowrap; }
    .liq .final { font-weight:bold; background:#e8f5e9; }
    .liq-tabs { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:12px; }
</style>

<div class="container-fluid" style="padding-top:24px; padding-bottom:40px;">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($changed && !$liquidation->isConfirmed())<div class="alert alert-warning">La importación cambió desde la última liquidación. Revise los valores y guarde de nuevo.</div>@endif
    @include('imports.liquidation.partials.confirmation')
    <div class="alert alert-warning" id="liq-missing" @if(!$result['missing_quantities']) style="display:none" @endif>
        Faltan cantidades (cajas o láminas) en algún contenedor o referencia: no se puede calcular todo.
    </div>

    @if(count($numbers) > 1)
        {{-- Una liquidación por subpartida: cada una con sus referencias y sus gastos. --}}
        <div class="liq-tabs">
            @foreach($numbers as $n)
                @php $saved = $import->liquidationFor($n); @endphp
                <a href="{{ route('import-liquidations.edit', [$import->id, $n]) }}"
                    class="ei-btn ei-btn-sm {{ $n === $number ? 'ei-btn-primary' : 'ei-btn-secondary' }}">
                    {{ \App\Models\ImportLiquidation::titleFor($n, $saved->subheading ?? null) }}
                </a>
            @endforeach
        </div>
    @endif

    <form class="liq" id="liq-form" action="{{ route('import-liquidations.update', [$import->id, $number]) }}" method="POST">
        @csrf
        @method('PUT')

        <table>
            <tr>
                <td rowspan="2" style="width:30%; text-align:center; vertical-align:middle;"><img src="{{ asset('logo.png') }}" alt="VIDRIOS J&P S.A.S. · NIT 901.701.161-4" style="max-width:100%; max-height:80px;"></td>
                <th colspan="4" style="text-align:center;">FORMATO LIQUIDACION IMPORTACION · {{ mb_strtoupper(\App\Models\ImportLiquidation::titleFor($number)) }}</th>
            </tr>
            <tr>
                <td><small>BODEGA</small><br>
                    <strong>{{ $bodega ?: '—' }}</strong>
                    @unless($import->reception_yard)
                        <div><small class="text-muted">Se elige en la importación (bodega de recepción).</small></div>
                    @endunless
                </td>
                <td><small>DO</small><br><strong>{{ $import->do_code }}</strong></td>
                <td><small>FECHA</small><input type="date" name="liquidation_date" value="{{ old('liquidation_date', optional($liquidation->liquidation_date)->format('Y-m-d')) }}" {{ $disabled }}></td>
                <td><small>ELABORÓ</small><br>{{ $liquidation->preparedBy->nombre_completo ?? Auth::user()->nombre_completo ?? Auth::user()->name }}</td>
            </tr>
        </table>

        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr><th>MATERIAL</th><th title="Se guarda también en la importación">CAJAS</th><th title="Se guarda también en la importación">LÁM./CAJA</th><th>LÁMINAS</th><th title="Vacío = alto × ancho del producto × láminas">METROS</th><th>FOB (USD)</th><th>TOTAL</th><th>VALOR FINAL LÁMINA</th><th>CONTENEDOR</th></tr>
                </thead>
                <tbody>
                    @foreach($items as ['item' => $item, 'container' => $container])
                        @php
                            $p = $item->product;
                            // m² de una lámina según el producto (para el cálculo automático en vivo).
                            $sheetArea = $p && $p->alto > 0 && $p->ancho > 0 ? ($p->alto / 100) * ($p->ancho / 100) : '';
                            $autoMeters = \App\Models\ImportContainerItem::squareMetersFor($p, $item->total_sheets);
                        @endphp
                        <tr class="liq-item" data-id="{{ $item->id }}" data-container="{{ $container->id }}" data-boxes="{{ $item->boxes }}" data-sheets="{{ $item->total_sheets }}" data-area="{{ $sheetArea }}" data-manual-meters="{{ $item->square_meters_manual ? $item->square_meters : '' }}">
                            <td>{{ $item->product->nombre ?? '-' }} <small class="text-muted">{{ $item->product->medidas ?? '' }}</small></td>
                            <td style="width:82px;"><input type="number" min="0" step="1" class="liq-boxes" name="items[{{ $item->id }}][boxes]" value="{{ old('items.'.$item->id.'.boxes', $item->boxes) }}" {{ $disabled }}></td>
                            <td style="width:82px;"><input type="number" min="0" step="0.01" class="liq-spb" name="items[{{ $item->id }}][sheets_per_box]" value="{{ old('items.'.$item->id.'.sheets_per_box', $item->sheets_per_box) }}" {{ $disabled }}></td>
                            <td class="num" data-out="sheets">{{ $item->total_sheets }}</td>
                            <td style="width:110px;"><input type="number" min="0" step="0.01" class="liq-m2" name="items[{{ $item->id }}][square_meters]"
                                value="{{ old('items.'.$item->id.'.square_meters', $item->square_meters_manual ? $item->square_meters : '') }}"
                                placeholder="{{ $autoMeters === null ? 'Sin medidas' : number_format($autoMeters, 2, ',', '.') }}"
                                title="Vacío = calculado con las medidas del producto. Escrito = queda fijo para esta referencia." {{ $disabled }}></td>
                            <td><input type="number" step="0.01" min="0" class="liq-fob" name="items[{{ $item->id }}][fob_usd]" value="{{ old('items.'.$item->id.'.fob_usd', $item->fob_usd) }}" {{ $disabled }}></td>
                            <td class="num" data-out="total">{{ $cop($results[$item->id]['total']) }}</td>
                            <td class="num final" data-out="final">{{ $cop($results[$item->id]['final_per_sheet']) }}</td>
                            <td>{{ $container->label }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>TOTAL</th>
                        <th></th><th></th>
                        <th class="num" id="liq-total-sheets">{{ $result['totals']['sheets'] }}</th>
                        <th class="num" id="liq-total-m2">{{ number_format($items->sum(fn ($row) => $row['item']->currentSquareMeters()), 2, ',', '.') }}</th>
                        <th class="num" id="liq-total-fob">{{ $usd($result['totals']['fob']) }}</th>
                        <th class="num" id="liq-total">{{ $cop($result['totals']['total']) }}</th>
                        <th></th><th></th>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="row">
            <div class="col-lg-6">
                <table>
                    <tr><th style="width:45%;">PROVEEDOR</th><td>{{ $import->user->nombre_completo ?? $import->user->email ?? '-' }}</td></tr>
                    <tr><th>SUBPARTIDA</th><td><input type="text" name="subheading" maxlength="60" value="{{ old('subheading', $liquidation->subheading) }}" placeholder="Ej. 7005.29.00.00" {{ $disabled }}></td></tr>
                    <tr><th>NEGOCIACIÓN</th><td>
                        <select name="incoterm" id="liq-incoterm" {{ $disabled }}>
                            @foreach(\App\Models\ImportLiquidation::INCOTERMS as $option)
                                <option value="{{ $option }}" {{ $incoterm === $option ? 'selected' : '' }}>{{ $option }}</option>
                            @endforeach
                        </select>
                    </td></tr>
                    <tr><th>TRM (mercancía)</th><td><input type="number" step="0.01" min="0" name="trm" id="liq-trm" value="{{ old('trm', $liquidation->trm) }}" {{ $disabled }}></td></tr>
                    <tr class="liq-freight"><th>TRM (flete)</th><td><input type="number" step="0.01" min="0" name="freight_trm" id="liq-freight-trm" value="{{ old('freight_trm', $liquidation->freight_trm) }}" placeholder="Igual a la de la mercancía" {{ $disabled }}></td></tr>
                    <tr><th>FOB (USD)</th><td class="num" id="liq-sum-fob">{{ $usd($result['totals']['fob']) }}</td></tr>
                    <tr class="liq-freight"><th>FLETE (USD)</th><td class="num" id="liq-sum-freight">{{ $usd($result['totals']['freight']) }}</td></tr>
                    <tr class="liq-insurance"><th>SEGURO (USD)</th><td class="num" id="liq-sum-insurance">{{ $usd($result['totals']['insurance']) }}</td></tr>
                    <tr><th>PESOS (mercancía)</th><td class="num" id="liq-sum-merchandise">{{ $cop($result['totals']['merchandise']) }}</td></tr>
                    <tr><th>BL</th><td><input type="text" name="bl_number" value="{{ old('bl_number', $import->bl_number) }}" {{ $disabled }}></td></tr>
                </table>

                <table>
                    <thead><tr><th>CONTENEDOR</th><th>TIPO</th><th class="liq-freight">FLETE (USD)</th><th class="liq-insurance">SEGURO (USD)</th></tr></thead>
                    @foreach($rows as $row)
                        @php $container = $row['container']; $own = $row['items']->sum('boxes'); @endphp
                        <tr class="liq-container" data-id="{{ $container->id }}" data-fraction="{{ (float) ($container->fraction ?: 1) }}" data-total-boxes="{{ $container->total_boxes }}" data-other-boxes="{{ $container->total_boxes - $own }}">
                            <td>{{ $container->label }}
                                <small class="text-muted">
                                    {{ $own < $container->total_boxes ? $own . ' de ' . $container->total_boxes : $container->total_boxes }} cajas
                                </small>
                            </td>
                            <td>{{ $container->fraction_label }}</td>
                            <td class="liq-freight"><input type="number" step="0.01" min="0" class="liq-freight-input" name="containers[{{ $container->id }}][freight_usd]" value="{{ old('containers.'.$container->id.'.freight_usd', $container->freight_usd) }}" {{ $disabled }}></td>
                            <td class="liq-insurance"><input type="number" step="0.01" min="0" class="liq-insurance-input" name="containers[{{ $container->id }}][insurance_usd]" value="{{ old('containers.'.$container->id.'.insurance_usd', $container->insurance_usd) }}" {{ $disabled }}></td>
                        </tr>
                    @endforeach
                </table>
                @if(count($numbers) > 1)
                    <p class="text-muted" style="font-size:12px; margin-top:-10px;">El flete y el seguro son del contenedor completo: se reparten por cajas entre todas sus referencias, de esta y de las demás liquidaciones.</p>
                @endif
            </div>

            <div class="col-lg-6">
                @php
                    // Varias liquidaciones: los gastos del DO se digitan completos y cada una toma su parte.
                    $split = count($numbers) > 1;
                    $doEquivalent = \App\Models\ImportLiquidation::doEquivalent($import);
                    $share = $liquidation->costShare($import);
                    $eqText = fn ($v) => rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
                @endphp
                <table id="liq-costs-table" data-do-equivalent="{{ $doEquivalent }}">
                    <thead>
                        @if($split)
                            <tr><th>GASTOS DE NACIONALIZACIÓN (COP)</th><th>TOTAL DEL DO</th><th>ESTA LIQUIDACIÓN</th></tr>
                        @else
                            <tr><th colspan="2">GASTOS DE NACIONALIZACIÓN (COP)</th></tr>
                        @endif
                    </thead>
                    @foreach(\App\Models\ImportLiquidation::COST_FIELDS as $field => $label)
                        @php $shared = in_array($field, \App\Models\ImportLiquidation::SHARED_COST_FIELDS, true); @endphp
                        <tr>
                            <td style="width:{{ $split ? '34' : '45' }}%;">{{ $label }}
                                @if($split && !$shared)<div><small class="text-muted">Solo de esta subpartida</small></div>@endif
                            </td>
                            <td><input type="number" step="0.01" min="0" class="liq-cost {{ $shared ? 'liq-cost-shared' : '' }}" name="{{ $field }}" value="{{ old($field, $liquidation->{$field} ?: null) }}" {{ $disabled }}></td>
                            @if($split)
                                <td class="num" data-share-of="{{ $field }}">{{ $cop((float) $liquidation->{$field} * ($shared ? $share : 1)) }}</td>
                            @endif
                        </tr>
                    @endforeach
                    @if($split)
                        <tr><td colspan="3" style="font-size:12px; background:#f8fafc;">
                            Puerto, destino, bodega, JYP, bancarios, agencia, flete terrestre y otros son <strong>de todo el DO</strong>: se digitan completos, quedan iguales en todas sus liquidaciones y a esta le toca
                            <strong id="liq-share-text">{{ $eqText($result['equivalent_containers']) }} de {{ $eqText($doEquivalent) }} contenedores ({{ $eqText($share * 100) }} %)</strong>.
                            Los impuestos son de cada liquidación.
                        </td></tr>
                    @endif
                    <tr><th>TOTAL GASTOS{{ $split ? ' (ESTA LIQUIDACIÓN)' : '' }}</th><th class="num" id="liq-costs" @if($split) colspan="2" @endif>{{ $cop($result['costs']) }}</th></tr>
                    <tr><td>Contenedores equivalentes</td><td class="num" id="liq-equivalent" @if($split) colspan="2" @endif>{{ $eqText($result['equivalent_containers']) }}</td></tr>
                    <tr><td>Por contenedor</td><td class="num" id="liq-cost-container" @if($split) colspan="2" @endif>{{ $cop($result['cost_per_container']) }}</td></tr>
                </table>
            </div>
        </div>

        <table>
            <thead><tr><th>MATERIAL</th><th>CONTENEDOR</th><th>MERCANCÍA / LÁMINA</th><th>NACIONALIZACIÓN / LÁMINA</th><th>VALOR FINAL LÁMINA</th></tr></thead>
            @foreach($items as ['item' => $item, 'container' => $container])
                <tr class="liq-summary" data-id="{{ $item->id }}">
                    <td>{{ $item->product->nombre ?? '-' }}</td>
                    <td>{{ $container->label }}</td>
                    <td class="num" data-out="merchandise_per_sheet">{{ $cop($results[$item->id]['merchandise_per_sheet']) }}</td>
                    <td class="num" data-out="national_per_sheet">{{ $cop($results[$item->id]['national_per_sheet']) }}</td>
                    <td class="num final" data-out="final">{{ $cop($results[$item->id]['final_per_sheet']) }}</td>
                </tr>
            @endforeach
        </table>

        <label>Notas</label>
        <textarea name="notes" rows="2" {{ $disabled }}>{{ old('notes', $liquidation->notes) }}</textarea>

        <div class="d-flex justify-content-between mt-3">
            <a href="{{ route('import-liquidations.index') }}" class="btn btn-link">Volver</a>
            <div>
                @unless($readOnly)
                    {{-- Formulario aparte (abajo): no se anidan formularios. --}}
                    <button type="submit" form="liq-refresh-form" class="btn btn-outline-secondary" title="Vuelve a leer contenedores, referencias, láminas y metros de la importación. Los costos digitados se conservan.">
                        <i class="bi bi-arrow-repeat"></i> Actualizar desde la importación
                    </button>
                @endunless
                @if($liquidation->calculated_at)
                    <a href="{{ route('import-liquidations.pdf', [$import->id, $number]) }}" class="btn btn-outline-danger">Imprimir / PDF</a>
                    @if($liquidation->attachments->isNotEmpty())
                        <a href="{{ route('import-liquidations.pdf', [$import->id, $number, 'soportes' => 1]) }}" class="btn btn-outline-danger" title="La liquidación con los soportes de pago unidos al final">PDF con soportes</a>
                    @endif
                    @if(Auth::user()->rol === 'admin')
                        <a href="{{ route('mail.compose', ['attach' => 'import_liquidation:' . $import->id . ':' . $number]) }}" class="btn btn-outline-primary"><i class="bi bi-envelope"></i> Enviar por correo</a>
                    @endif
                @endif
                @unless($readOnly)
                    <button type="submit" class="btn btn-primary">Guardar {{ mb_strtolower(\App\Models\ImportLiquidation::titleFor($number)) }} (pre-liquidada)</button>
                @endunless
            </div>
        </div>
    </form>

    @unless($readOnly)
        <form id="liq-refresh-form" method="POST" action="{{ route('import-liquidations.refresh', [$import->id, $number]) }}" style="display:none;">
            @csrf
        </form>
    @endunless

    @include('imports.liquidation.partials.supports', ['liquidation' => $liquidation, 'import' => $import, 'listOnly' => true])
</div>

<script>
// Mismas fórmulas que ImportLiquidationCalculator; el servidor recalcula al guardar.
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('liq-form');
    const num = el => el ? (parseFloat(el.value) || 0) : 0;
    const money = (v, d) => v.toLocaleString('de-DE', { minimumFractionDigits: d, maximumFractionDigits: d });
    const cop = v => v === null ? '—' : '$ ' + money(v, 0);
    const set = (id, text) => document.getElementById(id).textContent = text;

    function recalculate() {
        const incoterm = document.getElementById('liq-incoterm').value;
        const trm = num(document.getElementById('liq-trm'));
        const usesFreight = incoterm === 'FOB';
        const freightTrm = num(document.getElementById('liq-freight-trm')) || trm;
        const usesInsurance = incoterm !== 'CIF';

        form.querySelectorAll('.liq-freight').forEach(e => e.style.display = usesFreight ? '' : 'none');
        form.querySelectorAll('.liq-insurance').forEach(e => e.style.display = usesInsurance ? '' : 'none');

        // Impuestos: de esta liquidación. Gastos del DO: se toma la parte de sus contenedores.
        let ownCosts = 0, sharedCosts = 0;
        form.querySelectorAll('.liq-cost').forEach(e => e.classList.contains('liq-cost-shared') ? sharedCosts += num(e) : ownCosts += num(e));

        const containers = Array.from(form.querySelectorAll('.liq-container'));
        const items = Array.from(form.querySelectorAll('.liq-item'));

        // Cajas y láminas por caja editables: se recalculan láminas y metros de cada referencia.
        let totalSheets = 0, totalMeters = 0;
        items.forEach(function (row) {
            const boxesInput = row.querySelector('.liq-boxes');
            const perBoxInput = row.querySelector('.liq-spb');
            if (boxesInput && perBoxInput) {
                const b = parseInt(boxesInput.value, 10) || 0;
                const s = Math.round(b * (parseFloat(perBoxInput.value) || 0) * 100) / 100;
                row.dataset.boxes = b;
                row.dataset.sheets = s;
                row.querySelector('[data-out=sheets]').textContent = s;
            }
            const sheets = Number(row.dataset.sheets);
            const m2Input = row.querySelector('.liq-m2');
            const auto = row.dataset.area ? Number(row.dataset.area) * sheets : null;
            if (m2Input && auto !== null) m2Input.placeholder = money(auto, 2);
            const typed = m2Input && m2Input.value !== '' ? parseFloat(m2Input.value) : null;
            totalSheets += sheets;
            totalMeters += typed !== null ? typed : (auto || 0);
        });
        set('liq-total-sheets', Math.round(totalSheets * 100) / 100);
        set('liq-total-m2', money(totalMeters, 2));
        const ownOf = c => items.filter(i => i.dataset.container === c.dataset.id);
        const boxesOf = rows => rows.reduce((sum, i) => sum + Number(i.dataset.boxes), 0);

        // Contenedores equivalentes: completo 1, medio 0,5; un contenedor repartido
        // entre liquidaciones cuenta la parte de sus cajas que va en esta.
        const shares = containers.map(function (c) {
            const own = boxesOf(ownOf(c));
            const all = Number(c.dataset.otherBoxes) + own;
            const fraction = Number(c.dataset.fraction) || 1;
            return all > 0 ? fraction * Math.min(1, own / all) : fraction;
        });
        const equivalent = shares.reduce((a, b) => a + b, 0);
        const doEquivalent = Number(document.getElementById('liq-costs-table').dataset.doEquivalent) || 0;
        const share = doEquivalent > 0 ? Math.min(1, equivalent / doEquivalent) : 1;
        const costs = ownCosts + sharedCosts * share;
        form.querySelectorAll('[data-share-of]').forEach(function (cell) {
            const input = form.querySelector('[name="' + cell.dataset.shareOf + '"]');
            cell.textContent = cop(num(input) * (input.classList.contains('liq-cost-shared') ? share : 1));
        });
        const shareText = document.getElementById('liq-share-text');
        if (shareText) {
            const fmt = v => v.toLocaleString('de-DE', { maximumFractionDigits: 2 });
            shareText.textContent = fmt(equivalent) + ' de ' + fmt(doEquivalent) + ' contenedores (' + fmt(share * 100) + ' %)';
        }
        const perContainer = equivalent > 0 ? costs / equivalent : 0;
        const totals = { fob: 0, freight: 0, insurance: 0, merchandise: 0, total: 0 };
        let missing = false;

        containers.forEach(function (container, index) {
            const own = ownOf(container);
            const boxes = boxesOf(own);
            const allBoxes = Number(container.dataset.otherBoxes) + boxes;
            const perBox = boxes > 0 ? perContainer * shares[index] / boxes : null;
            const freight = usesFreight ? num(container.querySelector('.liq-freight-input')) : 0;
            const insurance = usesInsurance ? num(container.querySelector('.liq-insurance-input')) : 0;
            missing = missing || boxes === 0;

            own.forEach(function (row) {
                const rowBoxes = Number(row.dataset.boxes);
                const sheets = Number(row.dataset.sheets);
                const fob = num(row.querySelector('.liq-fob'));
                const weight = allBoxes > 0 ? rowBoxes / allBoxes : 0;
                const merchandise = (fob + insurance * weight) * trm + freight * weight * freightTrm;
                const merchandiseSheet = sheets > 0 ? merchandise / sheets : null;
                const nationalSheet = sheets > 0 && perBox !== null ? perBox * rowBoxes / sheets : null;
                const final = merchandiseSheet === null || nationalSheet === null ? null : merchandiseSheet + nationalSheet;
                const summary = form.querySelector('.liq-summary[data-id="' + row.dataset.id + '"]');

                row.querySelector('[data-out=total]').textContent = cop(final === null ? null : final * sheets);
                row.querySelector('[data-out=final]').textContent = cop(final);
                summary.querySelector('[data-out=merchandise_per_sheet]').textContent = cop(merchandiseSheet);
                summary.querySelector('[data-out=national_per_sheet]').textContent = cop(nationalSheet);
                summary.querySelector('[data-out=final]').textContent = cop(final);

                missing = missing || final === null;
                totals.fob += fob;
                totals.freight += freight * weight;
                totals.insurance += insurance * weight;
                totals.merchandise += merchandise;
                totals.total += final === null ? 0 : final * sheets;
            });
        });

        set('liq-total-fob', money(totals.fob, 2));
        set('liq-sum-fob', money(totals.fob, 2));
        set('liq-sum-freight', money(totals.freight, 2));
        set('liq-sum-insurance', money(totals.insurance, 2));
        set('liq-sum-merchandise', cop(totals.merchandise));
        set('liq-total', cop(totals.total));
        set('liq-costs', cop(costs));
        set('liq-equivalent', equivalent.toLocaleString('de-DE', { maximumFractionDigits: 2 }));
        set('liq-cost-container', cop(perContainer));
        document.getElementById('liq-missing').style.display = missing ? '' : 'none';
    }

    form.addEventListener('input', recalculate);
    form.addEventListener('change', recalculate);
    recalculate();
});
</script>
@endsection
