@extends('mail.layout')

@section('mail')
@php
    // Tras un error de validación se recupera lo escrito; si no, el borrador del modo.
    $openDraft = [
        'to' => old('to', $draft['to']),
        'cc' => old('cc', $draft['cc']),
        'subject' => old('subject', $draft['subject']),
        'body' => old('body_html', $draft['body']),
        'in_reply_to' => old('in_reply_to', $draft['in_reply_to']),
    ];
    if ($system) {
        $openDraft['attach'] = request('attach', old('attach'));
        $openDraft['attachLabel'] = $system['label'];
    }
    if ($mode === 'forward' && $original) {
        $openDraft['forward'] = [
            'folder' => $folder,
            'uid' => $uid,
            'attachments' => collect($original['attachments'])->reject(fn ($a) => $a['inline'] && $a['content_id'])
                ->map(fn ($a, $index) => ['index' => $index, 'name' => $a['name']])->values()->all(),
        ];
    }
@endphp

<div class="mc-toolbar">
    <a href="{{ route('mail.index') }}" class="mc-icon-btn" title="Volver a la bandeja"><i class="bi bi-arrow-left"></i></a>
    <span style="font-size:14px; color:var(--ei-text-soft);">Redactando en la ventana de abajo a la derecha.</span>
</div>
@if($errors->any())
    <div class="alert alert-danger" style="margin:12px;">{{ $errors->first() }}</div>
@endif
<div class="mc-empty"><i class="bi bi-pencil-square"></i>Escriba el mensaje en la ventana de redactar.</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    MailCompose.open(@json($openDraft));
});
</script>
@endsection
