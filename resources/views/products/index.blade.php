@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<div class="ei-page">
    <x-page-header title="Productos" subtitle="Catálogo de productos con sus medidas, calibre y estado.">
        @if(isset($canCreateProducts) && $canCreateProducts)
            <a href="{{ route('products.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Nuevo producto</a>
        @endif
    </x-page-header>

    <div class="ei-card">
        <div class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:460px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" id="search-products" class="ei-input" placeholder="Buscar por nombre, código o medidas" value="{{ $search }}">
                    @if($search)
                        <a href="{{ route('products.index') }}" class="ei-search-clear" title="Limpiar búsqueda">&times;</a>
                    @endif
                </div>
            </div>
            @if($search)
                <span class="ei-subtitle" style="margin:0 0 8px;">{{ $productos->total() }} resultado(s) para <strong>"{{ $search }}"</strong></span>
            @endif
        </div>

        <div class="ei-table-wrap">
            <table class="ei-table" id="products-table">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th>Medidas</th>
                        <th class="ei-num">Calibre</th>
                        <th class="ei-num">Peso empaque</th>
                        <th>Estado</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($productos as $producto)
                        <tr>
                            <td>
                                <div class="ei-cell-main">{{ $producto->nombre }}</div>
                                <div class="ei-code">{{ $producto->codigo }}</div>
                            </td>
                            <td class="ei-nowrap">{{ $producto->medidas ?? '—' }}</td>
                            <td class="ei-num">{{ $producto->calibre !== null ? number_format($producto->calibre, 2, ',', '.') : '—' }}</td>
                            <td class="ei-num">{{ $producto->peso_empaque !== null ? number_format($producto->peso_empaque, 2, ',', '.') : '—' }}</td>
                            <td>
                                @if($producto->estado)
                                    <span class="ei-badge ei-badge-success">Activo</span>
                                @else
                                    <span class="ei-badge ei-badge-neutral">Inactivo</span>
                                @endif
                            </td>
                            <td>
                                @if(!auth()->user()->isCliente())
                                    <div class="ei-actions">
                                        <a href="{{ route('products.edit', $producto->id) }}" class="ei-icon-btn" title="Editar" aria-label="Editar {{ $producto->nombre }}"><i class="bi bi-pencil"></i></a>
                                        <form action="{{ route('products.destroy', $producto->id) }}" method="POST" class="ei-confirm-delete" data-name="{{ $producto->nombre }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="ei-icon-btn ei-danger" title="Eliminar" aria-label="Eliminar {{ $producto->nombre }}"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="ei-empty">
                                <i class="bi bi-box"></i>
                                {{ $search ? 'Ningún producto coincide con la búsqueda.' : 'No hay productos registrados.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($productos->hasPages() || $productos->total() > 0)
            <div class="ei-table-footer">
                <span>{{ $productos->total() }} producto(s)</span>
                {{ $productos->appends(request()->query())->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

@section('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const searchInput = document.getElementById('search-products');
        let debounceTimer;

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                clearTimeout(debounceTimer);
                const term = this.value.trim();
                debounceTimer = setTimeout(function () {
                    const url = new URL(window.location.href);
                    if (term) {
                        url.searchParams.set('search', term);
                    } else {
                        url.searchParams.delete('search');
                    }
                    url.searchParams.delete('page');
                    window.location.href = url.toString();
                }, 400);
            });

            // Foco al final del texto si hay búsqueda activa
            if (searchInput.value) {
                const len = searchInput.value.length;
                searchInput.focus();
                searchInput.setSelectionRange(len, len);
            }
        }
    });
</script>
@endsection
