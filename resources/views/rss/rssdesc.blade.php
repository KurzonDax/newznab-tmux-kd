@extends('layouts.main')

@section('content')
<div class="surface-panel rounded-xl shadow-sm mb-6">
    <div class="surface-panel-alt px-6 py-4 border-b rounded-t-lg">
        <h3 class="text-2xl font-bold text-gray-900 dark:text-gray-100 flex items-center">
            <i class="fa fa-rss mr-2 text-primary-500 dark:text-primary-400"></i>{{ $title }}
        </h3>
    </div>
    <div class="p-6">
        <p class="text-lg text-gray-700 dark:text-gray-300 mb-6 dark:text-gray-300">
            Here you can find RSS feeds for various categories and content types. These feeds provide either descriptions or
            direct NZB downloads based on your preferences.
        </p>
        <p class="text-sm text-gray-600 dark:text-gray-400 mb-6">
            RSS feed URLs require <code class="px-1 bg-(--surface-panel-alt) dark:bg-(--surface-card-dark) rounded text-xs">api_token</code> for access by feed readers or other non-browser clients. Token errors return JSON with matching HTTP statuses:
            400 for a missing token, 401 for invalid or unverified tokens, 403 for suspended accounts, and 429 for request limits.
        </p>

        @auth
            <div class="surface-panel-alt rounded-lg p-6 mb-6 border">
                <h4 class="text-lg font-semibold mb-3 text-gray-900 dark:text-gray-100 dark:text-white flex items-center">
                    <i class="fa fa-key mr-2 text-gray-600 dark:text-gray-400"></i>Your API Token
                </h4>
                <div class="flex rounded-md shadow-sm" x-data="copyToClipboard">
                    <input type="text" class="flex-1 rounded-l-md border-gray-300 dark:border-gray-600 font-mono text-sm focus:border-primary-500 focus:ring-primary-500 dark:bg-(--surface-panel-alt-dark) dark:border-gray-500 dark:text-white" value="api_token={{ auth()->user()->api_token }}" readonly id="apiTokenInput">
                    <button class="inline-flex items-center px-4 py-2 border border-l-0 border-gray-300 dark:border-gray-600 rounded-r-md bg-(--surface-card) dark:bg-(--surface-panel-alt-dark) text-gray-700 dark:text-gray-200 hover:bg-(--public-surface-hover) dark:hover:bg-(--public-surface-hover-dark) focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 dark:border-gray-500" type="button" @click="copy('apiTokenInput')" title="Copy to clipboard">
                        <i class="fa" :class="copied ? 'fa-check' : 'fa-copy'"></i>
                    </button>
                </div>
            </div>
        @endauth

        <h4 class="text-lg font-semibold mb-3 text-gray-900 dark:text-gray-100 dark:text-white flex items-center">
            <i class="fa fa-cog mr-2 text-gray-600 dark:text-gray-400"></i>RSS Configuration Options
        </h4>
        <div class="overflow-x-auto mb-6">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-(--surface-panel-alt) dark:bg-(--surface-body-dark) dark:bg-(--surface-panel-alt-dark)">
                    <tr>
                        <th scope="col" class="w-1/5 px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-300">Parameter</th>
                        <th scope="col" class="w-1/2 px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-300">Description</th>
                        <th scope="col" class="w-3/10 px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-300">Example</th>
                    </tr>
                </thead>
                <tbody class="bg-(--surface-card) dark:bg-(--surface-card-dark) divide-y divide-gray-200 dark:bg-(--surface-card-dark) dark:divide-gray-700">
                    @foreach([
                        ['api_token', 'Add this to your feed URL to allow NZB downloads without logging in', '&api_token=' . (auth()->user()->api_token ?? 'YOUR_TOKEN')],
                        ['del=1', 'Remove NZB from your cart after download', '&del=1'],
                        ['dl=1', 'Change the default link to download an NZB', '&dl=1'],
                        ['num=50', 'Change the number of results returned (default: 25, max: 100)', '&num=50'],
                        ['airdate=20', 'Return TV shows only aired in the last x days (default: all)', '&airdate=20'],
                    ] as [$parameter, $description, $example])
                    <tr class="hover:bg-(--public-surface-hover) dark:bg-(--surface-body-dark) dark:hover:bg-(--public-surface-hover-dark)">
                        <td class="px-6 py-4"><code class="px-2 py-1 bg-(--surface-panel-alt) dark:bg-(--surface-card-dark) rounded text-sm text-red-600 dark:bg-(--surface-panel-alt-dark) dark:text-red-400">{{ $parameter }}</code></td>
                        <td class="px-6 py-4 text-gray-700 dark:text-gray-300">{{ $description }}</td>
                        <td class="px-6 py-4"><code class="px-2 py-1 bg-(--surface-panel-alt) dark:bg-(--surface-card-dark) rounded text-sm text-red-600 dark:bg-(--surface-panel-alt-dark) dark:text-red-400">{{ $example }}</code></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="surface-panel-alt border rounded-lg p-4 mb-4 text-gray-700 dark:text-gray-300">
            <i class="fa fa-info-circle mr-2"></i>
            Most NZB clients which support NZB RSS feeds will appreciate the full URL, with download link and your user token.
            The feeds include additional attributes to help provide better filtering in your NZB client, such as size, group,
            and categorization.
        </div>

        <div class="surface-panel-alt border rounded-lg p-4 mb-6 text-gray-700 dark:text-gray-300">
            <i class="fa fa-lightbulb mr-2 text-primary-500"></i>
            <strong>Pro Tip:</strong> If you want to chain multiple categories together or do more advanced searching, use the
            <a href="{{ url('/apihelp') }}" class="underline hover:text-primary-700 dark:hover:text-primary-300 text-primary-600 dark:text-primary-400">API</a>, which returns its data in an RSS-compatible format.
        </div>

        <h4 class="text-lg font-semibold mt-6 mb-3 text-gray-900 dark:text-gray-100 dark:text-white flex items-center">
            <i class="fa fa-list mr-2 text-gray-600 dark:text-gray-400"></i>Available Feeds
        </h4>

        <!-- General Feeds -->
        <div class="surface-panel rounded-lg border shadow-sm mb-6">
            <div class="surface-panel-alt px-6 py-4 border-b">
                <h5 class="text-lg font-semibold text-gray-900 dark:text-gray-100 flex items-center">
                    <i class="fa fa-globe mr-2 text-primary-600 dark:text-primary-400"></i>General Feeds
                </h5>
            </div>
            <div class="divide-y divide-gray-200 dark:divide-gray-700">
                @include('rss.feed-card', ['icon' => 'fa fa-rss mr-2 text-primary-500 dark:text-primary-400', 'title' => 'Full Site Feed', 'url' => url('/rss/full-feed?dl=1&api_token=' . (auth()->user()->api_token ?? '')), 'inputId' => 'fullFeedUrl', 'note' => 'You can define limit and num parameters, which will decide how many items to show and what offset to use (default values: limit 100 and offset 0).'])

                @include('rss.feed-card', ['icon' => 'fa fa-shopping-basket mr-2 text-primary-500 dark:text-primary-400', 'title' => 'My Cart Feed', 'url' => url('/rss/cart?dl=1&api_token=' . (auth()->user()->api_token ?? '') . '&del=1'), 'inputId' => 'cartFeedUrl'])

                @include('rss.feed-card', ['icon' => 'fa fa-tv mr-2 text-green-600 dark:text-green-400', 'title' => 'My Shows Feed', 'url' => url('/rss/myshows?dl=1&api_token=' . (auth()->user()->api_token ?? '') . '&del=1'), 'inputId' => 'myShowsFeedUrl'])

                @include('rss.feed-card', ['icon' => 'fa fa-film mr-2 text-red-600 dark:text-red-400', 'title' => 'My Movies Feed', 'url' => url('/rss/mymovies?dl=1&api_token=' . (auth()->user()->api_token ?? '') . '&del=1'), 'inputId' => 'myMoviesFeedUrl'])
            </div>
        </div>

        <!-- Trending Feeds -->
        <div class="surface-panel rounded-lg border shadow-sm mb-6">
            <div class="surface-panel-alt px-6 py-4 border-b">
                <h5 class="text-lg font-semibold text-gray-900 dark:text-gray-100 flex items-center">
                    <i class="fa fa-fire mr-2 text-primary-600 dark:text-primary-400"></i>Trending Feeds
                </h5>
                <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">Most downloaded content in the last 48 hours (updated hourly)</p>
            </div>
            <div class="divide-y divide-gray-200 dark:divide-gray-700">
                @include('rss.feed-card', ['icon' => 'fa fa-film mr-2 text-primary-600 dark:text-primary-400', 'title' => 'Trending Movies', 'url' => url('/rss/trending-movies?dl=1&api_token=' . (auth()->user()->api_token ?? '')), 'inputId' => 'trendingMoviesFeedUrl'])
                @include('rss.feed-card', ['icon' => 'fa fa-tv mr-2 text-primary-600 dark:text-primary-400', 'title' => 'Trending TV Shows', 'url' => url('/rss/trending-shows?dl=1&api_token=' . (auth()->user()->api_token ?? '')), 'inputId' => 'trendingShowsFeedUrl'])
            </div>
        </div>

        <!-- Category Feeds -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="surface-panel rounded-lg border shadow-sm">
                <div class="surface-panel-alt px-6 py-4 border-b">
                    <h5 class="text-lg font-semibold text-gray-900 dark:text-gray-100 flex items-center">
                        <i class="fa fa-folder mr-2 text-primary-600 dark:text-primary-400"></i>Parent Categories
                    </h5>
                </div>
                <div class="divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($parentcategorylist ?? [] as $category)
                        @include('rss.feed-card', ['icon' => 'fa fa-folder-open mr-2 text-yellow-600 dark:text-yellow-400', 'title' => $category['title'], 'url' => url('/rss/category?id=' . $category['id'] . '&dl=1&api_token=' . (auth()->user()->api_token ?? '')), 'inputId' => 'parentCat' . $category['id'] . 'Url'])
                    @empty
                        <div class="p-4 text-center text-gray-500 dark:text-gray-400">
                            <i class="fa fa-folder-open text-2xl mb-2"></i>
                            <p>No parent categories available</p>
                        </div>
                    @endforelse
                </div>
            </div>

            <div class="surface-panel rounded-lg border shadow-sm">
                <div class="surface-panel-alt px-6 py-4 border-b">
                    <h5 class="text-lg font-semibold text-gray-900 dark:text-gray-100 flex items-center">
                        <i class="fa fa-folder-open mr-2 text-primary-600 dark:text-primary-400"></i>Sub Categories
                    </h5>
                </div>
                <div class="divide-y divide-gray-200 dark:divide-gray-700 max-h-[500px] overflow-y-auto">
                    @forelse($categorylist ?? [] as $category)
                        @if(!empty($category['title']))
                            @include('rss.feed-card', ['icon' => 'fa fa-tag mr-2 text-primary-500 dark:text-primary-400', 'title' => $category['title'], 'url' => url('/rss/category?id=' . $category['id'] . '&dl=1&api_token=' . (auth()->user()->api_token ?? '')), 'inputId' => 'subCat' . $category['id'] . 'Url'])
                        @endif
                    @empty
                        <div class="p-4 text-center text-gray-500 dark:text-gray-400">
                            <i class="fa fa-tags text-2xl mb-2"></i>
                            <p>No sub categories available</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Copy to clipboard functionality moved to csp-safe.js --}}
@endsection

