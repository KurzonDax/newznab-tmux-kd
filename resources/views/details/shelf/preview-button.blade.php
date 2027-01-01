{{-- The Movies and TV release details pages' preview image at the top of Overview, opening at full size; nothing without a preview thumbnail. --}}
@if($row->preview !== null && $row->preview['thumb'] !== null)
    <button type="button" class="tv-details-preview preview-badge" data-guid="{{ $row->guid }}" data-release-display-name="{{ $row->name }}" data-image-url="{{ $row->preview['thumb'] }}"
            data-full-url="{{ $row->preview['full'] }}" data-image-title="Preview image" aria-label="View preview image"><img src="{{ $row->preview['thumb'] }}" alt="Preview image"></button>
@endif
