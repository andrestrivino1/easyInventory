{{-- Contenedores, referencias e ITR dentro del reporte PDF. --}}
@if($import->containers->isNotEmpty())
    <div style="margin-top:20px; font-weight:bold; font-size:13px;">Contenedores</div>
    <table style="width:100%; border-collapse:collapse; margin-top:6px; font-size:11px;">
        <thead>
            <tr style="background:#f0f0f0;">
                @foreach(['Contenedor', 'Referencia', 'Cajas', 'Láminas/caja', 'Láminas'] as $head)
                    <th style="border:1px solid #ccc; padding:4px; text-align:left;">{{ $head }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($import->containers as $container)
                @forelse($container->items as $item)
                    <tr>
                        <td style="border:1px solid #ccc; padding:4px;">{{ $container->label }}</td>
                        <td style="border:1px solid #ccc; padding:4px;">{{ $item->product->nombre ?? '-' }}</td>
                        <td style="border:1px solid #ccc; padding:4px;">{{ $item->boxes }}</td>
                        <td style="border:1px solid #ccc; padding:4px;">{{ $item->sheets_per_box }}</td>
                        <td style="border:1px solid #ccc; padding:4px;">{{ $item->total_sheets }}</td>
                    </tr>
                @empty
                    <tr>
                        <td style="border:1px solid #ccc; padding:4px;">{{ $container->label }}</td>
                        <td style="border:1px solid #ccc; padding:4px;" colspan="4">{{ $container->reference ?: '-' }}</td>
                    </tr>
                @endforelse
            @endforeach
        </tbody>
    </table>
@endif

@if($import->itr)
    <div style="margin-top:16px; font-weight:bold; font-size:13px;">ITR (retiro, vaciado y devolución)</div>
    @php
        $itr = $import->itr;
        $evidencias = array_filter([
            $itr->evidencia_tiquete_retiro_pdf ? 'Tiquete de retiro' : null,
            $itr->evidencia_tiquete_devolucion_pdf ? 'Tiquete de devolución' : null,
            $itr->evidencia_fotos_pdf ? 'Fotos' : null,
        ]);
    @endphp
    <div style="font-size:11px; margin-top:4px;">
        Retiro: {{ $itr->fecha_retiro_contenedor ? $itr->fecha_retiro_contenedor->format('d/m/Y') : '-' }} ·
        Vaciado: {{ $itr->fecha_vaciado_contenedor ? $itr->fecha_vaciado_contenedor->format('d/m/Y') : '-' }} ·
        Devolución: {{ $itr->fecha_devolucion_contenedor ? $itr->fecha_devolucion_contenedor->format('d/m/Y') : '-' }}<br>
        Evidencias cargadas: {{ $evidencias ? implode(', ', $evidencias) : 'ninguna' }}
    </div>
@endif
