<?php

declare(strict_types=1);

namespace Tests\Unit\Services\TvProcessing;

use App\Services\TvProcessing\Pipes\AbstractTvProviderPipe;
use App\Services\TvProcessing\Pipes\TmdbPipe;
use App\Services\TvProcessing\Pipes\TraktPipe;
use App\Services\TvProcessing\Pipes\TvdbPipe;
use App\Services\TvProcessing\Pipes\TvMazePipe;
use App\Services\TvProcessing\Providers\TmdbProvider;
use App\Services\TvProcessing\Providers\TraktProvider;
use App\Services\TvProcessing\Providers\TvdbProvider;
use App\Services\TvProcessing\Providers\TvMazeProvider;
use App\Services\TvProcessing\TvProcessingPassable;
use App\Services\TvProcessing\TvProcessingResult;
use App\Services\TvProcessing\TvReleaseContext;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pins the provider calls each external TV pipe makes, including the exact getEpisodeInfo() argument lists.
 */
final class ExternalTvProviderPipeCallsTest extends TestCase
{
    private const RELEASE_ID = 99;

    private const VIDEO_ID = 77;

    private const SITE_ID = 200;

    /**
     * @return array<string, array{class-string<AbstractTvProviderPipe>, class-string, string, list<list<mixed>>}>
     */
    public static function pipes(): array
    {
        return [
            'tvmaze passes three arguments' => [TvMazePipe::class, TvMazeProvider::class, 'tvmaze', [
                [self::SITE_ID, -1, -1],
                [self::SITE_ID, 2, 3],
                [self::SITE_ID, -1, -1],
            ]],
            'trakt passes four arguments' => [TraktPipe::class, TraktProvider::class, 'trakt', [
                [self::SITE_ID, -1, -1, self::VIDEO_ID],
                [self::SITE_ID, 2, 3, self::VIDEO_ID],
                [self::SITE_ID, -1, -1, self::VIDEO_ID],
            ]],
            'tvdb passes four arguments' => [TvdbPipe::class, TvdbProvider::class, 'tvdb', [
                [self::SITE_ID, -1, -1, self::VIDEO_ID],
                [self::SITE_ID, 2, 3, self::VIDEO_ID],
                [self::SITE_ID, -1, -1, self::VIDEO_ID],
            ]],
            'tmdb passes five arguments' => [TmdbPipe::class, TmdbProvider::class, 'tmdb', [
                [self::SITE_ID, -1, -1, '', self::VIDEO_ID],
                [self::SITE_ID, 2, 3, '', self::VIDEO_ID],
                [self::SITE_ID, -1, -1, '', self::VIDEO_ID],
            ]],
        ];
    }

    /**
     * @param  class-string<AbstractTvProviderPipe>  $pipeClass
     * @param  class-string  $providerClass
     * @param  list<list<mixed>>  $expectedCalls
     */
    #[Test]
    #[DataProvider('pipes')]
    public function a_new_show_requests_episodes_with_the_pipe_specific_arguments(
        string $pipeClass,
        string $providerClass,
        string $property,
        array $expectedCalls,
    ): void {
        $episodeInfoCalls = [];
        $provider = Mockery::mock($providerClass);
        $provider->shouldReceive('getByRelease')->once()->andReturn(0);
        $provider->shouldReceive('getShowInfo')->once()->with('Sterling Point')->andReturn([
            $property => self::SITE_ID, 'poster' => 'poster.jpg',
        ]);
        $provider->shouldReceive('add')->once()->andReturn(self::VIDEO_ID);
        $provider->shouldReceive('getPoster')->andReturn(1);
        $provider->shouldReceive('getBanner')->andReturnTrue();
        $provider->shouldReceive('countEpsByVideoID')->once()->with(self::VIDEO_ID)->andReturnFalse();
        $provider->shouldReceive('getEpisodeInfo')->andReturnUsing(
            function (mixed ...$arguments) use (&$episodeInfoCalls): bool {
                $episodeInfoCalls[] = $arguments;

                return false;
            },
        );
        $provider->shouldReceive('getBySeasonEp')->andReturnFalse();
        $provider->shouldReceive('getByEpisodeTitle')->once()->andReturnFalse();
        $provider->shouldReceive('setVideoIdFound')->once()->with(self::VIDEO_ID, self::RELEASE_ID, 0);

        $result = $this->process($pipeClass, $property, $provider, [
            'season' => 'S02', 'episode' => 'E03', 'airdate' => '2024-01-05',
        ]);

        $this->assertSame($expectedCalls, $episodeInfoCalls);
        $this->assertSame([
            'status' => TvProcessingResult::STATUS_NOT_FOUND,
            'video_id' => null,
            'episode_id' => null,
            'debug' => ['video_id' => self::VIDEO_ID, 'episode_not_found' => true],
        ], $result);
    }

    /**
     * @param  class-string<AbstractTvProviderPipe>  $pipeClass
     * @param  class-string  $providerClass
     * @param  list<list<mixed>>  $expectedCalls
     */
    #[Test]
    #[DataProvider('pipes')]
    public function a_new_show_is_stored_with_the_pipe_specific_artwork_and_country(
        string $pipeClass,
        string $providerClass,
        string $property,
        array $expectedCalls,
    ): void {
        $added = [];
        $provider = Mockery::mock($providerClass);
        $provider->shouldReceive('getByRelease')->once()->andReturn(0);
        $provider->shouldReceive('getShowInfo')->once()->andReturn([
            $property => self::SITE_ID, 'poster' => 'poster.jpg', 'country' => 'GB',
        ]);
        $provider->shouldReceive('add')->once()->andReturnUsing(function (array $show) use (&$added): int {
            $added = $show;

            return self::VIDEO_ID;
        });
        if ($pipeClass === TraktPipe::class) {
            $provider->shouldNotReceive('getPoster');
        } else {
            $provider->shouldReceive('getPoster')->once()->with(self::VIDEO_ID)->andReturn(1);
        }
        if ($pipeClass === TvdbPipe::class) {
            $provider->shouldReceive('getBanner')->once()->with(self::VIDEO_ID, self::SITE_ID)->andReturnTrue();
        } else {
            $provider->shouldNotReceive('getBanner');
        }
        $provider->shouldReceive('setVideoIdFound')->once()->with(self::VIDEO_ID, self::RELEASE_ID, 0);

        $result = $this->process($pipeClass, $property, $provider, [
            'season' => 'S02', 'episode' => 'all', 'airdate' => '', 'country' => 'x',
        ]);

        $this->assertSame([
            'status' => TvProcessingResult::STATUS_MATCHED,
            'video_id' => self::VIDEO_ID,
            'episode_id' => 0,
            'debug' => ['full_season' => true],
        ], $result);
        $this->assertSame(match ($pipeClass) {
            TvdbPipe::class => '',
            default => 'GB',
        }, $added['country']);
    }

    /**
     * @param  class-string<AbstractTvProviderPipe>  $pipeClass
     * @param  class-string  $providerClass
     * @param  list<list<mixed>>  $expectedCalls
     */
    #[Test]
    #[DataProvider('pipes')]
    public function a_known_show_without_the_provider_id_matches_from_the_local_episode_list(
        string $pipeClass,
        string $providerClass,
        string $property,
        array $expectedCalls,
    ): void {
        $provider = Mockery::mock($providerClass);
        $provider->shouldReceive('getByRelease')->once()->andReturn(self::VIDEO_ID);
        $siteLookup = $pipeClass === TraktPipe::class ? 'getSiteIDFromVideoID' : 'getSiteByID';
        $provider->shouldReceive($siteLookup)->once()->with($property, self::VIDEO_ID)->andReturnFalse();
        $provider->shouldNotReceive('getShowInfo');
        $provider->shouldNotReceive('getEpisodeInfo');
        $provider->shouldNotReceive('getPoster');
        $provider->shouldReceive('getBySeasonEp')->once()->with(self::VIDEO_ID, '2', '3', '')->andReturn(5);
        $provider->shouldReceive('setVideoIdFound')->once()->with(self::VIDEO_ID, self::RELEASE_ID, 5);

        $result = $this->process($pipeClass, $property, $provider, ['season' => 'S02', 'episode' => 'E03']);

        $this->assertSame([
            'status' => TvProcessingResult::STATUS_MATCHED,
            'video_id' => self::VIDEO_ID,
            'episode_id' => 5,
            'debug' => [],
        ], $result);
    }

    /**
     * @param  class-string<AbstractTvProviderPipe>  $pipeClass
     * @param  array<string, mixed>  $parsedInfo
     * @return array<string, mixed> the pipe's own result entry
     */
    private function process(string $pipeClass, string $property, MockInterface $provider, array $parsedInfo): array
    {
        $pipe = (new $pipeClass)->setEchoOutput(false);
        (new \ReflectionProperty($pipeClass, $property))->setValue($pipe, $provider);

        $passable = new TvProcessingPassable(new TvReleaseContext(self::RELEASE_ID, 'Sterling.Point.S02E03', 1, 5000), debug: true);
        $passable->setParsedInfo(['name' => 'Sterling Point', 'cleanname' => 'Sterling Point', ...$parsedInfo]);

        $pipe->handle($passable, static fn (TvProcessingPassable $handled): TvProcessingPassable => $handled);

        return $passable->providerResults[$pipe->getName()];
    }
}
