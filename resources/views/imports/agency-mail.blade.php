@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php
    $oldDocs = collect(old('documents', []));
    $oldRecipients = collect(old('recipients', $recipients->pluck('email')->all()));
@endphp

<style>
    .ag-grid { display:grid; grid-template-columns: minmax(0, 3fr) minmax(280px, 2fr); gap:16px; align-items:start; }
    @media (max-width: 1100px) { .ag-grid { grid-template-columns: 1fr; } }
    .ag-check { display:flex; align-items:center; gap:8px; font-size:14px; font-weight:400; margin:4px 0; }
    .ag-doc { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:8px 0; border-top:1px dashed #eef0f3; }
    .ag-doc:first-child { border-top:0; }
    .ag-preview { background: var(--ei-neutral-soft); border-radius: 8px; padding: 12px 14px; font-size: 13px; white-space: pre-wrap; }
</style>

<div class="ei-page" style="max-width:1250px;">
    <x-page-header title="Enviar a la agencia · {{ $import->do_code }}" subtitle="Elija los documentos que la agencia de aduanas necesita para nacionalizar y envíelos por correo.">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('imports.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-arrow-left"></i> Importaciones</a>
    </x-page-header>

    @if(session('warning'))<div class="alert alert-warning">{{ session('warning') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="ag-grid">
        <form method="POST" action="{{ route('imports.agency-mail.send', $import->id) }}" id="ag-form" class="ei-card" style="padding:18px 20px;">
            @csrf

            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:6px;">
                <h2 class="ei-card-title" style="margin:0;">Documentos</h2>
                <label class="ag-check" style="margin:0;"><input type="checkbox" id="ag-all" class="form-check-input" style="margin:0;"> Todos</label>
            </div>
            <p class="ei-cell-sub" style="margin-top:0;">Marque solo los que se pueden enviar a la agencia. Con "Ver" puede revisarlos antes. A la agencia le llegan como "Archivo 1", "Archivo 2"… en el orden de esta lista (sin "Low").</p>

            <div>
                @foreach($documents as $key => $doc)
                    <div class="ag-doc">
                        <label class="ag-check" style="margin:0;">
                            <input type="checkbox" name="documents[]" value="{{ $key }}" class="form-check-input ag-doc-check" style="margin:0;" data-label="{{ $doc['sent'] }}" {{ $oldDocs->contains($key) ? 'checked' : '' }}>
                            {{ $doc['label'] }}
                        </label>
                        @if($key === 'report')
                            <a href="{{ route('imports.report', $import->id) }}" target="_blank" class="ei-badge ei-badge-info" style="text-decoration:none;"><i class="bi bi-eye"></i> Ver</a>
                        @else
                            <a href="{{ route('imports.view', [$import->id, $key]) }}" target="_blank" class="ei-badge ei-badge-info" style="text-decoration:none;"><i class="bi bi-eye"></i> Ver</a>
                        @endif
                    </div>
                @endforeach
                @if(count($documents) === 1)
                    <p class="ei-cell-sub" style="margin-top:8px;">Este DO todavía no tiene documentos cargados (invoice, packing list, BL…). Súbalos en "Editar".</p>
                @endif
            </div>

            <div style="border-top:1px solid var(--ei-border); margin-top:16px; padding-top:14px;">
                <label style="font-weight:600; font-size:14px;">Para (agencia de aduanas)</label>
                @forelse($recipients as $r)
                    <label class="ag-check"><input type="checkbox" class="form-check-input" style="margin:0;" name="recipients[]" value="{{ $r->email }}" {{ $oldRecipients->contains($r->email) ? 'checked' : '' }}>
                        {{ $r->email }} @if($r->name)<span class="ei-cell-sub">· {{ $r->name }}</span>@endif</label>
                @empty
                    <p class="ei-cell-sub">No hay correos de la agencia guardados; agréguelos a la derecha o escríbalos abajo.</p>
                @endforelse
                <input type="text" name="extra_recipients" class="ei-input" style="margin-top:6px;" value="{{ old('extra_recipients') }}" placeholder="Otros correos solo para este envío (separados por coma)">
                <input type="text" name="cc" class="ei-input" style="margin-top:6px;" value="{{ old('cc') }}" placeholder="Con copia (CC), opcional">
            </div>

            @if($import->containers->isNotEmpty())
                <div style="margin-top:14px;">
                    <label style="font-weight:600; font-size:14px;">Tamaño del contenedor <span class="ei-cell-sub">(opcional, va en el asunto; p. ej. 40' HC)</span></label>
                    <div id="ag-sizes" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(230px, 1fr)); gap:8px; margin-top:4px;">
                        @foreach($import->containers as $c)
                            <div style="display:flex; align-items:center; gap:8px; font-size:13px;">
                                <span style="white-space:nowrap;">{{ $c->label }}</span>
                                <input type="text" name="sizes[{{ $c->id }}]" class="ei-input ag-size" maxlength="30" data-label="{{ $c->label }}" value="{{ old('sizes.' . $c->id, $c->size) }}" placeholder="Tamaño">
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div style="display:grid; grid-template-columns:1fr 2fr; gap:12px; margin-top:14px;">
                <div class="ei-field">
                    <label for="ag-mailbox">Desde</label>
                    <select id="ag-mailbox" name="mailbox_id" class="ei-select" required>
                        @forelse($mailboxes as $box)
                            <option value="{{ $box->id }}" {{ (int) old('mailbox_id') === $box->id ? 'selected' : '' }}>{{ $box->email }}</option>
                        @empty
                            <option value="">No tiene buzones asignados</option>
                        @endforelse
                    </select>
                </div>
                <div class="ei-field">
                    <label for="ag-subject">Asunto</label>
                    <input type="text" id="ag-subject" name="subject" class="ei-input" required maxlength="255" value="{{ old('subject', $subject) }}">
                </div>
            </div>
            @if($mailboxes->isEmpty())
                <div class="alert alert-warning" style="font-size:13px; margin-top:10px;">Su usuario no tiene un buzón de correo asignado. Pídale al administrador que se lo asigne en Correo → Buzones.</div>
            @endif

            <div class="ei-field" style="margin-top:12px;">
                <label for="ag-intro">Mensaje</label>
                <textarea id="ag-intro" name="intro" class="ei-input" rows="7" maxlength="5000">{{ old('intro', $intro) }}</textarea>
            </div>

            <div style="margin-top:10px;">
                <div style="font-size:13px; font-weight:600; margin-bottom:4px;">Así sale el correo</div>
                <div class="ag-preview" id="ag-preview"></div>
                <div class="ei-cell-sub" id="ag-files" style="margin-top:6px;"></div>
            </div>

            <div class="ei-actions" style="justify-content:flex-end; margin-top:16px;">
                <button type="submit" id="ag-send" class="ei-btn ei-btn-primary" {{ $mailboxes->isEmpty() ? 'disabled' : '' }}><i class="bi bi-send"></i> Enviar a la agencia</button>
            </div>
        </form>

        <div style="display:grid; gap:16px;">
            <div class="ei-card" style="padding:18px 20px;">
                <h2 class="ei-card-title" style="margin:0 0 10px;"><i class="bi bi-building"></i> Correos de la agencia</h2>
                <p class="ei-cell-sub" style="margin-top:0;">Quedan guardados para todos los DO.</p>
                @foreach($recipients as $r)
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:6px 0; border-top:1px dashed #eef0f3; font-size:13px;">
                        <span>{{ $r->email }} @if($r->name)<span class="ei-cell-sub">· {{ $r->name }}</span>@endif</span>
                        <form method="POST" action="{{ route('imports.agency-mail.recipients.destroy', $r) }}" class="ei-confirm-delete" data-name="{{ $r->email }}" data-action="Quitar" data-message="Deja de aparecer como correo de la agencia." style="margin:0;">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="ei-icon-btn ei-danger" title="Quitar"><i class="bi bi-x-lg"></i></button>
                        </form>
                    </div>
                @endforeach
                <form method="POST" action="{{ route('imports.agency-mail.recipients.store') }}" style="margin-top:12px; display:grid; gap:8px;">
                    @csrf
                    <input type="email" name="email" class="ei-input" required placeholder="correo@agencia.com">
                    <input type="text" name="name" class="ei-input" placeholder="Nombre (opcional), p. ej. Agencia - Operaciones">
                    <button type="submit" class="ei-btn ei-btn-secondary"><i class="bi bi-plus-lg"></i> Agregar correo</button>
                </form>
            </div>

            <div class="ei-card" style="padding:18px 20px;">
                <h2 class="ei-card-title" style="margin:0 0 10px;"><i class="bi bi-clock-history"></i> Envíos de este DO</h2>
                @forelse($history as $log)
                    <div style="padding:6px 0; border-top:1px dashed #eef0f3; font-size:13px;">
                        <div><strong>{{ $log->created_at->format('d/m/Y H:i') }}</strong> · {{ optional($log->user)->nombre_completo ?: optional($log->user)->name }}
                            @if($log->status !== 'enviado')<span class="ei-badge ei-badge-danger">No se envió</span>@endif
                        </div>
                        <div class="ei-cell-sub">Para: {{ $log->to }}</div>
                        <div class="ei-cell-sub">{{ collect($log->attachments)->pluck('name')->implode(' · ') }}</div>
                    </div>
                @empty
                    <p class="ei-cell-sub" style="margin:0;">Todavía no se han enviado documentos de este DO a la agencia.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const docs = Array.from(document.querySelectorAll('.ag-doc-check'));
    const all = document.getElementById('ag-all');
    const intro = document.getElementById('ag-intro');

    function render() {
        const chosen = docs.filter(d => d.checked);
        document.getElementById('ag-preview').textContent = intro.value.trim();
        // Solo para usted (no sale en el correo): qué documento es cada archivo adjunto.
        document.getElementById('ag-files').textContent = chosen.length
            ? 'Adjuntos (a la agencia le llegan solo como "Archivo N"): ' + chosen.map((d, i) => 'Archivo ' + (i + 1) + ' = ' + d.dataset.label).join(' · ')
            : 'Ningún documento elegido.';
        all.checked = chosen.length === docs.length && docs.length > 0;
    }

    docs.forEach(d => d.addEventListener('change', render));
    all.addEventListener('change', () => { docs.forEach(d => d.checked = all.checked); render(); });
    intro.addEventListener('input', render);

    // Al escribir el tamaño, se actualiza la lista de contenedores en el asunto y en el mensaje.
    const sizes = Array.from(document.querySelectorAll('.ag-size'));
    const subject = document.getElementById('ag-subject');
    const containerText = () => sizes.map(s => s.dataset.label + (s.value.trim() ? ' (' + s.value.trim() + ')' : '')).join(', ');
    let prevContainers = containerText();
    sizes.forEach(s => s.addEventListener('input', function () {
        const next = containerText();
        if (prevContainers && next !== prevContainers) {
            subject.value = subject.value.split(prevContainers).join(next);
            intro.value = intro.value.split(prevContainers).join(next);
        }
        prevContainers = next;
        render();
    }));
    document.getElementById('ag-form').addEventListener('submit', function (e) {
        if (!docs.some(d => d.checked)) { e.preventDefault(); alert('Elija al menos un documento para la agencia.'); }
    });
    render();
})();
</script>
@endsection
