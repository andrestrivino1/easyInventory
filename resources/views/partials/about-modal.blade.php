{{-- "Acerca del sistema": sistema y versión, y crédito del desarrollador (se abre desde la versión del pie). --}}
<div class="modal fade about-system" id="about-system" tabindex="-1" aria-labelledby="about-system-title" aria-hidden="true" data-about-modal>
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('common.cerrar') }}"></button>
            </div>
            <div class="modal-body text-center pt-0 pb-4">
                <img src="{{ asset('logo.png') }}" alt="VIDRIOS J&amp;P S.A.S." class="about-system-logo d-block mx-auto mb-2">
                <h5 class="mb-1" id="about-system-title">{{ __('common.panel_inventario') }}</h5>
                <div class="text-muted" data-app-version>{{ __('common.version', ['version' => config('app.version')]) }}</div>
                <hr class="my-3">
                <div class="small text-muted mb-2">{{ __('common.desarrollado_por') }}</div>
                <x-atrio-brand :size="34" />
                {{-- Lema de la marca: no se traduce. --}}
                <div class="small text-muted mt-2">Tecnología a la medida, desde la base.</div>
                <div class="small text-muted mt-3">{{ __('common.derechos_reservados', ['year' => now()->year]) }}</div>
            </div>
        </div>
    </div>
</div>
