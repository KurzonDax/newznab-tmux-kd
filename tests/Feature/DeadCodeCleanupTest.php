<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * What the dead-code cleanup (issues #1056 and #1057) left live: the buttons still render each
 * remaining size, the script loader maps exactly the components a page mounts, the retired
 * addresses answer 404 or 405 while their neighbours still route, and the configuration keys
 * something reads are still set.
 */
final class DeadCodeCleanupTest extends TestCase
{
    public function test_section_a_buttons_render_each_remaining_size_as_before_and_no_longer_name_the_unused_one(): void
    {
        // section 12: the HTML each remaining size rendered before icon-sm left the two components
        $base = 'inline-flex items-center justify-center gap-2 rounded-lg border font-semibold transition-colors duration-150 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900';
        $primary = 'border-accent-surface bg-accent-surface text-accent-on hover:bg-primary-800 dark:border-accent-surface-dark dark:bg-accent-surface-dark dark:hover:bg-primary-400 dark:text-accent-on-dark';
        foreach ([
            'sm' => 'ui-control ui-control-sm px-3 py-1.5 text-xs',
            'md' => 'ui-control ui-control-md px-4 py-2 text-sm',
            'lg' => 'ui-control ui-control-md px-6 py-3 text-base',
            'icon' => 'ui-control ui-control-md ui-control-icon h-9 w-9 p-0 text-sm',
        ] as $size => $sized) {
            $this->assertSame(
                '<button type="button" class="'.$base.' disabled:cursor-not-allowed disabled:opacity-60 '.$sized.' '.$primary."\">\n        Go\n</button>\n",
                Blade::render('<x-button size="'.$size.'">Go</x-button>'),
                'x-button '.$size,
            );
            $this->assertSame(
                '<a class="'.$base.' '.$sized.' '.$primary."\" href=\"/x\">\n        Go\n</a>\n",
                Blade::render('<x-button-link size="'.$size.'" href="/x">Go</x-button-link>'),
                'x-button-link '.$size,
            );
        }
    }

    public function test_section_b_script_loader_maps_exactly_the_components_a_page_mounts(): void
    {
        // B2, together with sections 1 and 2
        $expected = [
            'accountPage', 'accountRss', 'searchFeed', 'searchFilters', 'watchlistPicker', 'watchlistPage', 'adminSubmenu', 'passwordToggle',
            'nfoModal', 'mediainfoModal', 'contentToggle', 'blacklistSweep', 'settingsCard', 'posterIdentityBlacklist', 'posterSweepStatus',
            'adminReleaseReports', 'adminReleaseList', 'recoveredReleases', 'showAddForm', 'copyToClipboard', 'tvReleases', 'homeShelves',
            'checkboxMenu', 'yearMenu', 'tvShows', 'tvSearch', 'tvEpisodeList', 'tvReleaseDetails', 'movieFilm', 'movieReleaseDetails',
            'tvFilesDialog', 'tvImageDialog', 'tvListenDialog', 'loginMode', 'passkeyLogin', 'passkeyManage', 'adminUserPasskeys',
            'adminDashboard', 'adminGroups', 'adminUserEdit', 'adminUserList', 'adminDeletedUsers', 'richTextEditor', 'verifyUser',
            // #1057: the regex and blacklist deletes, the admin cover placeholder and the invitations select-all
            'adminRowDelete', 'imageFallback', 'adminInvitations',
            // #1167: the Adult admin's Delete confirmation
            'releaseDeleteDialog',
        ];
        $loader = $this->source('resources/js/alpine/lazy-loader.js');
        $this->assertSame(1, preg_match('/const lazyComponentMap = \{\n(.*?)\n\};/s', $loader, $map));
        preg_match_all('/^\s*\'([^\']+)\'\s*:\s*\(\)\s*=>\s*import\(/m', $map[1], $entries);
        $keys = $entries[1];
        $this->assertSame(substr_count($map[1], 'import('), count($keys));
        $this->assertSame($keys, array_values(array_unique($keys)));
        $this->assertEqualsCanonicalizing($expected, $keys);

        $views = '';
        foreach (File::allFiles(resource_path('views')) as $file) {
            $views .= $file->getContents()."\n";
        }
        foreach ($keys as $key) {
            $this->assertMatchesRegularExpression('/x-data\s*=\s*["\']?\s*'.preg_quote($key, '/').'(?![\w])/', $views, $key.' has no x-data root');
        }
    }

    public function test_section_f_routes_nothing_generates_are_gone_and_their_neighbours_stay(): void
    {
        // F1 and F2: the router has no route for the method and address (the request answers 404 or 405)
        foreach ([
            ['GET', '/myshows'], ['GET', '/myshows/browse'], ['GET', '/profile'], ['POST', '/profile'], ['GET', '/profileedit'], ['GET', '/profile_delete'],
            ['GET', '/resetpassword'], ['GET', '/admin/site-edit'], ['POST', '/admin/site-edit'], ['GET', '/admin/tmux-edit'], ['POST', '/admin/tmux-edit'],
            ['POST', '/2faVerify'], ['POST', '/profile-security/disable-2fa'], ['GET', '/ajax_profile'], ['GET', '/release-report/reasons'],
            ['GET', '/release-report/check'], ['GET', '/api/search/autocomplete'], ['GET', '/api/search/assist'], ['GET', '/api/release/abc/filelist'],
            ['GET', '/invitations/stats'], ['GET', '/admin/api/system-metrics/current'], ['GET', '/admin/api/system-metrics/historical'],
            ['GET', '/admin/api/user-activity/minutes'], ['GET', '/admin/api/user-activity/recent'],
        ] as [$method, $address]) {
            try {
                $route = Route::getRoutes()->match(Request::create($address, $method));
            } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
                continue;
            }
            // an address under /api/ falls to the external API's own catch-all, which answers 404
            $this->assertTrue($route->isFallback, $method.' '.$address.' still reaches the route '.$route->uri());
            $this->json($method, $address)->assertNotFound();
        }
        foreach ([
            'myshows', 'myshows.browse', 'profile', 'profileedit', 'profile_delete', 'resetpassword', '2faVerify', 'profile.security.disable2fa', 'ajax_profile',
            'release-report.reasons', 'release-report.check', 'api.search.autocomplete', 'api.search.assist', 'api.filelist', 'invitations.stats',
            'admin.api.metrics.current', 'admin.api.metrics.historical', 'admin.api.user-activity.minutes', 'admin.api.user-activity.recent',
        ] as $name) {
            $this->assertFalse(Route::has($name), $name);
        }
        // the kept neighbours
        foreach ([
            'account', 'watchlist', 'tv.releases', 'browse', 'forgottenpassword', 'password.request', 'password.reset', 'password.update', '2fa.verify', '2fa.post',
            'profileedit.generate2faSecret', 'profileedit.enable2fa', 'profileedit.disable2fa', 'profileedit.cancel2fa', 'profile.update-view', 'profile.update-theme',
            'release-report.store', 'api.search.suggest', 'release.files', 'invitations.index', 'invitations.destroy', 'admin.api.dashboard-data',
            'admin.settings.index', 'admin.comments-list', 'admin.comments-delete', 'content', 'btcpay',
        ] as $name) {
            $this->assertTrue(Route::has($name), $name);
        }
    }

    public function test_section_f_configuration_keys_nothing_reads_are_unset_and_the_read_ones_stay(): void
    {
        // F4 and F5
        foreach ([
            'nntmux.items_per_cover_page', 'nntmux.crc_token', 'nntmux.nzb_import_folder', 'nntmux_settings.delete_passworded_releases',
            'nntmux_settings.delete_possible_passworded_releases', 'nntmux_settings.extract_using_rarinfo', 'nntmux_settings.ffprobe_path',
            'nntmux_settings.lame_path', 'nntmux_api.anidb_api_key', 'irc_settings.username', 'status-probes.nntp',
            'settings', 'manticoresearch', 'elasticsearch', 'lodash', 'top', 'timezone', 'user-verification',
        ] as $key) {
            $this->assertNull(config($key), $key);
        }
        foreach (['irc_settings.scrape_irc_username', 'status-probes.disk', 'search.drivers.manticore'] as $key) {
            $this->assertNotNull(config($key), $key);
        }
    }

    private function source(string $path): string
    {
        $source = file_get_contents(base_path($path));
        $this->assertIsString($source, $path);

        return $source;
    }
}
