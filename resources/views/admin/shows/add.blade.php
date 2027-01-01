@extends('layouts.admin')

@php
    $configJson = json_encode([
        'source' => old('source', 'tvdb'),
        'externalId' => old('external_id', ''),
        'type' => (string) old('type', '0'),
        'lookupUrl' => route('admin.show-add.lookup'),
        'csrfToken' => csrf_token(),
    ], JSON_THROW_ON_ERROR);
@endphp

@section('content')
<div class="space-y-6" x-data="showAddForm" data-config="{{ $configJson }}">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-tv">
            <x-slot:actions>
                <x-button-link href="{{ url('admin/show-list') }}"
                   variant="secondary"
                   icon="fas fa-arrow-left">
                    Back to TV Shows List
                </x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        @if($errors->any())
            <div class="mx-6 mt-4">
                <x-admin.form-errors />
            </div>
        @endif

        <!-- Info Alert -->
        <div class="px-6 py-4 bg-primary-50 dark:bg-primary-900 border-b border-primary-100 dark:border-primary-800">
            <div class="flex">
                <i class="fas fa-info-circle text-primary-500 text-xl mr-3 mt-0.5"></i>
                <div class="text-sm text-primary-700 dark:text-primary-300 space-y-1">
                    <p>Add a TV show to the database by entering any supported external identifier. The matching provider will be queried to fetch title, summary, poster and cross-reference IDs.</p>
                    <ul class="list-disc list-inside text-xs text-primary-600 dark:text-primary-400">
                        <li><strong>TVDB</strong> &mdash; numeric series id (e.g. <code>81189</code>)</li>
                        <li><strong>TVMaze</strong> &mdash; numeric show id (e.g. <code>169</code>)</li>
                        <li><strong>TMDB</strong> &mdash; numeric tv id (e.g. <code>1396</code>)</li>
                        <li><strong>Trakt</strong> &mdash; numeric or slug id (e.g. <code>1388</code> or <code>breaking-bad</code>)</li>
                        <li><strong>IMDB</strong> &mdash; <code>tt0903747</code> or just <code>0903747</code> (tries TMDB → Trakt → TVMaze)</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Add Form -->
        <form method="POST" action="{{ route('admin.show-add') }}" class="p-6">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div class="md:col-span-3">
                    <x-label for="source">
                        Source <span class="text-red-500">*</span>
                    </x-label>
                    <x-select id="source" name="source" x-model="source" required>
                        @foreach($sources as $s)
                            <option value="{{ $s }}" @selected(old('source', 'tvdb') === $s)>{{ strtoupper($s) }}</option>
                        @endforeach
                    </x-select>
                </div>

                <div class="md:col-span-5">
                    <x-label for="external_id">
                        External ID <span class="text-red-500">*</span>
                    </x-label>
                    <x-input id="external_id" name="external_id" x-model="externalId" required
                             x-bind:placeholder="placeholder" />
                </div>

                <div class="md:col-span-2">
                    <x-label for="type">Type</x-label>
                    <x-select id="type" name="type" x-model="type">
                        <option value="0">TV</option>
                        <option value="2">Anime</option>
                    </x-select>
                </div>

                <div class="md:col-span-2 flex gap-2">
                    <button type="button"
                            @click="preview"
                            x-bind:class="buttonClasses"
                            x-bind:disabled="loading">
                        <i class="fas fa-search mr-1"></i><span x-text="buttonLabel"></span>
                    </button>
                </div>
            </div>

            <!-- Preview Block -->
            <div x-show="hasPreview"
                 x-cloak
                 class="mt-6 p-4 bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-lg">
                <div class="flex gap-4">
                    <template x-if="hasPoster">
                        <img x-bind:src="posterUrl" x-bind:alt="title ? title + ' poster' : 'Show poster'" class="w-32 h-auto rounded shadow" />
                    </template>
                    <div class="flex-1">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100" x-text="title"></h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">
                            <span x-text="started"></span>
                            <template x-if="hasPublisher">
                                <span>&nbsp;&middot;&nbsp;<span x-text="publisher"></span></span>
                            </template>
                        </p>
                        <p class="text-sm text-gray-700 dark:text-gray-300 mb-3" x-text="summary"></p>
                        <div class="flex flex-wrap gap-2 text-xs">
                            <template x-for="entry in idEntries" x-bind:key="entry.label">
                                <span class="px-2 py-0.5 bg-primary-100 dark:bg-primary-800 text-primary-800 dark:text-primary-100 rounded">
                                    <span x-text="entry.label"></span>: <span x-text="entry.value"></span>
                                </span>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <div x-show="hasError"
                 x-cloak
                 class="mt-4 p-3 bg-red-50 dark:bg-red-900 border border-red-200 dark:border-red-700 rounded-lg text-sm text-red-700 dark:text-red-200"
                 x-text="previewError"></div>

            <div class="mt-6 flex gap-3">
                <x-button type="submit" icon="fas fa-plus">Add TV Show</x-button>
                <x-button-link href="{{ url('admin/show-list') }}" variant="secondary" icon="fas fa-times">Cancel</x-button-link>
            </div>
        </form>
    </x-admin.card>
</div>
@endsection

