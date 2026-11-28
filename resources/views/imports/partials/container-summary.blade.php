{{--
    Número, referencias y totales de un contenedor dentro de los listados.
    $compact (por defecto true): una sola línea para la tabla; el detalle
    completo va en la fila desplegable ($compact = false).
--}}
@php $compact = $compact ?? true; @endphp
@if($compact)
    <div class="imp-container-line" title="{{ $container->items->map(fn ($i) => ($i->product->nombre ?? '-') . ': ' . $i->boxes . ' cajas')->implode(' · ') }}">
        <span class="imp-container-label">{{ $container->label }}</span>
        @if($container->items->isNotEmpty())
            <span class="imp-container-meta">{{ $container->items->count() }} ref. · {{ $container->total_boxes }} cajas</span>
            @if($container->isPendingAllocation())
                <span class="imp-container-pending" title="{{ __('common.pendiente_asignar_bodega') }}">Sin bodega</span>
            @endif
        @elseif($container->reference)
            <span class="imp-container-meta">{{ $container->reference }}</span>
        @endif
    </div>
@else
    <div style="font-size:12px; font-weight:600; color:#495057; margin-bottom:3px;">{{ $container->label }}</div>
    @if($container->container_number && $container->reference)
        <div style="font-size:12px; color:#6c757d;">{{ __('common.referencia_anterior') }}: {{ $container->reference }}</div>
    @endif
    @foreach($container->items as $item)
        <div style="font-size:12px; color:#333;">
            {{ $item->product->nombre ?? '-' }}: {{ $item->boxes }} {{ __('common.cajas') }} · {{ $item->total_sheets }} {{ __('common.laminas') }}
        </div>
    @endforeach
    @if($container->items->isNotEmpty())
        <div style="font-size:12px; font-weight:600; color:#1565c0; margin-bottom:3px;">
            {{ __('common.total_cajas') }}: {{ $container->total_boxes }} · {{ __('common.total_laminas') }}: {{ $container->total_sheets }}
        </div>
        @if($container->isPendingAllocation())
            <div style="display:inline-block; font-size:11px; background:#ffc107; color:#212529; border-radius:3px; padding:1px 5px; margin-bottom:3px;">
                {{ __('common.pendiente_asignar_bodega') }}
            </div>
        @endif
    @endif
@endif
