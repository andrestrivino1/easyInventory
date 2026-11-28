@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php
    $titles = ['new' => 'Redactar correo', 'reply' => 'Responder', 'reply_all' => 'Responder a todos', 'forward' => 'Reenviar'];
    $forwardable = $mode === 'forward' && $original
        ? collect($original['attachments'])->reject(fn ($a) => $a['inline'] && $a['content_id'])
        : collect();
@endphp

<div class="ei-page" style="max-width:900px;">
    <x-page-header :title="$titles[$mode]" :subtitle="'Se envía desde ' . (config('mail.from.address') ?: 'el correo configurado')">
        <a href="{{ $original ? route('mail.show', ['uid' => $uid, 'folder' => $folder]) : route('mail.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-x-lg"></i> Cancelar</a>
    </x-page-header>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('mail.send') }}" enctype="multipart/form-data" class="ei-card" style="padding:18px;">
        @csrf
        <input type="hidden" name="in_reply_to" value="{{ old('in_reply_to', $draft['in_reply_to']) }}">
        @if($system)
            <input type="hidden" name="attach" value="{{ request('attach') }}">
        @endif
        @if($mode === 'forward' && $original)
            <input type="hidden" name="forward_folder" value="{{ $folder }}">
            <input type="hidden" name="forward_uid" value="{{ $uid }}">
        @endif

        <div class="ei-field" style="margin-bottom:12px;">
            <label for="mail-to">Para</label>
            <input type="text" id="mail-to" name="to" class="ei-input" required value="{{ old('to', $draft['to']) }}" placeholder="correo@ejemplo.com, otro@ejemplo.com">
        </div>
        <div class="ei-field" style="margin-bottom:12px;">
            <label for="mail-cc">CC</label>
            <input type="text" id="mail-cc" name="cc" class="ei-input" value="{{ old('cc', $draft['cc']) }}">
        </div>
        <div class="ei-field" style="margin-bottom:12px;">
            <label for="mail-subject">Asunto</label>
            <input type="text" id="mail-subject" name="subject" class="ei-input" required maxlength="255" value="{{ old('subject', $draft['subject']) }}">
        </div>
        <div class="ei-field" style="margin-bottom:12px;">
            <label for="mail-body">Mensaje</label>
            <textarea id="mail-body" name="body" class="ei-input" rows="14" style="font-family:inherit; resize:vertical;">{{ old('body', $draft['body']) }}</textarea>
        </div>

        @if($system)
            <div class="ei-field" style="margin-bottom:12px;">
                <label>Documento adjunto</label>
                <div><span class="ei-badge ei-badge-primary"><i class="bi bi-file-earmark-pdf"></i> {{ $system['label'] }}</span></div>
            </div>
        @endif

        @if($forwardable->isNotEmpty())
            <div class="ei-field" style="margin-bottom:12px;">
                <label>Adjuntos del correo original</label>
                @foreach($forwardable as $index => $a)
                    <label class="d-flex align-items-center gap-2" style="font-size:13px; font-weight:400;">
                        <input type="checkbox" class="form-check-input" style="margin:0;" name="forward_attachments[]" value="{{ $index }}" checked> {{ $a['name'] }}
                    </label>
                @endforeach
            </div>
        @endif

        <div class="ei-field" style="margin-bottom:16px;">
            <label for="mail-files">Adjuntar archivos <span class="ei-cell-sub">(máximo {{ round(config('mailbox.max_attachments_kb') / 1024) }} MB en total)</span></label>
            <input type="file" id="mail-files" name="attachments[]" class="ei-input" multiple>
        </div>

        <div class="ei-actions" style="justify-content:flex-end;">
            <button type="submit" class="ei-btn ei-btn-primary" id="mail-send"><i class="bi bi-send"></i> Enviar</button>
        </div>
    </form>
</div>

<script>
    // Evita doble envío mientras el servidor manda el correo.
    document.querySelector('form[action="{{ route('mail.send') }}"]').addEventListener('submit', function () {
        const button = document.getElementById('mail-send');
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Enviando…';
    });
</script>
@endsection
