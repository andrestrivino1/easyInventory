@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php
    $today = \Carbon\Carbon::today();
    $oldIds = collect(old('ids', $workers->pluck('id')->all()))->map(fn ($id) => (int) $id);
    $oldRecipients = collect(old('recipients', $recipients->pluck('email')->all()));
@endphp

<style>
    .ss-tabs { display:flex; gap:6px; margin-bottom:14px; flex-wrap:wrap; }
    .ss-grid { display:grid; grid-template-columns: minmax(0, 3fr) minmax(280px, 2fr); gap:16px; align-items:start; }
    @media (max-width: 1100px) { .ss-grid { grid-template-columns: 1fr; } }
    .ss-preview { background: var(--ei-neutral-soft); border-radius: 8px; padding: 12px 14px; font-size: 13px; white-space: pre-wrap; }
    .ss-check { display:flex; align-items:center; gap:8px; font-size:14px; font-weight:400; margin:4px 0; }
</style>

<div class="ei-page" style="max-width:1250px;">
    <x-page-header title="Seguridad social a los puertos" subtitle="Un solo correo por nómina con el Excel ACTUALIZAR SPIA, las cédulas y las planillas.">
        <a href="{{ route('drivers.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-arrow-left"></i> Conductores</a>
    </x-page-header>

    @if(session('warning'))<div class="alert alert-warning">{{ session('warning') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="ss-tabs">
        @foreach($payrolls as $key => $label)
            <a href="{{ route('drivers.social-security', ['nomina' => $key]) }}" class="ei-btn {{ $key === $payroll ? 'ei-btn-primary' : 'ei-btn-secondary' }}">Nómina {{ $label }}</a>
        @endforeach
    </div>

    @if($unassigned > 0)
        <div class="alert alert-info" style="font-size:13px;">
            <i class="bi bi-info-circle"></i> Hay {{ $unassigned }} conductor(es) activo(s) sin nómina. Para que salgan aquí, edítelos en Conductores y elija su nómina (Vidrios J&P o Pablo Rojas).
        </div>
    @endif

    <div class="ss-grid">
        <form method="POST" action="{{ route('drivers.social-security.send') }}" id="ss-form" class="ei-card" style="padding:18px 20px;">
            @csrf
            <input type="hidden" name="payroll" value="{{ $payroll }}">

            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:8px;">
                <h2 class="ei-card-title" style="margin:0;">Trabajadores de {{ $payrolls[$payroll] }}</h2>
                <a href="#" id="ss-excel" class="ei-btn ei-btn-secondary ei-btn-sm"><i class="bi bi-file-earmark-excel"></i> Ver Excel</a>
            </div>

            @if($workers->isEmpty())
                <p class="ei-cell-sub">No hay trabajadores activos en esta nómina. Asígnela en Conductores (campo "Nómina").</p>
            @else
                <div class="ei-table-wrap">
                    <table class="ei-table">
                        <thead>
                            <tr>
                                <th style="width:34px;"><input type="checkbox" id="ss-all" class="form-check-input" title="Todos"></th>
                                <th>Nombre</th><th>Cédula</th><th>Planilla</th><th>Copia cédula</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($workers as $w)
                                @php $expired = $w->social_security_date && \Carbon\Carbon::parse($w->social_security_date)->lt($today); @endphp
                                <tr>
                                    <td><input type="checkbox" name="ids[]" value="{{ $w->id }}" class="form-check-input ss-worker" data-name="{{ trim(mb_strtoupper($w->name)) }}" data-identity="{{ $w->identity }}" data-cedula="{{ $w->identity_document_path ? 1 : 0 }}" data-planilla="{{ $w->social_security_pdf ? 1 : 0 }}" {{ $oldIds->contains($w->id) ? 'checked' : '' }}></td>
                                    <td>
                                        <div class="ei-cell-main">{{ $w->name }}</div>
                                        <div class="ei-cell-sub">{{ $w->isPersonal() ? 'Personal' : 'Conductor' . ($w->vehicle_plate ? ' · ' . $w->vehicle_plate : '') }}</div>
                                    </td>
                                    <td class="ei-nowrap">{{ $w->identity }}</td>
                                    <td class="ei-nowrap">
                                        @if($w->social_security_pdf)
                                            <a href="{{ route('drivers.social-security-pdf', [$w, 'v' => substr(md5((string) $w->social_security_pdf), 0, 8)]) }}" target="_blank" class="ei-badge ei-badge-{{ $expired ? 'danger' : 'success' }}" style="text-decoration:none;">
                                                <i class="bi bi-file-earmark-pdf"></i> {{ $w->social_security_date ? ($expired ? 'Venció ' : 'Hasta ') . \Carbon\Carbon::parse($w->social_security_date)->format('d/m/Y') : 'Ver' }}
                                            </a>
                                        @else
                                            <span class="ei-badge ei-badge-warning">Sin planilla</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($w->identity_document_path)
                                            <a href="{{ route('drivers.identity-document', [$w, 'v' => substr(md5((string) $w->identity_document_path), 0, 8)]) }}" target="_blank" class="ei-badge ei-badge-success" style="text-decoration:none;"><i class="bi bi-person-vcard"></i> Ver</a>
                                        @else
                                            <a href="{{ route('drivers.edit', $w) }}" class="ei-badge ei-badge-warning" style="text-decoration:none;">Falta · subir</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div style="border-top:1px solid var(--ei-border); margin-top:16px; padding-top:14px;">
                <label style="font-weight:600; font-size:14px;">Para</label>
                @forelse($recipients as $r)
                    <label class="ss-check"><input type="checkbox" class="form-check-input" style="margin:0;" name="recipients[]" value="{{ $r->email }}" {{ $oldRecipients->contains($r->email) ? 'checked' : '' }}>
                        {{ $r->email }} @if($r->name)<span class="ei-cell-sub">· {{ $r->name }}</span>@endif</label>
                @empty
                    <p class="ei-cell-sub">No hay destinatarios guardados; agréguelos a la derecha o escríbalos abajo.</p>
                @endforelse
                <input type="text" name="extra_recipients" class="ei-input" style="margin-top:6px;" value="{{ old('extra_recipients') }}" placeholder="Otros correos solo para este envío (separados por coma)">
            </div>

            <div style="display:grid; grid-template-columns:1fr 2fr; gap:12px; margin-top:14px;">
                <div class="ei-field">
                    <label for="ss-mailbox">Desde</label>
                    <select id="ss-mailbox" name="mailbox_id" class="ei-select" required>
                        @forelse($mailboxes as $box)
                            <option value="{{ $box->id }}" {{ (int) old('mailbox_id') === $box->id ? 'selected' : '' }}>{{ $box->email }}</option>
                        @empty
                            <option value="">No tiene buzones asignados</option>
                        @endforelse
                    </select>
                </div>
                <div class="ei-field">
                    <label for="ss-subject">Asunto</label>
                    <input type="text" id="ss-subject" name="subject" class="ei-input" required maxlength="255" value="{{ old('subject', $subject) }}">
                </div>
            </div>

            <div class="ei-field" style="margin-top:12px;">
                <label for="ss-intro">Mensaje <span class="ei-cell-sub">(debajo se agrega sola la lista de nombres y cédulas)</span></label>
                <textarea id="ss-intro" name="intro" class="ei-input" rows="4" maxlength="5000">{{ old('intro', $intro) }}</textarea>
            </div>

            <div style="margin-top:10px;">
                <div style="font-size:13px; font-weight:600; margin-bottom:4px;">Así sale el correo</div>
                <div class="ss-preview" id="ss-preview"></div>
                <div class="ei-cell-sub" id="ss-attachments" style="margin-top:6px;"></div>
            </div>

            <div class="ei-actions" style="justify-content:flex-end; margin-top:16px;">
                <button type="submit" class="ei-btn ei-btn-primary" {{ $workers->isEmpty() || $mailboxes->isEmpty() ? 'disabled' : '' }}><i class="bi bi-send"></i> Enviar seguridad social</button>
            </div>
        </form>

        <div class="ei-card" style="padding:18px 20px;">
            <h2 class="ei-card-title" style="margin:0 0 10px;"><i class="bi bi-people"></i> Destinatarios guardados</h2>
            <p class="ei-cell-sub" style="margin-top:0;">Los correos de los puertos que reciben la seguridad social. Sirven para las dos nóminas.</p>
            @foreach($recipients as $r)
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:6px 0; border-top:1px dashed #eef0f3; font-size:13px;">
                    <span>{{ $r->email }} @if($r->name)<span class="ei-cell-sub">· {{ $r->name }}</span>@endif</span>
                    <form method="POST" action="{{ route('drivers.social-security.recipients.destroy', $r) }}" class="ei-confirm-delete" data-name="{{ $r->email }}" data-action="Quitar" data-message="Deja de recibir la seguridad social." style="margin:0;">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="ei-icon-btn ei-danger" title="Quitar"><i class="bi bi-x-lg"></i></button>
                    </form>
                </div>
            @endforeach
            <form method="POST" action="{{ route('drivers.social-security.recipients.store') }}" style="margin-top:12px; display:grid; gap:8px;">
                @csrf
                <input type="email" name="email" class="ei-input" required placeholder="correo@puerto.com">
                <input type="text" name="name" class="ei-input" placeholder="Nombre (opcional), p. ej. SPRBUN">
                <button type="submit" class="ei-btn ei-btn-secondary"><i class="bi bi-plus-lg"></i> Agregar destinatario</button>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const boxes = Array.from(document.querySelectorAll('.ss-worker'));
    const all = document.getElementById('ss-all');
    const intro = document.getElementById('ss-intro');
    const excelUrl = @json(route('drivers.social-security.excel', ['nomina' => $payroll]));

    function render() {
        const chosen = boxes.filter(b => b.checked);
        document.getElementById('ss-preview').textContent =
            intro.value.trim() + '\n\n' + chosen.map(b => b.dataset.name + '  ' + b.dataset.identity).join('\n');
        const cedulas = chosen.filter(b => b.dataset.cedula === '1').length;
        const planillas = chosen.filter(b => b.dataset.planilla === '1').length;
        const missing = chosen.length * 2 - cedulas - planillas;
        document.getElementById('ss-attachments').innerHTML =
            '<i class="bi bi-paperclip"></i> Adjuntos: Excel con ' + chosen.length + ' trabajador(es), ' + cedulas + ' cédula(s) y ' + planillas + ' planilla(s)' +
            (missing > 0 ? ' · <span style="color:var(--ei-danger, #b91c1c);">faltan ' + missing + ' documento(s)</span>' : '') + '.';
        if (all) all.checked = chosen.length === boxes.length && boxes.length > 0;
        document.getElementById('ss-excel').href = excelUrl + '&' + chosen.map(b => 'ids[]=' + b.value).join('&');
    }

    boxes.forEach(b => b.addEventListener('change', render));
    if (all) all.addEventListener('change', () => { boxes.forEach(b => b.checked = all.checked); render(); });
    intro.addEventListener('input', render);
    document.getElementById('ss-excel').addEventListener('click', e => {
        if (!boxes.some(b => b.checked)) { e.preventDefault(); }
    });
    render();
})();
</script>
@endsection
