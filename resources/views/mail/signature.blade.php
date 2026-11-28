@extends('mail.layout')

@section('mail')
<div class="mc-toolbar">
    <a href="{{ route('mail.index') }}" class="mc-icon-btn" title="Volver a la bandeja"><i class="bi bi-arrow-left"></i></a>
    <strong style="font-size:15px; font-weight:500;">Firma</strong>
</div>

<form method="POST" action="{{ route('mail.signature.update') }}" enctype="multipart/form-data" id="mc-signature-form" style="padding:18px 24px; max-width:760px;">
    @csrf
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <p style="font-size:13px; color:var(--ei-text-soft); margin-top:0;">
        Se agrega sola al redactar, responder y reenviar. En cada correo se puede quitar con el botón <i class="bi bi-pen"></i> de la ventana de redactar.
    </p>

    <input type="hidden" name="signature_html" id="mc-signature-html">
    <div style="border:1px solid var(--ei-border); border-radius:8px; overflow:hidden;">
        <div class="mc-format" role="toolbar" aria-label="Formato de la firma">
            <button type="button" data-sig-cmd="bold" title="Negrita"><i class="bi bi-type-bold"></i></button>
            <button type="button" data-sig-cmd="italic" title="Cursiva"><i class="bi bi-type-italic"></i></button>
            <button type="button" data-sig-cmd="underline" title="Subrayado"><i class="bi bi-type-underline"></i></button>
            <label title="Color del texto"><i class="bi bi-palette"></i><input type="color" data-sig-color></label>
            <button type="button" data-sig-cmd="createLink" title="Insertar enlace"><i class="bi bi-link-45deg"></i></button>
            <span class="mc-sep"></span>
            <button type="button" data-sig-cmd="removeFormat" title="Quitar formato"><i class="bi bi-eraser"></i></button>
        </div>
        <div class="mc-editor" id="mc-signature-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Texto de la firma"
            style="min-height:140px;">{!! $html !!}</div>
    </div>

    <div style="margin-top:18px;">
        <label style="font-size:14px; font-weight:600;">Logo o imagen</label>
        <div style="display:flex; align-items:center; gap:16px; flex-wrap:wrap; margin-top:6px;">
            @if($logoUrl)
                <img src="{{ $logoUrl }}" alt="Logo de la firma" style="max-height:70px; max-width:220px; border:1px solid var(--ei-border); border-radius:6px; padding:4px; background:#fff;">
                <label class="d-flex align-items-center gap-2" style="font-size:13px; font-weight:400; margin:0;">
                    <input type="checkbox" class="form-check-input" style="margin:0;" name="remove_logo" value="1"> Quitar logo
                </label>
            @endif
            <input type="file" name="logo" accept="image/png,image/jpeg,image/gif" class="ei-input" style="max-width:320px;">
        </div>
        <small style="color:var(--ei-text-soft);">PNG, JPG o GIF, máximo 512 KB. Va incrustado en el correo, debajo del texto.</small>
    </div>

    <div style="margin-top:22px; display:flex; gap:8px;">
        <button type="submit" class="mc-send">Guardar firma</button>
    </div>

    @if($preview)
        <div style="margin-top:28px;">
            <div style="font-size:12px; color:var(--ei-text-soft); text-transform:uppercase; letter-spacing:.3px; margin-bottom:6px;">Vista previa guardada</div>
            <div style="border:1px dashed var(--ei-border); border-radius:8px; padding:14px; font-size:14px; color:#555;">-- <br>{!! $preview !!}</div>
        </div>
    @endif
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const editor = document.getElementById('mc-signature-editor');
    document.querySelectorAll('[data-sig-cmd]').forEach(function (b) {
        b.addEventListener('mousedown', e => e.preventDefault());
        b.addEventListener('click', function () {
            let value = null;
            if (b.dataset.sigCmd === 'createLink') {
                value = window.prompt('Dirección del enlace (https://…)');
                if (!value) return;
                if (!/^(https?:|mailto:)/i.test(value)) value = 'https://' + value;
            }
            editor.focus();
            document.execCommand(b.dataset.sigCmd, false, value);
        });
    });
    document.querySelector('[data-sig-color]').addEventListener('input', function () {
        editor.focus();
        document.execCommand('foreColor', false, this.value);
    });
    document.getElementById('mc-signature-form').addEventListener('submit', function () {
        document.getElementById('mc-signature-html').value = editor.innerHTML;
    });
});
</script>
@endsection
