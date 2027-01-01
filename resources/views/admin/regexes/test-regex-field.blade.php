{{-- Regex field of the regex test tools; reads the page's $regex. --}}
<div class="mb-6">
    <x-label for="regex">
        Regex: <span class="text-red-500">*</span>
    </x-label>
    @error('regex')
        <p class="text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
    @enderror
    <x-textarea id="regex"
                name="regex"
                class="w-full font-mono text-sm"
                rows="4"
                required
                placeholder="/^(?P<name>.*?)([\. ]S\d{1,3}[\. ]?E\d{1,3})/i">{{ is_string(old('regex', $regex)) ? old('regex', $regex) : '' }}</x-textarea>
    <p class="mt-2 text-sm text-gray-500">
        Enter the regex pattern to test. Include delimiters and flags.
    </p>
</div>
