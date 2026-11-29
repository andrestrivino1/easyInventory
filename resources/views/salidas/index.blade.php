@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

@php $bodegasBuenaventuraIds = \App\Models\Warehouse::getBodegasBuenaventuraIds(); @endphp

<div class="ei-page">
    <x-page-header title="Salidas" subtitle="Despachos de mercancía a clientes desde cada bodega.">
        <a href="{{ route('salidas.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Nueva salida</a>
    </x-page-header>

    <div class="ei-card">
        <div class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:420px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" class="ei-input" placeholder="Buscar por número, bodega, cliente o producto" data-ei-filter="#salidas-main-table">
                </div>
            </div>
        </div>

        <div class="ei-table-wrap">
            <table class="ei-table" id="salidas-main-table">
                <thead>
                    <tr>
                        <th>Salida</th>
                        <th>Bodega</th>
                        <th>Cliente</th>
                        <th>Productos</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($salidas as $salida)
                        @php
                            $isBuenaventura = in_array($salida->warehouse_id, $bodegasBuenaventuraIds);
                            $lines = $salida->products->map(function ($prod) use ($isBuenaventura) {
                                $perBox = $isBuenaventura && $prod->tipo_medida === 'caja' ? ($prod->pivot->sheets_per_box ?: $prod->sheetsPerBoxFor($prod->pivot->container_id)) : 0;
                                $inBoxes = $perBox > 0;
                                return [
                                    'name' => $prod->nombre,
                                    'qty' => $inBoxes
                                        ? round($prod->pivot->quantity / $perBox, 2) . ' cajas de ' . (float) $perBox . ' láminas'
                                        : $prod->pivot->quantity . ' láminas',
                                ];
                            });
                        @endphp
                        <tr>
                            <td class="ei-nowrap">
                                <div class="ei-cell-main">{{ $salida->salida_number }}</div>
                                <div class="ei-cell-sub">{{ $salida->fecha->format('d/m/Y') }}</div>
                            </td>
                            <td>{{ $salida->warehouse->nombre ?? '—' }}</td>
                            <td>
                                <div class="ei-cell-main">{{ $salida->a_nombre_de }}</div>
                                <div class="ei-cell-sub">NIT/C.C. {{ $salida->nit_cedula ?: '—' }}</div>
                            </td>
                            <td>@include('partials.product-lines', ['lines' => $lines])</td>
                            <td>
                                <div class="ei-actions">
                                    <a href="{{ route('salidas.show', $salida) }}" class="ei-icon-btn" title="Ver detalle"><i class="bi bi-eye"></i></a>
                                    <a href="{{ route('salidas.print', $salida) }}" class="ei-icon-btn" title="Imprimir" target="_blank"><i class="bi bi-printer"></i></a>
                                    @if(Auth::user()->rol === 'admin')
                                        <a href="{{ route('salidas.edit', $salida) }}" class="ei-icon-btn" title="Editar"><i class="bi bi-pencil"></i></a>
                                        <form action="{{ route('salidas.destroy', $salida) }}" method="POST" class="ei-confirm-delete" data-name="salida {{ $salida->salida_number }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="ei-icon-btn ei-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="ei-empty"><i class="bi bi-box-arrow-right"></i>No hay salidas registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="ei-table-footer">
            <span>
                @if($salidas->total() > $salidas->perPage())
                    Mostrando {{ $salidas->firstItem() }}–{{ $salidas->lastItem() }} de {{ $salidas->total() }} salidas
                @else
                    {{ $salidas->total() }} salida(s)
                @endif
            </span>
            {!! $salidas->appends(request()->query())->links() !!}
        </div>
    </div>
</div>
@endsection
