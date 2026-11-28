@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<div class="ei-page" style="max-width:1100px;">
    <x-page-header title="Buzones de correo" subtitle="Cuentas de GoDaddy que se leen en el módulo Correo y quién puede usarlas.">
        <a href="{{ route('mail.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-envelope"></i> Ir al correo</a>
        <a href="{{ route('mailboxes.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Nuevo buzón</a>
    </x-page-header>

    <div class="ei-card">
        <div class="ei-table-wrap">
            <table class="ei-table">
                <thead>
                    <tr><th>Buzón</th><th>Quién lo usa</th><th>Estado</th><th style="text-align:right;">Acciones</th></tr>
                </thead>
                <tbody>
                    @forelse($mailboxes as $box)
                        <tr>
                            <td>
                                <div class="ei-cell-main">{{ $box->email }}</div>
                                @if($box->name)<div class="ei-cell-sub">{{ $box->name }}</div>@endif
                            </td>
                            <td>
                                @if($box->for_everyone)
                                    <span class="ei-badge ei-badge-info"><i class="bi bi-people"></i> Todos los admin y funcionarios</span>
                                @endif
                                @foreach($box->users as $u)
                                    <span class="ei-badge ei-badge-neutral" style="margin:2px 2px 2px 0;">{{ $u->nombre_completo ?: $u->name }}</span>
                                @endforeach
                                @if(!$box->for_everyone && $box->users->isEmpty())
                                    <span class="ei-cell-sub">Sin asignar</span>
                                @endif
                            </td>
                            <td>
                                <span class="ei-badge ei-badge-{{ $box->active ? 'success' : 'neutral' }}">{{ $box->active ? 'Activo' : 'Inactivo' }}</span>
                            </td>
                            <td>
                                <div class="ei-actions">
                                    <form method="POST" action="{{ route('mailboxes.test', $box) }}" style="margin:0;">
                                        @csrf
                                        <button type="submit" class="ei-icon-btn" title="Probar conexión"><i class="bi bi-plug"></i></button>
                                    </form>
                                    <a href="{{ route('mailboxes.edit', $box) }}" class="ei-icon-btn" title="Editar"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" action="{{ route('mailboxes.destroy', $box) }}" class="ei-confirm-delete" style="margin:0;"
                                        data-name="el buzón {{ $box->email }}" data-message="Solo se quita del sistema; el correo en GoDaddy no se toca.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="ei-icon-btn ei-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="ei-empty"><i class="bi bi-inboxes"></i>No hay buzones registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
