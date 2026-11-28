{{-- Leyenda de las alertas de llegada; los colores de las filas están en public/css/theme.css. --}}
<style>
    .alert-legend { display: flex; gap: 16px; flex-wrap: wrap; font-size: 12px; color: var(--ei-muted, #555); margin: 4px 0 10px; }
    .alert-legend i { display: inline-block; width: 12px; height: 12px; border-radius: 3px; margin-right: 5px; vertical-align: -2px; }
</style>
<div class="alert-legend">
    <span><i style="background:#fff7e6; border-left:4px solid #f59e0b;"></i>{{ __('common.alerta_naranja') }}</span>
    <span><i style="background:#fdecec; border-left:4px solid #dc2626;"></i>{{ __('common.alerta_roja') }}</span>
</div>
