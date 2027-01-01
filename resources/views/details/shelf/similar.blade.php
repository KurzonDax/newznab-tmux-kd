{{-- The Books, Console, PC and Audio details pages' Similar releases, sorted in the browser; nothing is printed without one ($similar). --}}
@if($similar !== [])
    <section class="tv-siblings tv-similar-releases" aria-labelledby="similar-releases-heading" data-similar-releases>
        <h2 id="similar-releases-heading">Similar releases</h2>
        @include('details.shelf.table', ['rows' => $similar, 'current' => null, 'sortable' => 'data-similar-sort', 'sort' => 'posted', 'ascending' => false])
    </section>
@endif
