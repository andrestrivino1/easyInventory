{{--
    Tipo, nómina y copia de la cédula (seguridad social a los puertos, 29-nov).
    $driver es null al crear. Va justo después del campo Cédula.
--}}
@php
    $kind = old('kind', optional($driver)->kind ?: 'conductor');
    $payroll = old('payroll', optional($driver)->payroll);
@endphp

<label for="kind">Tipo*</label>
<select name="kind" id="driver-kind" class="form-control">
    @foreach(\App\Models\Driver::KINDS as $value => $label)
        <option value="{{ $value }}" {{ $kind === $value ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select>
@error('kind') <div class="invalid-feedback">{{ $message }}</div>@enderror

<label for="payroll">Nómina <span style="font-weight:400; color:#6b7280;">(para la seguridad social a los puertos)</span></label>
<select name="payroll" id="payroll" class="form-control">
    <option value="">— De otra empresa / no aplica —</option>
    @foreach(\App\Models\Driver::PAYROLLS as $value => $label)
        <option value="{{ $value }}" {{ $payroll === $value ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select>
@error('payroll') <div class="invalid-feedback">{{ $message }}</div>@enderror

<label for="identity_document">Copia de la cédula <span style="font-weight:400; color:#6b7280;">(PDF o foto, hasta 5 MB)</span></label>
@if($driver && $driver->identity_document_path)
    <div style="display:flex; gap:14px; align-items:center; margin:-4px 0 8px; font-size:13px;">
        <a href="{{ route('drivers.identity-document', [$driver, 'v' => substr(md5((string) $driver->identity_document_path), 0, 8)]) }}" target="_blank">Ver cédula actual</a>
        <label style="display:flex; align-items:center; gap:6px; font-weight:400; margin:0;">
            <input type="checkbox" name="remove_identity_document" value="1" style="width:auto; margin:0;"> Quitar
        </label>
    </div>
@endif
<input name="identity_document" type="file" class="form-control" accept="application/pdf,image/jpeg,image/png">
@error('identity_document') <div class="invalid-feedback">{{ $message }}</div>@enderror

<script>
    // El personal (no maneja) no lleva placa ni datos del vehículo.
    document.addEventListener('DOMContentLoaded', function () {
        const kind = document.getElementById('driver-kind');
        const plate = document.querySelector('input[name="vehicle_plate"]');
        if (!kind || !plate) return;
        const label = document.querySelector('label[for="vehicle_plate"]');
        const sync = () => {
            const personal = kind.value === 'personal';
            plate.required = !personal;
            if (label) label.textContent = personal ? 'Placa (no aplica para personal)' : 'Placa*';
        };
        kind.addEventListener('change', sync);
        sync();
    });
</script>
