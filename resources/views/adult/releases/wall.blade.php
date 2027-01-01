@php
    // The Previews wall's list (docs/proposals/adult-redesign/SPEC.md 5B.2): the list's pager line and words, 40 cards a page, no selection.
    $pageUrl = fn (int $page): string => route('adult.previews', $filters->query($page));
    $byAdded = $filters->sortsByAdded();
@endphp
@include('tv.partials.adult-list-head', ['route' => 'adult.previews', 'pageUrl' => $pageUrl, 'empty' => 'There are no adult releases with a picture yet.'])
@unless($rows === [])
    <ul class="adult-wall" aria-label="Releases">
        @foreach($rows as $row)
            @include('adult.releases.card', ['row' => $row, 'byAdded' => $byAdded])
        @endforeach
    </ul>
    <x-pager :page="$filters->page" :last-page="$lastPage" :url="$pageUrl" :action="route('adult.previews')" :query="$filters->query(1)" />
@endunless
