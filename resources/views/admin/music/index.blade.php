@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-music" />

        <!-- Search Form -->
        <x-admin.filter-panel>
            <form method="GET" action="{{ url('admin/music-list') }}">
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-search text-gray-400"></i>
                        </div>
                        <x-input name="musicsearch"
                                 value="{{ $lastSearch ?? '' }}"
                                 placeholder="Search by artist, album title..."
                                 class="pl-10" />
                    </div>
                    <x-button type="submit">Search</x-button>
                    @if(!empty($lastSearch))
                        <x-button-link href="{{ url('admin/music-list') }}" variant="secondary">Clear</x-button-link>
                    @endif
                </div>
            </form>
        </x-admin.filter-panel>

        <!-- Music List Table -->
        @php
            $musicSearchQuery = ! empty($lastSearch) ? ['musicsearch' => $lastSearch] : [];
        @endphp

        @if(!empty($musicList) && count($musicList) > 0)
            <x-admin.data-table>
                <x-slot:head>
                    <x-admin.th>ID</x-admin.th>
                    <x-admin.th>Title</x-admin.th>
                    <x-admin.th>Artist</x-admin.th>
                    <x-admin.th>Publisher</x-admin.th>
                    <x-admin.th>Year</x-admin.th>
                    <x-admin.th>Genre</x-admin.th>
                    <x-admin.th>Tracks</x-admin.th>
                    <x-admin.th>Cover</x-admin.th>
                    <x-admin.th>Actions</x-admin.th>
                </x-slot:head>

                        @foreach($musicList as $music)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                    {{ $music->id ?? 'N/A' }}
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-sm font-medium text-gray-900 dark:text-gray-200">
                                        {{ $music->title ?? 'N/A' }}
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $music->artist ?? 'N/A' }}
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $music->publisher ?? 'N/A' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                    {{ $music->year ?? 'N/A' }}
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400">
                                    {{ \Illuminate\Support\Str::limit($music->genre ?? 'N/A', 30) }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                    {{ $music->tracks ?? 'N/A' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    @if(!empty($music->cover) && $music->cover == 1)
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
                                    <a href="{{ url('admin/music-edit?id=' . $music->id) }}" class="text-primary-600 dark:text-primary-400 hover:text-primary-900">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                </td>
                            </tr>
                        @endforeach
            </x-admin.data-table>

            <x-admin.pagination :paginator="$musicList->appends($musicSearchQuery)" />
        @else
            @php($emptyTitle = ! empty($lastSearch) ? 'No music found matching "'.$lastSearch.'".' : 'No music found in the database.')
            <x-admin.empty-state icon="fas fa-music" :title="$emptyTitle" />
        @endif
    </x-admin.card>
</div>
@endsection

