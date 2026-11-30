{{--
    Estado de confirmación (30-nov): guardada = pre-liquidada; "Confirmar" la deja
    liquidada y bloqueada; "Reabrir para editar" pide contraseña y motivo.
--}}
@php
    $isAdmin = Auth::user()->rol === 'admin';
    $who = fn ($user) => optional($user)->nombre_completo ?: optional($user)->name;
@endphp

@if($liquidation->isConfirmed())
    <div class="alert alert-success d-flex justify-content-between align-items-start flex-wrap" style="gap:10px;">
        <div>
            <strong><i class="bi bi-lock-fill"></i> Liquidada</strong> · confirmada el {{ $liquidation->confirmed_at->format('d/m/Y H:i') }}
            @if($who($liquidation->confirmedBy)) por {{ $who($liquidation->confirmedBy) }}@endif.
            <div style="font-size:13px;">Está bloqueada. Si cambian los valores o los gastos, reábrala para editarla.</div>
            @if($changed)<div style="font-size:13px; color:#92400e;">Ojo: la importación cambió después de confirmarla.</div>@endif
        </div>
        @if($isAdmin)
            <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#liq-reopen" aria-expanded="{{ $errors->has('password') || $errors->has('reason') ? 'true' : 'false' }}">
                <i class="bi bi-unlock"></i> Reabrir para editar
            </button>
        @endif
    </div>
    @if($isAdmin)
        <div class="collapse {{ $errors->has('password') || $errors->has('reason') ? 'show' : '' }}" id="liq-reopen">
            <form method="POST" action="{{ route('import-liquidations.reopen', [$import->id, $number]) }}" class="ei-card" style="padding:14px 16px; margin-bottom:16px; max-width:640px;" autocomplete="off">
                @csrf
                <p style="font-size:13px; margin:0 0 10px;">Al reabrirla vuelve a <strong>pre-liquidada</strong>: haga los cambios, guárdela y confírmela otra vez. Queda registrado quién la reabrió y por qué.</p>
                <div class="ei-field" style="margin-bottom:10px;">
                    <label for="liq-reason">Motivo</label>
                    <input type="text" id="liq-reason" name="reason" class="ei-input" required minlength="5" maxlength="1000" value="{{ old('reason') }}" placeholder="Ej.: llegó la factura definitiva de la agencia">
                    @error('reason')<div class="text-danger" style="font-size:13px;">{{ $message }}</div>@enderror
                </div>
                <div class="ei-field" style="margin-bottom:10px;">
                    <label for="liq-password">Su contraseña</label>
                    <input type="password" id="liq-password" name="password" class="ei-input" required autocomplete="current-password">
                    @error('password')<div class="text-danger" style="font-size:13px;">{{ $message }}</div>@enderror
                </div>
                <button type="submit" class="btn btn-warning btn-sm"><i class="bi bi-unlock"></i> Reabrir</button>
            </form>
        </div>
    @endif
@elseif($liquidation->calculated_at)
    <div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap" style="gap:10px;">
        <div>
            <strong>Pre-liquidada</strong> · guardada el {{ $liquidation->calculated_at->format('d/m/Y') }}.
            <span style="font-size:13px;">Sirve para vender anticipado. Cuando tenga los precios y gastos reales, guárdela y confírmela.</span>
        </div>
        @if($isAdmin && !$changed)
            <form method="POST" action="{{ route('import-liquidations.confirm', [$import->id, $number]) }}" class="ei-confirm-delete" style="margin:0;"
                data-name="{{ $import->do_code }} · {{ \App\Models\ImportLiquidation::titleFor($number) }}" data-action="Confirmar" data-tone="success"
                data-message="Queda liquidada con los valores guardados y bloqueada. Para editarla después hay que reabrirla con su contraseña.">
                @csrf
                <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-check2-circle"></i> Confirmar liquidación</button>
            </form>
        @endif
    </div>
@endif

@if($liquidation->exists && $liquidation->events->isNotEmpty())
    <details style="margin:-6px 0 14px; font-size:13px;">
        <summary style="cursor:pointer; color:var(--ei-text-soft);">Historial de confirmaciones ({{ $liquidation->events->count() }})</summary>
        <ul style="margin:6px 0 0; padding-left:18px;">
            @foreach($liquidation->events as $event)
                <li>
                    {{ $event->created_at->format('d/m/Y H:i') }} ·
                    <strong>{{ $event->action === 'confirmar' ? 'Confirmada' : 'Reabierta' }}</strong>
                    @if($who($event->user)) por {{ $who($event->user) }}@endif
                    @if($event->total) · total $ {{ number_format($event->total, 0, ',', '.') }}@endif
                    @if($event->reason) · motivo: {{ $event->reason }}@endif
                </li>
            @endforeach
        </ul>
    </details>
@endif

<script>
    // Confirmar usa lo GUARDADO: si hay cambios sin guardar en el formulario, primero hay que guardar.
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('liq-form');
        const confirmBtn = document.querySelector('form[action$="/confirmar"] button[type="submit"]');
        if (!form || !confirmBtn) return;
        const original = confirmBtn.innerHTML;
        form.addEventListener('input', function () {
            confirmBtn.disabled = true;
            confirmBtn.innerHTML = '<i class="bi bi-exclamation-circle"></i> Guarde los cambios antes de confirmar';
        });
    });
</script>
