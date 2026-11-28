@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<div class="ei-page" style="max-width:1100px;">
    <x-page-header :title="'Soportes de pago · ' . $import->do_code" :subtitle="$liquidation->title . ' · ' . ($import->user->nombre_completo ?? $import->user->email ?? '')">
        <a href="{{ route('payment-supports.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-arrow-left"></i> Soportes de pago</a>
        @if(Auth::user()->rol === 'admin')
            <a href="{{ route('import-liquidations.edit', [$import->id, $liquidation->number ?: 1]) }}" class="ei-btn ei-btn-secondary"><i class="bi bi-calculator"></i> Ir a la liquidación</a>
        @endif
    </x-page-header>

    @include('imports.liquidation.partials.supports')
</div>
@endsection
