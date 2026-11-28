@extends('mail.layout')

@section('mail')
@if(!$hasMailbox)
    <div class="mc-empty">
        <i class="bi bi-inboxes"></i>
        No tiene buzones de correo asignados.
        @if(Auth::user()->rol === 'admin')
            <div style="margin-top:12px;"><a href="{{ route('mailboxes.index') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Registrar buzones</a></div>
        @else
            <div style="margin-top:6px; font-size:13px;">Pida al administrador que le asigne uno.</div>
        @endif
    </div>
@elseif(!$configured)
    <div style="padding:24px;">
        <h2 class="ei-card-title" style="margin-top:0;">El correo no está configurado</h2>
        <p style="font-size:13px; margin-bottom:8px;">Para leer la bandeja, agregue en el <code>.env</code> del servidor los datos IMAP del buzón:</p>
        <pre style="background:var(--ei-neutral-soft); padding:10px; border-radius:8px; font-size:12px; margin:0;">IMAP_HOST=imap.secureserver.net
IMAP_PORT=993
IMAP_ENCRYPTION=ssl
IMAP_USERNAME=usuario@su-dominio.com
IMAP_PASSWORD=(contraseña del buzón)
IMAP_SENT_FOLDER=Sent</pre>
        <p style="font-size:13px; margin:8px 0 0;">Para enviar, los <code>MAIL_*</code>. Se puede redactar y enviar aunque la bandeja no esté configurada.</p>
    </div>
@else
    @php
        $from = $messages && $messages->total() ? ($messages->currentPage() - 1) * $messages->perPage() + 1 : 0;
        $to = $messages ? $from + count($messages->items()) - 1 : 0;
        $here = request()->fullUrl();
        $mbq = $mailAccount ? ['buzon' => $mailAccount->id] : [];
    @endphp

    <form method="POST" action="{{ route('mail.bulk') }}" id="mc-bulk">
        @csrf
        <input type="hidden" name="folder" value="{{ $folder }}">
        <input type="hidden" name="buzon" value="{{ $mailAccount->id }}">
        <input type="hidden" name="action" id="mc-bulk-action">
        <input type="hidden" name="back" value="{{ $here }}">

        <div class="mc-toolbar" id="mc-toolbar">
            <span class="mc-icon-btn" title="Seleccionar todo"><input type="checkbox" id="mc-select-all" aria-label="Seleccionar todo"></span>
            <a href="{{ route('mail.refresh', array_filter(['folder' => $folder, 'q' => $search]) + $mbq) }}" class="mc-icon-btn" title="Actualizar"><i class="bi bi-arrow-clockwise"></i></a>
            @if(!empty($special['archive']) && $folder !== $special['archive'])
                <button type="button" class="mc-icon-btn mc-selection-only" data-bulk="archive" title="Archivar"><i class="bi bi-archive"></i></button>
            @endif
            @if(!empty($special['trash']) && $folder !== $special['trash'])
                <button type="button" class="mc-icon-btn mc-selection-only" data-bulk="delete" title="Eliminar"><i class="bi bi-trash"></i></button>
            @endif
            <button type="button" class="mc-icon-btn mc-selection-only" data-bulk="read" title="Marcar como leído"><i class="bi bi-envelope-open"></i></button>
            <button type="button" class="mc-icon-btn mc-selection-only" data-bulk="unread" title="Marcar como no leído"><i class="bi bi-envelope"></i></button>
            <button type="button" class="mc-icon-btn mc-selection-only" data-bulk="star" title="Destacar"><i class="bi bi-star"></i></button>
            <span class="mc-spacer"></span>
            @if($messages && $messages->total())
                <span class="mc-range">{{ $from }}–{{ $to }} de {{ $messages->total() }}</span>
                <a class="mc-icon-btn" href="{{ $messages->previousPageUrl() ?: '#' }}" title="Más recientes" @if($messages->onFirstPage()) aria-disabled="true" style="opacity:.35; pointer-events:none;" @endif><i class="bi bi-chevron-left"></i></a>
                <a class="mc-icon-btn" href="{{ $messages->nextPageUrl() ?: '#' }}" title="Más antiguos" @if(!$messages->hasMorePages()) aria-disabled="true" style="opacity:.35; pointer-events:none;" @endif><i class="bi bi-chevron-right"></i></a>
            @endif
        </div>

        @if($error)
            <div class="alert alert-danger" style="margin:12px;">{{ $error }}</div>
        @endif

        @if($messages && count($messages->items()))
            <table class="mc-list">
                <tbody>
                    @foreach($messages as $m)
                        @php $url = route('mail.show', ['uid' => $m['uid'], 'folder' => $folder] + $mbq); @endphp
                        <tr class="{{ $m['seen'] ? 'is-read' : '' }}" data-href="{{ $url }}">
                            <td class="mc-check"><input type="checkbox" name="uids[]" value="{{ $m['uid'] }}" aria-label="Seleccionar"></td>
                            <td class="mc-star">
                                <button type="button" class="mc-star-btn {{ !empty($m['flagged']) ? 'on' : '' }}" data-star="{{ $m['uid'] }}"
                                    title="{{ !empty($m['flagged']) ? 'Destacado' : 'No destacado' }}"><i class="bi bi-star{{ !empty($m['flagged']) ? '-fill' : '' }}"></i></button>
                            </td>
                            <td class="mc-from" title="{{ $m['from_email'] }}">{{ $m['from_name'] ?: $m['from_email'] }}</td>
                            <td class="mc-subject">
                                <span class="mc-subject-text">{{ $m['subject'] }}</span>
                                @if($m['has_attachments'])<i class="bi bi-paperclip mc-clip" title="Tiene adjuntos"></i>@endif
                            </td>
                            <td class="mc-date" title="{{ $m['date'] ? $m['date']->format('d/m/Y H:i') : '' }}">
                                @if($m['date'])
                                    {{ $m['date']->isToday() ? $m['date']->format('H:i') : ($m['date']->isCurrentYear() ? $m['date']->translatedFormat('j M') : $m['date']->format('d/m/y')) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @elseif(!$error)
            <div class="mc-empty"><i class="bi bi-envelope-open"></i>{{ $search ? 'Ningún correo coincide con la búsqueda.' : 'No hay correos en esta carpeta.' }}</div>
        @endif
    </form>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('mc-bulk');
    if (!form) return;
    const toolbar = document.getElementById('mc-toolbar');
    const all = document.getElementById('mc-select-all');
    const boxes = () => Array.from(form.querySelectorAll('input[name="uids[]"]'));

    function sync() {
        const checked = boxes().filter(b => b.checked);
        toolbar.classList.toggle('has-selection', checked.length > 0);
        all.checked = checked.length > 0 && checked.length === boxes().length;
        all.indeterminate = checked.length > 0 && checked.length < boxes().length;
        boxes().forEach(b => b.closest('tr').classList.toggle('is-selected', b.checked));
    }

    all.addEventListener('change', () => { boxes().forEach(b => b.checked = all.checked); sync(); });
    form.addEventListener('change', e => { if (e.target.name === 'uids[]') sync(); });

    form.querySelectorAll('[data-bulk]').forEach(b => b.addEventListener('click', function () {
        document.getElementById('mc-bulk-action').value = b.dataset.bulk;
        form.submit();
    }));

    // Abrir el correo al hacer clic en la fila (no en la casilla ni en la estrella).
    form.addEventListener('click', function (e) {
        const row = e.target.closest('tr[data-href]');
        if (!row || e.target.closest('.mc-check, .mc-star')) return;
        window.location = row.dataset.href;
    });

    // Estrella sin recargar la página.
    form.querySelectorAll('[data-star]').forEach(btn => btn.addEventListener('click', function () {
        const on = !btn.classList.contains('on');
        btn.classList.toggle('on', on);
        btn.querySelector('i').className = 'bi bi-star' + (on ? '-fill' : '');
        fetch(@json(route('mail.bulk')), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: on ? 'star' : 'unstar', folder: form.querySelector('[name=folder]').value, buzon: form.querySelector('[name=buzon]').value, uids: [btn.dataset.star] }),
        }).then(r => { if (!r.ok) throw new Error(); }).catch(() => {
            btn.classList.toggle('on', !on);
            btn.querySelector('i').className = 'bi bi-star' + (!on ? '-fill' : '');
        });
    }));
});
</script>
@endsection
