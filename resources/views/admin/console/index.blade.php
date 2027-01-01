@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-gamepad">
            <x-slot:actions>
                <span class="text-sm text-gray-600 dark:text-gray-400">
                    Total: {{ $consoleList->total() }} games
                </span>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Console Table -->
        <x-admin.data-table>
            <x-slot:head>
                <x-admin.th>Cover</x-admin.th>
                <x-admin.th>Title</x-admin.th>
                <x-admin.th>Platform</x-admin.th>
                <x-admin.th>Publisher</x-admin.th>
                <x-admin.th>Release Date</x-admin.th>
                <x-admin.th>ESRB</x-admin.th>
                <x-admin.th>Actions</x-admin.th>
            </x-slot:head>

                    @forelse($consoleList as $console)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-6 py-4 whitespace-nowrap">
                                @php($consoleCover = getImageAssetUrl('console', (string) $console->id))
                                @if($consoleCover)
                                    <img src="{{ $consoleCover }}"
                                         alt="{{ $console->title }}"
                                         class="h-16 w-12 object-cover rounded shadow"
                                         loading="lazy">
                                @else
                                    <div class="h-16 w-12 bg-gray-200 dark:bg-gray-700 rounded flex items-center justify-center">
                                        <i class="fas fa-gamepad text-gray-400 text-sm"></i>
                                    </div>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900 dark:text-gray-200">
                                    {{ $console->title }}
                                </div>
                                @if($console->asin)
                                    <div class="text-xs text-gray-500 dark:text-gray-400">
                                        ASIN: {{ $console->asin }}
                                    </div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($console->platform)
                                    <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-200">
                                        {{ $console->platform }}
                                    </span>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                {{ $console->publisher ?? '—' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                @if($console->releasedate)
                                    {{ formatDate($console->releasedate) }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($console->esrb)
                                    <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full
                                        @if($console->esrb == 'E') bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200
                                        @elseif($console->esrb == 'E10+') bg-primary-100 text-primary-800 dark:bg-primary-900 dark:text-primary-200
                                        @elseif($console->esrb == 'T') bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200
                                        @elseif($console->esrb == 'M') bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-200
                                        @elseif($console->esrb == 'AO') bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200
                                        @else bg-gray-100 text-gray-800 dark:bg-gray-900 dark:text-gray-200
                                        @endif">
                                        {{ $console->esrb }}
                                    </span>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                                <a href="{{ url('admin/console-edit?id=' . $console->id) }}"
                                   class="text-primary-600 dark:text-primary-400 hover:text-primary-900 dark:hover:text-primary-300"
                                   title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                @if($console->url)
                                    <a href="{{ $console->url }}"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="text-green-600 dark:text-green-400 hover:text-green-900 dark:hover:text-green-300"
                                       title="View Source">
                                        <i class="fas fa-external-link-alt" aria-hidden="true"></i><span class="sr-only">View source (opens in a new tab)</span>
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-8 text-center text-gray-500 dark:text-gray-400">
                                <div class="flex flex-col items-center">
                                    <i class="fas fa-gamepad text-4xl mb-3"></i>
                                    <p class="text-lg">No console games available</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
        </x-admin.data-table>

        <!-- Pagination -->
        <x-admin.pagination :paginator="$consoleList" />
    </x-admin.card>
</div>
@endsection
