@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title ?? 'Collection Regex Test'" icon="fas fa-flask">
            <x-slot:actions>
                <x-button-link href="{{ url('/admin/collection_regexes-list') }}" variant="muted" icon="fas fa-arrow-left">Back to List</x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.info-alert>
            Test your collection regex patterns against actual binary data from your database.
        </x-admin.info-alert>

        <!-- Test Form -->
        <form method="GET" action="{{ url('/admin/collection_regexes-test') }}" class="px-6 py-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <!-- Group Field -->
                <div>
                    @include('admin.regexes.test-group-field')
                </div>

                <!-- Limit Field -->
                <div>
                    <x-label for="limit">
                        Limit:
                    </x-label>
                    @error('limit')
                        <p class="text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                    @enderror
                    <x-input type="number"
                             id="limit"
                             name="limit"
                             :value="is_scalar(old('limit', $limit)) ? old('limit', $limit) : ''"
                             min="1"
                             max="1000" />
                    <p class="mt-2 text-sm text-gray-500">
                        Number of binaries to test (max 1000)
                    </p>
                </div>
            </div>

            <!-- Regex Field -->
            @include('admin.regexes.test-regex-field')

            <!-- Submit Button -->
            <x-button type="submit" icon="fas fa-play">Test Regex</x-button>
        </form>

        <!-- Results Section -->
        @if($data !== null)
            <div class="px-6 py-6 border-t border-gray-200">
                <h2 class="text-xl font-semibold text-gray-800 dark:text-gray-200 mb-4">
                    <i class="fas fa-chart-bar mr-2"></i>Test Results:
                </h2>

                <p class="mb-4 text-gray-700 dark:text-gray-300">{{ $summary['tested'] }} binaries tested; {{ $summary['matched'] }} matched</p>
                @if(count($data) > 0)
                    <x-admin.data-table>
                        <x-slot:head>
                            <x-admin.th class="w-24">Binary ID</x-admin.th>
                            <x-admin.th>Subject</x-admin.th>
                            <x-admin.th class="w-64">Match</x-admin.th>
                        </x-slot:head>
                                @foreach($data as $row)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900 dark:text-gray-100">
                                            {{ $row['binaryID'] ?? $row['id'] ?? 'N/A' }}
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-500">
                                            <div class="max-w-2xl wrap-break-word">
                                                {{ $row['subject'] ?? '' }}
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 text-sm">
                                            @if(isset($row['match']) && $row['match'])
                                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">
                                                    <i class="fas fa-check mr-1"></i>Match
                                                </span>
                                                @if(isset($row['name']))
                                                    <div class="mt-2 text-xs text-gray-600">
                                                        <strong>Name:</strong> {{ $row['name'] }}
                                                    </div>
                                                @endif
                                            @else
                                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800">
                                                    <i class="fas fa-times mr-1"></i>No Match
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                    </x-admin.data-table>

                @else
                    <!-- No Results Warning -->
                    <div class="p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                        <div class="flex">
                            <i class="fas fa-exclamation-triangle text-yellow-500 text-xl mr-3"></i>
                            <div>
                                <p class="text-yellow-800 font-medium">No binaries found</p>
                                <p class="text-sm text-yellow-700 mt-1">
                                    No binaries found for the specified group. Try a different group or regex pattern.
                                </p>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </x-admin.card>
</div>
@endsection
