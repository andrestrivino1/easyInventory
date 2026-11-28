@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

@php $user = Auth::user(); @endphp

<div class="ei-page">
    <x-page-header title="Contenedores" subtitle="Stock físico por contenedor: lo que llegó a cada bodega y lo que queda.">
        <a href="{{ route('containers.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Nuevo contenedor</a>
    </x-page-header>

    @include('containers.partials.pending-imports')

    <div class="ei-card">
        <form method="GET" action="{{ route('containers.index') }}" class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:480px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" name="search" class="ei-input" placeholder="Buscar por contenedor, bodega o producto" value="{{ request('search') }}">
                    @if(request('search'))
                        <a href="{{ route('containers.index') }}" class="ei-search-clear" title="Limpiar búsqueda">&times;</a>
                    @endif
                </div>
            </div>
            <div class="ei-toolbar-actions">
                <button type="submit" class="ei-btn ei-btn-secondary"><i class="bi bi-search"></i> Buscar</button>
            </div>
            @if(request('search'))
                <span class="ei-subtitle" style="margin:0 0 8px;">{{ $containers->total() }} resultado(s) para <strong>"{{ request('search') }}"</strong></span>
            @endif
        </form>

        <div class="ei-table-wrap">
            <table class="ei-table" id="containers-main-table">
                <thead>
                    <tr>
                        <th>Contenedor</th>
                        <th>Bodega</th>
                        <th>Productos</th>
                        <th class="ei-num">Cajas</th>
                        <th class="ei-num">Láminas</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($containers as $container)
                        @php
                            $totalBoxes = $container->products->sum('pivot.boxes');
                            $totalSheets = $container->products->sum(fn ($p) => $p->pivot->boxes * $p->pivot->sheets_per_box);
                            $lines = $container->products->map(fn ($p) => [
                                'name' => $p->nombre,
                                'qty' => $p->pivot->boxes . ' × ' . $p->pivot->sheets_per_box,
                            ]);
                        @endphp
                        <tr>
                            <td>
                                <div class="ei-cell-main">{{ $container->reference }}</div>
                                @if($container->note)
                                    <div class="ei-cell-sub" style="max-width:220px;">{{ $container->note }}</div>
                                @endif
                            </td>
                            <td>
                                @if($container->warehouse)
                                    {{ $container->warehouse->nombre }}
                                @else
                                    <span class="ei-badge ei-badge-warning">Sin bodega</span>
                                @endif
                            </td>
                            <td>
                                @if($lines->isNotEmpty())
                                    @include('partials.product-lines', ['lines' => $lines])
                                @else
                                    <span class="ei-cell-sub">Sin productos</span>
                                @endif
                            </td>
                            <td class="ei-num">
                                @if($totalBoxes > 0)
                                    <strong>{{ $totalBoxes }}</strong>
                                @else
                                    <span class="ei-badge ei-badge-neutral">Vacío</span>
                                @endif
                            </td>
                            <td class="ei-num">{{ number_format($totalSheets, 0, ',', '.') }}</td>
                            <td>
                                <div class="ei-actions">
                                    @if($importOrigins->has($container->id))
                                        <a href="{{ route('containers.import-allocation', $importOrigins->get($container->id)) }}" class="ei-icon-btn" title="Cambiar reparto entre clientes"><i class="bi bi-people"></i></a>
                                    @endif
                                    <a href="{{ route('containers.print', $container) }}" class="ei-icon-btn" title="Imprimir orden de entrada" target="_blank"><i class="bi bi-printer"></i></a>
                                    @if($user->rol !== 'funcionario')
                                        <a href="{{ route('containers.edit', $container) }}" class="ei-icon-btn" title="Editar"><i class="bi bi-pencil"></i></a>
                                        @unless($user->isClienteFuncionario())
                                            <form action="{{ route('containers.destroy', $container) }}" method="POST" class="ei-confirm-delete"
                                                data-name="contenedor {{ $container->reference }}" data-message="Se quitará su stock de la bodega.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="ei-icon-btn ei-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                                            </form>
                                        @endunless
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="ei-empty"><i class="bi bi-box"></i>No hay contenedores registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="ei-table-footer">
            <span>
                @if($containers->total() > $containers->perPage())
                    Mostrando {{ $containers->firstItem() }}–{{ $containers->lastItem() }} de {{ $containers->total() }} contenedores
                @else
                    {{ $containers->total() }} contenedor(es)
                @endif
            </span>
            {!! $containers->appends(request()->query())->links() !!}
        </div>
    </div>
</div>
@endsection
