@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title ?? 'Binary Black/Whitelist Edit'" icon="fas fa-edit">
            <x-slot:actions>
                <x-button-link href="{{ url('/admin/binaryblacklist-list') }}" variant="muted" icon="fas fa-arrow-left">Back to List</x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Form -->
        <form action="{{ url('/admin/binaryblacklist-edit?action=submit') }}" method="POST" id="blacklistForm" class="px-6 py-6">
            @csrf
            <input type="hidden" name="id" value="{{ $regex->id ?? '' }}"/>

            <!-- Error Message -->
            @if($error)
                <div class="mb-6 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg">
                    <div class="flex">
                        <i class="fas fa-exclamation-triangle text-red-500 dark:text-red-400 mr-3"></i>
                        <p class="text-red-800 dark:text-red-300">{{ $error }}</p>
                    </div>
                </div>
            @endif

            <!-- Group Name -->
            <div class="mb-6">
                <x-label for="groupname">
                    Group Name: <span class="text-red-500">*</span>
                </x-label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i class="fas fa-layer-group text-gray-400"></i>
                    </div>
                    <x-input type="text"
                             id="groupname"
                             name="groupname"
                             class="pl-10"
                             :value="$regex->groupname ?? ''"
                             required />
                </div>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    <i class="fas fa-info-circle mr-1"></i>The full name of a valid newsgroup. (Wildcard in the format 'alt.binaries.*')
                </p>
            </div>

            <!-- Regex -->
            <div class="mb-6">
                <x-label for="regex">
                    Regex: <span class="text-red-500">*</span>
                </x-label>
                <div class="relative">
                    <div class="absolute top-3 left-3 pointer-events-none">
                        <i class="fas fa-code text-gray-400"></i>
                    </div>
                    <x-textarea id="regex"
                                name="regex"
                                class="pl-10 w-full font-mono text-sm"
                                rows="4"
                                required>{{ $regex->regex ?? '' }}</x-textarea>
                </div>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    <i class="fas fa-info-circle mr-1"></i>The regex to be applied. (Note: Beginning and Ending / are already included)
                </p>
            </div>

            <!-- Description -->
            <div class="mb-6">
                <x-label for="description">
                    Description:
                </x-label>
                <div class="relative">
                    <div class="absolute top-3 left-3 pointer-events-none">
                        <i class="fas fa-align-left text-gray-400"></i>
                    </div>
                    <x-textarea id="description"
                                name="description"
                                class="pl-10 w-full"
                                rows="3">{{ $regex->description ?? '' }}</x-textarea>
                </div>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    <i class="fas fa-info-circle mr-1"></i>A description for this regex
                </p>
            </div>

            <!-- Message Field, Status and Type -->
            @foreach([
                ['field' => 'msgcol', 'label' => 'Message Field:', 'ids' => $msgcol_ids, 'names' => $msgcol_names, 'help' => 'Which field in the message to apply the black/white list to.'],
                ['field' => 'status', 'label' => 'Status:', 'ids' => $status_ids, 'names' => $status_names, 'help' => 'Only active regexes are applied during the release process.'],
                ['field' => 'optype', 'label' => 'Type:', 'ids' => $optype_ids, 'names' => $optype_names, 'help' => 'Black will exclude all messages for a group which match this regex. White will include only those which match.'],
            ] as $radioGroup)
                <div class="mb-6">
                    <x-label>
                        {{ $radioGroup['label'] }}
                    </x-label>
                    <div class="bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-lg p-4">
                        @foreach($radioGroup['ids'] as $i => $id)
                            <div class="flex items-center {{ $loop->last ? '' : 'mb-3' }}">
                                <input type="radio"
                                       name="{{ $radioGroup['field'] }}"
                                       id="{{ $radioGroup['field'] }}{{ $id }}"
                                       value="{{ $id }}"
                                       class="w-4 h-4 text-primary-600 dark:text-primary-400 border-gray-300 dark:border-gray-600 focus:ring-primary-500"
                                       @checked(($regex->{$radioGroup['field']} ?? 1) == $id)>
                                <label for="{{ $radioGroup['field'] }}{{ $id }}" class="ml-3 text-sm text-gray-700 dark:text-gray-300">
                                    {{ $radioGroup['names'][$i] }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        <i class="fas fa-info-circle mr-1"></i>{{ $radioGroup['help'] }}
                    </p>
                </div>
            @endforeach
        </form>

        <!-- Footer -->
        <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-700">
            <div class="flex justify-between">
                <x-button-link href="{{ url('/admin/binaryblacklist-list') }}" variant="muted" icon="fas fa-times">Cancel</x-button-link>
                <x-button type="submit" form="blacklistForm" variant="success" icon="fas fa-save">Save Changes</x-button>
            </div>
        </div>
    </x-admin.card>
</div>

{{-- Scripts moved to resources/js/csp-safe.js --}}
@endsection

