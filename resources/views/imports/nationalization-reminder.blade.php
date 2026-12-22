@extends('layouts.app')

{{-- Recordatorio de nacionalización a la agencia (pedido de Heidy, 22-dic): lo envían ellas con un clic. --}}
@section('content')
@include('partials.flash-toasts')
@php
    $chosen = collect(old('recipients', $defaultTo));
    $days = $import->daysSinceArrival();
    $level = $import->nationalizationAlertLevel();
    $sentToday = $history->first(fn ($log) => $log->status === 'enviado' && $log->created_at->isToday());
@endphp

<style>
    .nr-grid { display:grid; grid-template-columns: minmax(0, 3fr) minmax(280px, 2fr); gap:16px; align-items:start; }
    @media (max-width: 1100px) { .nr-grid { grid-template-columns: 1fr; } }
    .nr-check { display:flex; align-items:center; gap:8px; font-size:14px; font-weight:400; margin:4px 0; }
</style>

<div class="ei-page" style="max-width:1250px;">
    <x-page-header title="Recordatorio de nacionalización · {{ $import->do_code }}" subtitle="Revise el mensaje y envíelo a la agencia. Se envía uno por día mientras la carga siga sin nacionalizar.">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('imports.index') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-arrow-left"></i> Importaciones</a>
    </x-page-header>

    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    @if($import->isNationalized())
        <div class="alert alert-success">Esta importación ya está nacionalizada; no hace falta el recordatorio.</div>
    @elseif($days !== null)
        <div class="nationalization-alert {{ $level === 'overdue' ? 'alert alert-danger' : 'alert alert-warning' }}">
            Arribó el {{ \Carbon\Carbon::parse($import->actual_arrival_date)->format('d/m/Y') }}: lleva <strong>{{ $days }} días calendario</strong> sin nacionalizar.
        </div>
    @endif
    @if($sentToday)
        <div class="alert alert-info"><i class="bi bi-check2-circle"></i> El recordatorio de hoy ya se envió a las {{ $sentToday->created_at->format('H:i') }} ({{ optional($sentToday->user)->nombre_completo ?: optional($sentToday->user)->name }}).</div>
    @endif

    <div class="nr-grid">
        <form method="POST" action="{{ route('imports.nationalization-reminder.send', $import->id) }}" class="ei-card" style="padding:18px 20px;">
            @csrf

            <label style="font-weight:600; font-size:14px;">Para (agencia de aduanas)</label>
            @forelse($recipients as $r)
                <label class="nr-check"><input type="checkbox" class="form-check-input" style="margin:0;" name="recipients[]" value="{{ $r->email }}" {{ $chosen->contains($r->email) ? 'checked' : '' }}>
                    {{ $r->email }} @if($r->name)<span class="ei-cell-sub">· {{ $r->name }}</span>@endif</label>
            @empty
                <p class="ei-cell-sub">No hay correos de la agencia guardados; escríbalos abajo o agréguelos en "Enviar a la agencia".</p>
            @endforelse
            <input type="text" name="extra_recipients" class="ei-input" style="margin-top:6px;" value="{{ old('extra_recipients') }}" placeholder="Otros correos solo para este envío (separados por coma)">
            <input type="text" name="cc" class="ei-input" style="margin-top:6px;" value="{{ old('cc') }}" placeholder="Con copia (CC), opcional">

            <div style="display:grid; grid-template-columns:1fr 2fr; gap:12px; margin-top:14px;">
                <div class="ei-field">
                    <label for="nr-mailbox">Desde</label>
                    <select id="nr-mailbox" name="mailbox_id" class="ei-select" required>
                        @forelse($mailboxes as $box)
                            <option value="{{ $box->id }}" {{ (int) old('mailbox_id', $defaultMailbox) === $box->id ? 'selected' : '' }}>{{ $box->email }}</option>
                        @empty
                            <option value="">No tiene buzones asignados</option>
                        @endforelse
                    </select>
                </div>
                <div class="ei-field">
                    <label for="nr-subject">Asunto</label>
                    <input type="text" id="nr-subject" name="subject" class="ei-input" required maxlength="255" value="{{ old('subject', $subject) }}">
                    @if($thread)
                        <div class="ei-cell-sub" style="margin-top:4px;"><i class="bi bi-reply"></i> Se envía en el mismo hilo del correo de documentos del {{ $thread->created_at->format('d/m/Y') }}.</div>
                    @endif
                </div>
            </div>
            @if($mailboxes->isEmpty())
                <div class="alert alert-warning" style="font-size:13px; margin-top:10px;">Su usuario no tiene un buzón de correo asignado. Pídale al administrador que se lo asigne en Correo → Buzones.</div>
            @endif

            <div class="ei-field" style="margin-top:12px;">
                <label for="nr-body">Mensaje</label>
                <textarea id="nr-body" name="body" class="ei-input" rows="10" maxlength="5000" required>{{ old('body', $body) }}</textarea>
            </div>

            <div class="ei-actions" style="justify-content:flex-end; margin-top:16px;">
                <button type="submit" class="ei-btn ei-btn-primary" {{ $mailboxes->isEmpty() ? 'disabled' : '' }}><i class="bi bi-send"></i> Enviar recordatorio</button>
            </div>
        </form>

        <div class="ei-card" style="padding:18px 20px;">
            <h2 class="ei-card-title" style="margin:0 0 10px;"><i class="bi bi-clock-history"></i> Recordatorios de este DO</h2>
            @forelse($history as $log)
                <div style="padding:6px 0; border-top:1px dashed #eef0f3; font-size:13px;">
                    <div><strong>{{ $log->created_at->format('d/m/Y H:i') }}</strong> · {{ optional($log->user)->nombre_completo ?: optional($log->user)->name }}
                        @if($log->status !== 'enviado')<span class="ei-badge ei-badge-danger">No se envió</span>@endif
                    </div>
                    <div class="ei-cell-sub">Para: {{ $log->to }}</div>
                </div>
            @empty
                <p class="ei-cell-sub" style="margin:0;">Todavía no se ha enviado ningún recordatorio de este DO.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
