{{--
    Regex edit page shared by the category, collection and release naming regex editors.
    Takes $slug (the URL prefix, e.g. category_regexes), $defaultTitle, $regexHelp,
    $descriptionExample, $activeProcess and $withCategory; reads the page's $regex, $error,
    $status_ids and $status_names, plus $category_ids and $category_names when $withCategory.
--}}
<div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title ?? $defaultTitle" icon="fas fa-edit">
            <x-slot:actions>
                <x-button-link href="{{ url('/admin/'.$slug.'-list') }}" variant="muted" icon="fas fa-arrow-left">
                    Back to List
                </x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Form -->
        <form action="{{ url('/admin/'.$slug.'-edit?action=submit') }}" method="POST" id="regexForm" class="px-6 py-6">
            @csrf
            <input type="hidden" name="id" value="{{ $regex->id ?? '' }}"/>

            <!-- Error Message -->
            @if($error)
                <div class="mb-6 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg">
                    <div class="flex">
                        <i class="fas fa-exclamation-triangle text-red-500 dark:text-red-400 mr-3"></i>
                        <p class="text-red-800 dark:text-red-300">{{ $error }}</p>
                    </div>
                </div>
            @endif

            <!-- Group -->
            <div class="mb-6">
                <x-label for="group_regex">
                    Group: <span class="text-red-500">*</span>
                </x-label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i class="fas fa-users text-gray-400"></i>
                    </div>
                    <x-input type="text"
                             id="group_regex"
                             name="group_regex"
                             class="pl-10"
                             :value="$regex->group_regex ?? ''"
                             required />
                </div>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    Regex to match against a group or multiple groups. Delimiters are already added, and PCRE_CASELESS is added after for case insensitivity.<br>
                    Example of matching a single group: <code class="bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200 px-2 py-1 rounded">alt\.binaries\.example</code><br>
                    Example of matching multiple groups: <code class="bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200 px-2 py-1 rounded">alt\.binaries.*</code>
                </p>
            </div>

            <!-- Regex -->
            <div class="mb-6">
                <x-label for="regex">
                    Regex: <span class="text-red-500">*</span>
                </x-label>
                <div class="relative">
                    <div class="absolute top-3 left-3 pointer-events-none">
                        <i class="fas fa-code text-gray-400"></i>
                    </div>
                    <x-textarea id="regex"
                                name="regex"
                                class="w-full pl-10 font-mono text-sm"
                                rows="4"
                                required>{{ regex_display_value($regex->regex ?? '') }}</x-textarea>
                </div>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    {{ $regexHelp }}<br>
                    The regex delimiters are not added, you MUST add them. See <a href="http://php.net/manual/en/regexp.reference.delimiters" target="_blank" rel="noopener noreferrer" class="text-primary-600 dark:text-primary-400 hover:text-primary-800 dark:hover:text-primary-300">this<span class="sr-only"> (opens in a new tab)</span></a> page.<br>
                    To make the regex case insensitive, add <code class="bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200 px-2 py-1 rounded">i</code> after the last delimiter.
                </p>
            </div>

            <!-- Description -->
            <div class="mb-6">
                <x-label for="description">
                    Description:
                </x-label>
                <div class="relative">
                    <div class="absolute top-3 left-3 pointer-events-none">
                        <i class="fas fa-align-left text-gray-400"></i>
                    </div>
                    <x-textarea id="description"
                                name="description"
                                class="w-full pl-10"
                                rows="3">{{ $regex->description ?? '' }}</x-textarea>
                </div>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    Description for this regex. You can include an example {{ $descriptionExample }} this regex would match on.
                </p>
            </div>

            <!-- Ordinal -->
            <div class="mb-6">
                <x-label for="ordinal">
                    Ordinal: <span class="text-red-500">*</span>
                </x-label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i class="fas fa-sort-numeric-asc text-gray-400"></i>
                    </div>
                    <x-input type="number"
                             id="ordinal"
                             name="ordinal"
                             class="pl-10"
                             :value="$regex->ordinal ?? 0"
                             min="0"
                             required />
                </div>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    The order to run this regex in. Must be a number, 0 or higher.<br>
                    If multiple regex have the same ordinal, MySQL will randomly sort them.
                </p>
            </div>

            <!-- Active Status -->
            <div class="mb-6">
                <x-label>
                    Active:
                </x-label>
                <div class="bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-lg p-4">
                    @foreach($status_ids as $k => $id)
                        <div class="flex items-center {{ $loop->last ? '' : 'mb-3' }}">
                            <input type="radio"
                                   name="status"
                                   id="status{{ $id }}"
                                   value="{{ $id }}"
                                   class="w-4 h-4 text-primary-600 dark:text-primary-400 border-gray-300 dark:border-gray-600 focus:ring-primary-500"
                                   @checked(($regex->status ?? 1) == $id)>
                            <label for="status{{ $id }}" class="ml-3 text-sm text-gray-700 dark:text-gray-300">
                                {{ $status_names[$k] }}
                            </label>
                        </div>
                    @endforeach
                </div>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    Only active regex are used during the {{ $activeProcess }} process.
                </p>
            </div>

            @if($withCategory)
                <!-- Category -->
                <div class="mb-6">
                    <x-label for="categories_id">
                        Category: <span class="text-red-500">*</span>
                    </x-label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-folder-open text-gray-400"></i>
                        </div>
                        <x-select id="categories_id"
                                  name="categories_id"
                                  class="pl-10"
                                  required>
                            @foreach($category_ids as $k => $catId)
                                <option value="{{ $catId }}" @selected(($regex->categories_id ?? '') == $catId)>
                                    {{ $category_names[$k] }}
                                </option>
                            @endforeach
                        </x-select>
                    </div>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        Select a category which releases matched to this regex will go into.
                    </p>
                </div>
            @endif
        </form>

        <!-- Footer -->
        <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
            <div class="flex justify-between">
                <x-button-link href="{{ url('/admin/'.$slug.'-list') }}" variant="muted" icon="fas fa-times">
                    Cancel
                </x-button-link>
                <x-button type="submit" form="regexForm" variant="success" icon="fas fa-save">
                    Save Changes
                </x-button>
            </div>
        </div>
    </x-admin.card>
</div>
