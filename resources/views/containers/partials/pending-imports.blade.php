{{-- Contenedores importados con bodega vacía: aún no son inventario de ningún cliente (spec 009, US5b). --}}
@if($pendingImports->isNotEmpty() || $inTransitCount > 0)
    <div class="ei-card" id="pendientes-importacion" style="margin-bottom:16px; border-left:4px solid var(--ei-warning);">
        <div style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border-bottom:1px solid var(--ei-border);">
            <span class="ei-card-title" style="margin:0;"><i class="bi bi-hourglass-split"></i> Contenedores importados pendientes por asignar</span>
            <div style="display:flex; align-items:center; gap:12px;">
                @include('imports.partials.in-transit-toggle', ['toggleRoute' => 'containers.index', 'anchor' => '#pendientes-importacion', 'noun' => 'contenedor(es)'])
                <span class="ei-badge ei-badge-warning">{{ $pendingImports->count() }}</span>
            </div>
        </div>
        @if($pendingImports->isEmpty())
            <p style="margin:0; padding:14px 16px; font-size:13px; color:var(--ei-text-soft);">No hay contenedores confirmados o entregados a transporte por repartir.</p>
        @else
        <div class="ei-table-wrap">
            <table class="ei-table">
                <thead>
                    <tr>
                        <th>Contenedor</th>
                        <th>Importación</th>
                        <th>Bodega</th>
                        <th>Referencias</th>
                        <th class="ei-num">Cajas pendientes</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($pendingImports as $pending)
                        @php
                            $lines = $pending->items->map(fn ($item) => [
                                'name' => $item->product->nombre ?? 'Referencia',
                                'qty' => $item->pendingBoxes() . ' de ' . $item->boxes,
                            ]);
                            $pendingBoxes = $pending->items->sum(fn ($item) => $item->pendingBoxes());
                        @endphp
                        <tr>
                            <td>
                                <div class="ei-cell-main">{{ $pending->label }}</div>
                                <div class="ei-cell-sub">{{ $pending->fraction_label }}</div>
                            </td>
                            <td>
                                <div>{{ $pending->import->do_code }}</div>
                                @if(!$pending->import->isReadyToProcess())<span class="ei-badge ei-badge-neutral">Sin confirmar ni entregar</span>@endif
                                <div class="ei-cell-sub">Recepción: {{ $pending->import->reception_yard ?: 'sin definir' }}</div>
                            </td>
                            <td><span class="ei-badge ei-badge-warning">Sin asignar</span></td>
                            <td>@include('partials.product-lines', ['lines' => $lines])</td>
                            <td class="ei-num"><strong>{{ $pendingBoxes }}</strong></td>
                            <td>
                                <div class="ei-actions">
                                    <a href="{{ route('containers.import-allocation', $pending) }}" class="ei-btn ei-btn-primary ei-btn-sm"><i class="bi bi-people"></i> Asignar bodega / clientes</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
@endif
