{{-- Cover image upload and cover status shared by the admin game and music edit pages. --}}
@props([
    'type',
    'id',
    'hasCover' => false,
    'alt',
])

<!-- Cover Image -->
<div>
    <x-label for="cover">
        Cover Image
    </x-label>
    @php($coverUrl = $hasCover ? getImageAssetUrl($type, (string) $id) : null)
    @if($coverUrl)
        <div class="mb-3">
            <img src="{{ $coverUrl }}"
                 alt="{{ $alt }}"
                 class="max-w-xs rounded-lg shadow-md border border-gray-300 dark:border-gray-600">
        </div>
    @endif
    <input type="file"
           id="cover"
           name="cover"
           accept="image/jpeg,image/jpg"
           class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 dark:bg-gray-700 dark:text-white">
    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
        Upload a new cover image (JPG format)
    </p>
</div>

<!-- Current Cover Status -->
<div>
    <x-label>
        Current Cover Status
    </x-label>
    @if($hasCover)
        <span class="inline-flex items-center px-3 py-1 text-sm font-semibold rounded-full bg-green-100 text-green-800">
            <i class="fas fa-check mr-2"></i> Cover Available
        </span>
    @else
        <span class="inline-flex items-center px-3 py-1 text-sm font-semibold rounded-full bg-red-100 text-red-800">
            <i class="fas fa-times mr-2"></i> No Cover
        </span>
    @endif
</div>
