{{-- Contenedores sin bodega de cliente; se asignan desde el módulo Contenedores. --}}
@php $pendingContainers = $import->isDeliveredToTransport() ? $import->pendingAllocationContainersCount() : 0; @endphp
@if($pendingContainers > 0)
    @if(in_array(Auth::user()->rol, ['admin', 'funcionario']))
        <a href="{{ route('containers.index') }}#pendientes-importacion" title="{{ __('common.pendientes_bodega', ['count' => $pendingContainers]) }}: asignar bodega / clientes en Contenedores"
            style="display:inline-block; margin-top:4px; font-size:11px; font-weight:600; background:#ffc107; color:#212529; border-radius:4px; padding:2px 6px; line-height:1.3; text-decoration:none; white-space:nowrap;">
            {{ $pendingContainers }} sin bodega <i class="bi bi-arrow-right"></i>
        </a>
    @else
        <div style="display:inline-block; margin-top:4px; font-size:11px; background:#ffc107; color:#212529; border-radius:4px; padding:2px 6px; line-height:1.3;" title="{{ __('common.pendientes_bodega', ['count' => $pendingContainers]) }}">
            {{ $pendingContainers }} sin bodega
        </div>
    @endif
@endif
