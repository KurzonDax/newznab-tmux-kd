{{--
    The Movie releases list fragment, shared with the TV releases list (tv/releases/list.blade.php), which passes its
    route, page size, show options, row template and empty wording; left out, they are the Movie releases list's.
--}}
@php
    $listRoute ??= 'movies.releases';
    $listPerPage ??= \App\Data\MovieReleaseFilters::PER_PAGE;
    $listOptions ??= $filmOptions;
    $listRow ??= 'movies.releases.row';
    $listEmpty ??= 'There are no movie releases yet.';
    $listNoMatch ??= 'No releases match ';
    $pageUrl = fn (int $page): string => route($listRoute, $filters->query($page));
    $byAdded = $filters->sortsByAdded();
    $shown = \App\Services\Releases\ReleaseBatches::SHOWN;
    $chipBaseId = collect($runs)->flatMap(fn (array $run): array => array_slice($run['rows'], 0, $run['collapsible'] ? $shown : null))->first(fn ($row): bool => $row->hasChips())?->id;
@endphp
<x-pager-line :page="$filters->page" :last-page="$lastPage" :total="$total" :per-page="$listPerPage" noun="release" :url="$pageUrl"
              :clear-all="route($listRoute, [\App\Services\Releases\RememberedListFilters::CLEAR => 1])" :filtered="$filters->any()" />
@if($runs === [])
    @php
        $matching = $filters->describe($categoryMenu, $audioMenu, $listOptions);
    @endphp
    <p class="tv-empty">{{ $matching === '' ? $listEmpty : $listNoMatch.$matching.'.' }}</p>
@else
    <table class="tv-feed" data-list-page="{{ $filters->page }}">
        <colgroup><col class="tv-col-select"><col class="tv-col-art"><col><col class="tv-col-resolution"><col class="tv-col-source"><col class="tv-col-size"><col class="tv-col-date"><col class="tv-col-actions"></colgroup>
        <thead>
            <tr>
                <th class="tv-select-all" data-part="releases table header cell"><input type="checkbox" data-select-all aria-label="Select all releases on this page"></th>
                <th colspan="2">Release</th>
                <th>Resolution</th>
                <th>Source</th>
                <th class="tv-num">Size</th>
                <th class="tv-num">{{ $byAdded ? 'Added' : 'Posted' }}</th>
                <th><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach($runs as $run)
                @foreach($run['rows'] as $row)
                    @include($listRow, ['row' => $row, 'batch' => $run['collapsible'] && $loop->index >= $shown ? $run['key'] : null, 'first' => $loop->parent->first && $loop->first, 'chipBaseId' => $chipBaseId])
                @endforeach
                @if($run['collapsible'])
                    @php
                        $more = 'Show '.(count($run['rows']) - $shown).' more from '.$run['title'].' posted in the same batch';
                    @endphp
                    <tr class="tv-batch">
                        <td colspan="8"><div><button type="button" data-expand="{{ $run['key'] }}" aria-expanded="false" data-label-closed="{{ $more }}" data-label-open="Show fewer from {{ $run['title'] }}" data-part="batch expander"><i class="fas fa-chevron-down" aria-hidden="true"></i><span>{{ $more }}</span></button></div></td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
    <x-pager :page="$filters->page" :last-page="$lastPage" :url="$pageUrl" :action="route($listRoute)" :query="$filters->query(1)" />
@endif
