@php
    // Every class string below is a full literal so Tailwind's scanner finds it.
    $onRecovered = request()->routeIs('admin.recovered-releases');
    $adminMenu = [
        ['label' => 'Dashboard', 'icon' => 'fas fa-tachometer-alt', 'href' => route('admin.index')],
        ['label' => 'Users', 'icon' => 'fas fa-users', 'links' => [
            ['href' => url('/admin/user-list'), 'icon' => 'fas fa-user-friends mr-2 text-primary-400', 'label' => 'User List'],
            ['href' => url('/admin/role-list'), 'icon' => 'fas fa-user-tag mr-2 text-purple-400', 'label' => 'Roles'],
            ['href' => url('/admin/user-role-history'), 'icon' => 'fas fa-history mr-2 text-yellow-400', 'label' => 'Role History'],
            ['href' => url('/admin/promotions'), 'icon' => 'fas fa-arrow-up mr-2 text-green-400', 'label' => 'Promotions'],
            ['href' => url('/admin/deleted-users'), 'icon' => 'fas fa-user-slash mr-2 text-gray-400', 'label' => 'Deleted Users'],
            ['href' => route('admin.gdpr-requests.index'), 'icon' => 'fas fa-shield-alt mr-2 text-teal-400', 'label' => 'GDPR Requests'],
        ]],
        ['label' => 'Invitations', 'icon' => 'fas fa-envelope-open-text', 'href' => url('/admin/invitations')],
        ['label' => 'Payments', 'icon' => 'fas fa-credit-card', 'href' => url('/admin/payment-list')],
        ['label' => 'Content', 'icon' => 'fas fa-file-alt', 'links' => [
            ['href' => url('/admin/content-list'), 'icon' => 'fas fa-list mr-2 text-primary-400', 'label' => 'Content List'],
            ['href' => url('/admin/content-add'), 'icon' => 'fas fa-plus-circle mr-2 text-green-400', 'label' => 'Add Content'],
        ]],
        ['label' => 'Comments', 'icon' => 'fas fa-comments', 'href' => url('/admin/comments-list')],
        ['label' => 'Releases', 'icon' => 'fas fa-download', 'open' => $onRecovered, 'links' => [
            ['href' => url('/admin/release-list'), 'icon' => 'fas fa-list-ul mr-2 text-primary-400', 'label' => 'Release List'],
            ['href' => route('admin.recovered-releases'), 'icon' => 'fas fa-rotate-left mr-2 text-primary-400', 'label' => 'Recovered Releases', 'active' => $onRecovered],
            // Release Reports keeps its own icon classes and the space before its label.
            ['href' => url('/admin/release-reports'), 'icon' => 'fas fa-flag text-red-500 mr-1', 'label' => ' Release Reports'],
            ['href' => url('/admin/failrel-list'), 'icon' => 'fas fa-exclamation-triangle mr-2 text-red-400', 'label' => 'Failed Releases'],
            ['href' => url('/admin/category-list'), 'icon' => 'fas fa-folder-tree mr-2 text-yellow-400', 'label' => 'Categories'],
        ]],
        ['label' => 'Movies', 'icon' => 'fas fa-film', 'links' => [
            ['href' => url('/admin/movie-list'), 'icon' => 'fas fa-video mr-2 text-primary-400', 'label' => 'Movie List'],
            ['href' => url('/admin/movie-add'), 'icon' => 'fas fa-plus-circle mr-2 text-green-400', 'label' => 'Add Movie'],
        ]],
        ['label' => 'TV Shows', 'icon' => 'fas fa-tv', 'links' => [
            ['href' => url('/admin/show-list'), 'icon' => 'fas fa-list mr-2 text-primary-400', 'label' => 'TV Shows List'],
            ['href' => url('/admin/show-add'), 'icon' => 'fas fa-plus-circle mr-2 text-green-400', 'label' => 'Add TV Show'],
        ]],
        ['label' => 'AniDB', 'icon' => 'fas fa-dragon', 'links' => [
            ['href' => url('/admin/anidb-list'), 'icon' => 'fas fa-list mr-2 text-pink-400', 'label' => 'AniDB List'],
        ]],
        ['label' => 'Games', 'icon' => 'fas fa-gamepad', 'links' => [
            ['href' => url('/admin/game-list'), 'icon' => 'fas fa-dice mr-2 text-green-400', 'label' => 'Game List'],
        ]],
        ['label' => 'Console', 'icon' => 'fas fa-desktop', 'links' => [
            ['href' => url('/admin/console-list'), 'icon' => 'fas fa-list mr-2 text-purple-400', 'label' => 'Console List'],
        ]],
        ['label' => 'Music', 'icon' => 'fas fa-music', 'links' => [
            ['href' => url('/admin/music-list'), 'icon' => 'fas fa-compact-disc mr-2 text-cyan-400', 'label' => 'Music List'],
        ]],
        ['label' => 'Books', 'icon' => 'fas fa-book', 'links' => [
            ['href' => url('/admin/book-list'), 'icon' => 'fas fa-book-open mr-2 text-amber-400', 'label' => 'Book List'],
        ]],
        ['label' => 'PreDB', 'icon' => 'fas fa-database', 'href' => url('/admin/predb')],
        ['label' => 'Blacklist', 'icon' => 'fas fa-ban', 'links' => [
            ['href' => url('/admin/binaryblacklist-list'), 'icon' => 'fas fa-file-circle-xmark mr-2 text-red-400', 'label' => 'Binary Blacklist'],
        ]],
        ['label' => 'Regexes', 'icon' => 'fas fa-code', 'links' => [
            ['href' => url('/admin/category_regexes-list'), 'icon' => 'fas fa-folder mr-2 text-yellow-400', 'label' => 'Category Regexes'],
            ['href' => url('/admin/collection_regexes-list'), 'icon' => 'fas fa-layer-group mr-2 text-primary-400', 'label' => 'Collection Regexes'],
            ['href' => url('/admin/release_naming_regexes-list'), 'icon' => 'fas fa-tag mr-2 text-green-400', 'label' => 'Release Naming Regexes'],
        ]],
        ['label' => 'Groups Management', 'icon' => 'fas fa-server', 'links' => [
            ['href' => url('/admin/group-list'), 'icon' => 'fas fa-list mr-2 text-primary-400', 'label' => 'All Groups'],
            ['href' => url('/admin/group-list-active'), 'icon' => 'fas fa-check-circle mr-2 text-green-400', 'label' => 'Active Groups'],
            ['href' => url('/admin/group-list-inactive'), 'icon' => 'fas fa-pause-circle mr-2 text-gray-400', 'label' => 'Inactive Groups'],
            ['href' => url('/admin/group-bulk'), 'icon' => 'fas fa-plus-square mr-2 text-purple-400', 'label' => 'Bulk Add Groups'],
        ]],
        ['label' => 'System', 'icon' => 'fas fa-cog', 'links' => [
            ['href' => route('admin.settings.index'), 'icon' => 'fas fa-sliders mr-2 text-primary-400', 'label' => 'Settings'],
            ['href' => route('admin.registrations.index'), 'icon' => 'fas fa-user-plus mr-2 text-emerald-400', 'label' => 'Registrations'],
            ['href' => route('admin.backups.index'), 'icon' => 'fas fa-database mr-2 text-primary-400', 'label' => 'Backups'],
            ['href' => url('/admin/site-stats'), 'icon' => 'fas fa-chart-bar mr-2 text-purple-400', 'label' => 'Statistics'],
            ['href' => route('admin.status.index'), 'icon' => 'fas fa-signal mr-2 text-emerald-400', 'label' => 'Site Status'],
            ['href' => route('admin.logs.index'), 'icon' => 'fas fa-file-lines mr-2 text-amber-400', 'label' => 'Logs'],
            ['href' => url(config('horizon.path', 'horizon')), 'icon' => 'fas fa-stream mr-2 text-cyan-400', 'label' => 'Horizon'],
        ]],
    ];
@endphp
<div class="space-y-2 px-4">
    @foreach($adminMenu as $section)
        <!-- {{ $section['label'] }} -->
        @if(isset($section['href']))
            <div class="mb-4">
                <a href="{{ $section['href'] }}" class="flex items-center space-x-3 text-(--text-default) dark:text-(--text-default-dark) hover:bg-(--surface-hover) dark:hover:bg-(--surface-hover-dark) py-2 px-3 rounded transition">
                    <i class="{{ $section['icon'] }}"></i>
                    <span>{{ $section['label'] }}</span>
                </a>
            </div>
        @else
            <div class="mb-4" x-data="adminSubmenu" @if($section['open'] ?? false) x-init="open = true" @endif>
                <button type="button" @click="toggle()" class="flex items-center justify-between w-full text-left text-(--text-default) dark:text-(--text-default-dark) hover:bg-(--surface-hover) dark:hover:bg-(--surface-hover-dark) py-2 px-3 rounded transition">
                    <div class="flex items-center space-x-3">
                        <i class="{{ $section['icon'] }}"></i>
                        <span>{{ $section['label'] }}</span>
                    </div>
                    <i class="fas fa-chevron-down text-sm transform transition-transform" :class="open ? 'rotate-180' : ''"></i>
                </button>
                <div x-show="open" x-cloak class="mt-2 ml-6 space-y-1">
                    @foreach($section['links'] as $link)
                        @if(array_key_exists('active', $link))
                            <a href="{{ $link['href'] }}" @if($link['active']) aria-current="page" @endif
                                @class([
                                    'block py-2 px-3 rounded transition',
                                    'bg-primary-500/15 dark:bg-primary-500/15 text-primary-300 dark:text-primary-300' => $link['active'],
                                    'text-(--text-muted) dark:text-(--text-muted-dark) hover:text-(--text-default) dark:hover:text-(--text-default-dark) hover:bg-(--surface-hover) dark:hover:bg-(--surface-hover-dark)' => ! $link['active'],
                                ])>
                                <i class="{{ $link['icon'] }}"></i>{{ $link['label'] }}
                            </a>
                        @else
                            <a href="{{ $link['href'] }}" class="block py-2 px-3 text-(--text-muted) dark:text-(--text-muted-dark) hover:text-(--text-default) dark:hover:text-(--text-default-dark) hover:bg-(--surface-hover) dark:hover:bg-(--surface-hover-dark) rounded transition">
                                <i class="{{ $link['icon'] }}"></i>{{ $link['label'] }}
                            </a>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach

</div>
