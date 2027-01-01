{{-- The Adult, Movies and TV release details pages' Media info panel, always present: loaded in the browser, or a note when none was captured. --}}
<section id="media" class="tv-details-panel" role="tabpanel" aria-labelledby="tab-media" data-details-panel hidden>
    <div data-tab-content="media">@if($row->mediaInfo === null)<p class="tv-note">No media information was captured for this release.</p>@else<p class="tv-note">Loading media info…</p>@endif</div>
</section>
