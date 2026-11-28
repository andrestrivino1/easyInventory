@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<div class="ei-page" style="max-width:1200px;">
    <x-page-header title="Liquidación importación" subtitle="Costo final por lámina de cada importación y subpartida (FOB, flete, seguro, TRM y nacionalización)." />

    <div class="ei-card">
        <div class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:420px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" class="ei-input" placeholder="Buscar por DO o proveedor" data-ei-filter="#liquidations-table">
                </div>
            </div>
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
                            <td class="ei-cell-main ei-nowrap">{{ $import->do_code }}</td>
                            <td>{{ $import->user->nombre_completo ?? $import->user->email ?? '—' }}</td>
                            <td class="ei-num">{{ rtrim(rtrim(number_format($equivalent, 2, ',', '.'), '0'), ',') }}</td>
                            <td class="ei-nowrap">{{ $import->arrival_date ? \Carbon\Carbon::parse($import->arrival_date)->format('d/m/Y') : '—' }}</td>
                            <td style="min-width:440px;">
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
                                        @endphp
                                        <div class="ei-actions" style="justify-content:space-between; padding:4px 0; {{ $divider }}">
                                            <div>
                                                <span style="font-weight:600;">{{ \App\Models\ImportLiquidation::titleFor($number, $liquidation->subheading ?? null) }}</span>
                                                @if($status === 'liquidada')
                                                    <span class="ei-badge ei-badge-success">Liquidada</span>
                                                @elseif($status === 'cambio')
                                                    <span class="ei-badge ei-badge-warning">Cambió desde la última liquidación</span>
                                                @else
                                                    <span class="ei-badge ei-badge-info">Sin liquidar</span>
                                                @endif
                                                @if($liquidation && $liquidation->calculated_at)
                                                    <div class="ei-cell-sub">Guardada {{ $liquidation->calculated_at->format('d/m/Y') }} · Total {{ $total ? '$ ' . number_format($total, 0, ',', '.') : '—' }}</div>
                                                @endif
                                            </div>
                                            <div class="ei-actions">
                                                <a class="ei-btn {{ $status === 'liquidada' ? 'ei-btn-secondary' : 'ei-btn-primary' }} ei-btn-sm" href="{{ route('import-liquidations.edit', [$import->id, $number]) }}">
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
                        <tr><td colspan="5" class="ei-empty"><i class="bi bi-calculator"></i>No hay importaciones.</td></tr>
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
