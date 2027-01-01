{{--
    The head of an Adult list fragment, shared by the releases list and the Previews wall: the pager line, and the
    empty-list sentence when the page has no rows. $route names the list's route, $pageUrl builds a page's address
    and $empty is the sentence when no filter is set.
--}}
<x-pager-line :page="$filters->page" :last-page="$lastPage" :total="$total" :per-page="$perPage" noun="release" :url="$pageUrl"
              :clear-all="route($route, [\App\Services\Releases\RememberedListFilters::CLEAR => 1])" :filtered="$filters->any()" />
@if($rows === [])
    @php
        $matching = $filters->describe($categoryMenu, $audioMenu);
    @endphp
    <p class="tv-empty">{{ $matching === '' ? $empty : 'No releases match '.$matching.'.' }}</p>
@endif
