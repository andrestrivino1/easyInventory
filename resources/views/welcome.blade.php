@extends('layouts.app')

@section('content')
<style>
    .ei-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
    .ei-kpi { display: flex; flex-direction: column; gap: 14px; padding: 18px 20px; text-decoration: none; color: var(--ei-text); transition: box-shadow .15s, transform .15s; }
    .ei-kpi:hover { box-shadow: var(--ei-shadow-lg); transform: translateY(-1px); color: var(--ei-text); }
    .ei-kpi-top { display: flex; justify-content: space-between; align-items: center; }
    .ei-kpi-label { font-size: 13px; font-weight: 600; color: var(--ei-text-soft); }
    .ei-kpi-icon { width: 40px; height: 40px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; font-size: 19px; }
    .ei-kpi-value { font-size: 2rem; font-weight: 700; line-height: 1; letter-spacing: -.5px; }
    .ei-kpi-link { font-size: 13px; color: var(--ei-primary); font-weight: 600; }
</style>

@php
    $kpis = [
        ['Productos', $totalProductos, 'bi-bag', 'primary', route('products.index'), 'Ver catálogo'],
        ['Bodegas', $totalBodegas, 'bi-building', 'success', route('warehouses.index'), 'Ver bodegas'],
        ['Productos con bajo stock', $bajoStock, 'bi-exclamation-triangle', 'warning', route('stock.index'), 'Revisar stock'],
        ['Transferencias en tránsito', $transito, 'bi-arrow-left-right', 'danger', route('transfer-orders.index'), 'Ver transferencias'],
    ];
@endphp

<div class="ei-page">
    <x-page-header title="Inicio" subtitle="Resumen del inventario. Haga clic en cada indicador para ver el detalle." />

    <div class="ei-kpis">
        @foreach($kpis as [$label, $value, $icon, $tone, $url, $linkText])
            <a href="{{ $url }}" class="ei-card ei-kpi">
                <div class="ei-kpi-top">
                    <span class="ei-kpi-label">{{ $label }}</span>
                    <span class="ei-kpi-icon ei-badge-{{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                </div>
                <span class="ei-kpi-value">{{ number_format($value, 0, ',', '.') }}</span>
                <span class="ei-kpi-link">{{ $linkText }} <i class="bi bi-arrow-right"></i></span>
            </a>
        @endforeach
    </div>
</div>
@endsection
