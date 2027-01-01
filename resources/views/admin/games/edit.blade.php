@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-gamepad" />

        <!-- Edit Game Form -->
        <x-admin.form-errors />

        <form method="POST" action="{{ url('admin/game-edit') }}" enctype="multipart/form-data" class="p-6">
            @csrf
            <input type="hidden" name="id" value="{{ $game['id'] }}">
            <input type="hidden" name="action" value="submit">

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Left Column -->
                <div class="space-y-6">
                    <!-- Title -->
                    <div>
                        <x-label for="title">
                            Title <span class="text-red-500">*</span>
                        </x-label>
                        <x-input id="title"
                                 name="title"
                                 value="{{ $game['title'] ?? '' }}"
                                 required />
                    </div>

                    <!-- Publisher -->
                    <div>
                        <x-label for="publisher">
                            Publisher
                        </x-label>
                        <x-input id="publisher"
                                 name="publisher"
                                 value="{{ $game['publisher'] ?? '' }}" />
                    </div>

                    <!-- ASIN -->
                    <div>
                        <x-label for="asin">
                            ASIN
                        </x-label>
                        <x-input id="asin"
                                 name="asin"
                                 value="{{ $game['asin'] ?? '' }}" />
                    </div>

                    <!-- URL -->
                    <div>
                        <x-label for="url">
                            URL
                        </x-label>
                        <x-input type="url"
                                 id="url"
                                 name="url"
                                 value="{{ $game['url'] ?? '' }}" />
                    </div>

                    <!-- Trailer URL -->
                    <div>
                        <x-label for="trailerurl">
                            Trailer URL
                        </x-label>
                        <x-input type="url"
                                 id="trailerurl"
                                 name="trailerurl"
                                 value="{{ $game['trailerurl'] ?? '' }}" />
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
                                            @selected((isset($game['genre_id']) && $game['genre_id'] == $genreItem['id']))>
                                        {{ $genreItem['title'] }}
                                    </option>
                                @endforeach
                            @endif
                        </x-select>
                    </div>

                    <!-- ESRB Rating -->
                    <div>
                        <x-label for="esrb">
                            ESRB Rating
                        </x-label>
                        <x-select id="esrb"
                                  name="esrb">
                            <option value="">-- Select Rating --</option>
                            <option value="eC - Early Childhood" @selected((isset($game['esrb']) && $game['esrb'] == 'eC - Early Childhood'))>eC - Early Childhood</option>
                            <option value="E - Everyone" @selected((isset($game['esrb']) && $game['esrb'] == 'E - Everyone'))>E - Everyone</option>
                            <option value="E10+ - Everyone 10+" @selected((isset($game['esrb']) && $game['esrb'] == 'E10+ - Everyone 10+'))>E10+ - Everyone 10+</option>
                            <option value="T - Teen" @selected((isset($game['esrb']) && $game['esrb'] == 'T - Teen'))>T - Teen</option>
                            <option value="M - Mature" @selected((isset($game['esrb']) && $game['esrb'] == 'M - Mature'))>M - Mature</option>
                            <option value="AO - Adults Only" @selected((isset($game['esrb']) && $game['esrb'] == 'AO - Adults Only'))>AO - Adults Only</option>
                            <option value="RP - Rating Pending" @selected((isset($game['esrb']) && $game['esrb'] == 'RP - Rating Pending'))>RP - Rating Pending</option>
                        </x-select>
                    </div>

                    <!-- Release Date -->
                    <div>
                        <x-label for="releasedate">
                            Release Date
                        </x-label>
                        <x-input type="date"
                                 id="releasedate"
                                 name="releasedate"
                                 value="{{ !empty($game['releasedate']) ? date('Y-m-d', $game['releasedate']) : '' }}" />
                    </div>

                    <x-admin.cover-image type="games"
                                         :id="$game['id']"
                                         :has-cover="!empty($game['cover']) && $game['cover'] == 1"
                                         alt="Game Cover" />
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="mt-8 flex gap-3 border-t border-gray-200 pt-6">
                <x-button type="submit" icon="fas fa-save">
                    Save Changes
                </x-button>
                <x-button-link href="{{ route('admin.game-list') }}" variant="secondary" icon="fas fa-arrow-left">
                    Back to Game List
                </x-button-link>
            </div>
        </form>
    </x-admin.card>
</div>
@endsection
