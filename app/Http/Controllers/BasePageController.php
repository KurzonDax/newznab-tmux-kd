<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AudioReleaseFilters;
use App\Data\ConsoleReleaseFilters;
use App\Data\ShelfGenreYearFilters;
use App\Enums\BrowseRoot;
use App\Models\User;
use App\Services\ReleaseImageService;
use App\Services\Releases\AudioReleaseList;
use App\Services\Releases\AudioReleaseRows;
use App\Services\Releases\ConsoleReleaseList;
use App\Services\Releases\ConsoleReleaseRows;
use App\Services\Releases\HiddenCategoryGate;
use App\Services\Releases\RememberedListFilters;
use App\Support\SiteViewSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class BasePageController extends Controller
{
    /**
     * @var Collection<string, mixed>
     */
    public Collection $settings;

    public User $userdata;

    /**
     * View data array for Blade templates
     *
     * @var array<string, mixed>
     */
    protected array $viewData = [];

    /**
     * BasePageController constructor.
     *
     * @throws \Exception
     */
    public function __construct()
    {
        $this->middleware(['auth', 'web', '2fa'])->except('api', 'contact', 'showContactForm', 'btcPayCallback', 'getNzb', 'terms', 'privacyPolicy', 'capabilities', 'movie', 'apiSearch', 'tv', 'details', 'failed', 'showRssDesc', 'fullFeedRss', 'categoryFeedRss', 'cartRss', 'myMoviesRss', 'myShowsRss', 'trendingMoviesRss', 'trendingShowsRss', 'showStatusPage', 'showInvitation');

        $settings = app(SiteViewSettings::class);
        $this->settings = $settings->raw();
        $this->viewData = [
            'site' => $settings->converted(),
        ];

        // Initialize userdata property for controllers that need it
        $this->middleware(function ($request, $next) {
            if (Auth::check()) {
                $userId = Auth::id();
                $this->userdata = User::find($userId);
                if (! $this->userdata?->hasVerifiedEmail()) {
                    return $next($request);
                }

                // Category exclusions per user, cached for 5 minutes
                $this->userdata->categoryexclusions = app(HiddenCategoryGate::class)->hiddenCategoryIds((int) $userId);
            }

            return $next($request);
        });
    }

    /**
     * The category ids the user hides, as ints in a list; a user whose exclusions were never
     * loaded (an unverified user) hides none.
     *
     * @return list<int>
     */
    protected function exclusions(?User $user = null): array
    {
        return array_values(array_map('intval', (array) ($user ?? $this->userdata)->categoryexclusions));
    }

    /**
     * Whether the signed-in user has hidden this release category.
     */
    protected function hidesCategory(mixed $categoryId): bool
    {
        return in_array((int) $categoryId, (array) ($this->userdata->categoryexclusions ?? []), true);
    }

    /**
     * The category-disabled page, status 403, for a release in a hidden category.
     */
    protected function hiddenCategoryPage(int $categoryId): Response
    {
        return app(HiddenCategoryGate::class)->deniedPage($this->userdata, $categoryId);
    }

    protected function resolvePage(Request $request, string $key = 'page'): int
    {
        $page = $request->input($key, 1);
        if (! is_scalar($page)) {
            return 1;
        }

        $page = (string) $page;
        if ($page === '' || preg_match('/^\d+$/', $page) !== 1) {
            return 1;
        }

        return max(1, (int) $page);
    }

    protected function scalarInput(Request $request, string $key, string $default = ''): string
    {
        $value = $request->input($key, $default);

        return is_scalar($value) ? (string) $value : $default;
    }

    protected function integerInput(Request $request, string $key, int $default = 0): int
    {
        $value = $this->scalarInput($request, $key, (string) $default);

        return preg_match('/^-?\d+$/', $value) === 1 ? (int) $value : $default;
    }

    /**
     * An optional integer from the request: absent, blank or non-numeric all read as null.
     *
     * Request input is always a string, so a raw `$request->input()` handed to a typed `?int`
     * service parameter is a TypeError under `declare(strict_types=1)`.
     */
    protected function nullableIntegerInput(Request $request, string $key): ?int
    {
        $value = $this->scalarInput($request, $key);

        return preg_match('/^\d+$/', $value) === 1 ? (int) $value : null;
    }

    /**
     * A model attribute as it is stored, read past any cast.
     *
     * A form that leaves a field alone has to write the stored value back. Reading it through
     * the model would hand back the cast value instead: GamesInfo casts `releasedate` to a
     * date, which truncates the time, so a submission that touched nothing would still rewrite
     * a stored 13:45:00 to 00:00:00.
     */
    protected function storedAttribute(Model $model, string $key): ?string
    {
        $stored = $model->getRawOriginal($key);

        return $stored === null ? null : (string) $stored;
    }

    /**
     * Saves a valid uploaded `cover` file as the item's cover in the directory, then reads whether
     * the item has a cover there: the 0/1 cover flag the admin edit forms store.
     */
    protected function savedCover(Request $request, ReleaseImageService $images, string $directory, int $id): int
    {
        if ($request->hasFile('cover') && $request->file('cover')->isValid()) {
            $images->saveUploadedImage((string) $id, $request->file('cover'), $directory);
        }

        return (int) $images->imageExists($directory, (string) $id);
    }

    /**
     * A submitted date field as a date-time string; a blank or unreadable value keeps the date as
     * it is stored (storedAttribute()).
     */
    protected function submittedDate(Request $request, Model $model, string $key): ?string
    {
        $input = $this->scalarInput($request, $key);

        return ($input === '' || ! strtotime($input))
            ? $this->storedAttribute($model, $key)
            : Carbon::parse($input)->toDateTimeString();
    }

    /**
     * The Audio and Console releases lists (docs/proposals/audio-redesign/SPEC.md 5 and
     * docs/proposals/books-console-pc-redesign/SPEC.md 5): the shelf screen with a Genre column
     * and the Genre and Year menus.
     *
     * @param  class-string<ShelfGenreYearFilters>  $filtersClass
     * @param  string  $kind  the list's kind, as the shelf views read it (audio or console)
     */
    protected function genreYearReleaseList(Request $request, AudioReleaseList|ConsoleReleaseList $list, AudioReleaseRows|ConsoleReleaseRows $rows,
        string $filtersClass, BrowseRoot $preferenceRoot, string $route, string $kind, int $root, string $heading, string $emptyText): View|RedirectResponse
    {
        $exclusions = $this->exclusions();
        $menu = [];
        $genreMenu = $list->genreMenu();
        $sort = $this->userdata->releaseViewPreferences($preferenceRoot->value)['sort'] ?? null;
        // The name search is never remembered, but a bare open's redirect to the remembered filters keeps it.
        $filters = (new RememberedListFilters($preferenceRoot->value, $route, $filtersClass::KEYS, [$filtersClass::SEARCH]))
            ->open($request, $this->userdata, static function (Request $source) use ($list, $filtersClass, $exclusions, $sort, $genreMenu, &$menu): ShelfGenreYearFilters {
                $menu = $list->categoryMenu($exclusions, $filtersClass::chosenCategories($source));

                return $filtersClass::forList($source, array_keys($menu), $sort, $genreMenu);
            });
        if ($filters instanceof RedirectResponse) {
            return $filters;
        }
        /** @var AudioReleaseFilters|ConsoleReleaseFilters $filters the list's own filters class */
        $total = $list->count($filters, $exclusions);
        $lastPage = max(1, (int) ceil($total / $filtersClass::PER_PAGE));
        if ($filters->page > $lastPage) {
            return redirect()->route($route, $filters->query($lastPage));
        }
        $genres = $list->genreMenuWith($genreMenu, $filters->genres);
        $data = array_merge($this->viewData, [
            'meta_title' => $heading,
            'heading' => $heading,
            'listRoute' => $route,
            'listKind' => $kind,
            'preferenceRoot' => $preferenceRoot->value,
            'emptyText' => $emptyText,
            'filters' => $filters,
            'matching' => $filters->describe($menu, $genres),
            'categoryMenu' => $menu,
            'excludableOther' => $filtersClass::excludableOther(array_keys($menu), $root),
            'genreMenu' => $genres,
            'total' => $total,
            'lastPage' => $lastPage,
            'rows' => $rows->load($list->pageIds($filters, $exclusions, $total), $filters->sortsByAdded()),
            'nzbLinkBase' => url('/api/v1/api'),
            'apiToken' => (string) $this->userdata->api_token,
            'filtersClock' => RememberedListFilters::clock(),
        ]);

        return view($request->query('_fragment') === 'list' ? 'shelf.releases.list' : 'shelf.releases.index', $data);
    }

    /**
     * Check if request is POST.
     */
    public function isPostBack(Request $request): bool
    {
        return $request->isMethod('POST');
    }

    /**
     * Output the page using Blade views.
     */
    public function pagerender(): View
    {
        return view('layouts.main', $this->viewData);
    }
}
