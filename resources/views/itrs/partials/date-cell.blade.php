{{-- Fecha editable del ITR, con acceso al historial de cambios. --}}
@php $value = $itr->{$field}; @endphp
<div style="display:flex; align-items:center; gap:6px; white-space:nowrap;">
    <span class="date-display {{ $value ? '' : 'ei-cell-sub' }}" data-id="{{ $itr->id }}" data-field="{{ $field }}">
        {{ $value ? $value->format('d/m/Y') : 'Pendiente' }}
    </span>
    <button type="button" class="ei-icon-btn" style="width:28px; height:28px; font-size:13px;" title="Editar fecha"
        onclick="openDateModal({{ $itr->id }}, '{{ $field }}', '{{ $value ? $value->format('Y-m-d') : '' }}')"><i class="bi bi-pencil"></i></button>
    @if($itr->dateHistories->where('field_name', $field)->count() > 0)
        <button type="button" class="ei-icon-btn" style="width:28px; height:28px; font-size:13px;" title="Ver historial"
            onclick="openHistory({{ $itr->id }}, '{{ $field }}')"><i class="bi bi-clock-history"></i></button>
    @endif
</div>
