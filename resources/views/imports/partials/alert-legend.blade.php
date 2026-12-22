{{-- Leyenda de las alertas de llegada y nacionalización; los colores de las filas están en public/css/theme.css. --}}
@php
    // Aviso de nacionalización (pedido de Heidy, 21-dic): para quienes siguen el proceso en puerto.
    $nationalizationAlerts = in_array(Auth::user()->rol, ['admin', 'funcionario', 'import_viewer'], true)
        ? \App\Models\Import::nationalizationAlerts()
        : collect();
    $nationalizationGroups = [
        'overdue' => $nationalizationAlerts->filter(fn ($i) => $i->nationalizationAlertLevel() === 'overdue'),
        'reminder' => $nationalizationAlerts->filter(fn ($i) => $i->nationalizationAlertLevel() === 'reminder'),
    ];
    // Admin y funcionario envían el recordatorio a la agencia con un clic (uno por día).
    $canRemind = in_array(Auth::user()->rol, \App\Http\Controllers\NationalizationReminderController::ROLES, true);
    $remindedToday = $nationalizationAlerts->isNotEmpty() ? \App\Http\Controllers\NationalizationReminderController::sentTodayIds() : [];
@endphp
<style>
    .alert-legend { display: flex; gap: 16px; flex-wrap: wrap; font-size: 12px; color: var(--ei-muted, #555); margin: 4px 0 10px; }
    .alert-legend i { display: inline-block; width: 12px; height: 12px; border-radius: 3px; margin-right: 5px; vertical-align: -2px; }
    .nationalization-alert { border-radius: 8px; padding: 10px 14px; margin: 0 0 10px; font-size: 13px; }
    .nationalization-alert.is-overdue { background: #fdecec; border-left: 4px solid #dc2626; color: #7f1d1d; }
    .nationalization-alert.is-reminder { background: #fff7e6; border-left: 4px solid #f59e0b; color: #78350f; }
    .nationalization-alert ul { list-style: none; padding: 0; margin: 6px 0 0; display: flex; flex-wrap: wrap; gap: 6px 18px; }
    .nationalization-alert a { font-weight: 600; }
    .nationalization-alert .is-sent { color: #166534; }
</style>
@foreach($nationalizationGroups as $group => $items)
    @continue($items->isEmpty())
    <div class="nationalization-alert is-{{ $group }}" role="{{ $group === 'overdue' ? 'alert' : 'status' }}">
        @if($group === 'overdue')
            <i class="bi bi-exclamation-octagon-fill"></i>
            <strong>{{ $items->count() }} {{ $items->count() === 1 ? 'importación lleva' : 'importaciones llevan' }} 5 días o más sin nacionalizar.</strong>
        @else
            <i class="bi bi-hourglass-split"></i>
            <strong>Ya pasó el plazo de 3 días de la agencia.</strong>
        @endif
        @if($canRemind)<span>Envíe el recordatorio del día a la agencia:</span>@endif
        <ul>
            @foreach($items as $item)
                <li>
                    {{ $item->do_code }} ({{ $item->daysSinceArrival() }} días)
                    @if($canRemind)
                        @if(in_array($item->id, $remindedToday, true))
                            · <span class="is-sent"><i class="bi bi-check2-circle"></i> recordatorio de hoy enviado</span>
                        @else
                            · <a href="{{ route('imports.nationalization-reminder', $item->id) }}"><i class="bi bi-send"></i> Enviar recordatorio</a>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endforeach
<div class="alert-legend">
    <span><i style="background:#fff7e6; border-left:4px solid #f59e0b;"></i>{{ __('common.alerta_naranja') }}</span>
    <span><i style="background:#fdecec; border-left:4px solid #dc2626;"></i>{{ __('common.alerta_roja') }}</span>
    <span><i style="background:#fdecec; border-left:4px solid #dc2626;"></i>{{ __('common.alerta_nacionalizacion') }}</span>
    <span><i style="background:#fdecec; border-left:4px solid #dc2626;"></i>{{ __('common.alerta_salida_fisica') }}</span>
</div>
