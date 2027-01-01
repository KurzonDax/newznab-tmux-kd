@extends('layouts.main')

@section('main_class', 'tv-page')

@push('modals')
    @include('tv.partials.dialogs')
@endpush

@php
    /**
     * The Movies release details page (docs/proposals/movies-redesign/SPEC.md 5C): the approved TV
     * details page adapted. A release with no matched film has no poster, film crumb, Follow film,
     * About the film or releases table; its tabs and facts span the full width (5C.6).
     *
     * @var \App\Data\MovieReleaseRow $row
     * @var \App\Data\MovieFilmHeader|null $film
     * @var array<int, string> $starring
     * @var array{url: string, type: string, poster: ?string}|null $clip
     * @var list<array{string, string}> $facts
     * @var list<array{string, string}> $predb
     * @var list<\App\Data\MovieReleaseRow> $similar
     */
    $commentCount = $comments->total();
    $tabs = ['overview' => 'Overview', 'files' => 'Files ('.$row->files.')', 'media' => 'Media info', 'nfo' => 'NFO', 'comments' => 'Comments ('.$commentCount.')'];
    $filmUrl = $film === null ? null : route('movies.film', ['movieinfoId' => $film->id]);
    $people = static fn (array $names): string => implode(', ', array_map(static fn (int $id, string $name): string => '<a href="'.e(route('movies.films', ['person' => $id])).'">'.e($name).'</a>', array_keys($names), $names));
@endphp

@section('content')
<div class="tv-screen tv-details" data-part="page ground and body text" x-data="movieReleaseDetails"
     data-guid="{{ $row->guid }}" data-release-id="{{ $row->id }}" data-has-media="{{ $row->mediaInfo === null ? '0' : '1' }}" data-has-nfo="{{ $row->nfo ? '1' : '0' }}" data-nzb-link-base="{{ $nzbLinkBase }}" data-api-token="{{ $apiToken }}"
     x-on:click="handleClick" x-on:submit="handleSubmit">
    <div class="tv-wrap" data-part="content width wrapper">
        <nav class="tv-crumbs" aria-label="Breadcrumb">
            <a href="{{ route('movies.releases') }}">Movie releases</a><span aria-hidden="true">›</span>
            @if($film !== null)
                <a href="{{ $filmUrl }}">{{ $film->title }}</a><span aria-hidden="true">›</span>
            @endif
            <span>{{ $category }}</span>
        </nav>
        <div @class(['tv-details-head', 'is-release-only' => $film === null])>
            @if($film !== null)
                <a class="tv-details-art" href="{{ $filmUrl }}" tabindex="-1" aria-hidden="true" data-part="details poster">
                    @if($film->poster !== null)
                        <img src="{{ $film->poster }}" alt="">
                    @else
                        <span class="tv-show-card is-film"><span class="tv-tile-card-title">{{ $film->title }}</span>@if($film->year !== '')<small>{{ $film->year }}</small>@endif</span>
                    @endif
                </a>
            @endif
            <div>
                @if($film !== null)
                    <h1 data-part="details heading"><a href="{{ $filmUrl }}">{{ $film->title }}</a>{{ $film->year === '' ? '' : ' · '.$film->year }}</h1>
                    <div class="tv-details-name" data-part="details release name">{{ $row->name }}</div>
                @else
                    <h1 class="is-release-name" data-part="details heading">{{ $row->name }}</h1>
                @endif
                @include('details.shelf.chip-header', ['row' => $row, 'clip' => $clip])
                <div class="tv-details-actions">
                    @include('details.shelf.actions', ['row' => $row])
                    @if($film !== null && $film->imdbId !== '')
                        @include('tv.partials.follow-show', ['showId' => $film->imdbId, 'showTitle' => $film->title, 'followed' => $row->watched, 'followRoot' => 'movies', 'followNoun' => 'film'])
                    @endif
                </div>
            </div>
        </div>
        <div @class(['tv-details-columns', 'is-release-only' => $film === null])>
            <div>
                @include('details.shelf.tab-list', ['tabs' => $tabs])
                <section id="overview" class="tv-details-panel" role="tabpanel" aria-labelledby="tab-overview" data-details-panel>
                    @include('details.shelf.preview-button', ['row' => $row])
                    @if($film !== null && ($film->tagline !== '' || $film->plot !== ''))
                        <div class="tv-details-episode tv-details-film">
                            @if($film->tagline !== '')<b class="tv-details-tagline">“{{ $film->tagline }}”</b>@endif
                            @if($film->plot !== '')<p class="tv-details-plot">{{ $film->plot }}</p>@endif
                        </div>
                    @endif
                    @include('details.shelf.facts', ['facts' => $facts])
                    @include('details.shelf.predb', ['predb' => $predb])
                </section>
                @include('details.shelf.files-panel')
                @include('details.shelf.media-panel', ['row' => $row])
                @include('details.shelf.nfo-comments', ['row' => $row])
            </div>
            @if($film !== null)
                <aside class="tv-about">
                    <h2 data-part="about the film heading">About the film</h2>
                    @if($film->genres !== [] || $film->tags !== [])
                        <div class="tv-show-tags">
                            @foreach($film->genres as $genreId => $genre)
                                <a class="tv-tag" href="{{ route('movies.films', ['genre' => [$genreId]]) }}">{{ $genre }}</a>
                            @endforeach
                            @foreach($film->tags as $tag)
                                <span class="tv-tag tv-tag-plain">{{ $tag }}</span>
                            @endforeach
                        </div>
                    @endif
                    @if($film->directors !== [])
                        <div class="tv-about-starring">Directed by {!! $people($film->directors) !!}</div>
                    @endif
                    @if($starring !== [])
                        <div class="tv-about-starring">Starring {!! $people($starring) !!}</div>
                    @endif
                    <a class="tv-about-link" href="{{ $filmUrl }}">Film page</a>
                </aside>
            @endif
        </div>
        @if($table !== null)
            <section @class(['tv-siblings', 'tv-list-end' => $similar === []]) id="releases" aria-labelledby="film-releases-heading" x-ref="releases" data-film-releases>
                @include('details.movies.releases')
            </section>
        @endif
        @if($similar !== [])
            <section class="tv-siblings tv-similar-releases" aria-labelledby="similar-releases-heading" data-similar-releases>
                <h2 id="similar-releases-heading">Similar releases</h2>
                @include('details.movies.table', ['rows' => $similar, 'current' => null, 'filmLine' => true, 'sortable' => 'data-similar-sort', 'sort' => 'posted', 'ascending' => false])
            </section>
        @endif
    </div>
</div>
@endsection
