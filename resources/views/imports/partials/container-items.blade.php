{{--
    Contenedores de una importación y sus referencias (crear y editar).
    Requiere $products; $import es opcional (solo al editar).
--}}
@php
    $import = $import ?? null;
    $saved = $import ? $import->containers->keyBy('id') : collect();
    $productLabel = fn ($p) => $p->nombre . ' · ' . $p->codigo;
    $productsById = $products->keyBy('id');

    // Tras un error de validación mandan los datos enviados; si no, los guardados.
    if (old('containers') !== null) {
        $rows = old('containers');
    } elseif ($saved->isNotEmpty()) {
        $rows = $saved->values()->map(fn ($c) => [
            'id' => $c->id,
            'container_number' => $c->container_number,
            'fraction' => (float) ($c->fraction ?: 1),
            'items' => $c->items->map(fn ($i) => [
                'id' => $i->id,
                'product_id' => $i->product_id,
                'boxes' => $i->boxes,
                'sheets_per_box' => $i->sheets_per_box,
                'liquidation_number' => $i->liquidation_number ?: 1,
            ])->all(),
        ])->all();
    } else {
        $rows = [[]];
    }

    // Productos de referencias guardadas que ya no estén en el catálogo global.
    $extraProducts = $saved->flatMap->items->pluck('product')->filter()
        ->reject(fn ($p) => $productsById->has($p->id));
    foreach ($extraProducts as $p) {
        $productsById->put($p->id, $p);
    }
@endphp

<style>
    .ci-box { border: 1px solid #ddd; border-radius: 8px; padding: 15px; margin-bottom: 15px; background: #f9f9f9; }
    .ci-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
    .ci-item { border: 1px dashed #c9d3e0; border-radius: 6px; padding: 10px; margin-bottom: 8px; background: #fff; }
    .ci-item-fields { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; margin-top: 8px; }
    .ci-item-fields > div { flex: 1; min-width: 90px; }
    .ci-total { font-weight: bold; color: #1565c0; padding: 8px 0; }
    .ci-container-fields { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; margin-bottom: 12px; }
    .ci-container-fields > .form-group { min-width: 190px; }
    .ci-item-fields > .ci-liq-field { min-width: 150px; }
    .ci-btn { border: none; color: #fff; padding: 5px 12px; border-radius: 4px; cursor: pointer; font-size: 12px; }
    .ci-box label { font-size: 13px !important; margin-bottom: 4px !important; }
    .ci-search { position: relative; }
    /* Flecha para que se lea como lista desplegable, no como campo de texto. */
    .ci-search .ci-product-search { padding-right: 34px !important; cursor: pointer;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 16 16'%3E%3Cpath fill='%23666' d='M1.6 5.2 8 11.6l6.4-6.4-1.2-1.2L8 9.2 2.8 4z'/%3E%3C/svg%3E") !important;
        background-repeat: no-repeat !important; background-position: right 12px center !important; }
    .ci-search .ci-product-search:focus { cursor: text; }
    .ci-menu { display: none; position: absolute; left: 0; right: 0; top: calc(100% + 4px); z-index: 30; max-height: 280px; overflow-y: auto;
        background: #fff; border: 1px solid #c9d3e0; border-radius: 8px; box-shadow: 0 8px 24px rgba(0,0,0,.16); text-align: left; }
    .ci-menu.open { display: block; }
    .ci-option { padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #f0f2f5; }
    .ci-option:last-child { border-bottom: none; }
    .ci-option.active { background: #e8f1ff; }
    .ci-option-name { font-size: 13px; font-weight: 600; color: #222; }
    .ci-option-meta { font-size: 11px; color: #6c757d; }
    .ci-menu-note { padding: 9px 12px; font-size: 12px; color: #6c757d; }
    .ci-product-search.ci-invalid { border-color: #e0a800 !important; background-color: #fffbe6 !important; }
    .ci-box input[type="file"] { padding: 6px; background: #f8fafc; font-size: 13px; }
    .ci-box input[type="file"]::file-selector-button { background: var(--ei-primary); color: #fff; border: none; border-radius: 4px; padding: 6px 12px; margin-right: 10px; cursor: pointer; }
</style>

<div class="form-group">
    <label>{{ __('common.contenedores') }}</label>

    <div id="ci-containers">
        @foreach($rows as $c => $row)
            @php $current = !empty($row['id']) ? $saved->get((int) $row['id']) : null; @endphp
            <div class="ci-box" data-index="{{ $c }}">
                <div class="ci-head">
                    <strong class="ci-title">{{ __('common.contenedor_num') }}{{ $loop->iteration }}</strong>
                    <button type="button" class="ci-btn ci-remove-container" style="background:#dc3545;">{{ __('common.eliminar') }}</button>
                </div>
                @if(!empty($row['id']))
                    <input type="hidden" name="containers[{{ $c }}][id]" value="{{ $row['id'] }}">
                @endif

                <div class="form-group">
                    <label>{{ __('common.numero_contenedor') }}</label>
                    <input type="text" name="containers[{{ $c }}][container_number]" maxlength="30" placeholder="MSKU123"
                        value="{{ $row['container_number'] ?? '' }}" data-no-translate>
                </div>

                <div class="ci-container-fields">
                    <div class="form-group" style="margin:0;">
                        <label>Tipo de contenedor</label>
                        <select name="containers[{{ $c }}][fraction]" class="ci-fraction">
                            <option value="1">Completo</option>
                            <option value="0.5" {{ (float) (string) ($row['fraction'] ?? '1') === 0.5 ? 'selected' : '' }}>Medio contenedor</option>
                        </select>
                    </div>
                </div>

                @if($current && $current->reference)
                    <div class="form-group">
                        <label>{{ __('common.referencia_anterior') }}</label>
                        <input type="text" value="{{ $current->reference }}" readonly data-no-translate style="background:#e9ecef;">
                    </div>
                @endif

                <div class="ci-items">
                    @foreach(($row['items'] ?? []) as $i => $item)
                        @include('imports.partials.container-item-row', [
                            'prefix' => "containers[{$c}][items][{$i}]",
                            'item' => $item,
                            'label' => !empty($item['product_id']) && $productsById->has((int) $item['product_id'])
                                ? $productLabel($productsById->get((int) $item['product_id'])) : '',
                        ])
                    @endforeach
                </div>

                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                    <button type="button" class="ci-btn ci-add-item" style="background:var(--ei-primary);">
                        <i class="bi bi-plus-circle me-1"></i>{{ __('common.agregar_referencia') }}
                    </button>
                    <span class="ci-total">
                        {{ __('common.total_cajas') }}: <span class="ci-total-boxes">0</span> ·
                        {{ __('common.total_laminas') }}: <span class="ci-total-sheets">0</span>
                    </span>
                </div>

                <div class="form-group" style="margin-top:12px;">
                    <label>{{ __('common.pdf_informacion_contenedor') }}</label>
                    @if($current && $current->pdf_path)
                        <div><a href="{{ route('imports.view', [$import->id, 'container_'.$current->id.'_pdf']) }}" target="_blank">PDF</a></div>
                    @endif
                    <input type="file" name="containers[{{ $c }}][pdf]" accept="application/pdf">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label>{{ __('common.pdf_imagenes_contenedor') }}</label>
                    @if($current && $current->image_pdf_path)
                        <div><a href="{{ route('imports.view', [$import->id, 'container_'.$current->id.'_image_pdf']) }}" target="_blank">PDF</a></div>
                    @endif
                    <input type="file" name="containers[{{ $c }}][image_pdf]" accept="application/pdf">
                </div>
            </div>
        @endforeach
    </div>

    <button type="button" id="ci-add-container" class="ci-btn" style="background:#28a745; font-size:14px; padding:8px 16px;">
        <i class="bi bi-plus-circle me-1"></i>{{ __('common.agregar_contenedor') }}
    </button>
    @error('containers') <div class="invalid-feedback" style="display:block;">{{ $message }}</div> @enderror
</div>

<template id="ci-item-template">
    @include('imports.partials.container-item-row', ['prefix' => '__PREFIX__', 'item' => [], 'label' => ''])
</template>

<template id="ci-container-template">
    <div class="ci-box" data-index="__C__">
        <div class="ci-head">
            <strong class="ci-title"></strong>
            <button type="button" class="ci-btn ci-remove-container" style="background:#dc3545;">{{ __('common.eliminar') }}</button>
        </div>
        <div class="form-group">
            <label>{{ __('common.numero_contenedor') }}</label>
            <input type="text" name="containers[__C__][container_number]" maxlength="30" placeholder="MSKU123" data-no-translate>
        </div>
                <div class="ci-container-fields">
                    <div class="form-group" style="margin:0;">
                        <label>Tipo de contenedor</label>
                        <select name="containers[__C__][fraction]" class="ci-fraction">
                            <option value="1">Completo</option>
                            <option value="0.5" >Medio contenedor</option>
                        </select>
                    </div>
                </div>
        <div class="ci-items"></div>
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
            <button type="button" class="ci-btn ci-add-item" style="background:var(--ei-primary);">
                <i class="bi bi-plus-circle me-1"></i>{{ __('common.agregar_referencia') }}
            </button>
            <span class="ci-total">
                {{ __('common.total_cajas') }}: <span class="ci-total-boxes">0</span> ·
                {{ __('common.total_laminas') }}: <span class="ci-total-sheets">0</span>
            </span>
        </div>
        <div class="form-group" style="margin-top:12px;">
            <label>{{ __('common.pdf_informacion_contenedor') }}</label>
            <input type="file" name="containers[__C__][pdf]" accept="application/pdf">
        </div>
        <div class="form-group" style="margin-bottom:0;">
            <label>{{ __('common.pdf_imagenes_contenedor') }}</label>
            <input type="file" name="containers[__C__][image_pdf]" accept="application/pdf">
        </div>
    </div>
</template>

@php
    $searchable = $productsById->values()->map(fn ($p) => [
        'id' => $p->id,
        'code' => $p->codigo,
        'name' => $p->nombre,
        'size' => $p->medidas,
        'sheets' => $p->unidades_por_caja,
        'label' => $productLabel($p),
    ]);
@endphp

<script>
document.addEventListener('DOMContentLoaded', function () {
    const list = document.getElementById('ci-containers');
    // Sin tildes ni mayúsculas, para buscar "lamina" y encontrar "Lámina".
    const plain = text => String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const products = @json($searchable).map(p => Object.assign(p, { haystack: plain(p.code + ' ' + p.name + ' ' + (p.size || '')) }));
    const noResults = @json(__('common.sin_resultados'));
    const keepTyping = @json(__('common.escriba_para_filtrar'));
    const LIMIT = 50;
    const title = @json(__('common.contenedor_num'));
    // Índices siempre crecientes para no repetir nombres tras eliminar filas.
    let nextIndex = Date.now();

    function refresh() {
        list.querySelectorAll('.ci-box').forEach(function (box, n) {
            box.querySelector('.ci-title').textContent = title + (n + 1);
            let boxes = 0, sheets = 0;
            box.querySelectorAll('.ci-item').forEach(function (row) {
                const b = parseInt(row.querySelector('.ci-boxes').value, 10) || 0;
                const s = parseFloat(row.querySelector('.ci-sheets').value) || 0;
                row.querySelector('.ci-item-sheets').textContent = Math.round(b * s * 100) / 100;
                boxes += b;
                sheets += b * s;
            });
            box.querySelector('.ci-total-boxes').textContent = boxes;
            box.querySelector('.ci-total-sheets').textContent = Math.round(sheets * 100) / 100;
        });
    }

    function element(className, text) {
        const node = document.createElement('div');
        node.className = className;
        node.textContent = text;
        return node;
    }

    function closeMenu(input) {
        input.parentNode.querySelector('.ci-menu').classList.remove('open');
    }

    // Todas las palabras escritas deben aparecer, en cualquier orden: "bronce 4 330".
    function openMenu(input, query) {
        const menu = input.parentNode.querySelector('.ci-menu');
        const words = plain(query).split(/\s+/).filter(Boolean);
        const found = products.filter(p => words.every(w => p.haystack.includes(w)));
        menu.innerHTML = '';

        found.slice(0, LIMIT).forEach(function (product, n) {
            const option = element('ci-option' + (n === 0 ? ' active' : ''), '');
            option.dataset.id = product.id;
            option.appendChild(element('ci-option-name', product.name));
            option.appendChild(element('ci-option-meta', product.code + (product.size ? ' · ' + product.size : '')));
            menu.appendChild(option);
        });

        if (!found.length) menu.appendChild(element('ci-menu-note', noResults));
        else if (found.length > LIMIT) menu.appendChild(element('ci-menu-note', keepTyping));

        menu.classList.add('open');
        menu.scrollTop = 0;
    }

    function choose(input, product) {
        const row = input.closest('.ci-item');
        input.value = product ? product.label : input.value;
        row.querySelector('.ci-product-id').value = product ? product.id : '';
        input.classList.toggle('ci-invalid', !product && input.value.trim() !== '');
        const sheets = row.querySelector('.ci-sheets');
        if (product && !sheets.value && product.sheets) {
            sheets.value = product.sheets;
        }
        refresh();
    }

    function move(menu, step) {
        const options = Array.from(menu.querySelectorAll('.ci-option'));
        if (!options.length) return;
        const current = options.findIndex(o => o.classList.contains('active'));
        const next = options[(current + step + options.length) % options.length];
        options.forEach(o => o.classList.toggle('active', o === next));
        next.scrollIntoView({ block: 'nearest' });
    }

    // Con un producto ya elegido se muestra todo el catálogo, marcando el elegido.
    function showFor(input) {
        const chosen = input.closest('.ci-item').querySelector('.ci-product-id').value;
        openMenu(input, chosen ? '' : input.value);
        const menu = input.parentNode.querySelector('.ci-menu');
        const current = chosen && menu.querySelector('.ci-option[data-id="' + chosen + '"]');
        if (current) {
            menu.querySelectorAll('.ci-option').forEach(o => o.classList.toggle('active', o === current));
            current.scrollIntoView({ block: 'nearest' });
        }
    }

    list.addEventListener('focusin', function (e) {
        if (!e.target.classList.contains('ci-product-search')) return;
        e.target.select();
        showFor(e.target);
    });

    // El campo conserva el foco tras elegir: un nuevo clic debe volver a abrir la lista.
    list.addEventListener('click', function (e) {
        if (!e.target.classList.contains('ci-product-search')) return;
        const menu = e.target.parentNode.querySelector('.ci-menu');
        if (!menu.classList.contains('open')) {
            e.target.select();
            showFor(e.target);
        }
    });

    list.addEventListener('focusout', function (e) {
        if (!e.target.classList.contains('ci-product-search')) return;
        closeMenu(e.target);
    });

    list.addEventListener('keydown', function (e) {
        if (!e.target.classList.contains('ci-product-search')) return;
        const menu = e.target.parentNode.querySelector('.ci-menu');
        const isOpen = menu.classList.contains('open');

        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (!isOpen) openMenu(e.target, '');
            else move(menu, e.key === 'ArrowDown' ? 1 : -1);
        } else if (e.key === 'Enter') {
            e.preventDefault(); // Enter elige el producto; no envía el formulario.
            const active = isOpen && menu.querySelector('.ci-option.active');
            if (active) {
                choose(e.target, products.find(p => String(p.id) === active.dataset.id));
                closeMenu(e.target);
            }
        } else if (e.key === 'Escape') {
            closeMenu(e.target);
        }
    });

    // mousedown (no click): ocurre antes de que el campo pierda el foco.
    list.addEventListener('mousedown', function (e) {
        const menu = e.target.closest('.ci-menu');
        if (!menu) return;
        e.preventDefault();
        const option = e.target.closest('.ci-option');
        if (!option) return;
        const input = menu.parentNode.querySelector('.ci-product-search');
        choose(input, products.find(p => String(p.id) === option.dataset.id));
        closeMenu(input);
    });
    list.addEventListener('input', function (e) {
        if (e.target.classList.contains('ci-product-search')) {
            // Mientras escribe no hay producto elegido hasta que lo seleccione.
            choose(e.target, null);
            openMenu(e.target, e.target.value);
        }
        else refresh();
    });

    list.addEventListener('click', function (e) {
        const box = e.target.closest('.ci-box');
        if (e.target.closest('.ci-add-item')) {
            const prefix = 'containers[' + box.dataset.index + '][items][' + (nextIndex++) + ']';
            const html = document.getElementById('ci-item-template').innerHTML.replaceAll('__PREFIX__', prefix);
            box.querySelector('.ci-items').insertAdjacentHTML('beforeend', html);
        } else if (e.target.closest('.ci-remove-item')) {
            e.target.closest('.ci-item').remove();
        } else if (e.target.closest('.ci-remove-container')) {
            box.remove();
        } else {
            return;
        }
        refresh();
    });

    document.getElementById('ci-add-container').addEventListener('click', function () {
        const html = document.getElementById('ci-container-template').innerHTML.replaceAll('__C__', nextIndex++);
        list.insertAdjacentHTML('beforeend', html);
        refresh();
    });

    refresh();
});
</script>
