@extends('mail.layout')

@section('mail')
@php
    $params = ['uid' => $message['uid'], 'folder' => $folder, 'buzon' => $mailAccount->id];
    $visible = collect($message['attachments'])->reject(fn ($a) => $a['inline'] && $a['content_id']);
    $size = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, round($b / 1024)) . ' KB';
    $sender = $message['from_name'] ?: $message['from_email'];
    $backUrl = route('mail.index', ['folder' => $folder, 'buzon' => $mailAccount->id]);
    $flagged = !empty($message['flagged']);
@endphp

<form method="POST" action="{{ route('mail.bulk') }}" id="mc-read-actions">
    @csrf
    <input type="hidden" name="folder" value="{{ $folder }}">
    <input type="hidden" name="buzon" value="{{ $mailAccount->id }}">
    <input type="hidden" name="uids[]" value="{{ $message['uid'] }}">
    <input type="hidden" name="back" value="{{ $backUrl }}">
    <div class="mc-toolbar">
        <a href="{{ $backUrl }}" class="mc-icon-btn" title="Volver"><i class="bi bi-arrow-left"></i></a>
        @if(!empty($special['archive']) && $folder !== $special['archive'])
            <button type="submit" name="action" value="archive" class="mc-icon-btn" title="Archivar"><i class="bi bi-archive"></i></button>
        @endif
        @if(!empty($special['trash']) && $folder !== $special['trash'])
            <button type="submit" name="action" value="delete" class="mc-icon-btn" title="Eliminar"><i class="bi bi-trash"></i></button>
        @endif
        <button type="submit" name="action" value="unread" class="mc-icon-btn" title="Marcar como no leído"><i class="bi bi-envelope"></i></button>
        <span class="mc-spacer"></span>
        <button type="submit" name="action" value="{{ $flagged ? 'unstar' : 'star' }}" class="mc-icon-btn" title="{{ $flagged ? 'Quitar destacado' : 'Destacar' }}"
            onclick="this.form.back.value = @json(request()->fullUrl());">
            <i class="bi bi-star{{ $flagged ? '-fill' : '' }}" style="{{ $flagged ? 'color:#f4b400;' : '' }}"></i>
        </button>
        <button type="button" class="mc-icon-btn" title="Responder" data-mc-compose data-mc-draft="{{ json_encode($drafts['reply']) }}"><i class="bi bi-reply"></i></button>
    </div>
</form>

<div class="mc-read">
    <h1>{{ $message['subject'] }}</h1>

    <div class="mc-sender">
        <div class="mc-avatar" aria-hidden="true">{{ mb_substr(trim($sender) ?: '?', 0, 1) }}</div>
        <div class="mc-sender-meta">
            <div style="display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap;">
                <div><strong>{{ $message['from_name'] ?: $message['from_email'] }}</strong>
                    @if($message['from_name'])<span>&lt;{{ $message['from_email'] }}&gt;</span>@endif
                </div>
                <span>{{ $message['date'] ? $message['date']->translatedFormat('j M Y, H:i') : '' }}</span>
            </div>
            <div>para {{ implode(', ', $message['to']) ?: '—' }}@if($message['cc']) · CC {{ implode(', ', $message['cc']) }}@endif</div>
        </div>
    </div>

    @if($hasRemoteImages)
        <div class="alert alert-info" id="mail-images-note" style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin:14px 0 0;">
            <span>Las imágenes externas están bloqueadas para proteger la privacidad.</span>
            <button type="button" class="ei-btn ei-btn-secondary ei-btn-sm" id="mail-show-images">Mostrar imágenes</button>
        </div>
    @endif

    {{-- Sin allow-scripts ni allow-same-origin: el correo no puede ejecutar código en el sistema. --}}
    <iframe id="mail-body" src="{{ route('mail.body', $params) }}" sandbox="allow-popups allow-popups-to-escape-sandbox"
        referrerpolicy="no-referrer" style="width:100%; height:60vh; border:0; display:block; margin-top:14px;" title="Contenido del correo"></iframe>

    @if($visible->isNotEmpty())
        <div class="mc-attachments">
            @foreach($visible as $index => $a)
                <a href="{{ route('mail.attachment', $params + ['index' => $index]) }}" class="mc-attachment" title="Descargar {{ $a['name'] }}">
                    <i class="bi bi-{{ str_contains($a['mime'], 'pdf') ? 'file-earmark-pdf' : (str_starts_with($a['mime'], 'image/') ? 'file-earmark-image' : 'paperclip') }}"></i>
                    <span>{{ $a['name'] }}</span>
                    <small class="ei-cell-sub">{{ $size($a['size']) }}</small>
                </a>
            @endforeach
        </div>
    @endif

    <div class="mc-reply-actions">
        <button type="button" class="mc-pill" data-mc-compose data-mc-draft="{{ json_encode($drafts['reply']) }}"><i class="bi bi-reply"></i> Responder</button>
        <button type="button" class="mc-pill" data-mc-compose data-mc-draft="{{ json_encode($drafts['reply_all']) }}"><i class="bi bi-reply-all"></i> Responder a todos</button>
        <button type="button" class="mc-pill" data-mc-compose data-mc-draft="{{ json_encode($drafts['forward']) }}"><i class="bi bi-forward"></i> Reenviar</button>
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
