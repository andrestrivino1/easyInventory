{{--
    Ventana flotante de redactar (spec 010). Se abre con cualquier elemento
    [data-mc-compose] o desde JS con MailCompose.open({to, cc, subject, body,
    in_reply_to, attach, attachLabel, forward: {folder, uid, attachments}}).
    $signature: HTML de la firma del usuario (o null).
--}}
@php $maxMb = round(config('mailbox.max_attachments_kb') / 1024); @endphp
<div class="mc-window" id="mc-window" hidden role="dialog" aria-labelledby="mc-window-title">
    <div class="mc-window-head" id="mc-window-head">
        <strong id="mc-window-title">Mensaje nuevo</strong>
        <button type="button" data-mc-min title="Minimizar"><i class="bi bi-dash-lg"></i></button>
        <button type="button" data-mc-max title="Pantalla completa"><i class="bi bi-arrows-angle-expand"></i></button>
        <button type="button" data-mc-close title="Guardar y cerrar"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="mc-window-body">
        <form method="POST" action="{{ route('mail.send') }}" enctype="multipart/form-data" id="mc-form">
            @csrf
            <input type="hidden" name="body_html" id="mc-body-html">
            @if(isset($mailAccount) && $mailAccount)
                <input type="hidden" name="buzon" value="{{ $mailAccount->id }}">
            @endif
            <input type="hidden" name="in_reply_to" id="mc-in-reply-to">
            <input type="hidden" name="attach" id="mc-attach">
            <input type="hidden" name="forward_folder" id="mc-forward-folder">
            <input type="hidden" name="forward_uid" id="mc-forward-uid">

            @if(isset($mailAccount) && $mailAccount)
                <div class="mc-field" title="Para enviar desde otro buzón, elíjalo en el menú lateral">
                    <label>De</label>
                    <span style="font-size:14px; padding:9px 0;">{{ $mailAccount->label }}</span>
                </div>
            @endif
            <div class="mc-field">
                <label for="mc-to">Para</label>
                <input type="text" name="to" id="mc-to" autocomplete="email" required placeholder="correo@ejemplo.com">
                <button type="button" class="mc-link" data-mc-show="cc">CC</button>
                <button type="button" class="mc-link" data-mc-show="bcc">CCO</button>
            </div>
            <div class="mc-field" id="mc-row-cc" hidden>
                <label for="mc-cc">CC</label>
                <input type="text" name="cc" id="mc-cc">
            </div>
            <div class="mc-field" id="mc-row-bcc" hidden>
                <label for="mc-bcc">CCO</label>
                <input type="text" name="bcc" id="mc-bcc">
            </div>
            <div class="mc-field">
                <input type="text" name="subject" id="mc-subject" required maxlength="255" placeholder="Asunto">
            </div>

            <div class="mc-format" role="toolbar" aria-label="Formato">
                <button type="button" data-cmd="undo" title="Deshacer"><i class="bi bi-arrow-counterclockwise"></i></button>
                <button type="button" data-cmd="redo" title="Rehacer"><i class="bi bi-arrow-clockwise"></i></button>
                <span class="mc-sep"></span>
                <button type="button" data-cmd="bold" title="Negrita"><i class="bi bi-type-bold"></i></button>
                <button type="button" data-cmd="italic" title="Cursiva"><i class="bi bi-type-italic"></i></button>
                <button type="button" data-cmd="underline" title="Subrayado"><i class="bi bi-type-underline"></i></button>
                <label title="Color del texto"><i class="bi bi-palette"></i><input type="color" data-cmd-color></label>
                <span class="mc-sep"></span>
                <button type="button" data-cmd="insertOrderedList" title="Lista numerada"><i class="bi bi-list-ol"></i></button>
                <button type="button" data-cmd="insertUnorderedList" title="Lista con viñetas"><i class="bi bi-list-ul"></i></button>
                <button type="button" data-cmd="formatBlock" data-value="blockquote" title="Cita"><i class="bi bi-quote"></i></button>
                <button type="button" data-cmd="createLink" title="Insertar enlace"><i class="bi bi-link-45deg"></i></button>
                <span class="mc-sep"></span>
                <button type="button" data-cmd="removeFormat" title="Quitar formato"><i class="bi bi-eraser"></i></button>
            </div>

            <div class="mc-editor" id="mc-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Cuerpo del mensaje"></div>

            <div class="mc-chips" id="mc-chips"></div>

            <div class="mc-window-foot">
                <button type="submit" class="mc-send" id="mc-send">Enviar</button>
                <label class="mc-icon-btn" title="Adjuntar archivos (máximo {{ $maxMb }} MB)" style="margin:0;">
                    <i class="bi bi-paperclip"></i>
                    <input type="file" name="attachments[]" id="mc-files" multiple hidden>
                </label>
                <button type="button" class="mc-icon-btn" id="mc-signature-toggle" title="{{ $signature ? 'Insertar o quitar la firma' : 'Aún no tiene firma: configúrela en Firma' }}" {{ $signature ? '' : 'disabled' }}>
                    <i class="bi bi-pen"></i>
                </button>
                <span class="mc-spacer"></span>
                <button type="button" class="mc-icon-btn" data-mc-discard title="Descartar borrador"><i class="bi bi-trash"></i></button>
            </div>
        </form>
    </div>
</div>

<script>
window.MailCompose = (function () {
    const win = document.getElementById('mc-window');
    const form = document.getElementById('mc-form');
    const editor = document.getElementById('mc-editor');
    const fileInput = document.getElementById('mc-files');
    const chips = document.getElementById('mc-chips');
    const title = document.getElementById('mc-window-title');
    const signature = @json($signature);
    const maxBytes = {{ (int) config('mailbox.max_attachments_kb') }} * 1024;
    let files = new DataTransfer();
    let extraChips = []; // adjuntos que no son archivos locales (reenvío, documento del sistema)

    const $ = id => document.getElementById(id);
    const el = (tag, attrs, text) => { const n = document.createElement(tag); Object.assign(n, attrs || {}); if (text) n.textContent = text; return n; };

    function renderChips() {
        chips.innerHTML = '';
        extraChips.forEach(function (c) {
            const chip = el('span', { className: 'mc-chip' });
            chip.appendChild(el('i', { className: 'bi bi-' + (c.icon || 'paperclip') }));
            chip.appendChild(el('span', {}, c.name));
            if (c.input) {
                const remove = el('button', { type: 'button', title: 'Quitar' });
                remove.innerHTML = '<i class="bi bi-x"></i>';
                remove.onclick = function () { c.input.remove(); extraChips = extraChips.filter(x => x !== c); renderChips(); };
                chip.appendChild(remove);
            }
            chips.appendChild(chip);
        });
        Array.from(files.files).forEach(function (file, index) {
            const chip = el('span', { className: 'mc-chip' });
            chip.appendChild(el('i', { className: 'bi bi-paperclip' }));
            chip.appendChild(el('span', {}, file.name + ' (' + Math.max(1, Math.round(file.size / 1024)) + ' KB)'));
            const remove = el('button', { type: 'button', title: 'Quitar' });
            remove.innerHTML = '<i class="bi bi-x"></i>';
            remove.onclick = function () {
                const next = new DataTransfer();
                Array.from(files.files).forEach((f, i) => { if (i !== index) next.items.add(f); });
                files = next;
                fileInput.files = files.files;
                renderChips();
            };
            chip.appendChild(remove);
            chips.appendChild(chip);
        });
    }

    function reset() {
        form.reset();
        ['mc-body-html', 'mc-in-reply-to', 'mc-attach', 'mc-forward-folder', 'mc-forward-uid'].forEach(id => $(id).value = '');
        form.querySelectorAll('input[name="forward_attachments[]"]').forEach(n => n.remove());
        $('mc-row-cc').hidden = true;
        $('mc-row-bcc').hidden = true;
        files = new DataTransfer();
        fileInput.files = files.files;
        extraChips = [];
        editor.innerHTML = '';
        renderChips();
        $('mc-send').disabled = false;
        $('mc-send').textContent = 'Enviar';
    }

    function signatureBlock() {
        return signature ? '<div><br></div><div class="ei-signature" data-signature>-- <br>' + signature + '</div>' : '';
    }

    function open(draft) {
        draft = draft || {};
        reset();
        $('mc-to').value = draft.to || '';
        $('mc-cc').value = draft.cc || '';
        $('mc-subject').value = draft.subject || '';
        $('mc-in-reply-to').value = draft.in_reply_to || '';
        if (draft.cc) $('mc-row-cc').hidden = false;
        // Firma arriba del texto citado, como en los clientes de correo habituales.
        editor.innerHTML = '<div><br></div>' + signatureBlock() + (draft.body || '');
        if (draft.attach) {
            $('mc-attach').value = draft.attach;
            extraChips.push({ name: draft.attachLabel || 'Documento', icon: 'file-earmark-pdf' });
        }
        if (draft.forward) {
            $('mc-forward-folder').value = draft.forward.folder;
            $('mc-forward-uid').value = draft.forward.uid;
            (draft.forward.attachments || []).forEach(function (a) {
                const input = el('input', { type: 'hidden', name: 'forward_attachments[]', value: a.index });
                form.appendChild(input);
                extraChips.push({ name: a.name, input: input });
            });
        }
        renderChips();
        title.textContent = draft.subject || 'Mensaje nuevo';
        win.classList.remove('is-min');
        win.hidden = false;
        (draft.to ? editor : $('mc-to')).focus();
    }

    function hasContent() {
        return $('mc-to').value || $('mc-subject').value || editor.textContent.trim().replace(/^--/, '').trim() !== (signature ? new DOMParser().parseFromString(signature, 'text/html').body.textContent.trim() : '');
    }

    // Formato
    form.querySelectorAll('[data-cmd]').forEach(function (button) {
        button.addEventListener('mousedown', e => e.preventDefault()); // no perder la selección
        button.addEventListener('click', function () {
            const cmd = button.dataset.cmd;
            let value = button.dataset.value || null;
            if (cmd === 'createLink') {
                value = window.prompt('Dirección del enlace (https://…)');
                if (!value) return;
                if (!/^(https?:|mailto:)/i.test(value)) value = 'https://' + value;
            }
            editor.focus();
            document.execCommand(cmd, false, value);
        });
    });
    form.querySelector('[data-cmd-color]').addEventListener('input', function () {
        editor.focus();
        document.execCommand('foreColor', false, this.value);
    });

    // CC / CCO
    form.querySelectorAll('[data-mc-show]').forEach(b => b.addEventListener('click', function () {
        const row = $('mc-row-' + b.dataset.mcShow);
        row.hidden = false;
        row.querySelector('input').focus();
    }));

    // Adjuntos acumulables
    fileInput.addEventListener('change', function () {
        const incoming = Array.from(fileInput.files);
        incoming.forEach(f => files.items.add(f));
        const total = Array.from(files.files).reduce((s, f) => s + f.size, 0);
        if (total > maxBytes) {
            Swal.fire({ icon: 'warning', title: 'Adjuntos muy pesados', text: 'El máximo es {{ $maxMb }} MB en total.' });
            const next = new DataTransfer();
            Array.from(files.files).slice(0, files.files.length - incoming.length).forEach(f => next.items.add(f));
            files = next;
        }
        fileInput.files = files.files;
        renderChips();
    });

    // Firma: insertar o quitar
    $('mc-signature-toggle').addEventListener('click', function () {
        const current = editor.querySelector('[data-signature]');
        if (current) { current.remove(); return; }
        editor.insertAdjacentHTML('afterbegin', signatureBlock());
    });

    // Ventana
    win.querySelector('[data-mc-min]').addEventListener('click', e => { e.stopPropagation(); win.classList.toggle('is-min'); win.classList.remove('is-max'); });
    win.querySelector('[data-mc-max]').addEventListener('click', e => { e.stopPropagation(); win.classList.toggle('is-max'); win.classList.remove('is-min'); });
    $('mc-window-head').addEventListener('click', e => { if (win.classList.contains('is-min') && !e.target.closest('button')) win.classList.remove('is-min'); });
    win.querySelector('[data-mc-close]').addEventListener('click', e => { e.stopPropagation(); win.classList.add('is-min'); });
    win.querySelector('[data-mc-discard]').addEventListener('click', function () {
        if (!hasContent()) { win.hidden = true; return; }
        Swal.fire({ icon: 'question', title: '¿Descartar el borrador?', showCancelButton: true, confirmButtonText: 'Descartar', cancelButtonText: 'Seguir editando' })
            .then(r => { if (r.isConfirmed) { reset(); win.hidden = true; } });
    });

    // Enviar
    form.addEventListener('submit', function (e) {
        if (!editor.textContent.trim() && !editor.querySelector('img') && !$('mc-subject').value) {
            e.preventDefault();
            return;
        }
        $('mc-body-html').value = editor.innerHTML;
        $('mc-send').disabled = true;
        $('mc-send').innerHTML = '<span class="spinner-border spinner-border-sm"></span> Enviando…';
    });

    // Botones [data-mc-compose] en cualquier parte del módulo
    document.addEventListener('click', function (e) {
        const trigger = e.target.closest('[data-mc-compose]');
        if (!trigger) return;
        e.preventDefault();
        open(trigger.dataset.mcDraft ? JSON.parse(trigger.dataset.mcDraft) : {});
    });

    return { open };
})();
</script>
