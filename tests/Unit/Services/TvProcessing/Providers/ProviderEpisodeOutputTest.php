<?php

declare(strict_types=1);

namespace Tests\Unit\Services\TvProcessing\Providers;

use App\Models\Video;
use App\Services\FanartTvService;
use App\Services\TraktService;
use App\Services\TvProcessing\Providers\TmdbProvider;
use App\Services\TvProcessing\Providers\TraktProvider;
use App\Services\TvProcessing\Providers\TvdbProvider;
use App\Services\TvProcessing\Providers\TvMazeProvider;
use CanIHaveSomeCoffee\TheTVDbAPI\TheTVDbAPI;
use DariusIII\TVMaze\TVMaze as TvMazeClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;
use Tests\Support\ProductionTables;
use Tests\TestCase;

use function Termwind\renderUsing;

/**
 * Pins the console lines each provider's processSite() prints for an airdate-only episode revisit.
 */
final class ProviderEpisodeOutputTest extends TestCase
{
    /**
     * @return array<string, array{string, int|false, string}>
     */
    public static function lines(): array
    {
        return [
            'trakt matched' => ['trakt', 7, '    → The Daily Show S00E00 ✓ MATCHED (Trakt)'],
            'trakt episode not found' => ['trakt', false, '    → The Daily Show → Episode not found'],
            'tvmaze matched' => ['tvmaze', 7, '    → The Daily Show S00E00 ✓ MATCHED (TVMaze)'],
            'tvmaze episode not found' => ['tvmaze', false, '    → The Daily Show → Episode not found'],
            'tmdb matched' => ['tmdb', 7, '    → The Daily Show S00E00 ✓ MATCHED (TMDB)'],
            'tmdb episode not found' => ['tmdb', false, '    → The Daily Show | 2024-01-05 → Episode not found'],
            'tvdb matched' => ['tvdb', 7, '    → The Daily Show | 2024-01-05 ✓ MATCHED (TVDB)'],
            'tvdb episode not found' => ['tvdb', false, '    → The Daily Show | 2024-01-05 → Episode not found'],
        ];
    }

    #[Test]
    #[DataProvider('lines')]
    public function an_airdate_only_revisit_prints_the_provider_line(string $source, int|false $episodeId, string $expectedLine): void
    {
        ProductionTables::fromAuthority()->create('releases');
        $provider = match ($source) {
            'trakt' => new OutputTraktProvider(Mockery::mock(TraktService::class)),
            'tvmaze' => new OutputTvMazeProvider(Mockery::mock(TvMazeClient::class)),
            'tmdb' => new OutputTmdbProvider,
            'tvdb' => new OutputTvdbProvider(Mockery::mock(TheTVDbAPI::class)),
        };
        $provider->episodeId = $episodeId;

        $stream = fopen('php://output', 'wb');
        renderUsing(new StreamOutput($stream, OutputInterface::VERBOSITY_NORMAL, false));
        ob_start();
        try {
            $provider->processSite('', '', 1);
        } finally {
            $output = (string) ob_get_clean();
            renderUsing(null);
        }

        $lines = explode("\n", (string) preg_replace('/\e\[[0-9;]*m/', '', $output));
        $this->assertSame(['    → The Daily Show → Found in DB', $expectedLine], array_slice($lines, 0, 2));
    }
}

/**
 * Serves one airdate-only revisit of a stored show and stubs every lookup and write.
 */
trait ServesOneAirdateRevisit
{
    public int|false $episodeId = false;

    public function getTvReleases(string $groupID = '', string $guidChar = '', int $lookupSetting = 1, int $status = 0): array|\Illuminate\Database\Eloquent\Collection|int|Collection // @phpstan-ignore missingType.generics
    {
        return collect([['id' => 99, 'searchname' => 'The.Daily.Show.2024.01.05.720p.HDTV.x264-GRP', 'videos_id' => 10]]);
    }

    public function getByRelease(array $showInfo, int $type, int $source = 0, int $fallbackVideoId = 0): int
    {
        return 10;
    }

    public function getSiteIDFromVideoID(string $siteColumn, int $videoID): mixed
    {
        return 500;
    }

    public function getSiteByID(string $column, int $id): Model|bool|Builder|Video|int|string // @phpstan-ignore missingType.generics
    {
        return 500;
    }

    public function getLocalZoneFromVideoID(int $videoID): string
    {
        return '';
    }

    public function countEpsByVideoID(int $videoId): bool
    {
        return true;
    }

    public function getBySeasonEp(int|string $id, int|string $series, int|string $episode, string $airdate = ''): bool|int
    {
        return $this->episodeId;
    }

    public function setVideoIdFound(int $videoId, int $releaseId, int $episodeId): void {}

    public function setVideoNotFound(mixed $status, mixed $Id): void {}
}

final class OutputTraktProvider extends TraktProvider
{
    use ServesOneAirdateRevisit;

    public function __construct(TraktService $client)
    {
        $this->client = $client;
        $this->echooutput = true;
        $this->titleCache = [];
    }

    public function getEpisodeInfo(int|string $siteId, int|string $series, int|string $episode, int $videoId = 0): array|bool
    {
        return false;
    }
}

final class OutputTvMazeProvider extends TvMazeProvider
{
    use ServesOneAirdateRevisit;

    public function __construct(TvMazeClient $client)
    {
        $this->client = $client;
        $this->echooutput = true;
        $this->titleCache = [];
    }

    public function getEpisodeInfo(int|string $siteId, int|string $series, int|string $episode, string $airDate = '', int $videoId = 0): array|bool
    {
        return false;
    }
}

final class OutputTmdbProvider extends TmdbProvider
{
    use ServesOneAirdateRevisit;

    public function __construct()
    {
        $this->echooutput = true;
        $this->titleCache = [];
    }

    public function getEpisodeInfo(int|string $siteId, int|string $series, int|string $episode, string $airdate = '', int $videoId = 0): bool|array
    {
        return false;
    }
}

final class OutputTvdbProvider extends TvdbProvider
{
    use ServesOneAirdateRevisit;

    public function __construct(TheTVDbAPI $client)
    {
        $this->client = $client;
        $this->echooutput = true;
        $this->titleCache = [];
        (new \ReflectionProperty(TvdbProvider::class, 'local'))->setValue($this, false);
        (new \ReflectionProperty(TvdbProvider::class, 'fanart'))->setValue($this, new FanartTvService(''));
    }

    public function getEpisodeInfo(int|string $siteId, int|string $series, int|string $episode, int $videoId = 0): bool|array
    {
        return false;
    }
}
