{{-- A release details page's PreDB block at the end of Overview; nothing is printed without a PreDB match ($predb: list of [label, value]). --}}
@if($predb !== [])
    <section class="tv-details-predb" aria-labelledby="predb-heading">
        <h3 id="predb-heading">PreDB</h3>
        <dl class="tv-details-facts">
            @foreach($predb as [$label, $value])
                <div @class(['is-wide' => $label === 'Title'])><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    </section>
@endif
