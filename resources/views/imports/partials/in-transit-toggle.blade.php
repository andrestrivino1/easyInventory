{{-- Por defecto solo se ve lo confirmado por el admin o entregado a transporte; este enlace muestra u oculta lo demás. --}}
@if($showInTransit)
    <a href="{{ route($toggleRoute) }}{{ $anchor ?? '' }}" class="ei-btn ei-btn-ghost ei-btn-sm"><i class="bi bi-eye-slash"></i> Ocultar lo que falta por confirmar o entregar</a>
@elseif($inTransitCount > 0)
    <a href="{{ route($toggleRoute, ['en_camino' => 1]) }}{{ $anchor ?? '' }}" class="ei-btn ei-btn-ghost ei-btn-sm" title="Aún no confirmados por el admin ni entregados a transporte en Importación"><i class="bi bi-eye"></i> Ver también {{ $inTransitCount }} {{ $noun }} sin confirmar ni entregar</a>
@endif
