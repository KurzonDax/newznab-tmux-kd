@extends('layouts.main')

@section('main_class', 'tv-page')

@push('modals')
    @include('tv.partials.dialogs')
@endpush

@php
    /**
     * The release details page of a Books or PC release, of a Console release with no game
     * (docs/proposals/books-console-pc-redesign/SPEC.md 5A) and of an Audio release whose tags name no
     * album (docs/proposals/audio-redesign/SPEC.md 5A): the Adult details page's release-only form (the
     * release name as the heading, full width, no aside) without pictures and without the resolution
     * chip. An Audio release adds its MusicBrainz button, its Overview's preview, its Tracks tab and a
     * music video's Preview chip playing its clip. An Other release (docs/proposals/generic-release-lists/SPEC.md 6)
     * crumbs back to the generic list it was opened from ("All releases" on direct entry) then "Other > Misc", carries
     * its Reported / Response chips, its pictures and the report note on Overview. A release whose category belongs to
     * none of the eight roots (issue #1051) gets the same page, its breadcrumb and Category naming the category's title alone.
     *
     * @var \App\Data\ShelfReleaseRow|\App\Data\ConsoleReleaseRow|\App\Data\AudioReleaseRow|\App\Data\GenericReleaseRow $row
     * @var array{label: string, url: string}|null $origin
     * @var string $subCategory
     * @var list<array{string, string}> $facts
     * @var list<array{string, string}> $predb
     * @var list<\App\Data\ShelfReleaseRow>|list<\App\Data\ConsoleReleaseRow>|list<\App\Data\AudioReleaseRow> $similar
     */
    $dereferrer = (string) ($site['dereferrer_link'] ?? '');
    $musicBrainzUrl ??= '';
    $origin ??= null;
    $clip ??= null;
    $clipSeconds ??= null;
    [$listUrl, $listName, $crumbTail] = match (\App\Enums\BrowseRoot::fromCategoryId($row->categoryId)) {
        \App\Enums\BrowseRoot::Books => [route('books.releases'), 'Book releases', $subCategory],
        \App\Enums\BrowseRoot::Games => [route('pc.releases'), 'PC releases', $subCategory],
        \App\Enums\BrowseRoot::Audio => [route('audio.releases'), 'Audio releases', $subCategory],
        \App\Enums\BrowseRoot::Other, \App\Enums\BrowseRoot::All => [$origin['url'] ?? route('browse.all'), $origin['label'] ?? 'All releases', $category],
        default => [route('console.releases'), 'Console releases', $subCategory],
    };
@endphp

@section('content')
<div class="tv-screen tv-details" data-part="page ground and body text" x-data="movieReleaseDetails"
     data-guid="{{ $row->guid }}" data-release-id="{{ $row->id }}" data-has-media="{{ $row->mediaInfo === null ? '0' : '1' }}" data-has-nfo="{{ $row->nfo ? '1' : '0' }}" data-nzb-link-base="{{ $nzbLinkBase }}" data-api-token="{{ $apiToken }}"
     x-on:click="handleClick" x-on:submit="handleSubmit">
    <div class="tv-wrap" data-part="content width wrapper">
        <nav class="tv-crumbs" aria-label="Breadcrumb">
            <a href="{{ $listUrl }}">{{ $listName }}</a><span aria-hidden="true">›</span>
            <span>{{ $crumbTail }}</span>
        </nav>
        <div class="tv-details-head is-release-only">
            <div>
                <h1 class="is-release-name" data-part="details heading">{{ $row->name }}</h1>
                @include('details.shelf.chips', ['row' => $row, 'clip' => $clip])
                <div class="tv-details-actions">
                    @include('details.shelf.actions', ['row' => $row])
                    @if($musicBrainzUrl !== '')
                        <a class="tv-details-button is-secondary" href="{{ $dereferrer.$musicBrainzUrl }}" target="_blank" rel="noopener noreferrer">MusicBrainz<i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i><span class="sr-only"> (opens in a new tab)</span></a>
                    @endif
                </div>
            </div>
        </div>
        <div class="tv-details-columns is-release-only">
            <div>
                @include('details.shelf.tabs', ['row' => $row, 'facts' => $facts, 'predb' => $predb, 'comments' => $comments, 'tracks' => $tracks ?? [], 'preview' => $preview ?? null, 'clip' => $clip, 'clipSeconds' => $clipSeconds])
            </div>
        </div>
        @include('details.shelf.similar', ['similar' => $similar])
    </div>
</div>
@endsection
