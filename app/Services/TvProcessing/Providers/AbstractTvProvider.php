<?php

declare(strict_types=1);

namespace App\Services\TvProcessing\Providers;

use App\Enums\ImageAssetProfile;
use App\Models\Category;
use App\Models\Release;
use App\Models\Settings;
use App\Models\TvEpisode;
use App\Models\TvInfo;
use App\Models\Video;
use App\Services\CollectionReconciliation\BundleIdentity;
use App\Services\ObfuscationRecovery\RecoveryIdentityPolicy;
use App\Services\ReleaseImageService;
use App\Services\Releases\ReleaseBrowseService;
use App\Services\TmdbClient;
use App\Services\TraktService;
use App\Services\TvProcessing\TvProcessingCandidateQuery;
use App\Services\TvProcessing\TvShowDetails;
use App\Support\TitleYearName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Class AbstractTvProvider -- abstract extension of BaseVideoProvider
 * Contains functions suitable for re-use in all TV scrapers.
 */
abstract class AbstractTvProvider extends BaseVideoProvider
{
    /**
     * Month names that make a year part of a full date: English full names and
     * three-letter abbreviations (plus "sept"), and Portuguese full names.
     */
    private const DATE_MONTH_NAMES = 'january|february|march|april|may|june|july|august|september|october|november|december'
        .'|jan|feb|mar|apr|jun|jul|aug|sept|sep|oct|nov|dec'
        .'|janeiro|fevereiro|março|marco|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro';

    private const FOLLOWING_RELEASE_TOKEN = '[^a-z0-9]([(|\[]\w+[)|\]]\s)*?(\d\d-\d\d|\d{1,3}x\d{2,3}|\(?(19|20)\d{2}\)?|(480|720|1080|2160)[ip]|AAC2?|BD-?Rip|Blu-?Ray|D0?\d|DD5|DiVX|DLMux|DTS|DVD(-?Rip)?|E\d{2,3}|EP\d{1,3}|[HX][\-_. ]?26[45]|ITA(-ENG)?|HEVC|[HPS]DTV|PROPER|REPACK|Season|Episode|S\d+[^a-z0-9]?((E\d+)[abr]?)*|WEB[\-_. ]?(DL|Rip)|XViD)[^a-z0-9]?';

    /**
     * A group tag written in front of the name ("aaf-dexters.laboratory.s01e13"): 2 to 8 ASCII
     * letters or digits, then a dash and a letter or digit.
     */
    private const LEADING_TAG = '/^([A-Za-z0-9]{2,8})-(?=[A-Za-z0-9])/';

    /** A leading tag that is itself an episode token ("S02E08-…"), not a group tag. */
    private const EPISODE_TOKEN = '/^(?:S\d+(?:E\d+)*|EP?\d+|\d+x\d+)$/i';

    // Television Sources
    protected const SOURCE_NONE = 0;   // No Scrape source

    public const SOURCE_TVDB = 1;   // Scrape source was TVDB

    public const SOURCE_TVMAZE = 2;   // Scrape source was TVMAZE

    public const SOURCE_TMDB = 3;   // Scrape source was TMDB

    public const SOURCE_TRAKT = 4;   // Scrape source was Trakt

    protected const SOURCE_IMDB = 5;   // Scrape source was IMDB

    // Anime Sources
    protected const SOURCE_ANIDB = 10;   // Scrape source was AniDB

    // Processing signifiers
    protected const PROCESS_TVDB = 0;   // Process TVDB First

    protected const PROCESS_TVMAZE = -1;   // Process TVMaze Second

    protected const PROCESS_TMDB = -2;   // Process TMDB Third

    protected const PROCESS_TRAKT = -3;   // Process Trakt Fourth

    protected const FAILED_PARSE = -100; // Failed Parsing

    public const NO_EPISODE = 'none';

    public int $tvqty;

    /**
     * @string Path to Save Images
     */
    public string $imgSavePath;

    /**
     * URL for show poster art.
     */
    public string $posterUrl = '';

    /**
     * @var array<string, mixed> Site ID columns for TV
     */
    public array $siteColumns;

    /**
     * @var string The TV categories_id lookup SQL language
     */
    public string $catWhere;

    /**
     * AbstractTvProvider constructor.
     *
     * @throws \Exception
     */
    public function __construct()
    {
        parent::__construct();
        $this->catWhere = 'categories_id BETWEEN '.Category::TV_ROOT.' AND '.Category::TV_OTHER.' AND categories_id != '.Category::TV_ANIME;
        try {
            $this->tvqty = (int) Settings::settingValueOr('maxrageprocessed', 75);
        } catch (QueryException $e) {
            // Table doesn't exist yet (e.g., during migrations or tests)
            $this->tvqty = 75;
        }
        $this->imgSavePath = storage_path('covers/tvshows/');
        $this->siteColumns = ['tvdb', 'trakt', 'tvrage', 'tvmaze', 'imdb', 'tmdb']; // @phpstan-ignore assign.propertyType
    }

    /**
     * Retrieve banner image from site using its API.
     */
    abstract public function getBanner(int $videoID, int $siteId): mixed;

    /**
     * Retrieve info of TV episode from site using its API.
     *
     * @return array<string, mixed>|false False on failure, an array of information fields otherwise.
     */
    abstract public function getEpisodeInfo(int|string $siteId, int|string $series, int|string $episode): array|bool;

    /**
     * Save the poster at posterUrl for the video and mark its cover found; returns 1 when saved.
     *
     * @param  int  $videoId  ID from videos table.
     */
    public function getPoster(int $videoId): int
    {
        $ri = new ReleaseImageService;

        $hasCover = 0;

        // Try to get the Poster
        if (! empty($this->posterUrl)) {
            $hasCover = (int) $ri->saveRemoteImage(
                (string) $videoId,
                $this->posterUrl,
                $this->imgSavePath,
                ImageAssetProfile::Original,
            )->success;

            // Mark it retrieved if we saved an image
            if ($hasCover === 1) {
                $this->setCoverFound($videoId);
            }
        }

        return $hasCover;
    }

    /**
     * Retrieve info of TV programme from site using it's API.
     *
     * @param  string  $name  Title of programme to look up. Usually a cleaned up version from releases table.
     * @return array<string, mixed>|false False on failure, an array of information fields otherwise.
     */
    abstract public function getShowInfo(string $name, ?int $releaseYear = null): bool|array;

    /**
     * Assigns API show response values to a formatted array for insertion
     * Returns the formatted array.
     *
     * @return array<string, mixed>
     */
    abstract public function formatShowInfo(mixed $show): array;

    /**
     * Assigns API episode response values to a formatted array for insertion
     * Returns the formatted array.
     *
     * @return array<string, mixed>
     */
    abstract public function formatEpisodeInfo(mixed $episode): array;

    /**
     * The (season, number) pairs with a season above 0 that the last bulk episode download
     * listed, or null while no download has completed with every request answered.
     *
     * @var list<array{int, int}>|null
     */
    private ?array $downloadedEpisodeList = null;

    /**
     * Runs the show's bulk episode download, which stores the storable episodes as always, and
     * returns every (season, number) pair with a season above 0 that the provider listed, read
     * before checkRequiredAttr() drops the entries that lack a field. Returns null when the
     * download is incomplete: a request returned no data, or this provider has no download.
     *
     * @return list<array{int, int}>|null
     */
    public function downloadEpisodeList(int $siteId, int $videoId): ?array
    {
        $this->downloadedEpisodeList = null;
        $this->runEpisodeListDownload($siteId, $videoId);

        return $this->downloadedEpisodeList;
    }

    /**
     * Calls this provider's bulk download, getEpisodeInfo($siteId, -1, -1, …) with the video id.
     */
    protected function runEpisodeListDownload(int $siteId, int $videoId): void {}

    /**
     * Records the pairs a bulk download listed; call it only when every request returned data.
     *
     * @param  iterable<array{mixed, mixed}>  $pairs
     */
    protected function recordDownloadedEpisodeList(iterable $pairs): void
    {
        $list = [];
        foreach ($pairs as [$season, $number]) {
            if ((int) $season > 0) {
                $list[] = [(int) $season, (int) $number];
            }
        }

        $this->downloadedEpisodeList = $list;
    }

    /**
     * @return Release[]|Builder[]|\Illuminate\Database\Eloquent\Collection<int, mixed>|\Illuminate\Database\Query\Builder[]|Collection<int, mixed>|int
     */
    public function getTvReleases(string $groupID = '', string $guidChar = '', int $lookupSetting = 1, int $status = 0): array|\Illuminate\Database\Eloquent\Collection|int|Collection // @phpstan-ignore missingType.generics
    {
        $ret = 0;
        if ($lookupSetting === 0) {
            return $ret;
        }

        $qry = TvProcessingCandidateQuery::providerStage($status, $groupID, $guidChar, $lookupSetting)
            ->orderByDesc('postdate')
            ->limit($this->tvqty);

        return $qry->get();
    }

    public function setVideoIdFound(int $videoId, int $releaseId, int $episodeId): void
    {
        $saved = DB::transaction(function () use ($videoId, $releaseId, $episodeId): bool {
            $release = Release::query()->where('id', $releaseId)->lockForUpdate()->first();
            if ($release === null || (! (new RecoveryIdentityPolicy)->allowsSingleItemMetadata($releaseId) || ! BundleIdentity::allowsSingleTitle($releaseId))) {
                return false;
            }
            $release->videos_id = $videoId;
            $release->tv_episodes_id = $episodeId;
            if ($episodeId > 0) {
                $release->tv_episode_lookup_attempted_at = null;
            }
            $release->save();

            return true;
        });

        ReleaseBrowseService::bumpCacheVersion();

        // A network call: only after the match has committed, never while it holds the row lock.
        if ($saved) {
            app(TvShowDetails::class)->refreshIfDue($videoId);
        }
    }

    /**
     * Updates the release tv_episodes_id status when scraper match is not found.
     */
    public function setVideoNotFound(mixed $status, mixed $Id): void
    {
        Release::query()
            ->where('id', $Id)
            ->whereRaw(RecoveryIdentityPolicy::singleItemSql())->whereRaw(BundleIdentity::singleItemSql())
            ->update(['tv_episodes_id' => $status]);
    }

    /**
     * Inserts a new video ID into the database for TV shows
     * If a duplicate is found it is handle by calling update instead.
     *
     * @param  array<string, mixed>  $show
     */
    public function add(array $show = []): int
    {
        $videoId = false;

        // Check if the country is not a proper code and retrieve if not
        if ($show['country'] !== '' && \strlen($show['country']) > 2) {
            $show['country'] = countryCode($show['country']);
        }

        // Check if video already exists based on site ID info
        // if that fails be sure we're not inserting duplicates by checking the title
        foreach ($this->siteColumns as $column) {
            if ((int) $show[$column] > 0) {
                $videoId = $this->getVideoIDFromSiteID($column, (int) $show[$column]);
            }
            if ($videoId !== false) {
                break;
            }
        }

        if ($videoId === false) {
            $existingVideo = Video::query()->where('title', $show['title'])->first(['id']);
            if ($existingVideo === null) {
                // Insert the Show using Eloquent create() to trigger VideoObserver
                $video = Video::create([
                    'type' => $show['type'],
                    'title' => $show['title'],
                    'countries_id' => $show['country'] ?? '',
                    'started' => $show['started'],
                    'source' => $show['source'],
                    'tvdb' => $show['tvdb'],
                    'trakt' => $show['trakt'],
                    'tvrage' => $show['tvrage'],
                    'tvmaze' => $show['tvmaze'],
                    'imdb' => $show['imdb'],
                    'tmdb' => $show['tmdb'],
                ]);
                $videoId = $video->id;
                // Insert the supplementary show info
                TvInfo::query()->insertOrIgnore([
                    'videos_id' => $videoId,
                    'summary' => $show['summary'],
                    'publisher' => $show['publisher'],
                    'localzone' => $show['localzone'],
                ]);
                // If we have AKAs\aliases, insert those as well
                if (! empty($show['aliases'])) {
                    $this->addAliases($videoId, $show['aliases']);
                }
            } else {
                // Title exists but wasn't matched by site ID — update with new info
                $videoId = $existingVideo->id;
                $this->update($videoId, $show);
            }
        } else {
            // If a local match was found, just update missing video info
            $this->update($videoId, $show);
        }

        return $videoId;
    }

    /**
     * Returns the id of the tv_episodes row that now holds this episode, or false.
     *
     * The exact-key lookup covers what getBySeasonEp() cannot: a special without an air
     * date, or an unparseable one. It must run before the insert because the unique key
     * treats a NULL firstaired as distinct, so a duplicate would not be rejected.
     *
     * @param  array<string, mixed>  $episode
     */
    public function addEpisode(int $videoId, array $episode = []): int|false
    {
        $episodeId = $this->getBySeasonEp($videoId, $episode['series'], $episode['episode'], $episode['firstaired']);
        if (is_int($episodeId)) {
            return $episodeId;
        }

        $episodeId = $this->findEpisodeIdByKey($videoId, $episode);
        if ($episodeId !== false) {
            return $episodeId;
        }

        try {
            return TvEpisode::query()->insertGetId([
                'videos_id' => $videoId,
                'series' => $episode['series'],
                'episode' => $episode['episode'],
                'se_complete' => $episode['se_complete'],
                'title' => $episode['title'],
                'firstaired' => $this->storedFirstAired($episode),
                'summary' => $episode['summary'],
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->findEpisodeIdByKey($videoId, $episode);
        }
    }

    /**
     * @param  array<string, mixed>  $episode
     */
    private function findEpisodeIdByKey(int $videoId, array $episode): int|false
    {
        $firstAired = $this->storedFirstAired($episode);
        $episodeId = TvEpisode::query()
            ->where('videos_id', $videoId)
            ->where('series', (int) $episode['series'])
            ->where('episode', (int) $episode['episode'])
            ->when(
                $firstAired === null,
                fn (Builder $query) => $query->whereNull('firstaired'),
                fn (Builder $query) => $query->where('firstaired', $firstAired),
            )
            ->value('id');

        return $episodeId !== null ? (int) $episodeId : false;
    }

    /**
     * @param  array<string, mixed>  $episode
     */
    private function storedFirstAired(array $episode): ?string
    {
        return $episode['firstaired'] !== '' ? $episode['firstaired'] : null;
    }

    /**
     * @param  array<string, mixed>  $show
     */
    public function update(int $videoId, array $show = []): void
    {
        if ($show['country'] !== '') {
            $show['country'] = countryCode($show['country']);
        }

        DB::update($this->buildUpdateQuery($videoId, $show));
        if (! empty($show['aliases'])) {
            $this->addAliases($videoId, $show['aliases']);
        }
    }

    /**
     * @param  array<string, mixed>  $show
     */
    private function buildUpdateQuery(int $videoId, array $show): string
    {
        return sprintf(
            '
				UPDATE videos v
				LEFT JOIN tv_info tvi ON v.id = tvi.videos_id
				SET v.countries_id = %s, v.tvdb = %s, v.trakt = %s, v.tvrage = %s,
					v.tvmaze = %s, v.imdb = %s, v.tmdb = %s,
					tvi.summary = %s, tvi.publisher = %s, tvi.localzone = %s
				WHERE v.id = %d',
            $this->buildEmptyStringUpdateExpression('v.countries_id', $show['country'] ?? ''),
            $this->buildNumericIdUpdateExpression('v.tvdb', $show['tvdb'] ?? 0),
            $this->buildNumericIdUpdateExpression('v.trakt', $show['trakt'] ?? 0),
            $this->buildNumericIdUpdateExpression('v.tvrage', $show['tvrage'] ?? 0),
            $this->buildNumericIdUpdateExpression('v.tvmaze', $show['tvmaze'] ?? 0),
            $this->buildImdbUpdateExpression('v.imdb', $show['imdb'] ?? ''),
            $this->buildNumericIdUpdateExpression('v.tmdb', $show['tmdb'] ?? 0),
            $this->buildEmptyStringUpdateExpression('tvi.summary', $show['summary'] ?? ''),
            $this->buildEmptyStringUpdateExpression('tvi.publisher', $show['publisher'] ?? ''),
            $this->buildEmptyStringUpdateExpression('tvi.localzone', $show['localzone'] ?? ''),
            $videoId
        );
    }

    private function buildNumericIdUpdateExpression(string $column, mixed $value): string
    {
        return sprintf('IF(%s = 0, %d, %s)', $column, is_numeric($value) ? (int) $value : 0, $column);
    }

    private function buildEmptyStringUpdateExpression(string $column, mixed $value): string
    {
        return sprintf("IF(%s = '', %s, %s)", $column, escapeString($this->normalizeOptionalString($value)), $column);
    }

    private function buildImdbUpdateExpression(string $column, mixed $value): string
    {
        $normalizedValue = $this->normalizeImdbValue($value);

        if ($normalizedValue === '') {
            return $column;
        }

        return sprintf("IF(%s IN ('', '0'), %s, %s)", $column, escapeString($normalizedValue), $column);
    }

    private function normalizeImdbValue(mixed $value): string
    {
        $normalizedValue = $this->normalizeOptionalString($value);

        if ($normalizedValue === '' || $normalizedValue === '0') {
            return '';
        }

        if (preg_match('/^(?:tt)?(?P<imdbid>\d{6,})$/i', $normalizedValue, $matches) === 1) {
            return $matches['imdbid'];
        }

        return $normalizedValue;
    }

    private function normalizeOptionalString(mixed $value): string
    {
        if (is_string($value) || is_int($value) || is_float($value) || $value instanceof \Stringable) {
            $normalizedValue = trim((string) $value);

            return $normalizedValue === "''" ? '' : $normalizedValue;
        }

        return '';
    }

    /**
     * @throws \Throwable
     */
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            DB::delete(
                sprintf(
                    '
				DELETE v, tvi, tve, va
				FROM videos v
				LEFT JOIN tv_info tvi ON v.id = tvi.videos_id
				LEFT JOIN tv_episodes tve ON v.id = tve.videos_id
				LEFT JOIN videos_aliases va ON v.id = va.videos_id
				WHERE v.id = %d',
                    $id
                )
            );
        }, 3);
    }

    public function setCoverFound(int $videoId): void
    {
        TvInfo::markImageAvailable($videoId);
    }

    /**
     * @return Video|false|Builder|Model
     */
    public function getSiteByID(string $column, int $id): Model|bool|Builder|Video|int|string // @phpstan-ignore missingType.generics
    {
        $return = false;
        $video = Video::query()->where('id', $id)->first([$column]);
        if ($column === '*') {
            $return = $video;
        } elseif ($column !== '*' && $video !== null) {
            $value = $video[$column];
            $return = ($value !== null && $value !== '') ? $value : false;
        }

        return $return;
    }

    /**
     * Retrieves the Episode ID using the Video ID and either:
     * season/episode numbers OR the airdate.
     *
     * Returns the Episode ID or false if not found
     *
     * @return int|false
     */
    public function getBySeasonEp(int|string $id, int|string $series, int|string $episode, string $airdate = ''): bool|int
    {
        if ($series > 0 && $episode > 0) {
            $queryString = sprintf('tve.series = %d AND tve.episode = %d', $series, $episode);
        } elseif (! empty($airdate)) {
            $ts = strtotime((string) $airdate);
            if ($ts === false) {
                return false;
            }
            $queryString = sprintf('DATE(tve.firstaired) = %s', escapeString(date('Y-m-d', $ts)));
        } else {
            return false;
        }

        $episodeArr = DB::selectOne(
            sprintf(
                '
				SELECT tve.id
				FROM tv_episodes tve
				WHERE tve.videos_id = %d
				AND %s',
                $id,
                $queryString
            )
        );

        return $episodeArr->id ?? false;
    }

    /**
     * Retrieves the Episode ID for a bound show by matching the release's episode-title
     * segment against that show's stored episode titles.
     *
     * This is the fallback for distributor renumbering, where the claimed season/episode
     * can never exist in the provider layout but the episode title still identifies the
     * episode. It confirms rather than guesses: the best similarity must clear the
     * threshold and must be held by exactly one episode, otherwise nothing is bound.
     *
     * Returns the Episode ID or false when no unique match is available.
     *
     * @return int|false
     */
    public function getByEpisodeTitle(int|string $id, string $episodeTitle): bool|int
    {
        $videoId = (int) $id;
        if ($videoId <= 0 || trim($episodeTitle) === '') {
            return false;
        }

        /** @var array<int, float> $similarityByEpisodeId */
        $similarityByEpisodeId = [];

        foreach (TvEpisode::query()->where('videos_id', $videoId)->get(['id', 'title']) as $candidateEpisode) {
            $similarityByEpisodeId[(int) $candidateEpisode->id] = $this->episodeTitleSimilarity(
                $episodeTitle,
                (string) $candidateEpisode->title,
            );
        }

        if ($similarityByEpisodeId === []) {
            return false;
        }

        $bestSimilarity = max($similarityByEpisodeId);
        if ($bestSimilarity < self::EPISODE_TITLE_SIMILARITY_THRESHOLD) {
            return false;
        }

        $bestMatches = array_keys($similarityByEpisodeId, $bestSimilarity, true);

        return count($bestMatches) === 1 ? (int) $bestMatches[0] : false;
    }

    /**
     * Returns (true) if episodes for a given Video ID exist or don't (false).
     */
    public function countEpsByVideoID(int $videoId): bool
    {
        $count = TvEpisode::query()
            ->where('videos_id', $videoId)->count('id');

        return $count !== null && $count > 0;
    }

    /**
     * @return array<string, mixed>|false
     */
    public function parseInfo(string $relname): bool|array
    {
        $markerOffset = null;
        $markerCanFollowTitleNumber = false;
        $episodeInfo = $this->parseSeasonEp($relname, $markerOffset, $markerCanFollowTitleNumber);

        $titleYear = TitleYearName::parse($relname);
        if ($titleYear !== null
            && ($episodeInfo === [] || (is_string($episodeInfo['season']) && ! isset($episodeInfo['airdate'])))) {
            $title = $titleYear['title'];
            $year = $titleYear['year'];

            return [
                'name' => $title,
                'cleanname' => $title.' ('.$year.')',
                'country' => $this->parseCountry($title),
                'season' => 0,
                'episode' => self::NO_EPISODE,
                'airdate' => '',
                'episode_title' => '',
                'numbered_title' => '',
            ];
        }

        $showInfo['name'] = $this->parseName($relname);

        if (! empty($showInfo['name'])) {
            // Retrieve the country from the cleaned name
            $showInfo['country'] = $this->parseCountry($showInfo['name']);

            // Clean show name.
            $showInfo['cleanname'] = preg_replace('/ - \d+$/i', '', $this->cleanName($showInfo['name']));
            $showInfo['cleanname'] = $this->normalizeShowTitle($showInfo['cleanname']);

            // Get the Season/Episode/Airdate
            $showInfo += $episodeInfo;
            $showInfo['episode_title'] = $this->parseEpisodeTitle($relname);
            $numberedTitle = '';

            // --- Post-parse correction for daily talk shows misclassified as Season = Year ---
            if (isset($showInfo['season'], $showInfo['episode']) && ! isset($showInfo['airdate'])) {
                if (is_numeric($showInfo['season']) && (int) $showInfo['season'] >= 1900 && (int) $showInfo['season'] <= (int) date('Y') + 1) {
                    if (preg_match('/(?P<year>(19|20)\d{2})[.\-\/](?P<month>\d{2})[.\-\/](?P<day>\d{2})/i', $relname, $dateHits)) {
                        $year = (int) $dateHits['year'];
                        $month = (int) $dateHits['month'];
                        $day = (int) $dateHits['day'];
                        if ($month >= 1 && $month <= 12 && $day >= 1 && $day <= 31) {
                            $showInfo['airdate'] = sprintf('%04d-%02d-%02d', $year, $month, $day);
                            $showInfo['season'] = 0;
                            $showInfo['episode'] = 0;
                        }
                    }
                }
            }

            if (isset($showInfo['season'], $showInfo['episode'])) {
                if (! isset($showInfo['airdate'])) {
                    $showYearOffset = null;
                    $showYear = $this->parseShowYear($relname, $markerOffset, (int) $showInfo['season'], $showYearOffset);
                    if ($showYear !== null) {
                        $showInfo['cleanname'] .= ' ('.$showYear.')';
                        if ($markerCanFollowTitleNumber
                            && $this->yearLeadsToMarker($relname, (int) $showYearOffset, (int) $markerOffset)) {
                            $numberedTitle = $showInfo['name'].' '.$showYear;
                        }
                    }
                    if (\is_array($showInfo['episode'])) {
                        $showInfo['episode'] = $showInfo['episode'][0];
                    }
                    $showInfo['airdate'] = '';
                }
                $showInfo['numbered_title'] = $numberedTitle;

                return $showInfo;
            }
        }

        return false;
    }

    /**
     * The parse of a release name without its leading group tag, for a lookup of a name whose
     * full form found no show. Null when the name has no tag, or when the name without it does
     * not parse to a different show name.
     *
     * @param  array<string, mixed>  $fullParse  parseInfo() of the full release name
     * @return array<string, mixed>|null
     */
    public function tagFreeParse(string $relname, array $fullParse): ?array
    {
        if (preg_match(self::LEADING_TAG, $relname, $tag) !== 1 || preg_match(self::EPISODE_TOKEN, $tag[1]) === 1) {
            return null;
        }

        $parse = $this->parseInfo(substr($relname, \strlen($tag[0])));
        if (! \is_array($parse)) {
            return null;
        }

        $cleanName = (string) ($parse['cleanname'] ?? '');

        return $cleanName !== '' && $cleanName !== (string) ($fullParse['cleanname'] ?? '') ? $parse : null;
    }

    /**
     * Parses the release searchname and returns a show title.
     */
    private function parseName(string $relname): string
    {
        $showName = '';

        $following = self::FOLLOWING_RELEASE_TOKEN;

        // A valid UTF-8 name reads non-ASCII letters as word characters. Any other
        // name keeps byte-wise matching, because a /u pattern fails on invalid UTF-8.
        $flags = mb_check_encoding($relname, 'UTF-8') ? 'iu' : 'i';

        // Handle fansub/release group prefixes like [SubsPlease], [Erai-raws], [ASW], etc.
        $cleanRelname = preg_replace('/^\[[^]]+][_\s.]*/'.$flags, '', $relname);

        // Remove a leading host name followed by a pipe, e.g. "PSArips.com | ".
        // A prefix holding a release token is the show name itself
        // ("Show.S01E01.720p | GRP"), so it stays.
        if (preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)+\s*\|\s*/'.$flags, $cleanRelname, $hostHits) === 1
            && preg_match('/'.$following.'/'.$flags, $hostHits[0]) !== 1) {
            $cleanRelname = substr($cleanRelname, strlen($hostHits[0]));
        }

        if (preg_match('/^([^a-z0-9]{2,}|(sample|proof|repost)-)(?P<name>[\w .\-!&]+?)'.$following.'/'.$flags, $cleanRelname, $hits)) {
            $showName = $hits['name'];
        } elseif (preg_match('/^(?P<name>[\w!&][\s\w\'._\-!&,]*?)'.$following.'/'.$flags, $cleanRelname, $hits)) {
            $showName = $hits['name'];
        }

        // If still no match, try extracting name before common delimiters
        if (empty($showName)) {
            // Try to extract name before - SxxExx pattern
            if (preg_match('/^(?P<name>.+?)[_\s]*[-_\s]+S\d{1,2}E\d{1,3}/'.$flags, $cleanRelname, $hits)) {
                $showName = $hits['name'];
            }
            // Try to extract name before standalone episode number like "- 06 [" or "_09_["
            elseif (preg_match('/^(?P<name>.+?)[_\s]+[-_]+[_\s]*\d{1,3}[_\s]*[\[(]/'.$flags, $cleanRelname, $hits)) {
                $showName = $hits['name'];
            }
            // Handle anime-style "Show_Name_-_Episode_Title_-_XX_[quality]" format (extract before first _-_)
            elseif (preg_match('/^(?P<name>.+?)_-_.+?_-_\d{1,3}_[\[(]/'.$flags, $cleanRelname, $hits)) {
                $showName = $hits['name'];
            }
            // Simpler pattern: extract everything before "_-_" for anime releases
            elseif (preg_match('/^(?P<name>[^_]+(?:_[^_-]+)*)_-_/'.$flags, $cleanRelname, $hits)) {
                $showName = $hits['name'];
            }
        }

        $showName = preg_replace('/'.$following.'/'.$flags, ' ', $showName);
        $showName = preg_replace('/^\d{6}/', '', $showName);
        $showName = $this->convertAcronyms($showName);
        $showName = preg_replace('/\(.*?\)|[._]/i', ' ', $showName);
        $showName = trim(preg_replace('/\s{2,}/', ' ', $showName));

        return $showName;
    }

    private function parseEpisodeTitle(string $relname): string
    {
        if (preg_match(
            '/[^a-z0-9]s\d{1,2}[^a-z0-9]?e\d{1,3}[abr]?(?P<title>.*?)(?='.self::FOLLOWING_RELEASE_TOKEN.'|$)/i',
            $relname,
            $matches,
        ) !== 1) {
            return '';
        }

        $title = preg_replace('/[._]+/', ' ', (string) $matches['title']);

        return preg_replace('/\s+/', ' ', trim($title ?? '', " \t\n\r\0\x0B-")) ?? '';
    }

    /**
     * Convert acronyms with dots to condensed form.
     */
    private function convertAcronyms(string $str): string
    {
        return preg_replace_callback(
            '/\b((?:[A-Za-z]\.){2,}[A-Za-z]?\.?)\b/',
            function (array $matches) use ($str): string {
                $acronym = $matches[1][0];
                $nextCharacterOffset = $matches[0][1] + strlen($matches[0][0]);
                $hasJoinedFollowingWord = str_ends_with($acronym, '.')
                    && isset($str[$nextCharacterOffset])
                    && preg_match('/\w/', $str[$nextCharacterOffset]) === 1;

                return str_replace('.', '', $acronym).($hasJoinedFollowingWord ? ' ' : '');
            },
            $str,
            flags: PREG_OFFSET_CAPTURE,
        );
    }

    /**
     * Normalize well-known daily/talk show titles to their canonical names.
     * Also includes German-to-English mappings for popular shows.
     */
    protected function normalizeShowTitle(string $cleanName): string
    {
        $normalized = strtolower(trim($cleanName));
        $aliases = [
            // English show aliases
            'grits' => 'Girls Raised in the South',
            'shield' => 'Agents of S.H.I.E.L.D.',
            'stephen colbert' => 'The Late Show with Stephen Colbert',
            'late show with stephen colbert' => 'The Late Show with Stephen Colbert',
            'late show stephen colbert' => 'The Late Show with Stephen Colbert',
            'the late show stephen colbert' => 'The Late Show with Stephen Colbert',
            'colbert' => 'The Late Show with Stephen Colbert',
            'daily show' => 'The Daily Show',
            'the daily show' => 'The Daily Show',
            'daily show with jon stewart' => 'The Daily Show with Jon Stewart',
            'the daily show with jon stewart' => 'The Daily Show with Jon Stewart',
            'daily show with trevor noah' => 'The Daily Show with Trevor Noah',
            'the daily show with trevor noah' => 'The Daily Show with Trevor Noah',
            'seth meyers' => 'Late Night with Seth Meyers',
            'late night with seth meyers' => 'Late Night with Seth Meyers',
            'late night seth meyers' => 'Late Night with Seth Meyers',
            'jimmy kimmel' => 'Jimmy Kimmel Live!',
            'jimmy kimmel live' => 'Jimmy Kimmel Live!',
            'the late late show with james corden' => 'The Late Late Show with James Corden',
            'late late show with james corden' => 'The Late Late Show with James Corden',
            'late show with james corden' => 'The Late Late Show with James Corden',
            'james corden' => 'The Late Late Show with James Corden',
            'late late show james corden' => 'The Late Late Show with James Corden',
            'jimmy fallon' => 'The Tonight Show Starring Jimmy Fallon',
            'the tonight show starring jimmy fallon' => 'The Tonight Show Starring Jimmy Fallon',
            'tonight show with jimmy fallon' => 'The Tonight Show Starring Jimmy Fallon',
            'tonight show jimmy fallon' => 'The Tonight Show Starring Jimmy Fallon',

            // German title to English title mappings
            'oak island fluch und legende' => 'The Curse of Oak Island',
            'oak island - fluch und legende' => 'The Curse of Oak Island',
            'tierische freundschaften' => 'Animal Odd Couples',
            'zwischen meer und maloche' => 'Zwischen Meer und Maloche',
            'die schatzsucher von oak island' => 'The Curse of Oak Island',
            'game of thrones das lied von eis und feuer' => 'Game of Thrones',
            'die simpsons' => 'The Simpsons',
            'die wilden siebziger' => 'That 70s Show',
            'how i met your mother' => 'How I Met Your Mother',
            'scrubs die anfanger' => 'Scrubs',
            'scrubs die anfaenger' => 'Scrubs',
            'der prinz von bel-air' => 'The Fresh Prince of Bel-Air',
            'prinz von bel-air' => 'The Fresh Prince of Bel-Air',
            'der prinz von bel air' => 'The Fresh Prince of Bel-Air',
            'alarm fur cobra 11' => 'Alarm for Cobra 11',
            'alarm fuer cobra 11' => 'Alarm for Cobra 11',
            'soko' => 'SOKO',
            'der bergdoktor' => 'Der Bergdoktor',
            'das boot' => 'Das Boot',
            'babylon berlin' => 'Babylon Berlin',
            'dark' => 'Dark',
            'tatort' => 'Tatort',
            'polizeiruf 110' => 'Polizeiruf 110',
        ];

        if (isset($aliases[$normalized])) {
            return $aliases[$normalized];
        }

        return $cleanName;
    }

    /**
     * Returns the first year in the name that can be the show's year.
     *
     * A year written after the season/episode marker as part of a full date
     * is the air date's year, not the show's, unless the season is 1: a first
     * season airs in the show's premiere year or just after.
     *
     * @param-out int|null $yearOffset  byte offset of the returned year
     */
    private function parseShowYear(string $relname, ?int $markerOffset, int $season, ?int &$yearOffset = null): ?string
    {
        $yearOffset = null;
        if (preg_match_all('/(?<=[^a-z0-9])(19|20)\d{2}(?=[^a-z0-9])/i', $relname, $years, PREG_OFFSET_CAPTURE) === false) {
            return null;
        }

        foreach ($years[0] as [$year, $offset]) {
            if ($markerOffset !== null && $offset > $markerOffset && $season !== 1
                && $this->yearBelongsToDate($relname, $offset)) {
                continue;
            }

            $yearOffset = $offset;

            return $year;
        }

        return null;
    }

    /**
     * Whether the year at the given byte offset is written in front of the marker, with only
     * separators and at most one more year between them ("Sealab.2021.S01E10",
     * "Chief.Detective.1958.2024.S01E01"). Such a year can be part of the show's title.
     */
    private function yearLeadsToMarker(string $relname, int $yearOffset, int $markerOffset): bool
    {
        $yearEnd = $yearOffset + 4;
        if ($yearEnd > $markerOffset) {
            return false;
        }

        $year = '(?:19|20)\d{2}';

        return preg_match(
            '/^[._ -]*(?:(?:'.$year.'|\('.$year.'\)|\['.$year.'\])[._ -]*)?$/',
            substr($relname, $yearEnd, $markerOffset - $yearEnd),
        ) === 1;
    }

    /**
     * Whether the four-digit year at the given byte offset belongs to a full date.
     */
    private function yearBelongsToDate(string $relname, int $offset): bool
    {
        $flags = mb_check_encoding($relname, 'UTF-8') ? 'iu' : 'i';
        $before = substr($relname, 0, $offset);
        $after = substr($relname, $offset + 4);

        $month = self::DATE_MONTH_NAMES;
        $separator = '[ ._,-]+(?:de[ ._,-]+)?';
        $day = '\d{1,2}(?:st|nd|rd|th)?';

        return preg_match('/^[-.\/ ]\d{2}[-.\/ ]\d{2}(?![a-z0-9])/'.$flags, $after) === 1
            || preg_match('/(?<![a-z0-9])\d{1,2}[-.\/]\d{1,2}[-.\/]$/'.$flags, $before) === 1
            || preg_match('/(?<![a-z])(?:'.$month.')'.$separator.$day.$separator.'$/'.$flags, $before) === 1
            || preg_match('/(?<![a-z0-9])'.$day.$separator.'(?:'.$month.')'.$separator.'$/'.$flags, $before) === 1;
    }

    /**
     * Parses the release searchname for the season/episode/airdate information.
     *
     * @param-out int|null $markerOffset  byte offset where the matched season/episode marker starts
     * @param-out bool $markerCanFollowTitleNumber  whether the marker is a season/episode form that a
     *                                             year in a show's title can stand in front of
     *
     * @return array<string, mixed>
     */
    private function parseSeasonEp(string $relname, ?int &$markerOffset = null, bool &$markerCanFollowTitleNumber = false): array
    {
        $markerOffset = null;
        $markerCanFollowTitleNumber = false;
        $episodeArr = [];

        // S01E01-E02 and S01E01-02
        if (preg_match('/^(.*?)[^a-z0-9]s(\d{1,2})[^a-z0-9]?e(\d{1,3})[e-](\d{1,3})[^a-z0-9]?/i', $relname, $hits)) {
            $markerCanFollowTitleNumber = true;
            $episodeArr['season'] = (int) $hits[2];
            $episodeArr['episode'] = [(int) $hits[3], (int) $hits[4]];
        }
        // S01E0102 and S01E01E02
        elseif (preg_match('/^(.*?)[^a-z0-9]s(\d{2})[^a-z0-9]?e(\d{2})e?(\d{2})[^a-z0-9]?/i', $relname, $hits)) {
            $markerCanFollowTitleNumber = true;
            $episodeArr['season'] = (int) $hits[2];
            $episodeArr['episode'] = (int) $hits[3];
        }
        // S01E01 and S01.E01
        elseif (preg_match('/^(.*?)[^a-z0-9]s(\d{1,2})[^a-z0-9]?e(\d{1,3})[abr]?[^a-z0-9]?/i', $relname, $hits)) {
            $markerCanFollowTitleNumber = true;
            $episodeArr['season'] = (int) $hits[2];
            $episodeArr['episode'] = (int) $hits[3];
        }
        // S2010E05 and S2010.E05
        elseif (preg_match('/^(.*?)[^a-z0-9]s(\d{4})[^a-z0-9]?e(\d{1,3})[^a-z0-9]?/i', $relname, $hits)) {
            $markerCanFollowTitleNumber = true;
            $episodeArr['season'] = (int) $hits[2];
            $episodeArr['episode'] = (int) $hits[3];
        }
        // S01
        elseif (preg_match('/^(.*?)[^a-z0-9]s(\d{1,2})[^a-z0-9]?/i', $relname, $hits)) {
            $markerCanFollowTitleNumber = true;
            $episodeArr['season'] = (int) $hits[2];
            $episodeArr['episode'] = 'all';
        }
        // S01D1 and S1D1
        elseif (preg_match('/^(.*?)[^a-z0-9]s(\d{1,2})[^a-z0-9]?d\d{1}[^a-z0-9]?/i', $relname, $hits)) {
            $markerCanFollowTitleNumber = true;
            $episodeArr['season'] = (int) $hits[2];
            $episodeArr['episode'] = 'all';
        }
        // 1x01 and 101
        elseif (preg_match('/^(.*?)[^a-z0-9](\d{1,2})x(\d{1,3})[^a-z0-9]?/i', $relname, $hits)) {
            $markerCanFollowTitleNumber = true;
            $episodeArr['season'] = (int) $hits[2];
            $episodeArr['episode'] = (int) $hits[3];
        }
        // 2009.01.01 and 2009-01-01
        elseif (preg_match('/^(.*?)[^a-z0-9](?P<airdate>(19|20)(\d{2})[.\/-](\d{2})[.\/-](\d{2}))[^a-z0-9]?/i', $relname, $hits)) {
            $episodeArr['season'] = 0;
            $episodeArr['episode'] = 0;
            $ts = strtotime(preg_replace('/[^0-9]/i', '/', $hits['airdate']));
            $episodeArr['airdate'] = ($ts !== false) ? date('Y-m-d', $ts) : '';
        }
        // 01.01.2009
        elseif (preg_match('/^(.*?)[^a-z0-9](?P<airdate>(\d{2})[^a-z0-9](\d{2})[^a-z0-9](19|20)(\d{2}))[^a-z0-9]?/i', $relname, $hits)) {
            $episodeArr['season'] = 0;
            $episodeArr['episode'] = 0;
            $ts = strtotime(preg_replace('/[^0-9]/i', '/', $hits['airdate']));
            $episodeArr['airdate'] = ($ts !== false) ? date('Y-m-d', $ts) : '';
        }
        // 01.01.09
        elseif (preg_match('/^(.*?)[^a-z0-9](\d{2})[^a-z0-9](\d{2})[^a-z0-9](\d{2})[^a-z0-9]?/i', $relname, $hits)) {
            $year = ($hits[4] <= 99 && $hits[4] > 15) ? '19'.$hits[4] : '20'.$hits[4];
            $airdate = $year.'/'.$hits[2].'/'.$hits[3];
            $episodeArr['season'] = 0;
            $episodeArr['episode'] = 0;
            $ts = strtotime($airdate);
            $episodeArr['airdate'] = ($ts !== false) ? date('Y-m-d', $ts) : '';
        }
        // 2009.E01
        elseif (preg_match('/^(.*?)[^a-z0-9]20(\d{2})[^a-z0-9](\d{1,3})[^a-z0-9]?/i', $relname, $hits)) {
            $episodeArr['season'] = '20'.$hits[2];
            $episodeArr['episode'] = (int) $hits[3];
        }
        // 2009.Part1
        elseif (preg_match('/^(.*?)[^a-z0-9](19|20)(\d{2})[^a-z0-9]Part(\d{1,2})[^a-z0-9]?/i', $relname, $hits)) {
            $episodeArr['season'] = $hits[2].$hits[3];
            $episodeArr['episode'] = (int) $hits[4];
        }
        // Part1/Pt1
        elseif (preg_match('/^(.*?)[^a-z0-9](?:Part|Pt)[^a-z0-9](\d{1,2})[^a-z0-9]?/i', $relname, $hits)) {
            $episodeArr['season'] = 1;
            $episodeArr['episode'] = (int) $hits[2];
        }
        // Band.Of.Brothers.EP06.Bastogne.DVDRiP.XviD-DEiTY
        elseif (preg_match('/^(.*?)[^a-z0-9]EP?[^a-z0-9]?(\d{1,3})/i', $relname, $hits)) {
            $markerCanFollowTitleNumber = true;
            $episodeArr['season'] = 1;
            $episodeArr['episode'] = (int) $hits[2];
        }
        // Anime style: [Fansub]_Show_Name_-_06_[quality] or Show_-_Episode_Title_-_06_[
        elseif (preg_match('/[_\s][-_][_\s](\d{1,3})[_\s]*[\[(]/i', $relname, $hits)) {
            $episodeArr['season'] = 1;
            $episodeArr['episode'] = (int) $hits[1];
            $markerOffset = (int) strpos($relname, $hits[0]);
        }
        // Season.1
        elseif (preg_match('/^(.*?)[^a-z0-9]Seasons?[^a-z0-9]?(\d{1,2})/i', $relname, $hits)) {
            $markerCanFollowTitleNumber = true;
            $episodeArr['season'] = (int) $hits[2];
            $episodeArr['episode'] = 'all';
        }

        // Every other branch captures the text before its marker as the first group.
        if ($episodeArr !== [] && $markerOffset === null) {
            $markerOffset = strlen($hits[1]) + 1;
        }

        return $episodeArr;
    }

    /**
     * Parses the cleaned release name to determine if it has a country appended.
     */
    private function parseCountry(string $showName): string
    {
        if (preg_match('/[^a-z0-9](US|UK|AU|NZ|CA|NL|Canada|Australia|America|United[^a-z0-9]States|United[^a-z0-9]Kingdom)/i', $showName, $countryMatch)) {
            $currentCountry = strtolower($countryMatch[1]);
            if ($currentCountry === 'canada') {
                $country = 'CA';
            } elseif ($currentCountry === 'australia') {
                $country = 'AU';
            } elseif ($currentCountry === 'america' || $currentCountry === 'united states') {
                $country = 'US';
            } elseif ($currentCountry === 'united kingdom') {
                $country = 'UK';
            } else {
                $country = strtoupper($countryMatch[1]);
            }
        } else {
            $country = '';
        }

        return $country;
    }

    /**
     * Supplementary to parseInfo
     * Cleans a derived local 'showname' for better matching probability
     */
    public function cleanName(string $str): string
    {
        $str = str_replace(['.', '_'], ' ', $str);

        $str = str_replace(['à', 'á', 'â', 'ã', 'ä', 'æ', 'À', 'Á', 'Â', 'Ã', 'Ä'], 'a', $str);
        $str = str_replace(['ç', 'Ç'], 'c', $str);
        $str = str_replace(['Σ', 'è', 'é', 'ê', 'ë', 'È', 'É', 'Ê', 'Ë'], 'e', $str);
        $str = str_replace(['ì', 'í', 'î', 'ï', 'Ì', 'Í', 'Î', 'Ï'], 'i', $str);
        $str = str_replace(['ò', 'ó', 'ô', 'õ', 'ö', 'Ò', 'Ó', 'Ô', 'Õ', 'Ö'], 'o', $str);
        $str = str_replace(['ù', 'ú', 'û', 'ü', 'ū', 'Ú', 'Û', 'Ü', 'Ū'], 'u', $str);
        $str = str_replace('ß', 'ss', $str);

        $str = str_replace('&', 'and', $str);
        $str = preg_replace('/^(history|discovery) channel/i', '', $str);
        $str = str_replace(["'", ':', '!', '"', '#', '*', "'", ',', '(', ')', '?'], '', $str);
        $str = str_replace('$', 's', $str);

        // Remove language tags that are commonly found in release names
        $str = preg_replace('/\b(German|French|Spanish|Italian|Dutch|Russian|Japanese|Korean|Chinese|Portuguese|Swedish|Norwegian|Danish|Finnish|Polish|Czech|Hungarian|Romanian|Greek|Turkish|Arabic|Hebrew|Hindi|Thai|Vietnamese|Indonesian|Malay|Tagalog|DL|Dubbed|Subbed|MULTI|MULTi)\b/i', '', $str);

        // Remove common subtitle/episode indicators that aren't part of the show title
        $str = preg_replace('/\s+-\s+.*(wo andere|where others|Arbeiten|Working).*$/i', '', $str);

        // Clean up trailing hyphens, episode numbers, and other artifacts
        $str = preg_replace('/\s*-\s*$/', '', $str);  // Trailing hyphen
        $str = preg_replace('/\s+\d{1,3}\s*$/', '', $str);  // Trailing episode number
        $str = preg_replace('/\s+-$/', '', $str);  // Another trailing hyphen cleanup

        $str = preg_replace('/\s{2,}/', ' ', $str);

        $str = trim($str, '"-');  // Trim quotes and hyphens from both ends

        return trim($str);
    }

    /**
     * The first show named identically to the release's show name, else the first whose name differs
     * only by a trailing parenthetical, else null. Shows are taken in the order the provider returned them.
     *
     * @template TShow
     *
     * @param  iterable<TShow>  $shows  search results that passed the caller's attribute and year checks
     * @param  callable(TShow): array<array-key, string>  $namesOf  the names a show is known by
     * @return TShow|null
     */
    protected function chooseShowByName(iterable $shows, string $releaseTitle, callable $namesOf): mixed
    {
        $sibling = null;
        foreach ($shows as $show) {
            $tier = $this->showTitleMatchTier($releaseTitle, $namesOf($show));
            if ($tier === 0) {
                return $show;
            }
            if ($tier === 1 && $sibling === null) {
                $sibling = $show;
            }
        }

        return $sibling;
    }

    /**
     * Convert 2012-24-07 to 2012-07-24
     */
    public function checkDate(bool|string|null $date): string
    {
        if (! empty($date)) {
            $chk = explode(' ', $date);
            $chkd = explode('-', $chk[0]);
            if ($chkd[1] > 12) {
                $ts = strtotime($chkd[1].' '.$chkd[2].' '.$chkd[0]);
                $date = ($ts !== false) ? date('Y-m-d H:i:s', $ts) : $date;
            }
        } else {
            $date = null;
        }

        return $date;
    }

    /**
     * Checks API response returns have all REQUIRED attributes set
     */
    public function checkRequiredAttr(mixed $array, string $type): bool
    {
        $required = ['failedToMatchType'];

        switch ($type) {
            case 'tvdbS':
                $required = ['tvdb_id', 'name', 'overview', 'first_air_time'];
                break;
            case 'tvdbE':
                $required = ['name', 'seasonNumber', 'number', 'aired', 'overview'];
                break;
            case 'tvmazeS':
                $required = ['id', 'name', 'summary', 'premiered', 'country'];
                break;
            case 'tvmazeE':
                $required = ['name', 'season', 'number', 'airdate', 'summary'];
                break;
            case 'tmdbS':
                $required = ['id', 'name', 'overview', 'first_air_date', 'origin_country'];
                break;
            case 'tmdbE':
                $required = ['name', 'season_number', 'episode_number', 'air_date', 'overview'];
                break;
            case 'traktS':
                $required = ['title', 'ids'];
                break;
            case 'traktE':
                $required = ['title', 'season', 'number'];
                break;
        }

        foreach ($required as $req) {
            if (! \in_array($type, ['tmdbS', 'tmdbE', 'traktS', 'traktE'], true)) {
                if (! isset($array->$req)) {
                    return false;
                }
            } elseif (! isset($array[$req])) {
                return false;
            }
        }

        return true;
    }

    /**
     * The video's external IDs in the given columns: numeric IDs as int, the IMDb ID as a string,
     * and 0 or '' for a video that does not exist.
     *
     * @param  list<string>  $columns
     * @return array<string, int|string>
     */
    protected function getAllSiteIdsFromVideoID(int $videoId, array $columns = ['tmdb', 'tvdb', 'imdb']): array
    {
        $result = Video::query()
            ->where('id', $videoId)
            ->first($columns);

        $ids = [];
        foreach ($columns as $column) {
            $value = $result?->getAttribute($column);
            $ids[$column] = $column === 'imdb' ? (string) ($value ?? '') : (int) ($value ?? 0);
        }

        return $ids;
    }

    /**
     * Look up TMDB and Trakt IDs using TVDB ID and IMDB ID. Without $tmdbByImdb, TMDB is asked
     * by the TVDB ID only.
     *
     * @param  int  $tvdbId  TVDB show ID
     * @param  int|string  $imdbId  IMDB ID (numeric, without 'tt' prefix)
     * @return array<string, mixed> ['tmdb' => int, 'trakt' => int]
     */
    protected function lookupExternalIds(int $tvdbId, int|string $imdbId, bool $tmdbByImdb = true): array
    {
        $result = ['tmdb' => 0, 'trakt' => 0];

        try {
            // Try to get TMDB ID via TMDB's find endpoint
            $tmdbClient = app(TmdbClient::class);
            if ($tmdbClient->isConfigured()) {
                // Try TVDB ID first
                if ($tvdbId > 0) {
                    $tmdbIds = $tmdbClient->lookupTvShowIds($tvdbId, 'tvdb');
                    if ($tmdbIds !== null) {
                        $result['tmdb'] = $tmdbIds['tmdb'] ?? 0;
                    }
                }
                // Try IMDB ID if TMDB not found
                if ($tmdbByImdb && $result['tmdb'] === 0 && ! empty($imdbId) && imdb_id_is_valid($imdbId)) {
                    $tmdbIds = $tmdbClient->lookupTvShowIds($imdbId, 'imdb');
                    if ($tmdbIds !== null) {
                        $result['tmdb'] = $tmdbIds['tmdb'] ?? 0;
                    }
                }
            }

            // Try to get Trakt ID via Trakt's search endpoint
            $traktService = app(TraktService::class);
            if ($traktService->isConfigured()) {
                // Try TVDB ID first
                if ($tvdbId > 0) {
                    $traktIds = $traktService->lookupShowIds($tvdbId, 'tvdb');
                    if ($traktIds !== null && ! empty($traktIds['trakt'])) {
                        $result['trakt'] = (int) $traktIds['trakt'];
                        // Also get TMDB if we didn't find it above
                        if ($result['tmdb'] === 0 && ! empty($traktIds['tmdb'])) {
                            $result['tmdb'] = (int) $traktIds['tmdb'];
                        }

                        return $result;
                    }
                }

                // Try IMDB ID as fallback
                if (! empty($imdbId) && imdb_id_is_valid($imdbId)) {
                    $traktIds = $traktService->lookupShowIds($imdbId, 'imdb');
                    if ($traktIds !== null && ! empty($traktIds['trakt'])) {
                        $result['trakt'] = (int) $traktIds['trakt'];
                        if ($result['tmdb'] === 0 && ! empty($traktIds['tmdb'])) {
                            $result['tmdb'] = (int) $traktIds['tmdb'];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // Silently fail - external ID lookup is optional enrichment
        }

        return $result;
    }

    /**
     * Print the full-season match line.
     */
    protected function outputFullSeasonMatch(string $cleanName): void
    {
        if (! $this->echooutput) {
            return;
        }

        cli()->primaryOver('    → ');
        cli()->headerOver($this->truncateTitle($cleanName));
        cli()->primaryOver(' → ');
        cli()->primary('Full Season matched');
    }

    /**
     * Print the episode match line. Without $withAirdate the season and episode are always
     * printed; with it they are printed when both are set, otherwise the airdate when there is one.
     */
    protected function outputEpisodeMatch(
        string $cleanName,
        ?string $seriesNo,
        ?string $episodeNo,
        mixed $airdate,
        string $providerName,
        bool $withAirdate,
    ): void {
        if (! $this->echooutput) {
            return;
        }

        cli()->primaryOver('    → ');
        cli()->headerOver($this->truncateTitle($cleanName));
        if (! $withAirdate || ($seriesNo !== '' && $episodeNo !== '')) {
            cli()->primaryOver(' S');
            cli()->warningOver(sprintf('%02d', $seriesNo));
            cli()->primaryOver('E');
            cli()->warningOver(sprintf('%02d', $episodeNo));
        } elseif (! empty($airdate)) {
            cli()->primaryOver(' | ');
            cli()->warningOver((string) $airdate);
        }
        cli()->primaryOver(' ✓ ');
        cli()->primary('MATCHED ('.$providerName.')');
    }

    /**
     * Print the line for a show whose episode was not found; with $withAirdate it carries the
     * airdate when there is one.
     */
    protected function outputEpisodeNotFound(string $cleanName, mixed $airdate, bool $withAirdate): void
    {
        if (! $this->echooutput) {
            return;
        }

        cli()->primaryOver('    → ');
        cli()->alternateOver($this->truncateTitle($cleanName));
        if ($withAirdate && ! empty($airdate)) {
            cli()->primaryOver(' | ');
            cli()->warningOver((string) $airdate);
        }
        cli()->primaryOver(' → ');
        cli()->warning('Episode not found');
    }

    /**
     * Truncates title for display.
     */
    protected function truncateTitle(string $title, int $maxLength = 45): string
    {
        if (mb_strlen($title) <= $maxLength) {
            return $title;
        }

        return mb_substr($title, 0, $maxLength - 3).'...';
    }
}
