@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

@php
    $roles = [
        'admin' => ['Administrador', 'primary'],
        'funcionario' => ['Funcionario', 'info'],
        'clientes' => ['Cliente', 'neutral'],
        'cliente_funcionario' => ['Cliente funcionario', 'neutral'],
        'importer' => ['Proveedor (importaciones)', 'warning'],
        'import_viewer' => ['Visualizador de importaciones', 'neutral'],
        'proveedor_itr' => ['Proveedor ITR (desembalaje)', 'warning'],
        'placas' => ['Placas (liquidación de viajes)', 'success'],
        'asistente_contable' => ['Asistente administrativa y contable', 'info'],
    ];
@endphp

<div class="ei-page" style="max-width:1200px;">
    <x-page-header title="Usuarios" subtitle="Personas con acceso al sistema, su rol y las bodegas que manejan.">
        @if(auth()->user()->rol === 'admin')
            <a href="{{ route('users.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-person-plus"></i> Nuevo usuario</a>
        @endif
    </x-page-header>

    <div class="ei-card">
        <div class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:420px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" class="ei-input" placeholder="Buscar por nombre, correo, rol o bodega" data-ei-filter="#users-table">
                </div>
            </div>
        </div>

        <div class="ei-table-wrap">
            <table class="ei-table" id="users-table">
                <thead>
                    <tr>
                        <th>Usuario</th>
                        <th>Teléfono</th>
                        <th>Rol</th>
                        <th>Bodegas / alcance</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($usuarios as $user)
                        @php [$roleLabel, $roleTone] = $roles[$user->rol] ?? [ucfirst($user->rol), 'neutral']; @endphp
                        <tr>
                            <td>
                                <div class="ei-cell-main">{{ $user->nombre_completo }}</div>
                                <div class="ei-cell-sub">{{ $user->email }}</div>
                            </td>
                            <td class="ei-nowrap">{{ $user->telefono ?? '—' }}</td>
                            <td><span class="ei-badge ei-badge-{{ $roleTone }}">{{ $roleLabel }}</span></td>
                            <td style="max-width:360px;">
                                @if($user->rol === 'funcionario' || $user->isCliente())
                                    {{ $user->almacenes->count() ? $user->almacenes->pluck('nombre')->join(', ') : '—' }}
                                @elseif($user->rol === 'admin')
                                    <span class="ei-cell-sub">Todas</span>
                                @elseif($user->rol === 'placas')
                                    {{ $user->assignedDrivers->count() }} conductor(es)
                                @else
                                    {{ $user->almacen->nombre ?? '—' }}
                                @endif
                            </td>
                            <td>
                                <div class="ei-actions">
                                    <a href="{{ route('users.edit', $user) }}" class="ei-icon-btn" title="Editar" aria-label="Editar {{ $user->nombre_completo }}"><i class="bi bi-pencil"></i></a>
                                    @if(auth()->user()->rol === 'admin' && auth()->id() !== $user->id)
                                        <form action="{{ route('users.destroy', $user) }}" method="POST" class="ei-confirm-delete" data-name="{{ $user->nombre_completo }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="ei-icon-btn ei-danger" title="Eliminar" aria-label="Eliminar {{ $user->nombre_completo }}"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="ei-empty"><i class="bi bi-people"></i>No hay usuarios registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="ei-table-footer">
            <span>
                @if($usuarios->total() > $usuarios->perPage())
                    Mostrando {{ $usuarios->firstItem() }}–{{ $usuarios->lastItem() }} de {{ $usuarios->total() }} usuarios
                @else
                    {{ $usuarios->total() }} usuario(s)
                @endif
            </span>
            {{ $usuarios->appends(request()->query())->links() }}
        </div>
    </div>
</div>
@endsection
