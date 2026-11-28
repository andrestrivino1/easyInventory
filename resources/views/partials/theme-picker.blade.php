{{-- Selector de paleta de colores. La elección se guarda en este navegador. --}}
@php
    // clave => [nombre, menú lateral, color principal]
    $palettes = [
        'azul' => ['Azul J&P', '#111c2d', '#1d5fbf'],
        'oceano' => ['Océano', '#082f3a', '#0e7490'],
        'verde' => ['Verde vidrio', '#0d2826', '#0f766e'],
        'esmeralda' => ['Esmeralda', '#06231a', '#047857'],
        'grafito' => ['Grafito', '#18181b', '#4f46e5'],
        'purpura' => ['Púrpura', '#1c1030', '#7c3aed'],
        'vino' => ['Vino', '#2a0b16', '#9f1239'],
        'cobre' => ['Cobre', '#231710', '#c2410c'],
        'pizarra' => ['Pizarra', '#0f172a', '#334155'],
        'claro' => ['Claro (menú blanco)', '#ffffff', '#0369a1'],
    ];
@endphp
<div class="dropdown ei-theme-picker">
    <button type="button" class="ei-theme-trigger" data-bs-toggle="dropdown" aria-expanded="false" title="Colores del sistema" aria-label="Colores del sistema">
        <i class="bi bi-palette"></i>
    </button>
    <ul class="dropdown-menu dropdown-menu-end ei-menu">
        <li><h6 class="dropdown-header">Colores del sistema</h6></li>
        @foreach($palettes as $key => [$label, $sidebar, $primary])
            <li>
                <button type="button" class="dropdown-item ei-theme-option" data-theme-option="{{ $key }}">
                    <span class="ei-theme-swatch"><span style="background:{{ $sidebar }};"></span><span style="background:{{ $primary }};"></span></span>
                    {{ $label }}
                    <i class="bi bi-check2"></i>
                </button>
            </li>
        @endforeach
    </ul>
</div>
<script>
(function () {
    function mark(theme) {
        document.querySelectorAll('[data-theme-option]').forEach(function (b) {
            b.classList.toggle('is-current', b.dataset.themeOption === theme);
        });
    }
    document.addEventListener('click', function (e) {
        const option = e.target.closest('[data-theme-option]');
        if (!option) return;
        const theme = option.dataset.themeOption;
        if (theme === 'azul') {
            document.documentElement.removeAttribute('data-theme');
            localStorage.removeItem('ei-theme');
        } else {
            document.documentElement.setAttribute('data-theme', theme);
            localStorage.setItem('ei-theme', theme);
        }
        mark(theme);
    });
    document.addEventListener('DOMContentLoaded', function () { mark(localStorage.getItem('ei-theme') || 'azul'); });
})();
</script>
