{{--
    Soportes de pago de una liquidación (spec 009, ajustes del 28-nov).
    Se usa en la liquidación (admin) y en Soportes de pago (asistente contable).
    $liquidation debe estar guardada (las crea ImportLiquidationSync).
    En la liquidación ($listOnly = true) solo se listan los soportes ya subidos de TODA
    la importación (todas sus liquidaciones); se suben desde el módulo Soportes de pago.
--}}
@php
    $role = Auth::user()->rol;
    $listOnly = $listOnly ?? false;
    $canUpload = !$listOnly && in_array($role, \App\Models\ImportLiquidationAttachment::UPLOAD_ROLES, true) && $liquidation->exists;
    $sources = $listOnly && isset($import) ? $import->liquidations : collect($liquidation->exists ? [$liquidation] : []);
    $multiple = $sources->count() > 1;
    $byConcept = $sources->flatMap(fn ($l) => $l->attachments->each(fn ($a) => $a->setRelation('liquidation', $l)))->groupBy('concept');
    $size = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, round($b / 1024)) . ' KB';
@endphp

<div class="ei-card" id="soportes" style="padding:18px 20px; margin-top:18px;">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
        <h2 class="ei-card-title" style="margin:0;"><i class="bi bi-paperclip"></i> Soportes de pago</h2>
        <span class="ei-cell-sub">{{ $byConcept->flatten()->count() }} archivo(s)</span>
    </div>

    @if($canUpload)
        <form method="POST" action="{{ route('payment-supports.store', $liquidation) }}" enctype="multipart/form-data"
            style="display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end; background:var(--ei-neutral-soft); border-radius:10px; padding:12px; margin-bottom:14px;">
            @csrf
            <div class="ei-field" style="min-width:240px; margin:0;">
                <label for="support-concept-{{ $liquidation->id }}">Concepto</label>
                <select id="support-concept-{{ $liquidation->id }}" name="concept" class="ei-select" required>
                    @foreach(\App\Models\ImportLiquidationAttachment::CONCEPTS as $key => $label)
                        <option value="{{ $key }}" {{ old('concept') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ei-field" style="flex:1; min-width:240px; margin:0;">
                <label for="support-files-{{ $liquidation->id }}">Archivos <span class="ei-cell-sub">(PDF o fotos, hasta 10 MB cada uno)</span></label>
                <input type="file" id="support-files-{{ $liquidation->id }}" name="files[]" class="ei-input" accept="application/pdf,image/jpeg,image/png" multiple required>
            </div>
            <button type="submit" class="ei-btn ei-btn-primary"><i class="bi bi-upload"></i> Subir</button>
        </form>
        @error('files') <div class="alert alert-danger">{{ $message }}</div> @enderror
        @error('files.*') <div class="alert alert-danger">{{ $message }}</div> @enderror
    @endif

    @if($byConcept->isEmpty())
        <p class="ei-cell-sub" style="margin:0;">Aún no hay soportes de pago.@if($listOnly) Se suben desde el módulo <a href="{{ route('payment-supports.index') }}">Soportes de pago</a>.@endif</p>
    @else
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(300px, 1fr)); gap:14px;">
            @foreach(\App\Models\ImportLiquidationAttachment::CONCEPTS as $key => $label)
                @continue(!$byConcept->has($key))
                <div style="border:1px solid var(--ei-border); border-radius:10px; padding:10px 12px;">
                    <div style="font-weight:600; font-size:13px; margin-bottom:6px;">{{ $label }}</div>
                    @foreach($byConcept[$key] as $file)
                        <div style="display:flex; align-items:center; gap:8px; font-size:13px; padding:4px 0; border-top:1px dashed #eef0f3;">
                            <i class="bi bi-{{ $file->isPdf() ? 'file-earmark-pdf' : 'file-earmark-image' }}" style="color:var(--ei-text-soft);"></i>
                            <a href="{{ route('payment-supports.download', $file) }}" target="_blank" style="flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="{{ $file->original_name }}">{{ $file->original_name }}</a>
                            @if($multiple)<span class="ei-badge ei-badge-neutral" style="white-space:nowrap;">Liq. {{ $file->liquidation->number ?: 1 }}</span>@endif
                            <span class="ei-cell-sub" style="white-space:nowrap;">{{ $size($file->size) }}</span>
                            <a href="{{ route('payment-supports.download', [$file, 'descargar' => 1]) }}" class="ei-icon-btn" title="Descargar"><i class="bi bi-download"></i></a>
                            @if($role === 'admin' || ($canUpload && $file->uploaded_by_user_id === Auth::id()))
                                <form method="POST" action="{{ route('payment-supports.destroy', $file) }}" class="ei-confirm-delete" data-name="el soporte {{ $file->original_name }}" style="margin:0;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="ei-icon-btn ei-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                                </form>
                            @endif
                        </div>
                        <div class="ei-cell-sub" style="font-size:11px; margin:-2px 0 4px 22px;">
                            {{ optional($file->uploadedBy)->nombre_completo ?: optional($file->uploadedBy)->name }} · {{ $file->created_at->format('d/m/Y H:i') }}
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
</div>
