{{-- The Adult, Movies and TV release details pages' facts on Overview ($facts: list of [label, value]); the first pair names its data-parts. --}}
<dl class="tv-details-facts">
    @foreach($facts as [$label, $value])
        <div><dt @if($loop->first) data-part="facts label" @endif>{{ $label }}</dt><dd @if($loop->first) data-part="facts value" @endif>{{ $value }}</dd></div>
    @endforeach
</dl>
