@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php
    $editing = $mailbox->exists;
    $assigned = collect(old('users', $editing ? $mailbox->users->pluck('id')->all() : []))->map(fn ($id) => (int) $id);
    $defaults = config('mailbox');
@endphp

<div class="ei-page" style="max-width:760px;">
    <x-page-header :title="$editing ? 'Editar buzón' : 'Nuevo buzón'" subtitle="La contraseña se guarda cifrada y nunca se muestra.">
        <a href="{{ route('mailboxes.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-arrow-left"></i> Buzones</a>
    </x-page-header>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ $editing ? route('mailboxes.update', $mailbox) : route('mailboxes.store') }}" class="ei-card" style="padding:20px;" autocomplete="off">
        @csrf
        @if($editing) @method('PUT') @endif

        <div class="ei-field" style="margin-bottom:14px;">
            <label for="mb-email">Correo</label>
            <input type="email" id="mb-email" name="email" class="ei-input" required value="{{ old('email', $mailbox->email) }}" placeholder="importaciones@vidriosjyp.com.co">
        </div>
        <div class="ei-field" style="margin-bottom:14px;">
            <label for="mb-name">Nombre del remitente <span class="ei-cell-sub">(lo que ven quienes reciben; opcional)</span></label>
            <input type="text" id="mb-name" name="name" class="ei-input" value="{{ old('name', $mailbox->name) }}" placeholder="Vidrios J&P - Importaciones">
        </div>
        <div class="ei-field" style="margin-bottom:14px;">
            <label for="mb-password">Contraseña del buzón <span class="ei-cell-sub">(GoDaddy: la del correo · Gmail: una contraseña de aplicación)</span></label>
            <input type="password" id="mb-password" name="password" class="ei-input" {{ $editing ? '' : 'required' }} autocomplete="new-password"
                placeholder="{{ $editing ? 'Dejar vacío para conservar la actual' : '' }}">
        </div>

        <div style="border-top:1px solid var(--ei-border); margin:18px 0 14px; padding-top:14px;">
            <label style="font-weight:600; font-size:14px;">Quién lo usa</label>
            <label class="d-flex align-items-center gap-2" style="font-size:14px; font-weight:400; margin:8px 0;">
                <input type="checkbox" class="form-check-input" style="margin:0;" name="for_everyone" value="1" id="mb-everyone" {{ old('for_everyone', $mailbox->for_everyone) ? 'checked' : '' }}>
                Para todos los admin y funcionarios <span class="ei-cell-sub">(por ejemplo info@)</span>
            </label>
            <div id="mb-users" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(230px, 1fr)); gap:6px 16px; margin-top:6px;">
                @foreach($users as $u)
                    <label class="d-flex align-items-center gap-2" style="font-size:14px; font-weight:400; margin:0;">
                        <input type="checkbox" class="form-check-input" style="margin:0;" name="users[]" value="{{ $u->id }}" {{ $assigned->contains($u->id) ? 'checked' : '' }}>
                        <span>{{ $u->nombre_completo ?: $u->name }} <span class="ei-cell-sub">· {{ $u->rol }}</span></span>
                    </label>
                @endforeach
            </div>
            <small style="color:var(--ei-text-soft);">Un buzón compartido (como importaciones@) se marca a varias personas.</small>
        </div>

        <details style="border-top:1px solid var(--ei-border); padding-top:14px; margin-bottom:14px;">
            <summary style="cursor:pointer; font-size:14px; font-weight:600;">Servidor (opcional · para Gmail)</summary>
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin:10px 0;">
                <button type="button" class="ei-btn ei-btn-secondary ei-btn-sm" id="mb-gmail"><i class="bi bi-google"></i> Usar Gmail</button>
                <button type="button" class="ei-btn ei-btn-ghost ei-btn-sm" id="mb-default">Volver a GoDaddy (.env)</button>
                <span class="ei-cell-sub">Gmail pide la verificación en dos pasos y una <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">contraseña de aplicación</a>.</span>
            </div>
            <p style="font-size:13px; color:var(--ei-text-soft); margin:8px 0;">Vacío = lo del .env: {{ $defaults['host'] ?: '—' }}:{{ $defaults['port'] }} ({{ $defaults['encryption'] }}), enviados en "{{ $defaults['sent_folder'] }}".</p>
            <div style="display:grid; grid-template-columns:2fr 1fr 1fr; gap:10px;">
                <div class="ei-field"><label for="mb-host">Servidor IMAP</label><input type="text" id="mb-host" name="imap_host" class="ei-input" value="{{ old('imap_host', $mailbox->imap_host) }}"></div>
                <div class="ei-field"><label for="mb-port">Puerto</label><input type="number" id="mb-port" name="imap_port" class="ei-input" value="{{ old('imap_port', $mailbox->imap_port) }}"></div>
                <div class="ei-field"><label for="mb-enc">Cifrado</label>
                    <select id="mb-enc" name="imap_encryption" class="ei-select">
                        <option value="">Predeterminado</option>
                        @foreach(['ssl', 'tls', 'starttls'] as $enc)
                            <option value="{{ $enc }}" {{ old('imap_encryption', $mailbox->imap_encryption) === $enc ? 'selected' : '' }}>{{ strtoupper($enc) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div style="display:grid; grid-template-columns:2fr 1fr 1fr; gap:10px; margin-top:10px;">
                <div class="ei-field"><label for="mb-smtp-host">Servidor de salida (SMTP)</label><input type="text" id="mb-smtp-host" name="smtp_host" class="ei-input" value="{{ old('smtp_host', $mailbox->smtp_host) }}" placeholder="Vacío = {{ config('mail.mailers.smtp.host') }}"></div>
                <div class="ei-field"><label for="mb-smtp-port">Puerto</label><input type="number" id="mb-smtp-port" name="smtp_port" class="ei-input" value="{{ old('smtp_port', $mailbox->smtp_port) }}"></div>
                <div class="ei-field"><label for="mb-smtp-enc">Cifrado</label>
                    <select id="mb-smtp-enc" name="smtp_encryption" class="ei-select">
                        <option value="">Predeterminado</option>
                        @foreach(['ssl', 'tls'] as $enc)
                            <option value="{{ $enc }}" {{ old('smtp_encryption', $mailbox->smtp_encryption) === $enc ? 'selected' : '' }}>{{ strtoupper($enc) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="ei-field" style="margin-top:10px;"><label for="mb-sent">Carpeta de enviados</label><input type="text" id="mb-sent" name="sent_folder" class="ei-input" value="{{ old('sent_folder', $mailbox->sent_folder) }}"></div>
        </details>

        <label class="d-flex align-items-center gap-2" style="font-size:14px; font-weight:400; margin:0 0 18px;">
            <input type="checkbox" class="form-check-input" style="margin:0;" name="active" value="1" {{ old('active', $mailbox->active ?? true) ? 'checked' : '' }}>
            Activo
        </label>

        <div class="ei-actions" style="justify-content:flex-end;">
            <a href="{{ route('mailboxes.index') }}" class="ei-btn ei-btn-ghost">Cancelar</a>
            <button type="submit" class="ei-btn ei-btn-primary"><i class="bi bi-check-lg"></i> Guardar</button>
        </div>
    </form>
</div>

<script>
    // Si es para todos, la lista individual no aplica.
    (function () {
        const all = document.getElementById('mb-everyone');
        const list = document.getElementById('mb-users');
        const sync = () => { list.style.opacity = all.checked ? .4 : 1; list.querySelectorAll('input').forEach(i => i.disabled = all.checked); };
        all.addEventListener('change', sync);
        sync();
    })();

    // Datos de servidor de Gmail / volver a los del .env.
    (function () {
        const set = (values) => Object.entries(values).forEach(([id, v]) => { document.getElementById(id).value = v; });
        document.getElementById('mb-gmail').addEventListener('click', () => set({
            'mb-host': 'imap.gmail.com', 'mb-port': 993, 'mb-enc': 'ssl',
            'mb-smtp-host': 'smtp.gmail.com', 'mb-smtp-port': 465, 'mb-smtp-enc': 'ssl', 'mb-sent': '[Gmail]/Enviados',
        }));
        document.getElementById('mb-default').addEventListener('click', () => set({
            'mb-host': '', 'mb-port': '', 'mb-enc': '', 'mb-smtp-host': '', 'mb-smtp-port': '', 'mb-smtp-enc': '', 'mb-sent': '',
        }));
    })();
</script>
@endsection
