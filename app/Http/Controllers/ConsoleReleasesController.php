<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ConsoleReleaseFilters;
use App\Enums\BrowseRoot;
use App\Models\Category;
use App\Services\Releases\ConsoleReleaseList;
use App\Services\Releases\ConsoleReleaseRows;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The Console releases list: GET /console (docs/proposals/books-console-pc-redesign/SPEC.md 5), the
 * Book list's screen with the game: a cover column, the game line, a Genre column and the game's
 * menus (Genre, Year).
 */
final class ConsoleReleasesController extends BasePageController
{
    public function index(Request $request, ConsoleReleaseList $list, ConsoleReleaseRows $rows): View|RedirectResponse
    {
        return $this->genreYearReleaseList($request, $list, $rows, ConsoleReleaseFilters::class, BrowseRoot::Console, 'console.releases', 'console', Category::GAME_ROOT,
            'Console releases', 'There are no console releases yet.');
    }
}
