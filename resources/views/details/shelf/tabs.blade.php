@php
    /**
     * The Books, Console, PC and Audio details pages' tabs (docs/proposals/books-console-pc-redesign/SPEC.md
     * 5A and 5B, docs/proposals/audio-redesign/SPEC.md 5A-5C): Overview, Tracks (N) only when an Audio
     * release has a complete track list, Files (N), Media info only when the release has media info
     * (absent, not disabled), NFO and Comments (N); the Overview prints an Audio release's preview,
     * then the facts and the PreDB block it is given. A poster address breaks before its "@", never
     * inside a word.
     *
     * An Other release (generic-release-lists SPEC 6) opens Overview with its pictures and, when
     * reported, the report note.
     *
     * @var \App\Data\ShelfReleaseRow|\App\Data\ConsoleReleaseRow|\App\Data\AudioReleaseRow|\App\Data\GenericReleaseRow $row
     * @var list<array{string, string}> $facts
     * @var list<array{string, string}> $predb
     * @var list<\App\Data\AudioTrack> $tracks
     * @var \App\Data\AudioPreview|null $preview
     */
    $tracks ??= [];
    $preview ??= null;
    $clip ??= null;
    $clipSeconds ??= null;
    $tabs = ['overview' => 'Overview'];
    if ($tracks !== []) {
        $tabs['tracks'] = 'Tracks ('.count($tracks).')';
    }
    $tabs['files'] = $row->hasFileCount() ? 'Files ('.$row->filesShown().')' : 'Files';
    if ($row->mediaInfo !== null) {
        $tabs['media'] = 'Media info';
    }
    $tabs += ['nfo' => 'NFO', 'comments' => 'Comments ('.$comments->total().')'];
@endphp
@include('details.shelf.tab-list', ['tabs' => $tabs])
<section id="overview" class="tv-details-panel" role="tabpanel" aria-labelledby="tab-overview" data-details-panel>
    @if($preview !== null)
        @include('details.audio.preview')
    @endif
    @if($row instanceof \App\Data\GenericReleaseRow)
        @include('details.shelf.pictures', ['row' => $row, 'clip' => $clip, 'clipSeconds' => $clipSeconds])
        @if($row->reports > 0)
            <div class="tv-report-note" role="note" data-report-note>
                <i class="fas fa-flag" aria-hidden="true"></i>
                <div><b>Reported{{ $row->reports > 1 ? ' '.$row->reports.' times' : '' }}</b> · {{ $row->publicResponses > 0 ? 'A staff response was posted.' : 'Under review.' }}</div>
            </div>
        @endif
    @endif
    <dl class="tv-details-facts">
        @foreach($facts as [$label, $value])
            <div><dt @if($loop->first) data-part="facts label" @endif>{{ $label }}</dt><dd @if($loop->first) data-part="facts value" @endif>@if($label === 'Poster'){!! str_replace('@', '<wbr>@', e($value)) !!}@else{{ $value }}@endif</dd></div>
        @endforeach
    </dl>
    @include('details.shelf.predb', ['predb' => $predb])
</section>
@if($tracks !== [])
    <section id="tracks" class="tv-details-panel" role="tabpanel" aria-labelledby="tab-tracks" data-details-panel hidden>
        @include('details.audio.tracks')
    </section>
@endif
@include('details.shelf.files-panel')
@if($row->mediaInfo !== null)
    <section id="media" class="tv-details-panel" role="tabpanel" aria-labelledby="tab-media" data-details-panel hidden>
        <div data-tab-content="media"><p class="tv-note">Loading media info…</p></div>
    </section>
@endif
@include('details.shelf.nfo-comments', ['row' => $row])
