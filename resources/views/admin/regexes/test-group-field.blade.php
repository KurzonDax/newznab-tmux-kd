{{-- Group field of the regex test tools; reads the page's $group. --}}
<x-label for="group">
    Group: <span class="text-red-500">*</span>
</x-label>
@error('group')
    <p class="text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
@enderror
<x-input type="text"
         id="group"
         name="group"
         :value="is_scalar(old('group', $group)) ? old('group', $group) : ''"
         placeholder="alt.binaries.teevee"
         required />
<p class="mt-2 text-sm text-gray-500">
    Enter a newsgroup name to test against
</p>
