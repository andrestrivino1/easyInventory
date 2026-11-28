{{-- Plazo y estado del crédito de una importación (columna Crédito o, en pantallas angostas, dentro de Estado). --}}
@if($import->credit_time)
    <div class="ei-cell-main">{{ $import->credit_time }} {{ __('common.dias') }}</div>
    @if($import->credit_paid)
        <span class="ei-badge ei-badge-success">✓ Pagado</span>
    @elseif($import->isCreditExpired())
        <span class="ei-badge ei-badge-danger">{{ __('common.credito_vencido') }} ({{ abs($import->getDaysUntilCreditExpiration()) }} {{ __('common.dias') }})</span>
    @elseif($import->isCreditExpiringSoon())
        <span class="ei-badge ei-badge-warning">{{ __('common.credito_por_vencer') }} ({{ $import->getDaysUntilCreditExpiration() }} {{ __('common.dias') }})</span>
    @elseif($import->getCreditExpirationDate())
        <div class="ei-cell-sub">{{ __('common.vencimiento') }}: {{ $import->getCreditExpirationDate()->format('d/m/Y') }}</div>
    @endif
@else
    <span class="ei-cell-sub">{{ __('common.sin_credito') }}</span>
@endif
