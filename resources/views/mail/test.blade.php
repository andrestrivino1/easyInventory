@extends('layouts.app')

@section('content')
<div class="ei-page" style="max-width:820px;">
    <x-page-header title="Probar conexión del correo" subtitle="Verifica el buzón (IMAP) y el envío (SMTP) con los datos del .env. No se muestran contraseñas.">
        <a href="{{ route('mail.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-arrow-left"></i> Correo</a>
    </x-page-header>

    @foreach(['Recibir (IMAP)' => $imap, 'Enviar (SMTP)' => $smtp] as $label => $result)
        <div class="ei-card" style="padding:14px 18px; margin-bottom:12px; border-left:4px solid var(--ei-{{ $result['ok'] ? 'success' : 'danger' }});">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px;">
                <strong>{{ $label }}</strong>
                <span class="ei-badge ei-badge-{{ $result['ok'] ? 'success' : 'danger' }}">{{ $result['ok'] ? 'Conectado' : 'Falló' }}</span>
            </div>
            <div style="font-size:13px; margin-top:6px; word-break:break-word;">{{ $result['message'] }}</div>
        </div>
    @endforeach

    <div class="ei-card" style="padding:14px 18px;">
        <dl class="ei-facts" style="margin:0;">
            <div><dt>Remitente</dt><dd>{{ $from ?: '— (falta MAIL_FROM_ADDRESS)' }}</dd></div>
            <div><dt>Carpeta de enviados</dt><dd>{{ $sentFolder }}</dd></div>
        </dl>
    </div>
</div>
@endsection
