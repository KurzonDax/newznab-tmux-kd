@extends('layouts.main')

@section('main_class', 'tv-page')

@push('modals')
    @include('tv.partials.dialogs')
@endpush

@php
    /**
     * The Adult release details page (docs/proposals/adult-redesign/SPEC.md 5A): the Movies details
     * page's form for a release with no film (the release name as the heading, full width, no aside),
     * without the source chip or Follow, with the preview and the sample side by side on the Overview.
     * A preview whose release has a clip plays it with its poster; the sample opens at full size.
     *
     * @var \App\Data\AdultReleaseRow $row
     * @var string $subCategory
     * @var int|null $clipSeconds
     * @var list<array{string, string}> $facts
     * @var list<array{string, string}> $predb
     * @var list<\App\Data\AdultReleaseRow> $similar
     */
    $commentCount = $comments->total();
    $tabs = ['overview' => 'Overview', 'files' => $row->hasFileCount() ? 'Files ('.$row->filesShown().')' : 'Files', 'media' => 'Media info', 'nfo' => 'NFO', 'comments' => 'Comments ('.$commentCount.')'];
    // An admin deletes a Similar release from its row (SPEC 5.11): the dialog, and the row's leaving handled by the page.
    $canDelete = auth()->user()?->hasRole('Admin') ?? false;
@endphp

@section('content')
<div class="tv-screen tv-details" data-part="page ground and body text" x-data="movieReleaseDetails"
     data-guid="{{ $row->guid }}" data-release-id="{{ $row->id }}" data-has-media="{{ $row->mediaInfo === null ? '0' : '1' }}" data-has-nfo="{{ $row->nfo ? '1' : '0' }}" data-nzb-link-base="{{ $nzbLinkBase }}" data-api-token="{{ $apiToken }}"
     x-on:click="handleClick" x-on:submit="handleSubmit" @if($canDelete) x-on:release-deleted="similarReleaseDeleted" @endif>
    <div class="tv-wrap" data-part="content width wrapper">
        <nav class="tv-crumbs" aria-label="Breadcrumb">
            <a href="{{ route('adult.releases') }}">Adult releases</a><span aria-hidden="true">›</span>
            <span>{{ $subCategory }}</span>
        </nav>
        <div class="tv-details-head is-release-only">
            <div>
                <h1 class="is-release-name" data-part="details heading">{{ $row->name }}</h1>
                <div class="tv-chips tv-details-chips">
                    <x-resolution-chip :resolution="$row->resolution" :part="false" />
                    @include('tv.partials.release-chip-list', ['clip' => $row->clip])
                    @include('tv.partials.imported-chip')
                </div>
                {{-- The poster chip shows the full name (the prototype). --}}
                @include('details.shelf.origin', ['row' => $row, 'posterLabel' => $row->uploader])
                <div class="tv-details-actions">
                    @include('details.shelf.actions', ['row' => $row])
                </div>
            </div>
        </div>
        <div class="tv-details-columns is-release-only">
            <div>
                @include('details.shelf.tab-list', ['tabs' => $tabs])
                <section id="overview" class="tv-details-panel" role="tabpanel" aria-labelledby="tab-overview" data-details-panel>
                    {{-- The pictures (SPEC 5A.3): the preview plays the clip when there is one, else opens its image; the sample opens at full size. --}}
                    @include('details.shelf.pictures', ['row' => $row, 'clip' => $row->clip, 'clipSeconds' => $clipSeconds])
                    @include('details.shelf.facts', ['facts' => $facts])
                    @include('details.shelf.predb', ['predb' => $predb])
                </section>
                @include('details.shelf.files-panel')
                @include('details.shelf.media-panel', ['row' => $row])
                @include('details.shelf.nfo-comments', ['row' => $row])
            </div>
        </div>
        @if($similar !== [])
            <section class="tv-siblings tv-similar-releases" aria-labelledby="similar-releases-heading" data-similar-releases>
                <h2 id="similar-releases-heading">Similar releases</h2>
                @include('details.adult.table', ['rows' => $similar])
            </section>
        @endif
    </div>
    @if($canDelete && $similar !== [])
        @include('adult.releases.delete-dialog')
    @endif
</div>
@endsection
