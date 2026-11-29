@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<div class="ei-page" style="max-width:1100px;">
    <x-page-header title="Remisiones" subtitle="Consecutivo VDS con los productos creados. La fecha es el día en que se elabora.">
        <a href="{{ route('remission-customers.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-people"></i> Clientes</a>
        <a href="{{ route('remissions.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Nueva remisión</a>
    </x-page-header>

    @if(session('open_remission'))
        <div class="alert alert-success d-flex align-items-center justify-content-between" style="gap:10px;">
            <span><i class="bi bi-check-circle"></i> {{ session('success') }}</span>
            <a href="{{ session('open_remission') }}" target="_blank" class="ei-btn ei-btn-primary ei-btn-sm"><i class="bi bi-file-earmark-pdf"></i> Ver PDF</a>
        </div>
    @endif

    <form method="GET" class="ei-card" style="padding:14px 16px; margin-bottom:14px; display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap;">
        <div class="ei-field" style="flex:1; min-width:240px; margin:0;">
            <label for="rem-q">Buscar</label>
            <input type="text" id="rem-q" name="q" class="ei-input" value="{{ $search }}" placeholder="VDS-12, cliente o NIT">
        </div>
        <button type="submit" class="ei-btn ei-btn-primary"><i class="bi bi-search"></i> Buscar</button>
        @if($search !== '')<a href="{{ route('remissions.index') }}" class="ei-btn ei-btn-ghost">Limpiar</a>@endif
    </form>

    <div class="ei-card">
        <div class="ei-table-wrap">
            <table class="ei-table">
                <thead>
                    <tr><th>Remisión</th><th>Fecha</th><th>Cliente</th><th>Vendedor</th><th style="text-align:right;">Total</th><th style="text-align:right;">Acciones</th></tr>
                </thead>
                <tbody>
                    @forelse($remissions as $remission)
                        <tr class="{{ $remission->isAnnulled() ? 'row-admin-confirmed' : '' }}">
                            <td class="ei-nowrap">
                                <div class="ei-cell-main">{{ $remission->code }}</div>
                                @if($remission->isAnnulled())<span class="ei-badge ei-badge-danger">Anulada</span>@endif
                            </td>
                            <td class="ei-nowrap">{{ $remission->issued_on->format('d/m/Y') }}</td>
                            <td>
                                <div>{{ $remission->customer_name }}</div>
                                <div class="ei-cell-sub">NIT {{ $remission->customer_nit }}</div>
                            </td>
                            <td>{{ $remission->seller_name }}</td>
                            <td class="ei-nowrap" style="text-align:right;">{{ \App\Models\Remission::money($remission->total) }}</td>
                            <td>
                                <div class="ei-actions">
                                    <a href="{{ route('remissions.show', $remission) }}" target="_blank" class="ei-icon-btn" title="Ver PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                    <a href="{{ route('remissions.download', $remission) }}" class="ei-icon-btn" title="Descargar"><i class="bi bi-download"></i></a>
                                    @unless($remission->isAnnulled())
                                        <form method="POST" action="{{ route('remissions.annul', $remission) }}" class="ei-confirm-delete" style="margin:0;"
                                            data-name="la remisión {{ $remission->code }}" data-message="El número queda usado y el PDF sale marcado ANULADA. No se puede deshacer." data-action="Anular">
                                            @csrf
                                            <button type="submit" class="ei-icon-btn ei-danger" title="Anular"><i class="bi bi-x-circle"></i></button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="ei-empty"><i class="bi bi-receipt"></i>{{ $search !== '' ? 'No hay remisiones con esa búsqueda.' : 'Aún no hay remisiones.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div style="margin-top:12px;">{{ $remissions->links() }}</div>
</div>
@endsection
