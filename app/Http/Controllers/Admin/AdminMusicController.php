<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BasePageController;
use App\Services\GenreService;
use App\Services\MusicService;
use App\Services\ReleaseImageService;
use Illuminate\Http\Request;

class AdminMusicController extends BasePageController
{
    /**
     * Display a listing of music
     */
    public function index(Request $request): mixed
    {
        $meta_title = $title = 'Music List';

        $lastSearch = $this->scalarInput($request, 'musicsearch');
        $musicList = (new MusicService)->getRange($lastSearch);

        return view('admin.music.index', compact('title', 'meta_title', 'musicList', 'lastSearch'));
    }

    /**
     * Show the form for editing music
     */
    public function edit(Request $request): mixed
    {
        $music = new MusicService;
        $gen = new GenreService;

        $meta_title = $title = 'Music Edit';

        // Set the current action
        $action = $request->input('action') ?? 'view';

        if ($request->has('id')) {
            $id = $this->integerInput($request, 'id');
            $mus = $music->getMusicInfo($id);

            if (! $mus) {
                abort(404, 'Music not found');
            }

            switch ($action) {
                case 'submit':
                    $cover = $this->savedCover($request, app(ReleaseImageService::class), storage_path('covers/music/'), $id);
                    $salesrank = $this->nullableIntegerInput($request, 'salesrank');
                    $genreId = $this->nullableIntegerInput($request, 'genre');
                    $releasedate = $this->submittedDate($request, $mus, 'releasedate');

                    $music->update(
                        $id,
                        (string) $request->input('title', ''),
                        $request->input('asin'),
                        $request->input('url'),
                        $salesrank,
                        $request->input('artist'),
                        $request->input('publisher'),
                        $releasedate,
                        $request->input('year'),
                        $request->input('tracks'),
                        $cover,
                        $genreId
                    );

                    return redirect()->route('admin.music-list')->with('success', 'Music updated successfully');

                case 'view':
                default:
                    $genres = $gen->getGenres((string) GenreService::MUSIC_TYPE);

                    return view('admin.music.edit', compact('title', 'meta_title', 'mus', 'genres'));
            }
        }

        abort(404, 'Music ID required');
    }
}
