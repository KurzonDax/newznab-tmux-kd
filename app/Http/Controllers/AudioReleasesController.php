<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AudioReleaseFilters;
use App\Enums\BrowseRoot;
use App\Models\Category;
use App\Services\Releases\AudioReleaseList;
use App\Services\Releases\AudioReleaseRows;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The Audio releases list: GET /audio (docs/proposals/audio-redesign/SPEC.md 5), the Console
 * list's screen with the music: a square cover column, the music line, a Genre column, the music's
 * menus (Genre, Year) and the Listen chip.
 */
final class AudioReleasesController extends BasePageController
{
    public function index(Request $request, AudioReleaseList $list, AudioReleaseRows $rows): View|RedirectResponse
    {
        return $this->genreYearReleaseList($request, $list, $rows, AudioReleaseFilters::class, BrowseRoot::Audio, 'audio.releases', 'audio', Category::MUSIC_ROOT,
            'Audio releases', 'There are no audio releases yet.');
    }
}
