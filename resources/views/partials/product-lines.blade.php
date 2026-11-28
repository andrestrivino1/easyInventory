{{--
    Lista compacta de productos de un movimiento: muestra los primeros y resume el resto.
    Espera $lines = colección de ['name' => ..., 'qty' => '10 cajas', 'sub' => opcional].
--}}
@php $limit = $limit ?? 3; $shown = $lines->take($limit); $rest = $lines->slice($limit); @endphp
<div style="display:flex; flex-direction:column; gap:3px; min-width:200px;">
    @foreach($shown as $line)
        <div style="display:flex; justify-content:space-between; gap:12px; font-size:13px;">
            <span style="min-width:0;">
                <span style="font-weight:600;">{{ $line['name'] }}</span>
                @if(!empty($line['sub']))<span class="ei-cell-sub" style="display:inline; margin-left:4px;">{{ $line['sub'] }}</span>@endif
            </span>
            <span class="ei-nowrap" style="color:var(--ei-text-soft);">{{ $line['qty'] }}</span>
        </div>
    @endforeach
    @if($rest->isNotEmpty())
        <span class="ei-badge ei-badge-neutral" style="align-self:flex-start;"
            title="{{ $rest->map(fn ($l) => $l['name'] . ' · ' . $l['qty'])->join("\n") }}">
            + {{ $rest->count() }} producto(s) más
        </span>
    @endif
</div>
