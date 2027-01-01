@extends('layouts.main')

@section('main_class', 'tv-page')

@push('modals')
    @include('tv.partials.dialogs')
@endpush

@php
    /**
     * The TV release details page (docs/proposals/tv-redesign/SPEC.md 3.4).
     *
     * @var \App\Data\TvReleaseRow $row
     * @var \App\Data\TvShowHeader|null $show
     * @var list<\App\Data\TvReleaseRow> $siblings
     * @var list<array{string, string}> $facts
     */
    $commentCount = $comments->total();
    $tabs = ['overview' => 'Overview', 'files' => 'Files ('.$row->files.')', 'media' => 'Media info', 'nfo' => 'NFO', 'comments' => 'Comments ('.$commentCount.')'];
@endphp

@section('content')
<div class="tv-screen tv-details" data-part="page ground and body text" x-data="tvReleaseDetails"
     data-guid="{{ $row->guid }}" data-release-id="{{ $row->id }}" data-has-media="{{ $row->mediaInfo === null ? '0' : '1' }}" data-has-nfo="{{ $row->nfo ? '1' : '0' }}" data-nzb-link-base="{{ $nzbLinkBase }}" data-api-token="{{ $apiToken }}"
     x-on:click="handleClick">
    <div class="tv-wrap" data-part="content width wrapper">
        <nav class="tv-crumbs" aria-label="Breadcrumb">
            <a href="{{ route('tv.releases') }}">TV releases</a><span aria-hidden="true">›</span>
            @if($show !== null)
                <a href="{{ $row->showUrl }}">{{ $show->title }}</a><span aria-hidden="true">›</span>
            @endif
            <span>{{ $facts[0][1] }}</span>
        </nav>
        <div @class(['tv-details-head', 'is-release-only' => $show === null])>
            @if($show !== null)
                <a class="tv-details-art" href="{{ route('tv.show', ['videosId' => $show->id]) }}" data-part="details poster">
                    @if($show->poster !== null)
                        <img src="{{ $show->poster }}" alt="{{ $show->title }} poster">
                    @else
                        <span class="tv-show-card">{{ $show->title }}</span>
                    @endif
                </a>
            @endif
            <div>
                @if($show !== null)
                    <h1 data-part="details heading"><a href="{{ $row->showUrl }}">{{ $show->title }}</a>{{ $headingSuffix }}</h1>
                    <div class="tv-details-name" data-part="details release name">{{ $row->name }}</div>
                @else
                    <h1 class="is-release-name" data-part="details heading">{{ $row->name }}</h1>
                @endif
                @include('details.shelf.chip-header', ['row' => $row, 'clip' => null])
                <div class="tv-details-actions">
                    @include('details.shelf.actions', ['row' => $row])
                    @if($show !== null)
                        @include('tv.partials.follow-show', ['showId' => $show->id, 'showTitle' => $show->title, 'followed' => $row->watched])
                    @endif
                </div>
            </div>
        </div>
        <div @class(['tv-details-columns', 'is-release-only' => $show === null])>
            <div>
                @include('details.shelf.tab-list', ['tabs' => $tabs])
                <section id="overview" class="tv-details-panel" role="tabpanel" aria-labelledby="tab-overview" data-details-panel>
                    @include('details.shelf.preview-button', ['row' => $row])
                    @if($aired !== '' || ($show !== null && $show->summary !== ''))
                        <div class="tv-details-episode">
                            @if($aired !== '')<span>Aired {{ $aired }}</span>@endif
                            @if($show !== null && $show->summary !== '')<span>{{ $show->summary }}</span>@endif
                        </div>
                    @endif
                    @include('details.shelf.facts', ['facts' => $facts])
                </section>
                @include('details.shelf.files-panel')
                @include('details.shelf.media-panel', ['row' => $row])
                @include('details.shelf.nfo-comments', ['row' => $row])
            </div>
            @if($show !== null)
                <aside class="tv-about">
                    <h2 data-part="about the show heading">About the show</h2>
                    @if($about !== '')
                        <div class="tv-about-meta">{{ $about }}</div>
                    @endif
                    @if($show->genres !== [] || $showTags !== [])
                        <div class="tv-show-tags">
                            @foreach($show->genres as $genreId => $genre)
                                <a class="tv-tag" href="{{ route('tv.shows', ['genre' => [$genreId]]) }}">{{ $genre }}</a>
                            @endforeach
                            @foreach($showTags as $tag)
                                <span class="tv-tag tv-tag-plain">{{ $tag }}</span>
                            @endforeach
                        </div>
                    @endif
                    @if($show->starring !== [])
                        <div class="tv-about-starring">Starring @foreach($show->starring as $personId => $name)<a href="{{ route('tv.shows', ['person' => $personId]) }}">{{ $name }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</div>
                    @endif
                    <a class="tv-about-link" href="{{ $showLink['url'] }}">{{ $showLink['label'] }}</a>
                </aside>
            @endif
        </div>
        @if($siblings !== [])
            <section class="tv-siblings" x-ref="siblings">
                <h2 data-part="episode releases heading">{{ count($siblings) > 1 ? 'All '.count($siblings).' releases of this '.$siblingKind : 'The only release of this '.$siblingKind }}</h2>
                @include('tv.show.releases', ['rows' => $siblings, 'pick' => false, 'parts' => false, 'current' => $row->guid, 'grabs' => true])
            </section>
        @endif
    </div>
</div>
@endsection
