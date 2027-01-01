{{--
    The Movie releases list's four round row actions (SPEC 5.7), TV's buttons and classes: Download NZB, Copy NZB link,
    Add to cart, Follow the film. Without a film, or with $follow false (the film page's table: its header follows the film;
    the Adult releases list, whose releases have no title), an empty slot, not drawn, leaves Cart alone under Download. Follow opens
    today's picker to start following; on a followed film one click unfollows (watchlist-component.js swaps the state
    between the two wordings this button carries). With $delete (the Adult list and its Similar releases, adult-redesign
    SPEC 5.11) an admin gets the red Delete in that cell instead, which opens releaseDeleteDialog.

    The TV lists and the generic lists follow something else: they pass $canFollow (whether the row has anything to
    follow, instead of a film with an IMDb id), $followRoot (the Following root), $followId, $followTitle and
    $followNoun ('show' or 'film'). Left out, the row follows its film.
--}}
<div class="tv-actions">
    <a href="{{ route('getnzb.guid', $row->guid) }}" class="tv-action tv-action-download download-nzb" title="Download NZB" aria-label="Download NZB" @if($parts) data-part="row action: download" @endif><i class="fas fa-download" aria-hidden="true"></i></a>
    <button type="button" class="tv-action" data-copy-nzb="{{ $row->guid }}" title="Copy NZB link for SABnzbd or NZBGet" aria-label="Copy NZB link for SABnzbd or NZBGet" @if($parts) data-part="row action button" @endif><i class="fas fa-link" aria-hidden="true"></i></button>
    <button type="button" class="tv-action" data-cart="{{ $row->guid }}" aria-pressed="{{ $row->inCart ? 'true' : 'false' }}" title="{{ $row->inCart ? 'In cart · click to remove' : 'Add to cart' }}" aria-label="{{ $row->inCart ? 'Remove from cart' : 'Add to cart' }}"><i class="fas fa-cart-shopping" aria-hidden="true"></i></button>
    @if(($delete ?? false) && (auth()->user()?->hasRole('Admin') ?? false))
        <button type="button" class="tv-action" data-delete-release="{{ route('admin.release-delete', $row->guid) }}" data-release-name="{{ $row->name }}" title="Delete release" aria-label="Delete {{ $row->name }}"><i class="fas fa-trash" aria-hidden="true"></i></button>
    @elseif(($follow ?? true) && ($canFollow ?? ($row->hasFilm() && $row->imdbId !== '')))
        @php
            $followRoot ??= 'movies';
            $followId ??= $row->imdbId;
            $followTitle ??= $row->filmTitle;
            $followNoun ??= 'film';
        @endphp
        <button type="button" class="tv-action" data-watch-picker="{{ route('watchlist.picker', ['root' => $followRoot, 'id' => $followId]) }}" data-watch-key="{{ $followRoot }}:{{ $followId }}" data-watch-title="{{ $followTitle }}" data-watched="{{ $row->watched ? '1' : '0' }}"
                data-watch-off-title="Follow this {{ $followNoun }}" data-watch-on-title="Following this {{ $followNoun }} · click to unfollow" data-watch-off-aria="Follow {{ $followTitle }}" data-watch-on-aria="Unfollow {{ $followTitle }}"
                title="{{ $row->watched ? 'Following this '.$followNoun.' · click to unfollow' : 'Follow this '.$followNoun }}" aria-label="{{ $row->watched ? 'Unfollow ' : 'Follow ' }}{{ $followTitle }}"><i class="{{ $row->watched ? 'fas' : 'far' }} fa-bookmark" aria-hidden="true"></i></button>
    @else
        <span class="tv-action tv-action-slot" aria-hidden="true"></span>
    @endif
</div>
