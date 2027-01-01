@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-film" />

        <!-- Info Alert -->
        <x-admin.info-alert>
            <p class="mb-2">
                Enter an IMDB ID (numeric only, without the 'tt' prefix) to add movie information to the database.
            </p>
            <p class="text-xs text-primary-600 dark:text-primary-400">
                Example: For <code class="px-1 bg-primary-100 dark:bg-primary-800 rounded">https://www.imdb.com/title/tt0111161/</code>, enter <code class="px-1 bg-primary-100 dark:bg-primary-800 rounded">0111161</code>
            </p>
        </x-admin.info-alert>

        <!-- Add Movie Form -->
        <form method="GET" action="{{ url('admin/movie-add') }}" class="p-6">
            <div class="max-w-2xl">
                <div class="mb-6">
                    <x-label for="id">
                        IMDB ID <span class="text-red-500">*</span>
                    </x-label>
                    <div class="flex gap-2">
                        <div class="relative flex-1">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <span class="text-gray-500 dark:text-gray-400 font-mono">tt</span>
                            </div>
                            <x-input id="id"
                                     name="id"
                                     required
                                     pattern="[0-9]+"
                                     placeholder="0111161"
                                     class="pl-10"
                                     value="" />
                        </div>
                        <x-button type="submit" icon="fas fa-plus" class="whitespace-nowrap">
                            Add Movie
                        </x-button>
                    </div>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        Enter only the numeric part of the IMDB ID (without 'tt' prefix)
                    </p>
                </div>

                <div class="mt-6 p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                    <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">
                        <i class="fas fa-lightbulb-o mr-1"></i>How it works:
                    </h3>
                    <ul class="text-sm text-gray-600 dark:text-gray-400 space-y-1 list-disc list-inside">
                        <li>The system will fetch movie information from TMDB (The Movie Database)</li>
                        <li>Movie details, posters, and backdrops will be automatically downloaded</li>
                        <li>Associated releases will be linked to the movie information</li>
                    </ul>
                </div>

                <div class="mt-6 flex gap-3">
                    <x-button-link href="{{ url('admin/movie-list') }}" variant="secondary" icon="fas fa-arrow-left">
                        Back to Movie List
                    </x-button-link>
                </div>
            </div>
        </form>
    </x-admin.card>
</div>
@endsection

