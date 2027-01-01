{{-- Cover upload field shared by the admin edit pages (books, console). --}}
<div>
    <x-label for="cover">
        Upload New Cover
    </x-label>
    <div class="border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg p-4">
        <input type="file"
               id="cover"
               name="cover"
               accept="image/*"
               class="w-full text-sm text-gray-500 dark:text-gray-400
                      file:mr-4 file:py-2 file:px-4
                      file:rounded-md file:border-0
                      file:text-sm file:font-semibold
                      file:bg-primary-50 file:text-primary-700
                      hover:file:bg-primary-100
                      dark:file:bg-primary-900 dark:file:text-primary-200">
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
            PNG, JPG, GIF up to 10MB
        </p>
    </div>
</div>
