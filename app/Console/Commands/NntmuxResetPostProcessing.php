<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Facades\Search;
use App\Models\Category;
use App\Models\Release;
use App\Services\AdditionalProcessing\ReleaseClaimant;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class NntmuxResetPostProcessing extends Command
{
    /**
     * @var array<string, mixed>
     */
    private static $allowedCategories = [ // @phpstan-ignore property.defaultValue
        'music',
        'console',
        'movie',
        'game',
        'tv',
        'adult',
        'book',
        'misc',
    ];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'nntmux:resetpp {--c|category=* : Reset all, multiple or single category (music, console, movie, game, tv, adult, book, misc). Supports comma-separated and repeated options}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reset all, multiple or single release category postprocessing';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): void
    {

        // Allow resetting categories only if environment is local and category is 'misc'
        if (app()->environment() !== 'local' && ((isset($this->option('category')['0']) && $this->option('category')[0] !== 'misc') || ! isset($this->option('category')['0']))) {
            $this->error('This command can only be run in local environment');

            return;
        }

        $raw = (array) $this->option('category');
        if (empty($raw)) {
            $qry = Release::query()->select(['id'])->get();
            $total = \count($qry);
            if ($total > 0) {
                $bar = $this->output->createProgressBar($total);
                $bar->setOverwrite(true); // Terminal needs to support ANSI Encoding for this?
                $bar->start();
                $this->info('Resetting all postprocessing');
                foreach ($qry as $releases) {
                    Release::query()->where('id', $releases->id)->update(
                        array_merge([
                            'consoleinfo_id' => null,
                            'gamesinfo_id' => null,
                            'imdbid' => null,
                            'movieinfo_id' => null,
                            'musicinfo_id' => null,
                            'bookinfo_id' => null,
                            'videos_id' => 0,
                            'tv_episodes_id' => 0,
                            'tv_episode_lookup_attempted_at' => null,
                            'jpgstatus' => 0,
                            'videostatus' => 0,
                            'nfostatus' => -1,
                        ], ReleaseClaimant::rependValues())
                    );
                    Search::updateRelease((int) $releases->id);
                    $bar->advance();
                }
                $bar->finish();
                $this->newLine();
            } else {
                $this->info('No releases to reset');
            }
        } else {
            $normalized = $this->normalizeCategories($raw);

            // Validate
            $invalid = $this->invalidCategories($normalized);
            if (! empty($invalid)) {
                $this->error('Unknown category option(s): '.implode(', ', $invalid));
                $this->line('Allowed: '.implode(', ', self::$allowedCategories).' (or omit --category to reset all).');

                return;
            }

            // If user explicitly passed 'all', treat as full reset
            if (in_array('all', $normalized, true) || empty($normalized)) {
                $this->call('nntmux:resetpp'); // fall back to full reset

                return;
            }

            foreach ($normalized as $adjusted) {
                // skip 'all' since handled above
                if ($adjusted === 'all') { // @phpstan-ignore identical.alwaysFalse
                    continue;
                }
                $this->info('Resetting postprocessing for '.$adjusted.' category');
                switch ($adjusted) {
                    case 'console':
                        $this->resetConsole();
                        break;
                    case 'movie':
                        $this->resetMovies();
                        break;
                    case 'game':
                        $this->resetGames();
                        break;
                    case 'book':
                        $this->resetBooks();
                        break;
                    case 'music':
                        $this->resetMusic();
                        break;
                    case 'adult':
                        break;
                    case 'tv':
                        $this->resetTv();
                        break;
                    case 'misc':
                        $this->resetMisc();
                        break;
                }
            }
        }
    }

    /**
     * Normalize raw category options into a unique, lowercased list.
     * Handles comma-separated values, repeated options, casing, simple plurals,
     * and values provided as key=value (e.g. category=tv or the single-dash typo -category=tv).
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizeCategories(array $raw): array
    {
        $normalized = collect($raw)
            ->flatMap(function ($opt) {
                $opt = is_array($opt) ? implode(',', $opt) : (string) $opt;

                return preg_split('/[\s,]+/', $opt, -1, PREG_SPLIT_NO_EMPTY);
            })
            ->map(function ($opt) {
                $opt = trim((string) $opt);
                // If the token contains '=', take the substring after the last '='
                if (str_contains($opt, '=')) {
                    $parts = explode('=', $opt);
                    $opt = end($parts);
                }
                $opt = strtolower(trim($opt));
                // normalize common plurals
                $singular = rtrim($opt, 's');
                if (in_array($singular, self::$allowedCategories, true)) {
                    return $singular;
                }

                return $opt;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $normalized;
    }

    /**
     * Return invalid categories from a normalized list.
     * Keeps 'all' as a special allowed token.
     *
     * @param  array<string, mixed>  $normalized
     * @return array<int, string>
     */
    private function invalidCategories(array $normalized): array
    {
        return collect($normalized)
            ->reject(function ($opt) {
                return in_array($opt, self::$allowedCategories, true) || $opt === 'all';
            })
            ->values()
            ->all();
    }

    private function resetConsole(): void
    {
        $this->resetCategory(
            Release::query()->whereNotNull('consoleinfo_id')->whereBetween('categories_id', [Category::GAME_ROOT, Category::GAME_OTHER]),
            ['consoleinfo_id' => null],
            'consoleinfo_id\'s reset.',
            false,
        );
    }

    private function resetMovies(): void
    {
        $this->resetCategory(
            Release::query()->whereNotNull('movieinfo_id')->whereBetween('categories_id', [Category::MOVIE_ROOT, Category::MOVIE_OTHER]),
            ['movieinfo_id' => null, 'imdbid' => null],
            'movieinfo_id\'s reset.',
            true,
        );
    }

    private function resetGames(): void
    {
        $this->resetCategory(
            Release::query()->whereNotNull('gamesinfo_id')->where('categories_id', '=', Category::PC_GAMES),
            ['gamesinfo_id' => null],
            'gamesinfo_id\'s reset.',
            false,
        );
    }

    private function resetBooks(): void
    {
        $this->resetCategory(
            Release::query()->whereNotNull('bookinfo_id')->whereBetween('categories_id', [Category::BOOKS_ROOT, Category::BOOKS_UNKNOWN]),
            ['bookinfo_id' => null],
            'bookinfo_id\'s reset.',
            false,
        );
    }

    private function resetMusic(): void
    {
        $this->resetCategory(
            Release::query()->whereNotNull('musicinfo_id')->whereBetween('categories_id', [Category::MUSIC_ROOT, Category::MUSIC_OTHER]),
            ['musicinfo_id' => null],
            'musicinfo_id\'s reset.',
            false,
        );
    }

    private function resetTv(): void
    {
        $this->resetCategory(
            Release::query()->where('videos_id', '!=', 0)->whereBetween('categories_id', [Category::TV_ROOT, Category::TV_OTHER]),
            ['videos_id' => 0, 'tv_episodes_id' => 0, 'tv_episode_lookup_attempted_at' => null],
            'video_id\'s reset.',
            true,
        );
    }

    private function resetMisc(): void
    {
        $this->resetCategory(
            Release::query()->whereBetween('categories_id', [Category::OTHER_ROOT, Category::OTHER_HASHED]),
            array_merge(['jpgstatus' => 0, 'videostatus' => 0, 'nfostatus' => -1], ReleaseClaimant::rependValues()),
            'misc releases reset.',
            true,
        );
    }

    /**
     * Apply one category's reset to every release the query selects, with a progress bar.
     *
     * @param  Builder<Release>  $query
     * @param  array<string, mixed>  $values
     */
    private function resetCategory(Builder $query, array $values, string $label, bool $reindex): void
    {
        $qry = $query->get();
        $total = $qry->count();
        if ($total > 0) {
            $bar = $this->output->createProgressBar($total);
            $bar->setOverwrite(true); // Terminal needs to support ANSI Encoding for this?
            $bar->start();
            foreach ($qry as $releases) {
                Release::query()->where('id', $releases->id)->update($values);
                if ($reindex) {
                    Search::updateRelease((int) $releases->id);
                }
                $bar->advance();
            }
            $bar->finish();
            $this->newLine();
            $this->info(number_format($total).' '.$label);
        } else {
            $this->info('No releases to reset');
        }
    }
}
