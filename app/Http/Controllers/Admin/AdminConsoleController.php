<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BasePageController;
use App\Services\ConsoleService;
use App\Services\GenreService;
use App\Services\MetadataProcessing\ConsoleGenres;
use App\Services\ReleaseImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminConsoleController extends BasePageController
{
    protected ConsoleService $consoleService;

    protected ReleaseImageService $imageService;

    protected ConsoleGenres $consoleGenres;

    public function __construct(ConsoleService $consoleService, ReleaseImageService $imageService, ConsoleGenres $consoleGenres)
    {
        parent::__construct();
        $this->consoleService = $consoleService;
        $this->imageService = $imageService;
        $this->consoleGenres = $consoleGenres;
    }

    /**
     * Display a listing of console games
     */
    public function index(): View
    {
        $meta_title = $title = 'Console List';

        $consoleList = getRange('consoleinfo');

        return view('admin.console.index', compact('consoleList', 'title', 'meta_title'));
    }

    /**
     * Show the form for editing a console game
     */
    public function edit(Request $request): View|RedirectResponse
    {
        $gen = new GenreService;
        $meta_title = $title = 'Console Edit';

        // set the current action
        $action = $request->input('action', 'view');

        if ($request->has('id')) {
            $id = $this->integerInput($request, 'id');
            $con = $this->consoleService->getConsoleInfo($id);

            if (! $con) {
                abort(404);
            }

            switch ($action) {
                case 'submit':
                    $validated = $request->validate([
                        'title' => ['required', 'string', 'max:255'],
                    ]);

                    $hasCover = $this->savedCover($request, $this->imageService, storage_path('covers/console/'), $id);
                    $salesrank = $this->nullableIntegerInput($request, 'salesrank');
                    $genreId = $this->nullableIntegerInput($request, 'genre');
                    $releasedate = $this->submittedDate($request, $con, 'releasedate');

                    $save = fn () => $this->consoleService->update(
                        $id,
                        $validated['title'],
                        $request->input('asin'),
                        $request->input('url'),
                        $salesrank,
                        $request->input('platform'),
                        $request->input('publisher'),
                        $releasedate,
                        $request->input('esrb'),
                        $hasCover,
                        $genreId
                    );

                    // The form holds one genre: an unchanged one keeps every genre the lookup
                    // stored, a changed one becomes the game's only genre.
                    $storedGenreId = $this->storedAttribute($con, 'genres_id');
                    if ($genreId === ($storedGenreId === null ? null : (int) $storedGenreId)) {
                        $save();
                    } else {
                        $this->consoleGenres->replace($id, $genreId === null ? [] : [$genreId], $save);
                    }

                    return redirect()->route('admin.console-list')->with('success', 'Console game updated successfully');

                case 'view':
                default:
                    $genres = $gen->getGenres((string) GenreService::CONSOLE_TYPE);

                    return view('admin.console.edit', compact('con', 'genres', 'title', 'meta_title'));
            }
        }

        return redirect()->route('admin.console-list');
    }
}
