@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<style>
    .mail-layout { display:grid; grid-template-columns: 220px 1fr; gap:16px; align-items:start; }
    .mail-folders a { display:block; padding:7px 12px; border-radius:8px; color:var(--ei-text); text-decoration:none; font-size:13px; word-break:break-word; }
    .mail-folders a:hover { background:var(--ei-primary-soft); }
    .mail-folders a.active { background:var(--ei-primary); color:#fff; }
    .mail-row td { cursor:pointer; }
    .mail-row.is-unread .mail-subject, .mail-row.is-unread .mail-from { font-weight:700; }
    .mail-subject { max-width:520px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    @media (max-width: 900px) { .mail-layout { grid-template-columns: 1fr; } }
</style>

<div class="ei-page">
    <x-page-header title="Correo" :subtitle="config('mailbox.username') ? 'Buzón ' . config('mailbox.username') : 'Buzón de GoDaddy'">
        <a href="{{ route('mail.test') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-plug"></i> Probar conexión</a>
        <a href="{{ route('mail.compose') }}" class="ei-btn ei-btn-primary"><i class="bi bi-pencil-square"></i> Redactar</a>
    </x-page-header>

    @if(!$configured)
        <div class="ei-card" style="padding:18px;">
            <h2 class="ei-card-title" style="margin-top:0;">El correo no está configurado</h2>
            <p style="font-size:13px; margin-bottom:8px;">Para leer la bandeja, agregue en el <code>.env</code> del servidor los datos IMAP del buzón (los da GoDaddy en la configuración del correo):</p>
            <pre style="background:var(--ei-neutral-soft); padding:10px; border-radius:8px; font-size:12px; margin:0;">IMAP_HOST=mail.su-dominio.com
IMAP_PORT=993
IMAP_ENCRYPTION=ssl
IMAP_USERNAME=importaciones@su-dominio.com
IMAP_PASSWORD=(contraseña del buzón)
IMAP_SENT_FOLDER=INBOX.Sent</pre>
            <p style="font-size:13px; margin:8px 0 0;">Para enviar, los <code>MAIL_*</code> con el servidor SMTP del mismo buzón. Se puede redactar y enviar aunque la bandeja no esté configurada.</p>
        </div>
    @else
        @if($error)
            <div class="alert alert-danger">{{ $error }}</div>
        @endif

        <div class="mail-layout">
            <div class="ei-card mail-folders" style="padding:8px;">
                @php
                    // Nombres que usa GoDaddy => [etiqueta, ícono].
                    $known = [
                        'inbox' => ['Recibidos', 'inbox'], 'sent' => ['Enviados', 'send'], 'drafts' => ['Borradores', 'file-earmark'],
                        'spam' => ['Spam', 'shield-exclamation'], 'junk' => ['Spam', 'shield-exclamation'], 'trash' => ['Papelera', 'trash'],
                        'archive' => ['Archivo', 'archive'], 'scheduled' => ['Programados', 'clock'],
                    ];
                @endphp
                @forelse($folders as $f)
                    @php
                        $key = strtolower(preg_replace('/^INBOX[.\/]/i', '', $f['path']));
                        [$label, $icon] = $known[$key] ?? [$f['name'], 'folder'];
                    @endphp
                    <a href="{{ route('mail.index', ['folder' => $f['path']]) }}" class="{{ $f['path'] === $folder ? 'active' : '' }}">
                        <i class="bi bi-{{ $icon }}"></i> {{ $label }}
                    </a>
                @empty
                    <span class="ei-cell-sub" style="padding:8px;">Sin carpetas</span>
                @endforelse
            </div>

            <div class="ei-card">
                <form method="GET" action="{{ route('mail.index') }}" class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
                    <input type="hidden" name="folder" value="{{ $folder }}">
                    <div class="ei-field ei-grow" style="max-width:440px;">
                        <div class="ei-search">
                            <i class="bi bi-search"></i>
                            <input type="text" name="q" class="ei-input" placeholder="Buscar en remitente, asunto o texto" value="{{ $search }}">
                            @if($search)
                                <a href="{{ route('mail.index', ['folder' => $folder]) }}" class="ei-search-clear" title="Limpiar búsqueda">&times;</a>
                            @endif
                        </div>
                    </div>
                    <div class="ei-toolbar-actions">
                        <button type="submit" class="ei-btn ei-btn-secondary"><i class="bi bi-search"></i> Buscar</button>
                    </div>
                </form>

                <div class="ei-table-wrap">
                    <table class="ei-table">
                        <thead>
                            <tr><th>De</th><th>Asunto</th><th style="width:30px;"></th><th class="ei-num">Fecha</th></tr>
                        </thead>
                        <tbody>
                            @forelse($messages ?? [] as $m)
                                @php $url = route('mail.show', ['uid' => $m['uid'], 'folder' => $folder]); @endphp
                                <tr class="mail-row {{ $m['seen'] ? '' : 'is-unread' }}" onclick="location.href='{{ $url }}'">
                                    <td class="mail-from ei-nowrap" title="{{ $m['from_email'] }}">{{ $m['from_name'] ?: $m['from_email'] }}</td>
                                    <td><div class="mail-subject"><a href="{{ $url }}" style="color:inherit; text-decoration:none;">{{ $m['subject'] }}</a></div></td>
                                    <td>@if($m['has_attachments'])<i class="bi bi-paperclip" title="Tiene adjuntos"></i>@endif</td>
                                    <td class="ei-num ei-nowrap">
                                        @if($m['date'])
                                            {{ $m['date']->isToday() ? $m['date']->format('H:i') : $m['date']->format('d/m/Y') }}
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="ei-empty"><i class="bi bi-envelope-open"></i>{{ $search ? 'Ningún correo coincide con la búsqueda.' : 'No hay correos en esta carpeta.' }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($messages)
                    <div class="ei-table-footer">
                        <span>{{ $messages->total() }} correo(s)</span>
                        {{ $messages->links() }}
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
