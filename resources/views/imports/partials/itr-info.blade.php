{{-- Retiro, vaciado y devolución registrados en el ITR, con sus evidencias. --}}
@php
    $itr = $import->itr;
    $dates = $itr ? [
        __('common.retiro_contenedor') => $itr->fecha_retiro_contenedor,
        __('common.vaciado_contenedor') => $itr->fecha_vaciado_contenedor,
        __('common.devolucion_contenedor') => $itr->fecha_devolucion_contenedor,
    ] : [];
    $evidences = $itr ? array_filter([
        'tiquete_retiro' => $itr->evidencia_tiquete_retiro_pdf ? __('common.tiquete_retiro') : null,
        'tiquete_devolucion' => $itr->evidencia_tiquete_devolucion_pdf ? __('common.tiquete_devolucion') : null,
        'fotos' => $itr->evidencia_fotos_pdf ? __('common.fotos') : null,
    ]) : [];
    // La descarga de evidencias está limitada a estos roles (ItrController).
    $canDownload = in_array(Auth::user()->rol, ['admin', 'funcionario']) && empty($isExport);
@endphp
@if($itr && (array_filter($dates) || $evidences))
    <div style="margin-top:6px; border-top:1px solid #e0e0e0; padding-top:4px; font-size:10px;">
        <div style="font-weight:600; color:#666;">ITR</div>
        @foreach($dates as $label => $date)
            <div>{{ $label }}: {{ $date ? $date->format('d/m/Y') : '-' }}</div>
        @endforeach
        @foreach($evidences as $type => $label)
            @if($canDownload)
                <a href="{{ route('itrs.download-evidence', [$itr->id, $type]) }}" style="display:inline-block; margin-right:6px;">
                    <i class="bi bi-file-pdf"></i> {{ $label }}
                </a>
            @else
                <span style="margin-right:6px;">{{ $label }} ✓</span>
            @endif
        @endforeach
    </div>
@endif
