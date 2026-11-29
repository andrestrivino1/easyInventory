@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<div class="ei-page" style="max-width:1100px;">
    <x-page-header title="Clientes de remisiones" subtitle="Datos que salen en la remisión y el RUT escaneado en PDF.">
        <a href="{{ route('remissions.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-receipt"></i> Remisiones</a>
        <a href="{{ route('remission-customers.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-person-plus"></i> Nuevo cliente</a>
    </x-page-header>

    <form method="GET" class="ei-card" style="padding:14px 16px; margin-bottom:14px; display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap;">
        <div class="ei-field" style="flex:1; min-width:240px; margin:0;">
            <label for="cus-q">Buscar</label>
            <input type="text" id="cus-q" name="q" class="ei-input" value="{{ $search }}" placeholder="Nombre o NIT">
        </div>
        <button type="submit" class="ei-btn ei-btn-primary"><i class="bi bi-search"></i> Buscar</button>
        @if($search !== '')<a href="{{ route('remission-customers.index') }}" class="ei-btn ei-btn-ghost">Limpiar</a>@endif
    </form>

    <div class="ei-card">
        <div class="ei-table-wrap">
            <table class="ei-table">
                <thead>
                    <tr><th>Cliente</th><th>Contacto</th><th>RUT</th><th>Remisiones</th><th style="text-align:right;">Acciones</th></tr>
                </thead>
                <tbody>
                    @forelse($customers as $customer)
                        <tr>
                            <td>
                                <div class="ei-cell-main">{{ $customer->name }}</div>
                                <div class="ei-cell-sub">NIT {{ $customer->nit }}</div>
                            </td>
                            <td>
                                <div>{{ collect([$customer->address, $customer->city])->filter()->implode(' · ') ?: '—' }}</div>
                                <div class="ei-cell-sub">{{ collect([$customer->phone, $customer->email])->filter()->implode(' · ') }}</div>
                            </td>
                            <td>
                                @if($customer->rut_path)
                                    <a href="{{ route('remission-customers.rut', $customer) }}" target="_blank" class="ei-badge ei-badge-success" style="text-decoration:none;"><i class="bi bi-file-earmark-pdf"></i> Ver RUT</a>
                                @else
                                    <span class="ei-badge ei-badge-warning">Sin RUT</span>
                                @endif
                            </td>
                            <td>{{ $customer->remissions_count }}</td>
                            <td>
                                <div class="ei-actions">
                                    <a href="{{ route('remissions.create', ['cliente' => $customer->id]) }}" class="ei-icon-btn" title="Nueva remisión"><i class="bi bi-receipt"></i></a>
                                    <a href="{{ route('remission-customers.edit', $customer) }}" class="ei-icon-btn" title="Editar"><i class="bi bi-pencil"></i></a>
                                    @if($customer->remissions_count === 0)
                                        <form method="POST" action="{{ route('remission-customers.destroy', $customer) }}" class="ei-confirm-delete" style="margin:0;" data-name="el cliente {{ $customer->name }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="ei-icon-btn ei-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="ei-empty"><i class="bi bi-people"></i>{{ $search !== '' ? 'No hay clientes con esa búsqueda.' : 'Aún no hay clientes.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div style="margin-top:12px;">{{ $customers->links() }}</div>
</div>
@endsection
