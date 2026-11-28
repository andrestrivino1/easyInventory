@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php
    $params = ['uid' => $message['uid'], 'folder' => $folder];
    $visible = collect($message['attachments'])->reject(fn ($a) => $a['inline'] && $a['content_id']);
    $size = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, round($b / 1024)) . ' KB';
@endphp

<div class="ei-page" style="max-width:1100px;">
    <div class="ei-page-header">
        <div style="min-width:0;">
            <a href="{{ route('mail.index', ['folder' => $folder]) }}" class="ei-btn ei-btn-ghost ei-btn-sm" style="margin:0 0 6px -10px;"><i class="bi bi-arrow-left"></i> Correo</a>
            <h1 class="ei-title" style="word-break:break-word;">{{ $message['subject'] }}</h1>
        </div>
        <div class="ei-header-actions">
            <a href="{{ route('mail.compose', $params + ['mode' => 'reply']) }}" class="ei-btn ei-btn-primary"><i class="bi bi-reply"></i> Responder</a>
            <a href="{{ route('mail.compose', $params + ['mode' => 'reply_all']) }}" class="ei-btn ei-btn-secondary"><i class="bi bi-reply-all"></i> Responder a todos</a>
            <a href="{{ route('mail.compose', $params + ['mode' => 'forward']) }}" class="ei-btn ei-btn-secondary"><i class="bi bi-forward"></i> Reenviar</a>
        </div>
    </div>

    <div class="ei-card" style="padding:14px 18px; margin-bottom:12px;">
        <dl class="ei-facts" style="margin:0;">
            <div><dt>De</dt><dd>{{ $message['from_name'] }} &lt;{{ $message['from_email'] }}&gt;</dd></div>
            <div><dt>Fecha</dt><dd>{{ $message['date'] ? $message['date']->format('d/m/Y H:i') : '—' }}</dd></div>
            <div style="grid-column: span 2;"><dt>Para</dt><dd>{{ implode(', ', $message['to']) ?: '—' }}</dd></div>
            @if($message['cc'])
                <div style="grid-column: span 2;"><dt>CC</dt><dd>{{ implode(', ', $message['cc']) }}</dd></div>
            @endif
        </dl>
        @if($visible->isNotEmpty())
            <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:12px;">
                @foreach($visible as $index => $a)
                    <a href="{{ route('mail.attachment', $params + ['index' => $index]) }}" class="ei-btn ei-btn-secondary ei-btn-sm">
                        <i class="bi bi-paperclip"></i> {{ $a['name'] }} <span class="ei-cell-sub">({{ $size($a['size']) }})</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    @if($hasRemoteImages)
        <div class="alert alert-info" id="mail-images-note" style="display:flex; justify-content:space-between; align-items:center; gap:10px;">
            <span>Las imágenes externas están bloqueadas para proteger la privacidad.</span>
            <button type="button" class="ei-btn ei-btn-secondary ei-btn-sm" id="mail-show-images">Mostrar imágenes</button>
        </div>
    @endif

    {{-- Sin allow-scripts ni allow-same-origin: el correo no puede ejecutar código en el sistema. --}}
    <div class="ei-card" style="padding:0; overflow:hidden;">
        <iframe id="mail-body" src="{{ route('mail.body', $params) }}" sandbox="allow-popups allow-popups-to-escape-sandbox"
            referrerpolicy="no-referrer" style="width:100%; height:70vh; border:0; display:block; background:#fff;" title="Contenido del correo"></iframe>
    </div>
</div>

@if($hasRemoteImages)
    <script>
        document.getElementById('mail-show-images').addEventListener('click', function () {
            document.getElementById('mail-body').src = @json(route('mail.body', $params + ['images' => 1]));
            document.getElementById('mail-images-note').remove();
        });
    </script>
@endif
@endsection
