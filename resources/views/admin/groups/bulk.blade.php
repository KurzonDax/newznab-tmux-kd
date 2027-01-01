@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title ?? 'Bulk Add Newsgroups'" icon="fas fa-plus-square">
            <x-slot:actions>
                <x-button-link href="{{ $returnUrl }}" variant="muted" icon="fas fa-list">
                    View All Groups
                </x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <div class="px-6 py-6">
            @if(!empty($groupmsglist))
                <!-- Success Info -->
                <div class="mb-6 p-4 bg-primary-50 dark:bg-primary-900/30 border border-primary-200 dark:border-primary-800 rounded-lg">
                    <div class="flex">
                        <i class="fas fa-info-circle text-primary-500 dark:text-primary-400 text-xl mr-3"></i>
                        <p class="text-primary-700 dark:text-primary-300">
                            The following groups have been processed. You can now view them in the group list.
                        </p>
                    </div>
                </div>

                <!-- Results Table -->
                <x-admin.data-table>
                    <x-slot:head>
                        <x-admin.th>Group</x-admin.th>
                        <x-admin.th>Status</x-admin.th>
                    </x-slot:head>
                            @foreach($groupmsglist as $group)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <i class="fas fa-users text-gray-400 dark:text-gray-500 mr-3"></i>
                                            <span class="font-medium text-gray-900 dark:text-gray-100">{{ $group['group'] }}</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if(strpos($group['msg'], 'Error') !== false)
                                            <x-admin.badge tone="red">
                                                <i class="fas fa-exclamation-circle mr-1"></i>{{ $group['msg'] }}
                                            </x-admin.badge>
                                        @elseif(strpos($group['msg'], 'exists') !== false)
                                            <x-admin.badge tone="yellow">
                                                <i class="fas fa-exclamation-triangle mr-1"></i>{{ $group['msg'] }}
                                            </x-admin.badge>
                                        @else
                                            <x-admin.badge tone="green">
                                                <i class="fas fa-check-circle mr-1"></i>{{ $group['msg'] }}
                                            </x-admin.badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                </x-admin.data-table>
            @else
                <!-- Info Alert -->
                <div class="mb-6 p-4 bg-primary-50 dark:bg-primary-900/30 border border-primary-200 dark:border-primary-800 rounded-lg">
                    <div class="flex">
                        <i class="fas fa-info-circle text-primary-500 dark:text-primary-400 text-xl mr-3"></i>
                        <p class="text-primary-700 dark:text-primary-300">
                            Enter a regular expression to match multiple groups for bulk addition to the system.
                        </p>
                    </div>
                </div>

                <!-- Form -->
                <form action="{{ url('/admin/group-bulk?action=submit') }}" method="POST" id="groupBulkForm">
                    @csrf
                    <input type="hidden" name="return_to" value="{{ old('return_to', $returnTo) }}"/>
                    <input type="hidden" name="groupname" value="{{ old('groupname', $returnQuery['groupname'] ?? '') }}"/>
                    <input type="hidden" name="page" value="{{ old('page', $returnQuery['page'] ?? '') }}"/>

                    <!-- Group Pattern -->
                    <div class="mb-6">
                        <x-label for="groupfilter">
                            Group Pattern: <span class="text-red-500">*</span>
                        </x-label>
                        <div class="relative">
                            <div class="absolute top-3 left-3 pointer-events-none">
                                <i class="fas fa-filter text-gray-400"></i>
                            </div>
                            <x-textarea id="groupfilter"
                                        name="groupfilter"
                                        class="pl-10 w-full font-mono text-sm"
                                        rows="5"
                                        placeholder="e.g. alt.binaries.cd.image.linux|alt.binaries.warez.linux"></x-textarea>
                        </div>
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                            A regular expression to match against group names. Separate multiple patterns with the pipe symbol (|).
                            <br>Example: <code class="bg-gray-100 dark:bg-gray-800 px-2 py-1 rounded text-xs text-pink-600 dark:text-pink-400">alt.binaries.cd.image.linux|alt.binaries.warez.linux</code>
                        </p>
                    </div>

                    <!-- Active Status -->
                    <div class="mb-6">
                        <x-label>Active:</x-label>
                        <div class="flex items-center gap-6">
                            <div class="flex items-center">
                                <input type="radio"
                                       name="active"
                                       id="active_yes"
                                       value="1"
                                       class="w-4 h-4 text-primary-600 dark:text-primary-400 border-gray-300 dark:border-gray-600 focus:ring-primary-500"
                                       checked>
                                <label for="active_yes" class="ml-2 text-sm text-gray-700 dark:text-gray-300">Yes</label>
                            </div>
                            <div class="flex items-center">
                                <input type="radio"
                                       name="active"
                                       id="active_no"
                                       value="0"
                                       class="w-4 h-4 text-primary-600 dark:text-primary-400 border-gray-300 dark:border-gray-600 focus:ring-primary-500">
                                <label for="active_no" class="ml-2 text-sm text-gray-700 dark:text-gray-300">No</label>
                            </div>
                        </div>
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                            Inactive groups will not have headers downloaded for them.
                        </p>
                    </div>

                    <!-- Backfill Status -->
                    <div class="mb-6">
                        <x-label>Backfill:</x-label>
                        <div class="flex items-center gap-6">
                            <div class="flex items-center">
                                <input type="radio"
                                       name="backfill"
                                       id="backfill_yes"
                                       value="1"
                                       class="w-4 h-4 text-primary-600 dark:text-primary-400 border-gray-300 dark:border-gray-600 focus:ring-primary-500">
                                <label for="backfill_yes" class="ml-2 text-sm text-gray-700 dark:text-gray-300">Yes</label>
                            </div>
                            <div class="flex items-center">
                                <input type="radio"
                                       name="backfill"
                                       id="backfill_no"
                                       value="0"
                                       class="w-4 h-4 text-primary-600 dark:text-primary-400 border-gray-300 dark:border-gray-600 focus:ring-primary-500"
                                       checked>
                                <label for="backfill_no" class="ml-2 text-sm text-gray-700 dark:text-gray-300">No</label>
                            </div>
                        </div>
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                            Inactive groups will not have backfill headers downloaded for them.
                        </p>
                    </div>
                </form>
            @endif
        </div>

        <!-- Footer -->
        <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-700">
            <div class="flex justify-between">
                <x-button-link href="{{ $returnUrl }}" variant="muted" icon="fas fa-arrow-left">
                    Back to Groups
                </x-button-link>
                @if(empty($groupmsglist))
                    <x-button type="submit" form="groupBulkForm" variant="success" icon="fas fa-plus-circle">
                        Add Groups
                    </x-button>
                @else
                    <x-button-link href="{{ route('admin.group-bulk', ['return_to' => $returnTo] + $returnQuery) }}" icon="fas fa-plus-circle">
                        Add More Groups
                    </x-button-link>
                @endif
            </div>
        </div>
    </x-admin.card>
</div>

@endsection
