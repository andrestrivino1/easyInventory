{{-- Empresa filial (Red JYP Group Logistics, transporte). Su sitio enlaza de vuelta a vidriosjyp.com.co.
     Tarjeta con logo en el ingreso; con 'compact' => true, enlace corto para el pie de la aplicación. --}}
@php($groupLabel = __('common.visitar_red_jyp'))
@if($compact ?? false)
<a class="group-company-link ms-3" href="https://redjyplogistics.com" target="_blank" rel="noopener" title="{{ $groupLabel }}" aria-label="{{ $groupLabel }}" data-group-company><i class="bi bi-truck"></i> <span>Red JYP Group Logistics</span></a>
@else
<a class="group-company" href="https://redjyplogistics.com" target="_blank" rel="noopener" aria-label="{{ $groupLabel }}" data-group-company>
  <span class="group-company-title">{{ __('common.nuestro_grupo_empresarial') }}</span>
  <img src="{{ asset('images/red-jyp.png') }}" alt="Red JYP Group Logistics" width="194" height="50">
  <span class="group-company-go">{{ __('common.visitar_sitio', ['sitio' => 'redjyplogistics.com']) }} &rarr;</span>
</a>
@endif
