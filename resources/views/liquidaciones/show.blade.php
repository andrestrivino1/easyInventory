@extends('layouts.app')

@section('content')
@include('partials.flash-toasts')
@php
    [$estadoLabel, $estadoTone] = [
        'borrador' => ['Borrador', 'neutral'],
        'cerrada' => ['Cerrada', 'success'],
        'anulada' => ['Anulada', 'danger'],
    ][$liq->estado] ?? [ucfirst($liq->estado), 'neutral'];
    $money = fn ($v) => '$ ' . number_format($v ?? 0, 0, ',', '.');
@endphp
<div class="ei-page">
    <div class="ei-page-header">
        <div>
            <a href="{{ route('liquidaciones.index') }}" class="ei-btn ei-btn-ghost ei-btn-sm" style="margin:0 0 6px -10px;"><i class="bi bi-arrow-left"></i> Liquidaciones</a>
            <h1 class="ei-title" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                Liquidación #{{ $liq->id }} · {{ $liq->vehicle_plate }}
                <span class="ei-badge ei-badge-{{ $estadoTone }}" style="font-size:13px;">{{ $estadoLabel }}</span>
            </h1>
            <p class="ei-subtitle">Creada por {{ $liq->creator->name ?? '—' }} el {{ $liq->created_at?->format('d/m/Y H:i') }}</p>
        </div>
        <div class="ei-header-actions">
            <a href="{{ route('liquidaciones.pdf', $liq) }}" class="ei-btn ei-btn-secondary" target="_blank"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
            @if ($liq->hasManifiesto())
                <a href="{{ route('liquidaciones.manifiesto', $liq) }}" class="ei-btn ei-btn-secondary" target="_blank"><i class="bi bi-paperclip"></i> Manifiesto</a>
                @if ($liq->isBorrador())
                    <form method="POST" action="{{ route('liquidaciones.manifiesto.destroy', $liq) }}" class="ei-confirm-delete" data-name="el manifiesto cargado" style="margin:0;">
                        @csrf @method('DELETE')
                        <button type="submit" class="ei-btn ei-btn-danger" title="Eliminar manifiesto"><i class="bi bi-trash"></i> Manifiesto</button>
                    </form>
                @endif
            @endif
            @if ($liq->isBorrador())
                <form method="POST" action="{{ route('liquidaciones.destroy', $liq) }}" class="ei-confirm-delete" data-name="la liquidación #{{ $liq->id }}" style="margin:0;">
                    @csrf @method('DELETE')
                    <button type="submit" class="ei-btn ei-btn-danger"><i class="bi bi-trash"></i> Eliminar</button>
                </form>
                <a href="{{ route('liquidaciones.edit', $liq) }}" class="ei-btn ei-btn-secondary"><i class="bi bi-pencil"></i> Editar</a>
                <form method="POST" action="{{ route('liquidaciones.cerrar', $liq) }}" class="ei-confirm-delete" style="margin:0;"
                    data-action="Cerrar" data-name="la liquidación #{{ $liq->id }}" data-tone="primary"
                    data-message="Una vez cerrada no se puede editar; solo reabrir con un motivo.">
                    @csrf
                    <button type="submit" class="ei-btn ei-btn-primary"><i class="bi bi-lock"></i> Cerrar liquidación</button>
                </form>
            @endif
            @if ($liq->isCerrada())
                <button type="button" class="ei-btn ei-btn-danger" data-bs-toggle="modal" data-bs-target="#modalAnular"><i class="bi bi-x-circle"></i> Anular</button>
                <button type="button" class="ei-btn ei-btn-secondary" data-bs-toggle="modal" data-bs-target="#modalReabrir"><i class="bi bi-unlock"></i> Reabrir</button>
            @endif
        </div>
    </div>

    @if (session('warning'))
        <div class="alert alert-warning">{{ session('warning') }}</div>
    @endif

    @if ($liq->isAnulada())
        <div class="alert alert-danger">
            <strong>Anulada.</strong> Motivo: {{ $liq->motivo_anulacion ?? '—' }}
        </div>
    @endif

    {{-- Cabecera --}}
    <div class="ei-card" style="margin-bottom:16px;">
        <dl class="ei-facts">
            <div><dt>Transporte</dt><dd>{{ $liq->transportadora }}</dd></div>
            <div><dt>Conductor</dt><dd>{{ $liq->driver->name ?? '—' }}</dd></div>
            <div><dt>Placa</dt><dd>{{ $liq->vehicle_plate }}</dd></div>
            <div style="grid-column: span 2;"><dt>Ruta</dt><dd>{{ $liq->route->name ?? '—' }}</dd></div>
            <div><dt>Fecha inicio</dt><dd>{{ $liq->fecha_inicio?->format('d/m/Y') }}</dd></div>
            <div><dt>Fecha fin</dt><dd>{{ $liq->fecha_fin?->format('d/m/Y') }}</dd></div>
            <div><dt>Número MFTO</dt><dd>{{ $liq->numero_mfto ?? '—' }}</dd></div>
            <div><dt>Teléfono empresa</dt><dd>{{ $liq->telefono_empresa ?? '—' }}</dd></div>
            <div><dt>Factura del flete</dt><dd>{{ $liq->isFacturada() ? $liq->factura_numero . ' (' . $liq->facturada_at?->format('d/m/Y') . ')' : ($liq->numero_mfto ? 'Por facturar' : '—') }}</dd></div>
        </dl>
        <div class="ei-stats" style="border-top:1px solid var(--ei-border);">
            <div class="ei-stat"><div class="ei-stat-label">Valor flete</div><div class="ei-stat-value">{{ $money($liq->valor_flete) }}</div></div>
            <div class="ei-stat"><div class="ei-stat-label">Anticipo empresa</div><div class="ei-stat-value">{{ $money($liq->anticipo_empresa) }}</div></div>
            <div class="ei-stat"><div class="ei-stat-label">Anticipo conductor</div><div class="ei-stat-value">{{ $money($liq->anticipo_conductor) }}</div></div>
            <div class="ei-stat"><div class="ei-stat-label">Sobre anticipo</div><div class="ei-stat-value">{{ $money($liq->sobreanticipo) }}</div></div>
            <div class="ei-stat"><div class="ei-stat-label">Descuentos (empresa)</div><div class="ei-stat-value {{ $liq->descuentos > 0 ? 'is-negative' : '' }}">{{ $money($liq->descuentos) }}</div></div>
        </div>
    </div>

    {{-- Gastos + Peajes --}}
    <div class="row">
        <div class="col-lg-6">
            <div class="card mb-3">
                <div class="card-header"><strong>Gastos</strong></div>
                <table class="table table-sm m-0">
                    <thead class="table-light"><tr><th>DESCRIPCIÓN</th><th class="text-end">VALOR</th><th class="text-end">GALONES</th></tr></thead>
                    <tbody>
                        @foreach ($liq->expenses->sortBy(fn($e) => [$e->category->sort_order ?? 99, $e->a_credito ? 0 : 1]) as $exp)
                            <tr>
                                <td>{{ $exp->label }}</td>
                                <td class="text-end">{{ number_format($exp->valor, 0, ',', '.') }}</td>
                                <td class="text-end">{{ $exp->galones !== null ? number_format($exp->galones, 2) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card mb-3">
                <div class="card-header"><strong>Peajes</strong></div>
                <table class="table table-sm m-0">
                    <thead class="table-light"><tr><th>PEAJE</th><th>Sentido</th><th>Paga</th><th class="text-end">VALOR</th></tr></thead>
                    <tbody>
                        @foreach ($liq->tolls as $t)
                            <tr class="{{ !$t->is_used ? 'text-muted text-decoration-line-through' : '' }}{{ $t->is_adhoc ? ' table-warning' : '' }}">
                                <td>{{ $t->name }}</td>
                                <td>{{ strtoupper($t->direction) }}</td>
                                <td>
                                    @if ($t->paid_by === 'conductor')
                                        <span class="badge bg-danger">Conductor</span>
                                    @else
                                        <span class="badge bg-secondary">Empresa</span>
                                    @endif
                                </td>
                                <td class="text-end">{{ number_format($t->valor, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Totales calculados --}}
    @php
        // El peaje que paga el conductor sale de su bolsillo: cuenta como gasto suyo.
        // Se suma aquí, pero NO se resta de "Sumatoria de peajes" (que sigue mostrando todos los peajes).
        // El ACPM/urea a crédito lo paga la empresa: no es gasto del conductor (sí del viaje).
        $gastosCredito = (int) $liq->expenses->where('a_credito', true)->sum('valor');
        $sumatoriaGastos = $liq->sumatoria_gastos_operativos - $gastosCredito + $liq->descuentos + $liq->sumatoria_peajes_conductor;
        $anticiposConductor = $liq->anticipo_conductor + $liq->sobreanticipo;
    @endphp
    <div class="card mb-3">
        <div class="card-header bg-secondary text-white">Totales</div>
        <div class="card-body">
            <div class="row">
                {{-- Columna izquierda: costos y relación con la empresa de transporte --}}
                <div class="col-md-6">
                    <table class="table table-sm mb-0">
                        <tr><th>Sumatoria de gastos</th><td class="text-end fs-6">{{ number_format($sumatoriaGastos, 0, ',', '.') }}</td></tr>
                        @if($gastosCredito > 0)<tr><th>ACPM y urea a crédito <span class="ei-cell-sub">(paga la empresa)</span></th><td class="text-end fs-6">{{ number_format($gastosCredito, 0, ',', '.') }}</td></tr>@endif
                        <tr><th>Sumatoria de peajes</th><td class="text-end fs-6">{{ number_format($liq->sumatoria_peajes, 0, ',', '.') }}</td></tr>
                        <tr><th>Suma de gastos total de viaje</th><td class="text-end fs-6 fw-bold">{{ number_format($liq->sumatoria_gastos_totales, 0, ',', '.') }}</td></tr>
                        <tr><th>Valor flete pactado</th><td class="text-end fs-6">{{ number_format($liq->valor_flete, 0, ',', '.') }}</td></tr>
                        <tr><th>Anticipo empresa de transporte</th><td class="text-end fs-6">{{ number_format($liq->anticipo_empresa, 0, ',', '.') }}</td></tr>
                        <tr><th>Saldo adeudado empresa de transporte</th><td class="text-end fs-6 fw-bold {{ $liq->saldo_pendiente >= 0 ? 'text-success' : 'text-danger' }}">{{ number_format($liq->saldo_pendiente, 0, ',', '.') }}</td></tr>
                    </table>
                </div>
                {{-- Columna derecha: relación con el conductor y rentabilidad --}}
                <div class="col-md-6">
                    <table class="table table-sm mb-0">
                        <tr><th>Anticipos conductor</th><td class="text-end fs-6">{{ number_format($anticiposConductor, 0, ',', '.') }}</td></tr>
                        <tr><th>Ant - gastos</th><td class="text-end fs-6 fw-bold {{ $liq->saldo_viaje >= 0 ? 'text-success' : 'text-danger' }}">{{ number_format($liq->saldo_viaje, 0, ',', '.') }}</td></tr>
                        <tr><th>A favor de</th><td class="text-end"><span class="ei-badge ei-badge-warning" style="font-size:13px;">{{ strtoupper($liq->a_favor_de) }}</span></td></tr>
                        <tr><th>Ganancia final de viaje</th><td class="text-end fs-4 fw-bold {{ $liq->ganancia_viaje >= 0 ? 'text-success' : 'text-danger' }}">{{ number_format($liq->ganancia_viaje, 0, ',', '.') }}</td></tr>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Historial de estados --}}
    @if ($liq->stateLogs->count() > 0)
        <div class="card mb-3">
            <div class="card-header"><strong>Historial</strong></div>
            <div class="card-body p-0">
                <table class="table table-sm m-0">
                    <thead class="table-light"><tr><th>Fecha</th><th>Usuario</th><th>Cambio</th><th>Motivo</th></tr></thead>
                    <tbody>
                        @foreach ($liq->stateLogs as $log)
                            <tr>
                                <td>{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                                <td>{{ $log->user->name ?? '—' }}</td>
                                <td>{{ $log->from_state }} → {{ $log->to_state }}</td>
                                <td>{{ $log->motivo ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

{{-- Modales Reabrir / Anular (Phase 8 los activa) --}}
<div class="modal fade" id="modalReabrir" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('liquidaciones.reabrir', $liq) }}">
                @csrf
                <div class="modal-header"><h5 class="modal-title">Reabrir liquidación</h5></div>
                <div class="modal-body">
                    <label class="form-label">Motivo (mínimo 10 caracteres)</label>
                    <textarea name="motivo" rows="3" class="form-control" required minlength="10" maxlength="500"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning">Reabrir</button>
                </div>
            </form>
        </div>
    </div>
</div>
<div class="modal fade" id="modalAnular" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('liquidaciones.anular', $liq) }}">
                @csrf
                <div class="modal-header"><h5 class="modal-title">Anular liquidación</h5></div>
                <div class="modal-body">
                    <div class="alert alert-warning">La anulación es TERMINAL — no se puede reabrir.</div>
                    <label class="form-label">Motivo de anulación (mínimo 10 caracteres)</label>
                    <textarea name="motivo" rows="3" class="form-control" required minlength="10" maxlength="500"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger">Anular</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
