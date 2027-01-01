@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-edit" />

        <!-- Edit Movie Form -->
        <form method="POST" action="{{ url('admin/movie-edit') }}" enctype="multipart/form-data" class="p-6">
            @csrf
            <input type="hidden" name="action" value="submit">
            <input type="hidden" name="id" value="{{ $movie['imdbid'] ?? $movie->imdbid ?? '' }}">

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Left Column - Movie Images -->
                <div class="space-y-6">
                    <!-- Cover Image -->
                    <div>
                        <x-label>
                            Cover Image
                        </x-label>
                        <div class="border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg p-4">
                            @php
                                $imdbid = $movie['imdbid'] ?? $movie->imdbid ?? '';
                                $coverUrl = getImageAssetUrl('movies', $imdbid . '-cover');
                            @endphp
                            @if($coverUrl)
                                <img src="{{ $coverUrl }}"
                                     alt="Movie Cover"
                                     class="w-full h-auto rounded-lg mb-3">
                            @else
                                <div class="flex flex-col items-center justify-center py-8 text-gray-400">
                                    <i class="fas fa-image text-5xl mb-2"></i>
                                    <p class="text-sm">No cover image</p>
                                </div>
                            @endif
                            <input type="file"
                                   name="cover"
                                   accept="image/*"
                                   class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                            <p class="mt-2 text-xs text-gray-500">Upload a new cover image (JPG/PNG)</p>
                        </div>
                    </div>

                    <!-- Backdrop Image -->
                    <div>
                        <x-label>
                            Backdrop Image
                        </x-label>
                        <div class="border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg p-4">
                            @php($backdropUrl = getImageAssetUrl('movies', $imdbid . '-backdrop'))
                            @if($backdropUrl)
                                <img src="{{ $backdropUrl }}"
                                     alt="Movie Backdrop"
                                     class="w-full h-auto rounded-lg mb-3">
                            @else
                                <div class="flex flex-col items-center justify-center py-8 text-gray-400">
                                    <i class="fas fa-image text-5xl mb-2"></i>
                                    <p class="text-sm">No backdrop image</p>
                                </div>
                            @endif
                            <input type="file"
                                   name="backdrop"
                                   accept="image/*"
                                   class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                            <p class="mt-2 text-xs text-gray-500">Upload a new backdrop image (JPG/PNG)</p>
                        </div>
                    </div>
                </div>

                <!-- Right Column - Movie Details -->
                <div class="lg:col-span-2 space-y-6">
                    <!-- IMDB ID (Read-only) -->
                    <div>
                        <x-label for="imdbid">
                            IMDB ID
                        </x-label>
                        <div class="flex gap-2">
                            <input type="text"
                                   id="imdbid"
                                   value="{{ $movie['imdbid'] ?? $movie->imdbid ?? '' }}"
                                   readonly
                                   class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-gray-100 dark:bg-gray-700 dark:text-gray-300">
                            <x-button-link href="{{ $site['dereferrer_link'] }}https://www.imdb.com/title/tt{{ $movie['imdbid'] ?? $movie->imdbid ?? '' }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               variant="warning"
                               icon="fas fa-external-link">
                                View on IMDB<span class="sr-only"> (opens in a new tab)</span>
                            </x-button-link>
                        </div>
                    </div>

                    <!-- Title -->
                    <div>
                        <x-label for="title">
                            Title <span class="text-red-500">*</span>
                        </x-label>
                        <x-input id="title"
                                 name="title"
                                 value="{{ $movie['title'] ?? $movie->title ?? '' }}"
                                 required />
                    </div>

                    <!-- Tagline -->
                    <div>
                        <x-label for="tagline">
                            Tagline
                        </x-label>
                        <x-input id="tagline"
                                 name="tagline"
                                 value="{{ $movie['tagline'] ?? $movie->tagline ?? '' }}" />
                    </div>

                    <!-- Year and Rating -->
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <x-label for="year">
                                Year
                            </x-label>
                            <x-input type="number"
                                     id="year"
                                     name="year"
                                     value="{{ $movie['year'] ?? $movie->year ?? '' }}"
                                     min="1800"
                                     max="2100" />
                        </div>
                        <div>
                            <x-label for="rating">
                                Rating
                            </x-label>
                            <x-input id="rating"
                                     name="rating"
                                     value="{{ $movie['rating'] ?? $movie->rating ?? '' }}"
                                     placeholder="e.g., 8.5" />
                        </div>
                    </div>

                    <!-- Genre -->
                    <div>
                        <x-label for="genre">
                            Genre
                        </x-label>
                        <x-input id="genre"
                                 name="genre"
                                 value="{{ $movie['genre'] ?? $movie->genre ?? '' }}"
                                 placeholder="e.g., Action, Drama, Comedy" />
                    </div>

                    <!-- Director -->
                    <div>
                        <x-label for="director">
                            Director
                        </x-label>
                        <x-input id="director"
                                 name="director"
                                 value="{{ $movie['director'] ?? $movie->director ?? '' }}" />
                    </div>

                    <!-- Actors -->
                    <div>
                        <x-label for="actors">
                            Actors
                        </x-label>
                        <x-input id="actors"
                                 name="actors"
                                 value="{{ $movie['actors'] ?? $movie->actors ?? '' }}"
                                 placeholder="Comma-separated list of actors" />
                    </div>

                    <!-- Language -->
                    <div>
                        <x-label for="language">
                            Language
                        </x-label>
                        <x-input id="language"
                                 name="language"
                                 value="{{ $movie['language'] ?? $movie->language ?? '' }}"
                                 placeholder="e.g., English" />
                    </div>

                    <!-- Plot -->
                    <div>
                        <x-label for="plot">
                            Plot
                        </x-label>
                        <x-textarea id="plot"
                                    name="plot"
                                    rows="6"
                                    class="w-full">{{ $movie['plot'] ?? $movie->plot ?? '' }}</x-textarea>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex gap-3 pt-4 border-t border-gray-200">
                        <x-button type="submit" icon="fas fa-save">Save Changes</x-button>
                        <x-button-link href="{{ url('admin/movie-list') }}" variant="secondary" icon="fas fa-times">Cancel</x-button-link>
                        <x-button-link href="{{ url('admin/movie-edit?id=' . ($movie['imdbid'] ?? $movie->imdbid ?? '') . '&update=1') }}"
                           variant="success"
                           class="ml-auto"
                           icon="fas fa-refresh"
                           data-confirm="This will fetch and update movie data from TMDB. Continue?">
                            Update from TMDB
                        </x-button-link>
                    </div>
                </div>
            </div>
        </form>
    </x-admin.card>
</div>
@endsection
