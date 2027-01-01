{{--
    Regex list page shared by the category, collection and release naming regex lists.
    Takes $slug (the URL prefix, e.g. category_regexes), $deleteAction, $icon, $defaultTitle,
    $blurb (HtmlString), $withCategory and $withTestLink; reads the page's $regex and $group.
--}}
<div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title ?? $defaultTitle" :icon="$icon">
            <x-slot:actions>
                <x-button-link href="{{ url('/admin/'.$slug.'-edit') }}" icon="fas fa-plus">Add New Regex</x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.info-alert>
            {{ $blurb }}
        </x-admin.info-alert>

        <!-- Messages -->
        <div id="message" class="px-6"></div>

        <!-- Search Form -->
        <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900 border-b border-gray-200">
            <form name="groupsearch" action="" method="get" class="max-w-md">
                @csrf
                <x-label for="group">Search by Group:</x-label>
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-search text-gray-400"></i>
                        </div>
                        <x-input id="group"
                                 type="text"
                                 name="group"
                                 :value="$group"
                                 class="pl-10"
                                 placeholder="Search a group..." />
                    </div>
                    <x-button type="submit">Search</x-button>
                </div>
            </form>
        </div>

        <!-- Table -->
        @if($regex && count($regex) > 0)
            <!-- Pagination Top -->
            @if(method_exists($regex, 'links'))
                <div class="px-6 py-3 border-b border-gray-200 dark:border-gray-700">
                    {{ $regex->onEachSide(5)->links() }}
                </div>
            @endif

            <x-admin.data-table>
                <x-slot:head>
                    <x-admin.th align="center" class="w-20">ID</x-admin.th>
                    <x-admin.th>Group</x-admin.th>
                    <x-admin.th>Description</x-admin.th>
                    <x-admin.th>Regex</x-admin.th>
                    <x-admin.th align="center" class="w-24">Ordinal</x-admin.th>
                    <x-admin.th align="center" class="w-24">Status</x-admin.th>
                    @if($withCategory)
                        <x-admin.th align="center" class="w-28">Category</x-admin.th>
                    @endif
                    <x-admin.th align="center" class="w-28">Actions</x-admin.th>
                </x-slot:head>
                        @foreach($regex as $row)
                            <tr id="row-{{ $row->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                <td class="px-6 py-4 whitespace-nowrap text-center text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $row->id }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <code class="text-gray-800 dark:text-gray-100 px-2 py-1 rounded text-xs font-medium">{{ $row->group_regex }}</code>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400">
                                    <span class="inline-block max-w-[200px] truncate" title="{{ $row->description }}">
                                        {{ $row->description }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-sm">
                                    <div class="max-w-[200px] wrap-break-word">
                                        <code class="bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200 px-2 py-1 rounded text-xs break-all" title="{{ regex_display_value($row->regex) }}">
                                            {{ regex_display_value($row->regex) }}
                                        </code>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center text-sm text-gray-900 dark:text-gray-100">{{ $row->ordinal }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-center">
                                    @if($row->status == 1)
                                        <x-admin.badge tone="green">
                                            <i class="fas fa-check-circle mr-1"></i>Active
                                        </x-admin.badge>
                                    @else
                                        <x-admin.badge tone="red">
                                            <i class="fas fa-times-circle mr-1"></i>Disabled
                                        </x-admin.badge>
                                    @endif
                                </td>
                                @if($withCategory)
                                    <td class="px-6 py-4 whitespace-nowrap text-center">
                                        <x-admin.badge tone="gray">
                                            <i class="fas fa-folder-open mr-1"></i>{{ $row->categories_id }}
                                        </x-admin.badge>
                                    </td>
                                @endif
                                <td class="px-6 py-4 whitespace-nowrap text-center text-sm font-medium">
                                    <div class="flex gap-2 justify-center">
                                        <a href="{{ url('/admin/'.$slug.'-edit?id=' . $row->id) }}"
                                           class="text-primary-600 dark:text-primary-400 hover:text-primary-900 dark:hover:text-primary-300"
                                           title="Edit this regex">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <x-admin.row-delete :action="$deleteAction"
                                                            :row-id="$row->id"
                                                            question="Are you sure you want to delete this regex?"
                                                            deleted-message="Regex deleted"
                                                            title="Delete this regex" />
                                    </div>
                                </td>
                            </tr>
                        @endforeach
            </x-admin.data-table>

            <x-admin.pagination :paginator="$regex" />
        @else
            <x-admin.empty-state icon="fas fa-exclamation-triangle" title="No regex patterns found" message="Try a different search term or add a new regex.">
                <x-button-link href="{{ url('/admin/'.$slug.'-edit') }}" icon="fas fa-plus">Add New Regex</x-button-link>
            </x-admin.empty-state>
        @endif

        <!-- Footer -->
        <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
            <div class="flex justify-between items-center">
                <span class="text-sm text-gray-600 dark:text-gray-400">
                    @if($regex && method_exists($regex, 'total'))
                        Total entries: {{ $regex->total() }}
                    @elseif($regex)
                        Total entries: {{ count($regex) }}
                    @else
                        No entries
                    @endif
                </span>
                @if($withTestLink)
                    <div class="flex gap-2">
                        <a href="{{ url('/admin/'.$slug.'-test') }}" class="px-4 py-2 bg-purple-600 dark:bg-purple-700 text-white rounded-lg hover:bg-purple-700 dark:hover:bg-purple-800 text-sm">
                            <i class="fas fa-flask mr-2"></i>Test Regex
                        </a>
                        <x-button-link href="{{ url('/admin/'.$slug.'-edit') }}" icon="fas fa-plus">Add New Regex</x-button-link>
                    </div>
                @else
                    <x-button-link href="{{ url('/admin/'.$slug.'-edit') }}" icon="fas fa-plus">Add New Regex</x-button-link>
                @endif
            </div>
        </div>
    </x-admin.card>
</div>
