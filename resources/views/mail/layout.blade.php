{{--
    Marco del módulo Correo (spec 010): menú lateral con Redactar y carpetas,
    barra de búsqueda y la ventana flotante de redactar. Las vistas definen
    la sección "mail" con su contenido.
    Variables: $folders, $unread, $folder, $search (opcionales), $signature.
--}}
@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php
    $folders = $folders ?? [];
    $unread = $unread ?? [];
    $folder = $folder ?? 'INBOX';
    $search = $search ?? null;
    $mbq = isset($mailAccount) && $mailAccount ? ['buzon' => $mailAccount->id] : [];
    // Nombre visible e ícono de las carpetas que usa GoDaddy.
    $known = [
        'inbox' => ['Recibidos', 'inbox'], 'sent' => ['Enviados', 'send'], 'drafts' => ['Borradores', 'file-earmark'],
        'spam' => ['Spam', 'exclamation-octagon'], 'junk' => ['Spam', 'exclamation-octagon'], 'trash' => ['Papelera', 'trash'],
        'archive' => ['Archivo', 'archive'], 'scheduled' => ['Programados', 'clock'],
    ];
    $order = array_flip(['inbox', 'scheduled', 'sent', 'drafts', 'archive', 'spam', 'junk', 'trash']);
    $folderList = collect($folders)->map(function ($f) use ($known, $order) {
        $key = strtolower(preg_replace('/^INBOX[.\/]/i', '', $f['path']));
        [$label, $icon] = $known[$key] ?? [$f['name'], 'folder'];

        return $f + ['label' => $label, 'icon' => $icon, 'sort' => $order[$key] ?? 50];
    })->sortBy('sort')->values();
@endphp

@include('mail.partials.styles')

<div class="mc-shell">
    <aside class="mc-side">
        <button type="button" class="mc-compose-btn" data-mc-compose>
            <i class="bi bi-pencil"></i> Redactar
        </button>
        @if(isset($mailAccounts) && $mailAccounts->count() > 1)
            {{-- Varios buzones: se elige con cuál trabajar (spec 011). --}}
            <div class="mc-accounts">
                @foreach($mailAccounts as $acc)
                    <a href="{{ route('mail.index', ['buzon' => $acc->id]) }}" class="{{ $mailAccount && $mailAccount->id === $acc->id ? 'active' : '' }}" title="{{ $acc->email }}">
                        <i class="bi bi-{{ $acc->for_everyone ? 'people' : 'person-circle' }}"></i>
                        <span>{{ $acc->email }}</span>
                    </a>
                @endforeach
            </div>
        @endif
        <nav class="mc-folders">
            @foreach($folderList as $f)
                @php $count = (int) ($unread[$f['path']] ?? 0); @endphp
                <a href="{{ route('mail.index', ['folder' => $f['path']] + $mbq) }}" class="{{ $f['path'] === $folder ? 'active' : '' }} {{ $count ? 'has-unread' : '' }}">
                    <i class="bi bi-{{ $f['icon'] }}"></i>
                    <span class="mc-folder-name">{{ $f['label'] }}</span>
                    @if($count)<span class="mc-folder-count">{{ $count }}</span>@endif
                </a>
            @endforeach
        </nav>
        <div class="mc-side-foot">
            <a href="{{ route('mail.signature') }}"><i class="bi bi-pen"></i> Firma</a>
            <a href="{{ route('mail.test') }}"><i class="bi bi-plug"></i> Probar conexión</a>
            @if(Auth::user()->rol === 'admin')
                <a href="{{ route('mailboxes.index') }}"><i class="bi bi-inboxes"></i> Buzones</a>
            @endif
        </div>
    </aside>

    <section class="mc-main">
        <form method="GET" action="{{ route('mail.index') }}" class="mc-searchbar">
            <input type="hidden" name="folder" value="{{ $folder }}">
            @if($mbq)<input type="hidden" name="buzon" value="{{ $mbq['buzon'] }}">@endif
            <i class="bi bi-search"></i>
            <input type="search" name="q" value="{{ $search }}" placeholder="Buscar correo" aria-label="Buscar correo">
            @if($search)
                <a href="{{ route('mail.index', ['folder' => $folder]) }}" class="mc-icon-btn" title="Limpiar búsqueda"><i class="bi bi-x-lg"></i></a>
            @endif
        </form>

        <div class="mc-panel">
            @yield('mail')
        </div>
    </section>
</div>

@include('mail.partials.compose-window', ['signature' => $signature ?? null])
@endsection
