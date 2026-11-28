@props(['title', 'subtitle' => null])
{{-- Encabezado estándar de página: título y descripción a la izquierda, acciones a la derecha. --}}
<div class="ei-page-header">
    <div>
        <h1 class="ei-title">{{ $title }}</h1>
        @if($subtitle)
            <p class="ei-subtitle">{{ $subtitle }}</p>
        @endif
    </div>
    @if(trim($slot) !== '')
        <div class="ei-header-actions">{{ $slot }}</div>
    @endif
</div>
