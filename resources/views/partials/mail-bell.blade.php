{{--
    Campana de correo (spec 010, US6): número de no leídos de Recibidos y, al
    pulsarla, un panel con los últimos. Se pide aparte para no frenar la página.
--}}
@if(Auth::check() && \App\Models\Mailbox::query()->visibleTo(Auth::user())->exists())
    <style>
        .mail-bell-wrap { position: relative; }
        .mail-bell { position: relative; display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px;
            border-radius: 50%; border: none; background: transparent; color: var(--ei-text-soft); font-size: 19px; cursor: pointer; }
        .mail-bell:hover, .mail-bell[aria-expanded="true"] { background: var(--ei-neutral-soft); color: var(--ei-primary); }
        .mail-bell-count { position: absolute; top: 2px; right: 0; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px;
            background: #d93025; color: #fff; font-size: 11px; font-weight: 700; line-height: 18px; text-align: center; box-shadow: 0 0 0 2px #fff; }
        .mail-bell-count[hidden] { display: none; }
        .mail-bell.ring i { animation: mail-bell-ring .9s ease-in-out 2; transform-origin: 50% 0; }
        @keyframes mail-bell-ring { 0%, 100% { transform: rotate(0); } 20% { transform: rotate(14deg); } 40% { transform: rotate(-12deg); } 60% { transform: rotate(8deg); } 80% { transform: rotate(-5deg); } }
        .mail-bell-panel { position: absolute; right: 0; top: calc(100% + 8px); width: 360px; max-width: calc(100vw - 24px); background: #fff;
            border-radius: 12px; box-shadow: 0 8px 28px rgba(0,0,0,.22); z-index: 1070; overflow: hidden; text-align: left; }
        .mail-bell-panel[hidden] { display: none; }
        .mail-bell-head { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid var(--ei-border); }
        .mail-bell-head strong { font-size: 15px; }
        .mail-bell-head a { font-size: 13px; }
        .mail-bell-item { display: flex; gap: 10px; padding: 10px 16px; border-bottom: 1px solid #f0f2f5; text-decoration: none; color: var(--ei-text); }
        .mail-bell-item:hover { background: var(--ei-neutral-soft); }
        .mail-bell-avatar { width: 34px; height: 34px; border-radius: 50%; background: var(--ei-primary, #1a56db); color: #fff; display: flex; align-items: center;
            justify-content: center; font-weight: 600; flex: 0 0 34px; text-transform: uppercase; }
        .mail-bell-text { min-width: 0; flex: 1; }
        .mail-bell-line { display: flex; justify-content: space-between; gap: 8px; }
        .mail-bell-from { font-weight: 700; font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .mail-bell-when { font-size: 12px; color: var(--ei-text-soft); white-space: nowrap; }
        .mail-bell-subject { font-size: 13px; color: var(--ei-text-soft); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .mail-bell-mailbox { font-size: 11px; color: var(--ei-primary); margin-top: 2px; }
        .mail-bell-empty { padding: 26px 16px; text-align: center; color: var(--ei-text-soft); font-size: 14px; }
        .mail-bell-empty i { display: block; font-size: 28px; margin-bottom: 6px; opacity: .5; }
        .mail-bell-foot { display: block; text-align: center; padding: 10px; font-size: 13px; font-weight: 600; text-decoration: none; }
        .mail-bell-foot:hover { background: var(--ei-neutral-soft); }
    </style>
    <div class="mail-bell-wrap" id="mail-bell-wrap">
        <button type="button" class="mail-bell" id="mail-bell" title="Correo" aria-label="Correo" aria-haspopup="true" aria-expanded="false" aria-controls="mail-bell-panel">
            <i class="bi bi-bell"></i>
            <span class="mail-bell-count" id="mail-bell-count" hidden></span>
        </button>
        <div class="mail-bell-panel" id="mail-bell-panel" hidden role="dialog" aria-label="Correos sin leer">
            <div class="mail-bell-head">
                <strong>Correo</strong>
                <a href="{{ route('mail.index') }}">Abrir bandeja</a>
            </div>
            <div id="mail-bell-list"><div class="mail-bell-empty"><span class="spinner-border spinner-border-sm"></span> Revisando el correo…</div></div>
            <a href="{{ route('mail.index') }}" class="mail-bell-foot" id="mail-bell-all" hidden>Ver todos los correos sin leer</a>
        </div>
    </div>
    <script>
    (function () {
        const wrap = document.getElementById('mail-bell-wrap');
        const bell = document.getElementById('mail-bell');
        const badge = document.getElementById('mail-bell-count');
        const panel = document.getElementById('mail-bell-panel');
        const list = document.getElementById('mail-bell-list');
        const all = document.getElementById('mail-bell-all');
        let last = null;

        const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };

        function render(data) {
            list.innerHTML = '';
            if (!data || data.count === null) {
                const box = el('div', 'mail-bell-empty');
                box.innerHTML = '<i class="bi bi-wifi-off"></i>';
                box.appendChild(document.createTextNode('No se pudo revisar el correo. Intente de nuevo en un momento.'));
                list.appendChild(box);
                all.hidden = true;
                return;
            }
            if (!data.configured) {
                const box = el('div', 'mail-bell-empty');
                box.innerHTML = '<i class="bi bi-envelope-slash"></i>';
                box.appendChild(document.createTextNode('El correo no está configurado.'));
                list.appendChild(box);
                all.hidden = true;
                return;
            }
            if (!data.count) {
                const box = el('div', 'mail-bell-empty');
                box.innerHTML = '<i class="bi bi-check2-circle"></i>';
                box.appendChild(document.createTextNode('No tiene correos sin leer.'));
                list.appendChild(box);
                all.hidden = true;
                return;
            }
            (data.items || []).forEach(function (m) {
                const a = el('a', 'mail-bell-item');
                a.href = m.url;
                a.appendChild(el('div', 'mail-bell-avatar', (m.from || '?').trim().charAt(0) || '?'));
                const text = el('div', 'mail-bell-text');
                const line = el('div', 'mail-bell-line');
                line.appendChild(el('span', 'mail-bell-from', m.from));
                line.appendChild(el('span', 'mail-bell-when', m.when));
                text.appendChild(line);
                text.appendChild(el('div', 'mail-bell-subject', m.subject));
                if (m.mailbox) text.appendChild(el('div', 'mail-bell-mailbox', m.mailbox));
                a.appendChild(text);
                list.appendChild(a);
            });
            all.hidden = false;
            all.textContent = data.count > (data.items || []).length
                ? 'Ver los ' + data.count + ' correos sin leer'
                : 'Abrir la bandeja';
        }

        function check() {
            return fetch(@json(route('mail.unread')), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(r => r.ok ? r.json() : { count: null })
                .catch(() => ({ count: null }))
                .then(function (data) {
                    if (data.configured && data.count !== null) {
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
                    }
                    render(data);
                });
        }

        function close() {
            panel.hidden = true;
            bell.setAttribute('aria-expanded', 'false');
        }

        bell.addEventListener('click', function (e) {
            e.stopPropagation();
            if (!panel.hidden) { close(); return; }
            panel.hidden = false;
            bell.setAttribute('aria-expanded', 'true');
            check(); // al abrirla, lo más reciente
        });
        document.addEventListener('click', e => { if (!wrap.contains(e.target)) close(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });

        window.addEventListener('load', check);
        setInterval(function () { if (!document.hidden) check(); }, 120000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });
    })();
    </script>
@endif
