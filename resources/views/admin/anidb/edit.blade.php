@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-edit">
            <x-slot:actions>
                <x-button-link href="{{ route('admin.anidb-list') }}" variant="secondary" icon="fas fa-arrow-left">
                    Back to List
                </x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Edit Form -->
        <div class="p-6">
            <x-admin.form-errors />

            <form method="POST" action="{{ url('admin/anidb-edit/' . $anime->anidbid) }}">
                @csrf
                <input type="hidden" name="action" value="submit">
                <input type="hidden" name="anidbid" value="{{ $anime->anidbid }}">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Left Column -->
                    <div class="space-y-6">
                        <!-- Title -->
                        <div>
                            <x-label for="title">
                                Title <span class="text-red-500">*</span>
                            </x-label>
                            <x-input id="title"
                                     name="title"
                                     value="{{ $anime->title ?? '' }}"
                                     required />
                        </div>

                        <!-- Type -->
                        <div>
                            <x-label for="type">
                                Type
                            </x-label>
                            <x-input id="type"
                                     name="type"
                                     value="{{ $anime->type ?? '' }}" />
                        </div>

                        <!-- Start Date -->
                        <div>
                            <x-label for="startdate">
                                Start Date
                            </x-label>
                            <x-input id="startdate"
                                     name="startdate"
                                     value="{{ $anime->startdate ?? '' }}"
                                     placeholder="YYYY-MM-DD" />
                        </div>

                        <!-- End Date -->
                        <div>
                            <x-label for="enddate">
                                End Date
                            </x-label>
                            <x-input id="enddate"
                                     name="enddate"
                                     value="{{ $anime->enddate ?? '' }}"
                                     placeholder="YYYY-MM-DD" />
                        </div>

                        <!-- Rating -->
                        <div>
                            <x-label for="rating">
                                Rating
                            </x-label>
                            <x-input id="rating"
                                     name="rating"
                                     value="{{ $anime->rating ?? '' }}" />
                            @if(!empty($anime->rating))
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Display: {{ number_format($anime->rating / 100, 1) }} / 10
                                </p>
                            @endif
                        </div>

                        <!-- Related -->
                        <div>
                            <x-label for="related">
                                Related
                            </x-label>
                            <x-textarea id="related"
                                        name="related"
                                        rows="3"
                                        class="w-full">{{ $anime->related ?? '' }}</x-textarea>
                        </div>

                        <!-- Similar -->
                        <div>
                            <x-label for="similar">
                                Similar
                            </x-label>
                            <x-textarea id="similar"
                                        name="similar"
                                        rows="3"
                                        class="w-full">{{ $anime->similar ?? '' }}</x-textarea>
                        </div>
                    </div>

                    <!-- Right Column -->
                    <div class="space-y-6">
                        <!-- Cover Image -->
                        <div>
                            <x-label>
                                Cover Image
                            </x-label>
                            <div class="border border-gray-300 dark:border-gray-600 rounded-lg p-4 bg-gray-50 dark:bg-gray-900">
                                @php
                                    $coverUrl = $anime->anidbid > 0 ? getImageAssetUrl('anime', $anime->anidbid . '-cover', null, [(string) $anime->anidbid]) : null;
                                @endphp
                                @if($coverUrl)
                                    <img src="{{ $coverUrl }}"
                                         alt="{{ $anime->title }}"
                                         class="max-w-full h-auto mx-auto rounded shadow-lg max-h-[400px]">
                                @else
                                    <div class="flex flex-col items-center justify-center py-12 text-gray-400 dark:text-gray-500">
                                        <i class="fas fa-dragon text-6xl mb-3"></i>
                                        <p>No cover image available</p>
                                        <p class="text-xs mt-2">Cover will be downloaded from AniList when data is populated</p>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- External Links -->
                        @php
                            $anilistId = $anime->anilist_id ?? null;
                            $malId = $anime->mal_id ?? null;
                        @endphp
                        @if(!empty($anilistId) || !empty($malId))
                            <div class="mt-4">
                                <x-label>
                                    External Links
                                </x-label>
                                <div class="flex flex-wrap gap-2">
                                    @if(!empty($anilistId))
                                        <a href="{{ $site['dereferrer_link'] ?? '' }}https://anilist.co/anime/{{ $anilistId }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-3 py-2 bg-primary-100 text-primary-800 rounded-lg hover:bg-primary-200 transition text-sm">
                                            <i class="fas fa-external-link-alt mr-2"></i> AniList<span class="sr-only"> (opens in a new tab)</span>
                                        </a>
                                    @endif
                                    @if(!empty($malId))
                                        <a href="{{ $site['dereferrer_link'] ?? '' }}https://myanimelist.net/anime/{{ $malId }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-3 py-2 bg-yellow-100 text-yellow-800 rounded-lg hover:bg-yellow-200 transition text-sm">
                                            <i class="fas fa-external-link-alt mr-2"></i> MyAnimeList<span class="sr-only"> (opens in a new tab)</span>
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endif

                        <!-- Description -->
                        <div>
                            <x-label for="description">
                                Description
                            </x-label>
                            <x-textarea id="description"
                                        name="description"
                                        rows="8"
                                        class="w-full">{{ $anime->description ?? '' }}</x-textarea>
                        </div>

                        <!-- Creators -->
                        <div>
                            <x-label for="creators">
                                Creators
                            </x-label>
                            <x-textarea id="creators"
                                        name="creators"
                                        rows="3"
                                        class="w-full">{{ $anime->creators ?? '' }}</x-textarea>
                        </div>

                        <!-- Categories -->
                        <div>
                            <x-label for="categories">
                                Categories
                            </x-label>
                            <x-textarea id="categories"
                                        name="categories"
                                        rows="3"
                                        class="w-full">{{ $anime->categories ?? '' }}</x-textarea>
                        </div>

                        <!-- Characters -->
                        <div>
                            <x-label for="characters">
                                Characters
                            </x-label>
                            <x-textarea id="characters"
                                        name="characters"
                                        rows="3"
                                        class="w-full">{{ $anime->characters ?? '' }}</x-textarea>
                        </div>
                    </div>
                </div>

                <!-- Episode Information -->
                <div class="mt-6 grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label for="epnos" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Episode Numbers
                        </label>
                        <textarea id="epnos"
                                  name="epnos"
                                  rows="4"
                                  class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-md focus:ring-primary-500 focus:border-primary-500">{{ $anime->epnos ?? '' }}</textarea>
                    </div>

                    <div>
                        <label for="airdates" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Air Dates
                        </label>
                        <textarea id="airdates"
                                  name="airdates"
                                  rows="4"
                                  class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-md focus:ring-primary-500 focus:border-primary-500">{{ $anime->airdates ?? '' }}</textarea>
                    </div>

                    <div>
                        <label for="episodetitles" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Episode Titles
                        </label>
                        <textarea id="episodetitles"
                                  name="episodetitles"
                                  rows="4"
                                  class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-md focus:ring-primary-500 focus:border-primary-500">{{ $anime->episodetitles ?? '' }}</textarea>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="mt-6 flex items-center justify-between border-t border-gray-200 dark:border-gray-700 pt-6">
                    <x-button-link href="{{ route('admin.anidb-list') }}" variant="secondary" icon="fas fa-times">
                        Cancel
                    </x-button-link>
                    <x-button type="submit" icon="fas fa-save">
                        Save Changes
                    </x-button>
                </div>
            </form>
        </div>
    </x-admin.card>
</div>
@endsection
