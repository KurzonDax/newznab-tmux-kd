@php
    /**
     * The Movies and TV release details pages' chip line and origin chips: resolution, source, completion, Password,
     * the media summary with its resolution, NFO, Preview, Sample and Imported, then the group and the poster, cut to
     * 25 characters. The caller passes $clip: the Movies page's clip, or null on the TV page, which plays none.
     *
     * @var \App\Data\MovieReleaseRow|\App\Data\TvReleaseRow $row
     * @var array{url: string, type: string, poster: ?string}|null $clip
     */
    $mediaSummary = $row->mediaInfoWithResolution();
    $uploader = mb_strlen($row->uploader) > 26 ? mb_substr($row->uploader, 0, 25).'…' : $row->uploader;
@endphp
<div class="tv-chips tv-details-chips">
    <x-resolution-chip :resolution="$row->resolution" :part="false" />
    <span class="tv-source-chip">{{ $row->source }}</span>
    @if($row->completion !== null)
        <x-chip :variant="'completion-'.$row->completion['band']"
                :title="$row->completion['percent'].'% of this release\'s articles were seen by the indexer. '.($row->completion['repairing'] ? 'The site may still recover more of it.' : 'The site will not try to recover more of it.')">{{ $row->completion['percent'] }}% complete{{ $row->completion['repairing'] ? ' · late headers pending' : '' }}</x-chip>
    @endif
    @if($row->passworded)
        <x-chip variant="password" icon="fas fa-lock">Password</x-chip>
    @endif
    @if($mediaSummary !== null)
        <x-chip variant="media" action icon="fas fa-circle-info" class="mediainfo-badge" :data-release-id="$row->id" :data-release-display-name="$row->name" title="View media info">{{ $mediaSummary }}</x-chip>
    @endif
    @if($row->nfo)
        <x-chip variant="nfo" action class="nfo-badge" :data-guid="$row->guid" :data-release-display-name="$row->name" title="View NFO">NFO</x-chip>
    @endif
    @include('tv.partials.preview-chip', ['clip' => $clip])
    @if($row->sample !== null)
        <x-chip variant="sample" action class="sample-badge" :data-guid="$row->guid" :data-release-display-name="$row->name" :data-image-url="$row->sample['thumb'] ?? ''"
                :data-full-url="$row->sample['full']" data-image-title="Sample image" title="View sample image">Sample</x-chip>
    @endif
    @include('tv.partials.imported-chip')
</div>
@include('details.shelf.origin', ['row' => $row, 'posterLabel' => $uploader])
