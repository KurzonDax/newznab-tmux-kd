@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title" icon="fas fa-film">
            <x-slot:actions>
                <x-button-link href="{{ url('admin/movie-add') }}" icon="fas fa-plus">Add Movie</x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Search Form -->
        <x-admin.filter-panel>
            <form method="GET" action="{{ url('admin/movie-list') }}">
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-search text-gray-400"></i>
                        </div>
                        <x-input name="moviesearch"
                                 value="{{ $lastSearch ?? '' }}"
                                 placeholder="Search by IMDB ID or movie title..."
                                 class="pl-10" />
                    </div>
                    <x-button type="submit">Search</x-button>
                    @if(!empty($lastSearch))
                        <x-button-link href="{{ url('admin/movie-list') }}" variant="muted">Clear</x-button-link>
                    @endif
                </div>
            </form>
        </x-admin.filter-panel>

        @php
            $movieSearchQuery = ! empty($lastSearch) ? ['moviesearch' => $lastSearch] : [];
        @endphp

        @if(!empty($movielist) && count($movielist) > 0)
            <x-admin.data-table>
                <x-slot:head>
                    <x-admin.th>IMDB ID</x-admin.th>
                    <x-admin.th>Title</x-admin.th>
                    <x-admin.th>Year</x-admin.th>
                    <x-admin.th>Rating</x-admin.th>
                    <x-admin.th>Genre</x-admin.th>
                    <x-admin.th>Cover</x-admin.th>
                    <x-admin.th>Backdrop</x-admin.th>
                    <x-admin.th>Actions</x-admin.th>
                </x-slot:head>

                @foreach($movielist as $movie)
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">
                            <a href="{{ $site['dereferrer_link'] }}https://www.imdb.com/title/tt{{ $movie->imdbid }}" target="_blank" rel="noopener noreferrer" class="text-primary-600 dark:text-primary-400 hover:underline">
                                {{ $movie->imdbid }}<span class="sr-only"> (opens in a new tab)</span>
                            </a>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $movie->title ?? 'N/A' }}</div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                            {{ $movie->year ?? 'N/A' }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                            {{ $movie->rating ?? 'N/A' }}
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400">
                            {{ \Illuminate\Support\Str::limit($movie->genre ?? 'N/A', 30) }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                            @if($movie->cover == 1)
                                <x-admin.badge tone="green">
                                    <i class="fas fa-check"></i> Yes
                                </x-admin.badge>
                            @else
                                <x-admin.badge tone="red">
                                    <i class="fas fa-times"></i> No
                                </x-admin.badge>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                            @if($movie->backdrop == 1)
                                <x-admin.badge tone="green">
                                    <i class="fas fa-check"></i> Yes
                                </x-admin.badge>
                            @else
                                <x-admin.badge tone="red">
                                    <i class="fas fa-times"></i> No
                                </x-admin.badge>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                            <a href="{{ url('admin/movie-edit?id=' . $movie->imdbid) }}" class="text-primary-600 dark:text-primary-400 hover:text-primary-900 dark:hover:text-primary-300 mr-3">
                                <i class="fas fa-edit"></i> Edit
                            </a>
                            <a href="{{ url('admin/movie-edit?id=' . $movie->imdbid . '&update=1') }}" class="text-green-600 dark:text-green-400 hover:text-green-900 dark:hover:text-green-300" title="Update from TMDB">
                                <i class="fas fa-sync-alt"></i> Update
                            </a>
                        </td>
                    </tr>
                @endforeach
            </x-admin.data-table>

            <x-admin.pagination :paginator="$movielist->appends($movieSearchQuery)" />
        @else
            <x-empty-state
                icon="fas fa-film"
                :title="!empty($lastSearch) ? 'No movies found matching &quot;' . $lastSearch . '&quot;' : 'No movies found'"
                :message="!empty($lastSearch) ? 'Try adjusting your search terms.' : 'No movies found in the database.'"
                :actionUrl="url('admin/movie-add')"
                actionLabel="Add Your First Movie"
                actionIcon="fas fa-plus"
            />
        @endif
    </x-admin.card>
</div>
@endsection

