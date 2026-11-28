{{-- Contenedores sin bodega de cliente; se asignan desde el módulo Contenedores. --}}
@php $pendingContainers = $import->pendingAllocationContainersCount(); @endphp
@if($pendingContainers > 0)
    @if(in_array(Auth::user()->rol, ['admin', 'funcionario']))
        <a href="{{ route('containers.index') }}#pendientes-importacion" title="Asignar bodega / clientes en Contenedores"
            style="display:inline-block; margin-top:4px; font-size:9px; background:#ffc107; color:#212529; border-radius:4px; padding:2px 5px; line-height:1.3; text-decoration:none;">
            {{ __('common.pendientes_bodega', ['count' => $pendingContainers]) }} <i class="bi bi-arrow-right"></i>
        </a>
    @else
        <div style="margin-top:4px; font-size:9px; background:#ffc107; color:#212529; border-radius:4px; padding:2px 5px; line-height:1.3;">
            {{ __('common.pendientes_bodega', ['count' => $pendingContainers]) }}
        </div>
    @endif
@endif
