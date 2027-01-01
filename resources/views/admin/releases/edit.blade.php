@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <div class="mb-6">
        <h1 class="text-3xl font-bold text-gray-800 dark:text-gray-100">Edit Release</h1>
        <nav class="text-sm text-gray-600 dark:text-gray-400 mt-2">
            <a href="{{ route('admin.index') }}" class="hover:text-primary-600">Dashboard</a>
            <i class="fas fa-chevron-right mx-2 text-xs"></i>
            <a href="{{ route('admin.release-list') }}" class="hover:text-primary-600">Releases</a>
            <i class="fas fa-chevron-right mx-2 text-xs"></i>
            <span>Edit</span>
        </nav>
    </div>

    @if($errors->any())
        <div class="bg-red-100 dark:bg-red-900/20 border border-red-400 dark:border-red-900 text-red-700 dark:text-red-300 px-4 py-3 rounded mb-4">
            <i class="fas fa-exclamation-circle mr-2"></i>Please correct the errors below and try again.
        </div>
    @endif

    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6">
        <form action="{{ route('admin.release-edit') }}" method="POST">
            @csrf
            <input type="hidden" name="action" value="submit">
            <input type="hidden" name="id" value="{{ $release->id ?? $release['id'] ?? '' }}">
            <input type="hidden" name="guid" value="{{ $release->guid ?? $release['guid'] ?? '' }}">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Release Name -->
                <div class="md:col-span-2">
                    <x-form.group label="Release Name" for="name">
                        <x-input type="text"
                                 id="name"
                                 name="name"
                                 :value="old('name', $release->name ?? $release['name'] ?? '')" />
                        @error('name')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- Search Name -->
                <div class="md:col-span-2">
                    <x-form.group label="Search Name" for="searchname">
                        <x-input type="text"
                                 id="searchname"
                                 name="searchname"
                                 :value="old('searchname', $release->searchname ?? $release['searchname'] ?? '')" />
                        @error('searchname')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- From Name -->
                <div class="md:col-span-2">
                    <x-form.group label="From Name" for="fromname">
                        <x-input type="text"
                                 id="fromname"
                                 name="fromname"
                                 :value="old('fromname', $release->fromname ?? $release['fromname'] ?? '')" />
                        @error('fromname')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- Category -->
                <div>
                    <x-form.group label="Category" for="category">
                        <x-select id="category" name="category">
                            @foreach($catlist as $catId => $catTitle)
                                <option value="{{ $catId }}" @selected(old('category', $release->categories_id ?? $release['categories_id'] ?? '') == $catId)>
                                    {{ $catTitle }}
                                </option>
                            @endforeach
                        </x-select>
                        @error('category')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- Total Parts -->
                <div>
                    <x-form.group label="Total Parts" for="totalpart">
                        <x-input type="number"
                                 id="totalpart"
                                 name="totalpart"
                                 :value="old('totalpart', $release->totalpart ?? $release['totalpart'] ?? 0)" />
                        @error('totalpart')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- Grabs -->
                <div>
                    <x-form.group label="Grabs" for="grabs">
                        <x-input type="number"
                                 id="grabs"
                                 name="grabs"
                                 :value="old('grabs', $release->grabs ?? $release['grabs'] ?? 0)" />
                        @error('grabs')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- Size (in bytes) -->
                <div>
                    <x-form.group label="Size (bytes)" for="size">
                        <x-input type="number"
                                 id="size"
                                 name="size"
                                 :value="old('size', $release->size ?? $release['size'] ?? 0)" />
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                            Current: {{ number_format(($release->size ?? $release['size'] ?? 0) / 1073741824, 2) }} GB
                        </p>
                        @error('size')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- Post Date -->
                <div>
                    <x-form.group label="Post Date" for="postdate">
                        <x-input type="datetime-local"
                                 id="postdate"
                                 name="postdate"
                                 :value="old('postdate', isset($release->postdate) || isset($release['postdate']) ? date('Y-m-d\TH:i', strtotime($release->postdate ?? $release['postdate'])) : '')" />
                        @error('postdate')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- Add Date -->
                <div>
                    <x-form.group label="Add Date" for="adddate">
                        <x-input type="datetime-local"
                                 id="adddate"
                                 name="adddate"
                                 :value="old('adddate', isset($release->adddate) || isset($release['adddate']) ? date('Y-m-d\TH:i', strtotime($release->adddate ?? $release['adddate'])) : '')" />
                        @error('adddate')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- Video ID -->
                <div>
                    <x-form.group label="Video ID" for="videos_id">
                        <x-input type="number"
                                 id="videos_id"
                                 name="videos_id"
                                 :value="old('videos_id', $release->videos_id ?? $release['videos_id'] ?? 0)" />
                        @error('videos_id')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- TV Episode ID -->
                <div>
                    <x-form.group label="TV Episode ID" for="tv_episodes_id">
                        <x-input type="number"
                                 id="tv_episodes_id"
                                 name="tv_episodes_id"
                                 :value="old('tv_episodes_id', $release->tv_episodes_id ?? $release['tv_episodes_id'] ?? 0)" />
                        @error('tv_episodes_id')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- IMDB ID -->
                <div>
                    <x-form.group label="IMDB ID" for="imdbid">
                        <x-input type="text"
                                 id="imdbid"
                                 name="imdbid"
                                 :value="old('imdbid', $release->imdbid ?? $release['imdbid'] ?? '')"
                                 placeholder="e.g., 0133093" />
                        @error('imdbid')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>

                <!-- AniDB ID -->
                <div>
                    <x-form.group label="AniDB ID" for="anidbid">
                        <x-input type="number"
                                 id="anidbid"
                                 name="anidbid"
                                 :value="old('anidbid', $release->anidbid ?? $release['anidbid'] ?? 0)" />
                        @error('anidbid')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </x-form.group>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="mt-6 flex gap-3">
                <x-button type="submit" icon="fas fa-save">Save Changes</x-button>
                <x-button-link href="{{ route('admin.release-list') }}" variant="muted" icon="fas fa-times">Cancel</x-button-link>
                <x-button-link href="{{ url('/details/' . ($release->guid ?? $release['guid'] ?? '')) }}" variant="success" icon="fas fa-eye">View Release</x-button-link>
            </div>
        </form>
    </div>

    <!-- Additional Info -->
    <div class="bg-gray-50 dark:bg-gray-900 rounded-lg p-4 mt-6">
        <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-200 mb-3">Release Information</h3>
        <dl class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
            <div>
                <dt class="font-medium text-gray-600 dark:text-gray-400">GUID</dt>
                <dd class="text-gray-900 dark:text-gray-100 font-mono text-xs mt-1">{{ $release->guid ?? $release['guid'] ?? 'N/A' }}</dd>
            </div>
            <div>
                <dt class="font-medium text-gray-600 dark:text-gray-400">Group</dt>
                <dd class="text-gray-900 dark:text-gray-100 mt-1">{{ $release->group_name ?? $release['group_name'] ?? 'N/A' }}</dd>
            </div>
            @if(!empty($release->fromname ?? $release['fromname'] ?? ''))
                <div>
                    <dt class="font-medium text-gray-600 dark:text-gray-400">Posted By</dt>
                    <dd class="text-gray-900 dark:text-gray-100 mt-1">
                        <span class="inline-flex items-center px-2 py-1 rounded bg-indigo-100 dark:bg-indigo-900 text-indigo-800 dark:text-indigo-200 font-mono text-xs">
                            <i class="fas fa-user mr-1"></i>{{ $release->fromname ?? $release['fromname'] }}
                        </span>
                    </dd>
                </div>
            @endif
            <div>
                <dt class="font-medium text-gray-600 dark:text-gray-400">Password Status</dt>
                <dd class="text-gray-900 dark:text-gray-100 mt-1">
                    @if(($release->passwordstatus ?? $release['passwordstatus'] ?? 0) == 0)
                        <span class="text-green-600 dark:text-green-400"><i class="fas fa-check-circle"></i> None</span>
                    @elseif(($release->passwordstatus ?? $release['passwordstatus'] ?? 0) == 1)
                        <span class="text-red-600 dark:text-red-400"><i class="fas fa-lock"></i> Passworded</span>
                    @else
                        <span class="text-yellow-600 dark:text-yellow-400"><i class="fas fa-question-circle"></i> Unknown</span>
                    @endif
                </dd>
            </div>
        </dl>
    </div>
</div>
@endsection

