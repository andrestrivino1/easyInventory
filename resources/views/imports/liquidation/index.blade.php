@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<style>
    .liq-materials { display: flex; flex-wrap: wrap; gap: 4px; margin: 4px 0 2px; }
    .liq-materials span { background: var(--ei-primary-soft, #eaf1fb); color: var(--ei-text, #1f2937); border-radius: 6px; padding: 2px 8px; font-size: 12px; }
    .liq-materials small { color: var(--ei-muted); }
</style>

<div class="ei-page" style="max-width:1200px;">
    <x-page-header title="Liquidación importación" subtitle="Costo final por lámina de cada importación y subpartida (FOB, flete, seguro, TRM y nacionalización)." />

    <div class="ei-card">
        <div class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:420px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" class="ei-input" placeholder="Buscar por DO, proveedor o material" data-ei-filter="#liquidations-table">
                </div>
            </div>
            @include('imports.partials.in-transit-toggle', ['toggleRoute' => 'import-liquidations.index', 'noun' => 'importación(es)'])
        </div>

        <div class="ei-table-wrap">
            <table class="ei-table" id="liquidations-table">
                <thead>
                    <tr>
                        <th>DO</th>
                        <th>Proveedor</th>
                        <th class="ei-num" title="Contenedores equivalentes (medio = 0,5)">Contenedores</th>
                        <th>Llegada</th>
                        <th>Liquidaciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($imports as $import)
                        @php
                            $hasItems = $import->containers->flatMap->items->isNotEmpty();
                            $equivalent = $import->containers->sum(fn ($c) => $c->fraction ?: 1);
                        @endphp
                        <tr>
                            <td class="ei-cell-main ei-nowrap">{{ $import->do_code }}@if(!$import->isReadyToProcess())<div><span class="ei-badge ei-badge-neutral">Sin confirmar ni entregar</span></div>@endif</td>
                            <td>{{ $import->user->nombre_completo ?? $import->user->email ?? '—' }}</td>
                            <td class="ei-num">{{ rtrim(rtrim(number_format($equivalent, 2, ',', '.'), '0'), ',') }}</td>
                            <td class="ei-nowrap">{{ $import->arrival_date ? \Carbon\Carbon::parse($import->arrival_date)->format('d/m/Y') : '—' }}</td>
                            <td style="min-width:300px;">
                                @if(!$hasItems)
                                    <div class="ei-actions" style="justify-content:space-between;">
                                        <span class="ei-badge ei-badge-neutral">Faltan referencias</span>
                                        @if(Auth::user()->rol === 'admin')
                                            <a class="ei-btn ei-btn-ghost ei-btn-sm" href="{{ route('imports.edit', $import->id) }}">Agregar referencias</a>
                                        @endif
                                    </div>
                                @else
                                    {{-- Una línea por subpartida: cada liquidación tiene su estado y su PDF. --}}
                                    @foreach($import->liquidationNumbers() as $number)
                                        @php
                                            $liquidation = $import->liquidationFor($number);
                                            $status = \App\Models\ImportLiquidation::statusFor($import, $number);
                                            $total = data_get($liquidation, 'calculated_snapshot.result.totals.total');
                                            $divider = $loop->last ? '' : 'border-bottom:1px dashed var(--ei-border);';
                                            // Material de esta liquidación (pedido de Pablo, 22-dic): saber de una qué se va a liquidar.
                                            $materials = $import->containers->flatMap->items
                                                ->filter(fn ($item) => ((int) $item->liquidation_number ?: 1) === $number)
                                                ->groupBy('product_id')
                                                ->map(fn ($items) => ['name' => $items->first()->product->nombre ?? 'Sin referencia', 'boxes' => $items->sum('boxes')])
                                                ->sortBy('name');
                                        @endphp
                                        <div class="ei-actions" style="justify-content:space-between; flex-wrap:wrap; padding:4px 0; {{ $divider }}">
                                            <div>
                                                <span style="font-weight:600;">{{ \App\Models\ImportLiquidation::titleFor($number, $liquidation->subheading ?? null) }}</span>
                                                @if($status === 'liquidada')
                                                    <span class="ei-badge ei-badge-success"><i class="bi bi-lock-fill"></i> Liquidada</span>
                                                @elseif($status === 'preliquidada')
                                                    <span class="ei-badge ei-badge-warning">Pre-liquidada</span>
                                                @elseif($status === 'cambio')
                                                    <span class="ei-badge ei-badge-warning">Cambió desde la última liquidación</span>
                                                @else
                                                    <span class="ei-badge ei-badge-info">Sin liquidar</span>
                                                @endif
                                                @if($materials->isNotEmpty())
                                                    <div class="liq-materials">
                                                        @foreach($materials as $material)
                                                            <span>{{ $material['name'] }} <small>· {{ number_format($material['boxes'], 0, ',', '.') }} {{ $material['boxes'] == 1 ? 'caja' : 'cajas' }}</small></span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                                @if($liquidation && $liquidation->calculated_at)
                                                    <div class="ei-cell-sub">
                                                        Guardada {{ $liquidation->calculated_at->format('d/m/Y') }} · Total {{ $total ? '$ ' . number_format($total, 0, ',', '.') : '—' }}
                                                        @if($liquidation->isConfirmed()) · Confirmada {{ $liquidation->confirmed_at->format('d/m/Y') }}@endif
                                                    </div>
                                                @endif
                                            </div>
                                            <div class="ei-actions">
                                                @if(Auth::user()->rol === 'admin' && $status === 'preliquidada')
                                                    {{-- Pre-liquidada → Liquidada: con los valores y gastos reales. --}}
                                                    <form method="POST" action="{{ route('import-liquidations.confirm', [$import->id, $number]) }}" class="ei-confirm-delete" style="margin:0;"
                                                        data-name="{{ $import->do_code }} · {{ \App\Models\ImportLiquidation::titleFor($number) }}" data-action="Confirmar" data-tone="success"
                                                        data-message="Queda liquidada con los valores actuales y bloqueada. Para editarla después hay que reabrirla con su contraseña.">
                                                        @csrf
                                                        <button type="submit" class="ei-btn ei-btn-success ei-btn-sm" title="Confirmar liquidación"><i class="bi bi-check2-circle"></i> Confirmar</button>
                                                    </form>
                                                @endif
                                                <a class="ei-btn {{ in_array($status, ['liquidada', 'preliquidada'], true) ? 'ei-btn-secondary' : 'ei-btn-primary' }} ei-btn-sm" href="{{ route('import-liquidations.edit', [$import->id, $number]) }}">
                                                    {{ Auth::user()->rol === 'admin' ? ($status === 'pendiente' ? 'Liquidar' : 'Abrir') : 'Ver' }}
                                                </a>
                                                @if($status !== 'pendiente')
                                                    <a class="ei-icon-btn" href="{{ route('import-liquidations.pdf', [$import->id, $number]) }}" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="ei-empty"><i class="bi bi-calculator"></i>{{ $showInTransit ? 'No hay importaciones.' : 'No hay importaciones confirmadas o entregadas a transporte.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="ei-table-footer">
            <span>{{ $imports->total() }} importación(es)</span>
            {{ $imports->links() }}
        </div>
    </div>
</div>
@endsection
