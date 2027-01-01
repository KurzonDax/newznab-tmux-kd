@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-music" />

        <!-- Edit Music Form -->
        <x-admin.form-errors />

        <form method="POST" action="{{ url('admin/music-edit') }}" enctype="multipart/form-data" class="p-6">
            @csrf
            <input type="hidden" name="id" value="{{ $mus['id'] }}">
            <input type="hidden" name="action" value="submit">

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Left Column -->
                <div class="space-y-6">
                    <!-- Title -->
                    <div>
                        <x-label for="title">
                            Album Title <span class="text-red-500">*</span>
                        </x-label>
                        <x-input id="title"
                                 name="title"
                                 value="{{ $mus['title'] ?? '' }}"
                                 required />
                    </div>

                    <!-- Artist -->
                    <div>
                        <x-label for="artist">
                            Artist
                        </x-label>
                        <x-input id="artist"
                                 name="artist"
                                 value="{{ $mus['artist'] ?? '' }}" />
                    </div>

                    <!-- Publisher -->
                    <div>
                        <x-label for="publisher">
                            Publisher/Label
                        </x-label>
                        <x-input id="publisher"
                                 name="publisher"
                                 value="{{ $mus['publisher'] ?? '' }}" />
                    </div>

                    <!-- ASIN -->
                    <div>
                        <x-label for="asin">
                            ASIN
                        </x-label>
                        <x-input id="asin"
                                 name="asin"
                                 value="{{ $mus['asin'] ?? '' }}" />
                    </div>

                    <!-- URL -->
                    <div>
                        <x-label for="url">
                            URL
                        </x-label>
                        <x-input type="url"
                                 id="url"
                                 name="url"
                                 value="{{ $mus['url'] ?? '' }}" />
                    </div>
                </div>

                <!-- Right Column -->
                <div class="space-y-6">
                    <!-- Genre -->
                    <div>
                        <x-label for="genre">
                            Genre
                        </x-label>
                        <x-select id="genre"
                                  name="genre">
                            <option value="">-- Select Genre --</option>
                            @if(!empty($genres))
                                @foreach($genres as $genreItem)
                                    <option value="{{ $genreItem['id'] }}"
                                            @selected((isset($mus['genre_id']) && $mus['genre_id'] == $genreItem['id']))>
                                        {{ $genreItem['title'] }}
                                    </option>
                                @endforeach
                            @endif
                        </x-select>
                    </div>

                    <!-- Year -->
                    <div>
                        <x-label for="year">
                            Year
                        </x-label>
                        <x-input type="number"
                                 id="year"
                                 name="year"
                                 min="1900"
                                 max="2100"
                                 value="{{ $mus['year'] ?? '' }}" />
                    </div>

                    <!-- Release Date -->
                    <div>
                        <x-label for="releasedate">
                            Release Date
                        </x-label>
                        <x-input type="date"
                                 id="releasedate"
                                 name="releasedate"
                                 value="{{ !empty($mus['releasedate']) ? date('Y-m-d', strtotime($mus['releasedate'])) : '' }}" />
                    </div>

                    <!-- Tracks -->
                    <div>
                        <x-label for="tracks">
                            Number of Tracks
                        </x-label>
                        <x-input type="number"
                                 id="tracks"
                                 name="tracks"
                                 min="0"
                                 value="{{ $mus['tracks'] ?? '' }}" />
                    </div>

                    <!-- Sales Rank -->
                    <div>
                        <x-label for="salesrank">
                            Sales Rank
                        </x-label>
                        <x-input type="number"
                                 id="salesrank"
                                 name="salesrank"
                                 min="0"
                                 value="{{ $mus['salesrank'] ?? '' }}" />
                    </div>

                    <x-admin.cover-image type="music"
                                         :id="$mus['id']"
                                         :has-cover="!empty($mus['cover']) && $mus['cover'] == 1"
                                         alt="Album Cover" />
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="mt-8 flex gap-3 border-t border-gray-200 pt-6">
                <x-button type="submit" icon="fas fa-save">Save Changes</x-button>
                <x-button-link href="{{ route('admin.music-list') }}" variant="secondary" icon="fas fa-arrow-left">Back to Music List</x-button-link>
            </div>
        </form>
    </x-admin.card>
</div>
@endsection
