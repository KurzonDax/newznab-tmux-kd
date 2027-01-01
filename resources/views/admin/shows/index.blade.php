@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-tv">
            <x-slot:actions>
                <span class="self-center text-sm text-gray-600 dark:text-gray-400">
                    Total: {{ $tvshowlist->total() }} shows
                </span>
                <x-button-link href="{{ route('admin.show-add') }}" variant="success" icon="fas fa-plus">Add TV Show</x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Search Form -->
        <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
            <form method="GET" action="{{ url('admin/show-list') }}" class="flex items-center space-x-4">
                <div class="flex-1">
                    <x-label for="showname">
                        Search TV Shows
                    </x-label>
                    <x-input id="showname"
                             name="showname"
                             value="{{ $showname }}"
                             placeholder="Enter show name..." />
                </div>
                <div class="flex items-end space-x-2">
                    <x-button type="submit" icon="fas fa-search">Search</x-button>
                    @if($showname)
                        <x-button-link href="{{ url('admin/show-list') }}" variant="secondary" icon="fas fa-times">Clear</x-button-link>
                    @endif
                </div>
            </form>
        </div>

        <!-- TV Shows Table -->
        <x-admin.data-table>
            <x-slot:head>
                <x-admin.th>Cover</x-admin.th>
                <x-admin.th>Title</x-admin.th>
                <x-admin.th>Type</x-admin.th>
                <x-admin.th>Started</x-admin.th>
                <x-admin.th>IDs</x-admin.th>
                <x-admin.th>Publisher</x-admin.th>
                <x-admin.th>Actions</x-admin.th>
            </x-slot:head>

                    @forelse($tvshowlist as $show)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-6 py-4 whitespace-nowrap">
                                @php($showCover = getImageAssetUrl('tvshows', (string) $show->id))
                                @if($showCover)
                                    <img src="{{ $showCover }}"
                                         alt="{{ $show->title }}"
                                         class="h-16 w-12 object-cover rounded shadow"
                                         loading="lazy">
                                @else
                                    <div class="h-16 w-12 bg-gray-200 dark:bg-gray-700 rounded flex items-center justify-center">
                                        <i class="fas fa-tv text-gray-400 text-sm"></i>
                                    </div>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900 dark:text-gray-200">
                                    {{ $show->title }}
                                </div>
                                @if(!empty($show->summary))
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mt-1 max-w-md line-clamp-2">
                                        {{ Str::limit($show->summary, 100) }}
                                    </div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($show->type == 0)
                                    <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-primary-100 text-primary-800 dark:bg-primary-900 dark:text-primary-200">
                                        <i class="fas fa-tv mr-1"></i>TV
                                    </span>
                                @elseif($show->type == 1)
                                    <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-200">
                                        <i class="fas fa-film mr-1"></i>Film
                                    </span>
                                @elseif($show->type == 2)
                                    <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-pink-100 text-pink-800 dark:bg-pink-900 dark:text-pink-200">
                                        <i class="fas fa-dragon mr-1"></i>Anime
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                {{ $show->started ?? '—' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-xs">
                                <div class="space-y-1">
                                    @foreach(['TVDB' => 'tvdb', 'IMDB' => 'imdb', 'TMDB' => 'tmdb', 'Trakt' => 'trakt', 'TVMaze' => 'tvmaze', 'AniDB' => 'anidb'] as $idLabel => $idProperty)
                                        @if($show->{$idProperty})
                                            <div class="text-gray-600 dark:text-gray-400">
                                                <span class="font-semibold">{{ $idLabel }}:</span> {{ $show->{$idProperty} }}
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                {{ $show->publisher ?? '—' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                                <a href="{{ url('admin/show-edit?id=' . $show->id) }}"
                                   class="text-primary-600 dark:text-primary-400 hover:text-primary-900 dark:hover:text-primary-300"
                                   title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a href="{{ url('admin/show-remove/' . $show->id) }}"
                                   class="text-red-600 dark:text-red-400 hover:text-red-900 dark:hover:text-red-300"
                                   title="Remove from Releases">
                                    <i class="fas fa-unlink"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        @php($showsEmptyTitle = $showname ? 'No TV shows found for "'.$showname.'"' : 'No TV shows available')
                        <tr>
                            <td colspan="7" class="p-0">
                                <x-admin.empty-state :icon="$showname ? 'fas fa-search' : 'fas fa-tv'" :title="$showsEmptyTitle">
                                    @if($showname)
                                        <a href="{{ url('admin/show-list') }}" class="text-primary-600 dark:text-primary-400 hover:underline">
                                            Clear search and view all
                                        </a>
                                    @endif
                                </x-admin.empty-state>
                            </td>
                        </tr>
                    @endforelse
        </x-admin.data-table>

        <!-- Pagination -->
        <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900 border-t border-gray-200 dark:border-gray-700">
            <div class="flex items-center justify-between">
                <div class="text-sm text-gray-600 dark:text-gray-400">
                    Showing {{ $tvshowlist->firstItem() ?? 0 }} to {{ $tvshowlist->lastItem() ?? 0 }} of {{ $tvshowlist->total() }} shows
                </div>
                <div>
                    {{ $tvshowlist->appends(['showname' => $showname])->links() }}
                </div>
            </div>
        </div>
    </x-admin.card>
</div>

{{-- Styles moved to resources/css/csp-safe.css --}}
@endsection
