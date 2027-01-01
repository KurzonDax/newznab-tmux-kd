{{-- Listen (audio-redesign SPEC 5.10), last in the chip line: opens the Listen dialog, which plays the preview at once and shows the release's cover when it has one. The Audio list and the details pages' tables both print it; $chipPart names its data-part, or returns null. The title reads "Play the 30-second preview", or "Play the preview" with no length stored. --}}
@php
    $chipPart ??= static fn (string $name): ?string => null;
@endphp
<x-chip variant="clip" action class="listen-badge" :data-guid="$row->guid" :data-release-display-name="$row->name" :data-audio-url="$row->listen['url']"
        :data-audio-type="$row->listen['type']" :data-audio-title="$row->listen['title']" :data-audio-artist="$row->listen['artist']"
        :data-audio-seconds="$row->listen['seconds']" :data-audio-cover="$row->cover" :data-part="$chipPart('Listen chip')" :title="($row->listen['seconds'] ?? null) === null ? 'Play the preview' : 'Play the '.$row->listen['seconds'].'-second preview'">Listen</x-chip>
