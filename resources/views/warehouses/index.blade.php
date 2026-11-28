@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<div class="ei-page" style="max-width:1100px;">
    <x-page-header title="Bodegas" subtitle="Bodegas propias y de clientes donde se guarda la mercancía.">
        <a href="{{ route('warehouses.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Nueva bodega</a>
    </x-page-header>

    <div class="ei-card">
        <div class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:420px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" class="ei-input" placeholder="Buscar por nombre, ciudad o dirección" data-ei-filter="#warehouses-table">
                </div>
            </div>
        </div>

        <div class="ei-table-wrap">
            <table class="ei-table" id="warehouses-table">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Ciudad</th>
                        <th>Dirección</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($warehouses as $warehouse)
                        <tr>
                            <td class="ei-cell-main">{{ $warehouse->nombre }}</td>
                            <td>{{ $warehouse->ciudad ? mb_convert_case($warehouse->ciudad, MB_CASE_TITLE) : '—' }}</td>
                            <td>{{ $warehouse->direccion ?? '—' }}</td>
                            <td>
                                <div class="ei-actions">
                                    <a href="{{ route('warehouses.edit', $warehouse) }}" class="ei-icon-btn" title="Editar" aria-label="Editar {{ $warehouse->nombre }}"><i class="bi bi-pencil"></i></a>
                                    <form action="{{ route('warehouses.destroy', $warehouse) }}" method="POST" class="ei-confirm-delete" data-name="{{ $warehouse->nombre }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="ei-icon-btn ei-danger" title="Eliminar" aria-label="Eliminar {{ $warehouse->nombre }}"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="ei-empty"><i class="bi bi-buildings"></i>No hay bodegas registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="ei-table-footer">
            <span>{{ $warehouses->total() }} bodega(s)</span>
            {{ $warehouses->links() }}
        </div>
    </div>
</div>
@endsection
