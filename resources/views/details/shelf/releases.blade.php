@php
    /**
     * "All N releases of this game / album", the Console game page's and the Audio album page's section content and
     * the fragment a sort change or another page loads (?_fragment=releases): 50 a page, the Showing line and the
     * bottom pager when there is more than one page. A page link names its page; a sort change names none, so the
     * table returns to the page holding this release. $noun names the work ("game" or "album") in the heading and its id.
     *
     * @var \App\Data\ConsoleReleaseRow|\App\Data\AudioReleaseRow $row
     * @var \App\Data\ConsoleGamePageFilters $table
     * @var list<\App\Data\ConsoleReleaseRow>|list<\App\Data\AudioReleaseRow> $tableRows
     * @var string $noun
     */
    // The sort alone (page 1 leaves its page out): every page link adds its own.
    $sortQuery = $table->query(1);
    $pageUrl = static fn (int $page): string => route('details', ['guid' => $row->guid, ...$sortQuery, 'page' => $page]).'#releases';
@endphp
<h2 id="{{ $noun }}-releases-heading">{{ $tableTotal > 1 ? 'All '.number_format($tableTotal).' releases of this '.$noun : 'The only release of this '.$noun }}</h2>
@if($tableLastPage > 1)
    <x-pager-line :page="$table->page" :last-page="$tableLastPage" :total="$tableTotal" :per-page="\App\Data\ConsoleGamePageFilters::PER_PAGE" noun="release" :url="$pageUrl" fixed />
@endif
@include('details.shelf.table', ['rows' => $tableRows, 'current' => $row->guid, 'sortable' => 'data-sort', 'sort' => $table->sort, 'ascending' => $table->ascending])
<x-pager :page="$table->page" :last-page="$tableLastPage" :url="$pageUrl" :action="route('details', ['guid' => $row->guid]).'#releases'" :query="$sortQuery" />
