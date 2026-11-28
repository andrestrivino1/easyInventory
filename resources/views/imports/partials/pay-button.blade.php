{{-- Pagar: visible mientras haya crédito sin pagar, aunque la importación ya esté confirmada. --}}
@if(Auth::user()->rol === 'admin' && $import->credit_time && !$import->credit_paid)
    <form action="{{ route('imports.mark-credit-paid', $import->id) }}" method="POST" class="ei-confirm-delete"
        data-action="Marcar como pagado" data-name="el crédito de {{ $import->do_code }}" data-tone="success"
        data-message="Se registrará el crédito como pagado.">
        @csrf
        <button type="submit" class="ei-btn ei-btn-success ei-btn-sm" title="Marcar el crédito como pagado"><i class="bi bi-currency-dollar"></i> <span class="imp-btn-text">Pagar</span></button>
    </form>
@endif
