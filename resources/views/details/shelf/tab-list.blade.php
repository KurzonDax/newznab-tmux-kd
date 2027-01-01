{{-- A release details page's tab list: each page builds its own $tabs (key => label, Overview first). --}}
<div class="tv-details-tabs" role="tablist" aria-label="Release details">
    @foreach($tabs as $key => $label)
        <button type="button" role="tab" id="tab-{{ $key }}" data-tab="{{ $key }}" aria-controls="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}"
                @if($loop->index < 2) data-part="{{ $loop->first ? 'tab, current' : 'tab' }}" @endif>{{ $label }}</button>
    @endforeach
</div>
