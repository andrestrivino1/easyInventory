{{-- Bodega de recepción (patio/agencia donde se descarga). La eligen admin y funcionario (spec 009, US5a). --}}
@if(in_array(Auth::user()->rol, ['admin', 'funcionario']))
    @php
        $current = old('reception_yard', optional($import ?? null)->reception_yard);
        $yards = \App\Models\Import::RECEPTION_YARDS;
    @endphp
    <div class="form-group">
        <label for="reception_yard">Bodega de recepción</label>
        <select name="reception_yard" id="reception_yard" class="@error('reception_yard') is-invalid @enderror">
            <option value="">Sin definir</option>
            @foreach($yards as $yard)
                <option value="{{ $yard }}" {{ $current === $yard ? 'selected' : '' }}>{{ $yard }}</option>
            @endforeach
            @if($current && !in_array($current, $yards, true))
                <option value="{{ $current }}" selected>{{ $current }}</option>
            @endif
        </select>
        <small style="color:#6c757d;">Patio donde se descarga. Sale como BODEGA en la liquidación; los clientes se asignan después en Contenedores.</small>
        @error('reception_yard') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
@endif
