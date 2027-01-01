{{--
    A release details page's group and poster outline chips, on their own line under the chip line, linking to the
    all-categories lists. $posterLabel is the poster chip's text: the full poster, or the Movies and TV pages' shortened one.
--}}
@if($row->group !== '' || $row->uploader !== '')
    <div class="tv-chips tv-details-origin">
        @if($row->group !== '')
            <a class="tv-origin-chip" href="{{ route('browse.all', ['group' => $row->group]) }}" title="All releases in {{ $row->group }}"><i class="fas fa-users" aria-hidden="true"></i>{{ $row->groupLabel() }}</a>
        @endif
        @if($row->uploader !== '')
            <a class="tv-origin-chip" href="{{ route('browse.all', ['poster' => $row->uploader]) }}" title="All posts by {{ $row->uploader }}"><i class="fas fa-user" aria-hidden="true"></i>{{ $posterLabel }}</a>
        @endif
    </div>
@endif
