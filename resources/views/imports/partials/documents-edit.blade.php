{{--
    Documentos PDF del DO en Editar importación: una tarjeta por documento con su estado
    y los botones Ver / Subir o Reemplazar / Quitar (pedido de Gheidy, 10-dic).
    "Quitar" borra el PDF al guardar; sirve cuando se subió en el campo equivocado.
--}}
@php
    $docs = [
        'proforma_pdf' => 'Proforma Invoice',
        'proforma_invoice_low_pdf' => 'Proforma Invoice Low',
        'invoice_pdf' => 'Commercial Invoice',
        'commercial_invoice_low_pdf' => 'Commercial Invoice Low',
        'packing_list_pdf' => 'Packing List',
        'bl_pdf' => 'Bill of Lading (BL)',
        'apostillamiento_pdf' => 'Apostillamiento',
        'other_documents_pdf' => 'Otros documentos',
    ];
    $removing = collect(old('remove_pdfs', []));
@endphp

<style>
    .docs-section { margin: 22px 0 18px; padding-top: 18px; border-top: 1px solid #e5e8ee; }
    .docs-section .docs-title { font-size: 16px; font-weight: 700; color: #222; margin: 0 0 2px; }
    .docs-section .docs-help { font-size: 13px; color: #667085; margin: 0 0 12px; }
    .docs-grid { display: grid; gap: 10px; }
    .doc-row { border: 1px solid #e5e8ee; border-radius: 10px; padding: 12px 14px; background: #fff; transition: background .15s, border-color .15s; }
    .doc-row.has-file { border-left: 4px solid #12b76a; }
    .doc-row.is-empty { border-left: 4px solid #d0d5dd; background: #fcfcfd; }
    .doc-row.is-removing { border-color: #fda29b; border-left-color: #d92d20; background: #fef3f2; }
    .doc-row.has-new { border-left-color: #2e90fa; background: #f5faff; }
    .doc-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
    .doc-name { font-weight: 600; font-size: 14px; color: #1d2939; display: inline-flex; align-items: center; gap: 6px; }
    .doc-name i { color: #d92d20; font-size: 16px; }
    .doc-status { font-size: 12px; font-weight: 600; padding: 2px 8px; border-radius: 999px; white-space: nowrap; }
    .doc-status.ok { background: #ecfdf3; color: #067647; }
    .doc-status.empty { background: #f2f4f7; color: #667085; }
    .doc-status.removing { background: #fee4e2; color: #b42318; }
    .doc-status.new { background: #eff8ff; color: #175cd3; }
    .doc-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    .form-container .doc-btn { display: inline-flex; align-items: center; gap: 6px; margin: 0; padding: 6px 12px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; border: 1px solid transparent; line-height: 1.3; width: auto; }
    .form-container .doc-btn input { display: none; }
    .doc-btn.doc-view { background: #eff8ff; color: #175cd3; border-color: #b2ddff; }
    .doc-btn.doc-view:hover { background: #d1e9ff; }
    .doc-btn.doc-upload { background: #fff; color: #344054; border-color: #d0d5dd; }
    .doc-btn.doc-upload:hover { background: #f9fafb; }
    .doc-btn.doc-remove { background: #fff; color: #b42318; border-color: #fda29b; }
    .doc-btn.doc-remove:hover { background: #fef3f2; }
    .doc-row.is-removing .doc-btn.doc-remove { background: #d92d20; color: #fff; border-color: #d92d20; }
    .doc-row.is-removing .doc-btn.doc-view,
    .doc-row.is-removing .doc-btn.doc-upload { opacity: .45; pointer-events: none; }
    .doc-file-name { font-size: 12px; color: #175cd3; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 100%; }
    .doc-note { display: none; font-size: 12px; color: #b42318; margin-top: 8px; }
    .doc-row.is-removing .doc-note { display: block; }
</style>

<div class="docs-section">
    <div class="docs-title">Documentos (PDF)</div>
    <p class="docs-help">Con "Quitar" se borra el PDF al guardar, por ejemplo si lo subió en el documento equivocado. Para cambiarlo por otro, use "Reemplazar".</p>

    <div class="docs-grid">
        @foreach($docs as $field => $name)
            @php
                $has = (bool) $import->{$field};
                $isRemoving = $has && $removing->contains($field);
            @endphp
            <div class="doc-row {{ $has ? 'has-file' : 'is-empty' }} {{ $isRemoving ? 'is-removing' : '' }}" data-doc>
                <div class="doc-head">
                    <span class="doc-name"><i class="bi bi-file-earmark-pdf"></i>{{ $name }}</span>
                    <span class="doc-status {{ $has ? 'ok' : 'empty' }}" data-status data-default="{{ $has ? 'ok' : 'empty' }}">{{ $has ? 'Cargado' : 'Sin archivo' }}</span>
                </div>
                <div class="doc-actions">
                    @if($has)
                        <a href="{{ route('imports.view', [$import->id, $field]) }}" target="_blank" class="doc-btn doc-view"><i class="bi bi-eye"></i> Ver PDF</a>
                    @endif
                    <label class="doc-btn doc-upload">
                        <input type="file" name="{{ $field }}" accept="application/pdf" data-file>
                        <i class="bi bi-upload"></i> <span>{{ $has ? 'Reemplazar' : 'Subir PDF' }}</span>
                    </label>
                    @if($has)
                        <label class="doc-btn doc-remove" title="Se borra al guardar">
                            <input type="checkbox" name="remove_pdfs[]" value="{{ $field }}" data-remove {{ $isRemoving ? 'checked' : '' }}>
                            <i class="bi bi-trash3"></i> <span data-remove-text>{{ $isRemoving ? 'Deshacer' : 'Quitar' }}</span>
                        </label>
                    @endif
                    <span class="doc-file-name" data-file-name></span>
                </div>
                @if($has)
                    <div class="doc-note">Este PDF se borrará al guardar. Si fue un error, pulse "Deshacer".</div>
                @endif
                @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        @endforeach
    </div>
</div>

<script>
document.querySelectorAll('[data-doc]').forEach(function (row) {
    const file = row.querySelector('[data-file]');
    const remove = row.querySelector('[data-remove]');
    const status = row.querySelector('[data-status]');
    const fileName = row.querySelector('[data-file-name]');
    const labels = { ok: 'Cargado', empty: 'Sin archivo', removing: 'Se quitará', new: 'Nuevo PDF' };

    function setStatus(kind) {
        status.className = 'doc-status ' + kind;
        status.textContent = labels[kind];
    }

    function refresh() {
        const removing = remove && remove.checked;
        const chosen = file.files && file.files.length ? file.files[0].name : '';
        row.classList.toggle('is-removing', !!removing);
        row.classList.toggle('has-new', !removing && !!chosen);
        fileName.textContent = !removing && chosen ? chosen : '';
        if (remove) row.querySelector('[data-remove-text]').textContent = removing ? 'Deshacer' : 'Quitar';
        setStatus(removing ? 'removing' : (chosen ? 'new' : status.dataset.default));
    }

    file.addEventListener('change', refresh);
    if (remove) {
        remove.addEventListener('change', function () {
            if (remove.checked) file.value = ''; // quitar y subir a la vez no tiene sentido
            refresh();
        });
    }
    refresh();
});
</script>
