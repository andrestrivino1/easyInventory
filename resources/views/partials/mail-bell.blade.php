{{-- Campana de correo (spec 010): no leídos de Recibidos. Se pide aparte para no frenar la página. --}}
@if(Auth::check() && Auth::user()->rol === 'admin')
    <style>
        .mail-bell { position: relative; display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px;
            border-radius: 50%; color: var(--ei-text-soft); text-decoration: none; font-size: 19px; }
        .mail-bell:hover { background: var(--ei-neutral-soft); color: var(--ei-primary); }
        .mail-bell-count { position: absolute; top: 2px; right: 0; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px;
            background: #d93025; color: #fff; font-size: 11px; font-weight: 700; line-height: 18px; text-align: center; box-shadow: 0 0 0 2px #fff; }
        .mail-bell-count[hidden] { display: none; }
        .mail-bell.ring i { animation: mail-bell-ring .9s ease-in-out 2; transform-origin: 50% 0; }
        @keyframes mail-bell-ring { 0%, 100% { transform: rotate(0); } 20% { transform: rotate(14deg); } 40% { transform: rotate(-12deg); } 60% { transform: rotate(8deg); } 80% { transform: rotate(-5deg); } }
    </style>
    <a href="{{ route('mail.index') }}" class="mail-bell" id="mail-bell" title="Correo" aria-label="Correo">
        <i class="bi bi-bell"></i>
        <span class="mail-bell-count" id="mail-bell-count" hidden></span>
    </a>
    <script>
    (function () {
        const bell = document.getElementById('mail-bell');
        const badge = document.getElementById('mail-bell-count');
        let last = null;

        function check() {
            fetch(@json(route('mail.unread')), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(r => r.ok ? r.json() : null)
                .then(function (data) {
                    if (!data || !data.configured || data.count === null) return;
                    const n = data.count;
                    badge.hidden = n === 0;
                    badge.textContent = n > 99 ? '99+' : n;
                    bell.title = n ? n + ' correo(s) sin leer' : 'Sin correos nuevos';
                    bell.setAttribute('aria-label', bell.title);
                    // Llegó algo nuevo desde la última consulta: la campana se mueve.
                    if (last !== null && n > last) {
                        bell.classList.remove('ring');
                        void bell.offsetWidth;
                        bell.classList.add('ring');
                    }
                    last = n;
                })
                .catch(() => {});
        }

        window.addEventListener('load', check);
        setInterval(function () { if (!document.hidden) check(); }, 120000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });
    })();
    </script>
@endif
