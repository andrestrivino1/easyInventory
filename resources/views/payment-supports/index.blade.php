@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<div class="ei-page" style="max-width:1100px;">
    <x-page-header title="Soportes de pago" subtitle="PDF y fotos de los pagos de cada importación (impuestos, puerto, agencia, bodega, flete…)." />

    <div class="ei-card">
        <form method="GET" class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:360px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" name="q" class="ei-input" placeholder="Buscar por DO" value="{{ $search }}">
                </div>
            </div>
            <div class="ei-toolbar-actions"><button type="submit" class="ei-btn ei-btn-secondary">Buscar</button></div>
        </form>

        <div class="ei-table-wrap">
            <table class="ei-table">
                <thead>
                    <tr><th>DO</th><th>Proveedor</th><th>Llegada</th><th>Liquidaciones y soportes</th></tr>
                </thead>
                <tbody>
                    @forelse($imports as $import)
                        <tr>
                            <td class="ei-cell-main ei-nowrap">{{ $import->do_code }}</td>
                            <td>{{ $import->user->nombre_completo ?? $import->user->email ?? '—' }}</td>
                            <td class="ei-nowrap">{{ $import->arrival_date ? \Carbon\Carbon::parse($import->arrival_date)->format('d/m/Y') : '—' }}</td>
                            <td>
                                @forelse($import->liquidations as $liquidation)
                                    @php $count = $liquidation->attachments->count(); @endphp
                                    <div class="ei-actions" style="justify-content:space-between; padding:3px 0;">
                                        <span>
                                            {{ $liquidation->title }}
                                            <span class="ei-badge ei-badge-{{ $count ? 'success' : 'neutral' }}">{{ $count }} soporte(s)</span>
                                        </span>
                                        <a href="{{ route('payment-supports.show', $liquidation) }}" class="ei-btn ei-btn-primary ei-btn-sm">
                                            <i class="bi bi-paperclip"></i> {{ in_array(Auth::user()->rol, \App\Models\ImportLiquidationAttachment::UPLOAD_ROLES, true) ? 'Subir / ver' : 'Ver' }}
                                        </a>
                                    </div>
                                @empty
                                    <span class="ei-cell-sub">Sin liquidación</span>
                                @endforelse
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="ei-empty"><i class="bi bi-paperclip"></i>No hay importaciones.</td></tr>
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
