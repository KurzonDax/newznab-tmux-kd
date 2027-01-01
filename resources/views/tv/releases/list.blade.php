{{-- The TV releases list fragment: the Movie releases list with TV's route, page size, show options, row and wording. --}}
@include('movies.releases.list', ['listRoute' => 'tv.releases', 'listPerPage' => \App\Data\TvReleaseFilters::PER_PAGE, 'listOptions' => $showOptions, 'listRow' => 'tv.releases.row', 'listEmpty' => 'There are no TV releases yet.', 'listNoMatch' => 'Nothing matches '])
