{{-- Por defecto solo se ve lo entregado a transporte; este enlace muestra u oculta lo demás. --}}
@if($showInTransit)
    <a href="{{ route($toggleRoute) }}{{ $anchor ?? '' }}" class="ei-btn ei-btn-ghost ei-btn-sm"><i class="bi bi-eye-slash"></i> Ver solo lo entregado a transporte</a>
@elseif($inTransitCount > 0)
    <a href="{{ route($toggleRoute, ['en_camino' => 1]) }}{{ $anchor ?? '' }}" class="ei-btn ei-btn-ghost ei-btn-sm" title="Aún no marcados como entregados a transporte en Importación"><i class="bi bi-eye"></i> Ver también {{ $inTransitCount }} {{ $noun }} sin entregar</a>
@endif
