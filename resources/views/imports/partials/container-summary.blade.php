{{-- Número, referencias y totales de un contenedor dentro de los listados. --}}
<div style="font-size:10px; font-weight:600; color:#495057; margin-bottom:3px;">{{ $container->label }}</div>
@if($container->container_number && $container->reference)
    <div style="font-size:10px; color:#6c757d;">{{ __('common.referencia_anterior') }}: {{ $container->reference }}</div>
@endif
@foreach($container->items as $item)
    <div style="font-size:10px; color:#333;">
        {{ $item->product->nombre ?? '-' }}: {{ $item->boxes }} {{ __('common.cajas') }} · {{ $item->total_sheets }} {{ __('common.laminas') }}
    </div>
@endforeach
@if($container->items->isNotEmpty())
    <div style="font-size:10px; font-weight:600; color:#1565c0; margin-bottom:3px;">
        {{ __('common.total_cajas') }}: {{ $container->total_boxes }} · {{ __('common.total_laminas') }}: {{ $container->total_sheets }}
    </div>
    @if($container->isPendingAllocation())
        <div style="display:inline-block; font-size:9px; background:#ffc107; color:#212529; border-radius:3px; padding:1px 5px; margin-bottom:3px;">
            {{ __('common.pendiente_asignar_bodega') }}
        </div>
    @endif
@endif
