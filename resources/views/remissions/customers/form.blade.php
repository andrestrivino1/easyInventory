@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php $editing = $customer->exists; @endphp

<div class="ei-page" style="max-width:760px;">
    <x-page-header :title="$editing ? 'Editar cliente' : 'Nuevo cliente'" subtitle="Estos datos salen en el encabezado de la remisión.">
        <a href="{{ $returnTo === 'remision' ? route('remissions.create') : route('remission-customers.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
    </x-page-header>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ $editing ? route('remission-customers.update', $customer) : route('remission-customers.store') }}" enctype="multipart/form-data" class="ei-card" style="padding:20px;">
        @csrf
        @if($editing) @method('PUT') @endif
        @if($returnTo)<input type="hidden" name="volver" value="{{ $returnTo }}">@endif

        <div class="ei-field" style="margin-bottom:14px;">
            <label for="cus-name">Razón social / nombre</label>
            <input type="text" id="cus-name" name="name" class="ei-input" required maxlength="255" value="{{ old('name', $customer->name) }}" placeholder="CORVIT MEDELLIN S.A.S.">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
            <div class="ei-field"><label for="cus-nit">NIT</label><input type="text" id="cus-nit" name="nit" class="ei-input" required maxlength="40" value="{{ old('nit', $customer->nit) }}" placeholder="900.772.318-3"></div>
            <div class="ei-field"><label for="cus-phone">Teléfono</label><input type="text" id="cus-phone" name="phone" class="ei-input" maxlength="60" value="{{ old('phone', $customer->phone) }}"></div>
            <div class="ei-field"><label for="cus-address">Dirección</label><input type="text" id="cus-address" name="address" class="ei-input" maxlength="255" value="{{ old('address', $customer->address) }}"></div>
            <div class="ei-field"><label for="cus-city">Ciudad</label><input type="text" id="cus-city" name="city" class="ei-input" maxlength="120" value="{{ old('city', $customer->city) }}" placeholder="Medellín - Colombia"></div>
        </div>
        <div class="ei-field" style="margin-bottom:14px;">
            <label for="cus-email">Correo <span class="ei-cell-sub">(opcional)</span></label>
            <input type="email" id="cus-email" name="email" class="ei-input" maxlength="255" value="{{ old('email', $customer->email) }}">
        </div>

        <div class="ei-field" style="border-top:1px solid var(--ei-border); padding-top:14px; margin-bottom:18px;">
            <label for="cus-rut">RUT escaneado <span class="ei-cell-sub">(PDF, hasta 10 MB)</span></label>
            @if($customer->rut_path)
                <div style="display:flex; align-items:center; gap:12px; margin-bottom:8px; flex-wrap:wrap;">
                    <a href="{{ route('remission-customers.rut', $customer) }}" target="_blank"><i class="bi bi-file-earmark-pdf"></i> {{ $customer->rut_original_name ?: 'RUT.pdf' }}</a>
                    <label class="d-flex align-items-center gap-2" style="font-size:13px; font-weight:400; margin:0;">
                        <input type="checkbox" class="form-check-input" style="margin:0;" name="remove_rut" value="1"> Quitar
                    </label>
                </div>
                <small class="ei-cell-sub">Si sube otro, reemplaza el actual.</small>
            @endif
            <input type="file" id="cus-rut" name="rut" class="ei-input" accept="application/pdf">
        </div>

        <div class="ei-actions" style="justify-content:flex-end;">
            <a href="{{ $returnTo === 'remision' ? route('remissions.create') : route('remission-customers.index') }}" class="ei-btn ei-btn-ghost">Cancelar</a>
            <button type="submit" class="ei-btn ei-btn-primary"><i class="bi bi-check-lg"></i> Guardar</button>
        </div>
    </form>
</div>
@endsection
