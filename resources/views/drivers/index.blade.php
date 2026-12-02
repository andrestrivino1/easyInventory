@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')

<style>
    .ei-avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; cursor: zoom-in; border: 1px solid var(--ei-border); flex-shrink: 0; }
    .ei-avatar-empty { width: 40px; height: 40px; border-radius: 50%; background: var(--ei-neutral-soft); color: var(--ei-muted);
        display: inline-flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
    .ei-thumb { width: 56px; height: 40px; border-radius: 6px; object-fit: cover; cursor: zoom-in; border: 1px solid var(--ei-border); }
</style>

<div class="ei-page" style="max-width:1300px;">
    <x-page-header title="Conductores" subtitle="Conductores y vehículos, con el estado de su seguridad social.">
        @if(in_array(Auth::user()->rol, \App\Http\Controllers\SocialSecurityMailController::ROLES, true))
            <a href="{{ route('drivers.social-security') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-send"></i> Seguridad social a puertos</a>
        @endif
        <a href="{{ route('drivers.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Nuevo conductor</a>
    </x-page-header>

    <div class="ei-card">
        <div class="ei-toolbar" style="margin:0; border-bottom:1px solid var(--ei-border);">
            <div class="ei-field ei-grow" style="max-width:420px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" class="ei-input" placeholder="Buscar por nombre, cédula, placa o propietario" data-ei-filter="#drivers-table">
                </div>
            </div>
        </div>

        <div class="ei-table-wrap">
            <table class="ei-table" id="drivers-table">
                <thead>
                    <tr>
                        <th>Conductor</th>
                        <th>Teléfono</th>
                        <th>Vehículo</th>
                        <th>Propietario</th>
                        <th>Seguridad social</th>
                        <th>Estado</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($drivers as $driver)
                        @php
                            $securityDate = $driver->social_security_date ? \Carbon\Carbon::parse($driver->social_security_date) : null;
                            $isExpired = $securityDate && \Carbon\Carbon::today()->greaterThan($securityDate);
                        @endphp
                        <tr>
                            <td>
                                <div style="display:flex; align-items:center; gap:10px;">
                                    @if($driver->photo_path)
                                        <img src="{{ route('drivers.photo', $driver) }}" alt="Foto de {{ $driver->name }}" class="ei-avatar"
                                            onclick="window.open(this.src, '_blank')">
                                    @else
                                        <span class="ei-avatar-empty"><i class="bi bi-person"></i></span>
                                    @endif
                                    <div>
                                        <div class="ei-cell-main">{{ $driver->name }}</div>
                                        <div class="ei-cell-sub">C.C. {{ $driver->identity }}</div>
                                        @if($driver->isPersonal() || $driver->payroll)
                                            <div style="margin-top:2px;">
                                                @if($driver->isPersonal())<span class="ei-badge ei-badge-neutral">Personal</span>@endif
                                                @if($driver->payroll)<span class="ei-badge ei-badge-info">Nómina {{ $driver->payroll_label }}</span>@endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="ei-nowrap">{{ $driver->phone ?: '—' }}</td>
                            <td>
                                <div style="display:flex; align-items:center; gap:10px;">
                                    @if($driver->vehicle_photo_path)
                                        <img src="{{ route('drivers.vehicle-photo', $driver) }}" alt="Vehículo {{ $driver->vehicle_plate }}" class="ei-thumb"
                                            onclick="window.open(this.src, '_blank')">
                                    @endif
                                    <span class="ei-code" style="font-weight:600;">{{ $driver->vehicle_plate ?: '—' }}</span>
                                </div>
                            </td>
                            <td>{{ $driver->vehicle_owner ?? '—' }}</td>
                            <td class="ei-nowrap">
                                @if($securityDate)
                                    <span class="ei-badge {{ $isExpired ? 'ei-badge-danger' : 'ei-badge-success' }}">
                                        @if($isExpired)<i class="bi bi-exclamation-triangle"></i> Vencida @else Vigente @endif
                                        · {{ $securityDate->format('d/m/Y') }}
                                    </span>
                                    @if($driver->social_security_pdf)
                                        <a href="{{ route('drivers.social-security-pdf', [$driver, 'v' => substr(md5((string) $driver->social_security_pdf), 0, 8)]) }}" target="_blank" class="ei-icon-btn" title="Ver PDF de seguridad social" style="margin-left:4px;"><i class="bi bi-file-earmark-pdf"></i></a>
                                    @endif
                                @else
                                    <span class="ei-badge ei-badge-neutral">Sin registrar</span>
                                @endif
                            </td>
                            <td>
                                @if($driver->active)
                                    <span class="ei-badge ei-badge-success">Activo</span>
                                @else
                                    <span class="ei-badge ei-badge-neutral">Inactivo</span>
                                @endif
                            </td>
                            <td>
                                <div class="ei-actions">
                                    <a href="{{ route('drivers.edit', $driver) }}" class="ei-icon-btn" title="Editar" aria-label="Editar {{ $driver->name }}"><i class="bi bi-pencil"></i></a>
                                    @if($driver->active)
                                        <form action="{{ route('drivers.destroy', $driver) }}" method="POST" class="ei-confirm-delete"
                                            data-name="{{ $driver->name }}" data-action="Desactivar" data-message="El conductor quedará inactivo y no podrá asignarse a nuevos despachos.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="ei-icon-btn ei-danger" title="Desactivar" aria-label="Desactivar {{ $driver->name }}"><i class="bi bi-slash-circle"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="ei-empty"><i class="bi bi-truck"></i>No hay conductores registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="ei-table-footer">
            <span>
                @if($drivers->total() > $drivers->perPage())
                    Mostrando {{ $drivers->firstItem() }}–{{ $drivers->lastItem() }} de {{ $drivers->total() }} conductores
                @else
                    {{ $drivers->total() }} conductor(es)
                @endif
            </span>
            {!! $drivers->appends(request()->query())->links() !!}
        </div>
    </div>
</div>
@endsection
