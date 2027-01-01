@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-edit">
            <x-slot:actions>
                <x-button-link href="{{ route('admin.console-list') }}" variant="secondary" icon="fas fa-arrow-left">
                    Back to List
                </x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Edit Form -->
        <div class="p-6">
            <x-admin.form-errors />

            <form method="POST" action="{{ url('admin/console-edit?id=' . $con['id']) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="action" value="submit">
                <input type="hidden" name="id" value="{{ $con['id'] }}">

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
                                     value="{{ $con['title'] ?? '' }}"
                                     required />
                        </div>

                        <!-- Platform -->
                        <div>
                            <x-label for="platform">
                                Platform
                            </x-label>
                            <x-input id="platform"
                                     name="platform"
                                     value="{{ $con['platform'] ?? '' }}" />
                        </div>

                        <!-- Publisher -->
                        <div>
                            <x-label for="publisher">
                                Publisher
                            </x-label>
                            <x-input id="publisher"
                                     name="publisher"
                                     value="{{ $con['publisher'] ?? '' }}" />
                        </div>

                        <!-- Release Date -->
                        <div>
                            <x-label for="releasedate">
                                Release Date
                            </x-label>
                            <x-input type="date"
                                     id="releasedate"
                                     name="releasedate"
                                     value="{{ isset($con['releasedate']) && $con['releasedate'] ? date('Y-m-d', strtotime($con['releasedate'])) : '' }}" />
                        </div>

                        <!-- ASIN -->
                        <div>
                            <x-label for="asin">
                                ASIN
                            </x-label>
                            <x-input id="asin"
                                     name="asin"
                                     value="{{ $con['asin'] ?? '' }}" />
                        </div>

                        <!-- URL -->
                        <div>
                            <x-label for="url">
                                Source URL
                            </x-label>
                            <x-input type="url"
                                     id="url"
                                     name="url"
                                     value="{{ $con['url'] ?? '' }}" />
                            @if(!empty($con['url']))
                                <a href="{{ $con['url'] }}" target="_blank" rel="noopener noreferrer" class="text-sm text-primary-600 dark:text-primary-400 hover:underline mt-1 inline-block">
                                    <i class="fas fa-external-link-alt mr-1"></i>View Source<span class="sr-only"> (opens in a new tab)</span>
                                </a>
                            @endif
                        </div>

                        <!-- ESRB Rating -->
                        <div>
                            <x-label for="esrb">
                                ESRB Rating
                            </x-label>
                            <x-select id="esrb"
                                      name="esrb">
                                <option value="">Select Rating</option>
                                <option value="EC" @selected(isset($con['esrb']) && $con['esrb'] == 'EC')>EC - Early Childhood</option>
                                <option value="E" @selected(isset($con['esrb']) && $con['esrb'] == 'E')>E - Everyone</option>
                                <option value="E10+" @selected(isset($con['esrb']) && $con['esrb'] == 'E10+')>E10+ - Everyone 10+</option>
                                <option value="T" @selected(isset($con['esrb']) && $con['esrb'] == 'T')>T - Teen</option>
                                <option value="M" @selected(isset($con['esrb']) && $con['esrb'] == 'M')>M - Mature</option>
                                <option value="AO" @selected(isset($con['esrb']) && $con['esrb'] == 'AO')>AO - Adults Only</option>
                                <option value="RP" @selected(isset($con['esrb']) && $con['esrb'] == 'RP')>RP - Rating Pending</option>
                                @foreach (['PEGI 3', 'PEGI 7', 'PEGI 12', 'PEGI 16', 'PEGI 18'] as $pegiRating)
                                    <option value="{{ $pegiRating }}" @selected(isset($con['esrb']) && $con['esrb'] == $pegiRating)>{{ $pegiRating }}</option>
                                @endforeach
                            </x-select>
                        </div>

                        <!-- Sales Rank -->
                        <div>
                            <x-label for="salesrank">
                                Sales Rank
                            </x-label>
                            <x-input type="number"
                                     id="salesrank"
                                     name="salesrank"
                                     value="{{ $con['salesrank'] ?? '' }}" />
                        </div>

                        <!-- Genre -->
                        <div>
                            <x-label for="genre">
                                Genre
                            </x-label>
                            <x-select id="genre"
                                      name="genre">
                                <option value="">Select Genre</option>
                                @foreach($genres as $genre)
                                    <option value="{{ $genre->id }}" @selected(isset($con['genres_id']) && $con['genres_id'] == $genre->id)>
                                        {{ $genre->title }}
                                    </option>
                                @endforeach
                            </x-select>
                        </div>
                    </div>

                    <!-- Right Column -->
                    <div class="space-y-6">
                        <!-- Current Cover -->
                        <div>
                            <x-label>
                                Current Cover
                            </x-label>
                            <div class="border border-gray-300 dark:border-gray-600 rounded-lg p-4 bg-gray-50 dark:bg-gray-900">
                                @php($consoleCover = getImageAssetUrl('console', (string) $con['id']))
                                @if($consoleCover)
                                    <img src="{{ $consoleCover }}"
                                         alt="{{ $con['title'] }}"
                                         class="max-w-full h-auto mx-auto rounded shadow-lg img-max-h-400">
                                @else
                                    <div class="flex flex-col items-center justify-center py-12 text-gray-400 dark:text-gray-500">
                                        <i class="fas fa-gamepad text-6xl mb-3"></i>
                                        <p>No cover image available</p>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Upload New Cover -->
                        <x-admin.cover-upload />

                        <!-- Console Info -->
                        <div class="bg-gray-50 dark:bg-gray-900 rounded-lg p-4">
                            <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-3">Console Information</h3>
                            <dl class="space-y-2 text-sm">
                                <div class="flex justify-between">
                                    <dt class="text-gray-500 dark:text-gray-400">ID:</dt>
                                    <dd class="text-gray-900 dark:text-gray-200 font-mono">{{ $con['id'] }}</dd>
                                </div>
                                @if(isset($con['created_at']))
                                <div class="flex justify-between">
                                    <dt class="text-gray-500 dark:text-gray-400">Created:</dt>
                                    <dd class="text-gray-900 dark:text-gray-200">{{ $con['created_at'] }}</dd>
                                </div>
                                @endif
                                @if(isset($con['updated_at']))
                                <div class="flex justify-between">
                                    <dt class="text-gray-500 dark:text-gray-400">Updated:</dt>
                                    <dd class="text-gray-900 dark:text-gray-200">{{ $con['updated_at'] }}</dd>
                                </div>
                                @endif
                            </dl>
                        </div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="mt-6 flex items-center justify-between border-t border-gray-200 dark:border-gray-700 pt-6">
                    <x-button-link href="{{ route('admin.console-list') }}" variant="secondary" icon="fas fa-times">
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

{{-- Scripts moved to resources/js/csp-safe.js --}}
@endsection
