@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title ?? 'Release Naming Regex Test'" icon="fas fa-flask">
            <x-slot:actions>
                <x-button-link href="{{ url('/admin/release_naming_regexes-list') }}" variant="muted" icon="fas fa-arrow-left">Back to List</x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.info-alert>
            Test your release naming regex patterns against actual release data from your database.
        </x-admin.info-alert>

        <!-- Test Form -->
        <form method="GET" action="{{ url('/admin/release_naming_regexes-test') }}" class="px-6 py-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                <!-- Group Field -->
                <div class="md:col-span-1">
                    @include('admin.regexes.test-group-field')
                </div>

                <!-- Show Limit Field -->
                <div>
                    <x-label for="showlimit">
                        Show Limit:
                    </x-label>
                    @error('showlimit')
                        <p class="text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                    @enderror
                    <x-input type="number"
                             id="showlimit"
                             name="showlimit"
                             :value="is_scalar(old('showlimit', $showlimit)) ? old('showlimit', $showlimit) : ''"
                             min="1"
                             max="1000" />
                    <p class="mt-2 text-sm text-gray-500">
                        Results to display
                    </p>
                </div>

                <!-- Query Limit Field -->
                <div>
                    <x-label for="querylimit">
                        Query Limit:
                    </x-label>
                    @error('querylimit')
                        <p class="text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                    @enderror
                    <x-input type="number"
                             id="querylimit"
                             name="querylimit"
                             :value="is_scalar(old('querylimit', $querylimit)) ? old('querylimit', $querylimit) : ''"
                             min="1"
                             max="500000" />
                    <p class="mt-2 text-sm text-gray-500">
                        Max releases to query
                    </p>
                </div>
            </div>

            <!-- Regex Field -->
            @include('admin.regexes.test-regex-field')

            <!-- Submit Button -->
            <x-button type="submit" icon="fas fa-play">
                Test Regex
            </x-button>
        </form>

        <!-- Results Section -->
        @if($data !== null)
            <div class="px-6 py-6 border-t border-gray-200">
                <h2 class="text-xl font-semibold text-gray-800 dark:text-gray-200 mb-4">
                    <i class="fas fa-chart-bar mr-2"></i>Test Results:
                </h2>

                <p class="mb-4 text-gray-700 dark:text-gray-300">
                    {{ $summary['tested'] }} releases tested; {{ count($data) }} matches shown.
                    @if($summary['stopReason'] === 'result_limit')
                        Stopped at the result limit; more matches may exist.
                    @elseif($summary['stopReason'] === 'candidate_limit')
                        Stopped at the candidate limit; more matches may exist.
                    @else
                        Exhausted the group.
                    @endif
                </p>
                @if(count($data) > 0)
                    <x-admin.data-table>
                        <x-slot:head>
                            <x-admin.th class="w-24">Release ID</x-admin.th>
                            <x-admin.th>Original Name</x-admin.th>
                            <x-admin.th>New Name</x-admin.th>
                            <x-admin.th align="center" class="w-28">Match</x-admin.th>
                        </x-slot:head>
                                @foreach($data as $row)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900 dark:text-gray-100">
                                            {{ $row['releaseID'] ?? $row['id'] ?? 'N/A' }}
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-500">
                                            <div class="max-w-xl wrap-break-word">
                                                {{ $row['oldName'] ?? $row['name'] ?? '' }}
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 text-sm">
                                            @if(isset($row['newName']) && $row['newName'])
                                                <div class="max-w-xl wrap-break-word font-semibold text-green-600">
                                                    {{ $row['newName'] }}
                                                </div>
                                            @else
                                                <span class="text-gray-400">—</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-center">
                                            @if(isset($row['match']) && $row['match'])
                                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">
                                                    <i class="fas fa-check mr-1"></i>Match
                                                </span>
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
                                <p class="text-yellow-800 font-medium">No matches found</p>
                                <p class="text-sm text-yellow-700 mt-1">
                                    No matches found among the tested releases. Try a different group or regex pattern.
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
