<div class="ci-item">
    @if(!empty($item['id']))
        <input type="hidden" name="{{ $prefix }}[id]" value="{{ $item['id'] }}">
    @endif
    <input type="hidden" class="ci-product-id" name="{{ $prefix }}[product_id]" value="{{ $item['product_id'] ?? '' }}">
    <label>{{ __('common.referencia') }}</label>
    <div class="ci-search">
        <input type="text" class="ci-product-search" value="{{ $label }}" autocomplete="off"
            placeholder="{{ __('common.buscar_producto') }}" data-no-translate>
        <div class="ci-menu"></div>
    </div>
    <div class="ci-item-fields">
        <div>
            <label>{{ __('common.cajas') }}</label>
            <input type="number" class="ci-boxes" name="{{ $prefix }}[boxes]" min="0" step="1" value="{{ $item['boxes'] ?? '' }}">
        </div>
        <div>
            <label>{{ __('common.laminas_por_caja') }}</label>
            <input type="number" class="ci-sheets" name="{{ $prefix }}[sheets_per_box]" min="0" step="0.01" value="{{ $item['sheets_per_box'] ?? '' }}">
        </div>
        <div>
            <label>{{ __('common.total_laminas') }}</label>
            <div class="ci-total ci-item-sheets">0</div>
        </div>
        {{-- Subpartida: cada liquidación se crea según lo que se elija aquí (spec 009, US7). --}}
        <div class="ci-liq-field">
            <label>Liquidación</label>
            @php $liq = (int) ($item['liquidation_number'] ?? 1) ?: 1; @endphp
            <select class="ci-liq" name="{{ $prefix }}[liquidation_number]">
                @for($n = 1; $n <= \App\Models\ImportContainerItem::MAX_LIQUIDATIONS; $n++)
                    <option value="{{ $n }}" {{ $liq === $n ? 'selected' : '' }}>Liquidación {{ $n }}</option>
                @endfor
            </select>
        </div>        <div style="flex:0;">
            <button type="button" class="ci-btn ci-remove-item" style="background:#dc3545; margin-bottom:6px;">&times;</button>
        </div>
    </div>
</div>
