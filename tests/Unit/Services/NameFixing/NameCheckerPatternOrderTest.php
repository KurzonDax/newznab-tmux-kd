<?php

declare(strict_types=1);

namespace Tests\Unit\Services\NameFixing;

use App\Services\NameFixing\Checkers\AbstractNameChecker;
use App\Services\NameFixing\Checkers\AppNameChecker;
use App\Services\NameFixing\Checkers\GameNameChecker;
use App\Services\NameFixing\Checkers\MovieNameChecker;
use App\Services\NameFixing\Checkers\TvNameChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Pins which pattern wins, its method label and the name each NFO-pattern checker returns. */
class NameCheckerPatternOrderTest extends TestCase
{
    /** @return iterable<string, array{class-string<AbstractNameChecker>, string, string, string}> */
    public static function patternMatches(): iterable
    {
        yield 'movie uhd_hdr' => [MovieNameChecker::class, 'Movie.Name.2023.2160p.HDR10.BluRay.HEVC-GROUP', '4K/UHD with HDR', 'Movie.Name.2023.2160p.HDR10.BluRay.HEVC-GROUP'];
        yield 'movie uhd_remux' => [MovieNameChecker::class, 'Movie.Name.2023.2160p.Complete.UHD.x265-GROUP', '4K REMUX', 'Movie.Name.2023.2160p.Complete.UHD.x265-GROUP'];
        yield 'movie streaming_4k' => [MovieNameChecker::class, 'Movie.Name.2023.2160p.AMZN.WEB-DL.HDR10.HEVC-GROUP', '4K Streaming service', 'Movie.Name.2023.2160p.AMZN.WEB-DL.HDR10.HEVC-GROUP'];
        yield 'movie streaming_hd' => [MovieNameChecker::class, 'Movie.Name.2023.1080p.NF.WEB-DL.x264-GROUP', 'HD Streaming service', 'Movie.Name.2023.1080p.NF.WEB-DL.x264-GROUP'];
        yield 'movie year_res_vcodec' => [MovieNameChecker::class, 'Movie.Name.2023.1080p.x264-GROUP', 'Title.year.Text.res.vcod.group', 'Movie.Name.2023.1080p.x264-GROUP'];
        yield 'movie year_source_vcodec_res' => [MovieNameChecker::class, 'Movie.Name.2023.BluRay.x264.1080p-GROUP', 'Title.year.source.vcodec.res.group', 'Movie.Name.2023.BluRay.x264.1080p-GROUP'];
        yield 'movie year_source_vcodec_acodec' => [MovieNameChecker::class, 'Movie.Name.2023.BluRay.x264.DTS-GROUP', 'Title.year.source.vcodec.acodec.group', 'Movie.Name.2023.BluRay.x264.DTS-GROUP'];
        yield 'movie res_source_acodec_vcodec' => [MovieNameChecker::class, 'Movie.Name.1080p.BluRay.DTS.x264-GROUP', 'Title.year.resolution.source.acodec.vcodec.group', 'Movie.Name.1080p.BluRay.DTS.x264-GROUP'];
        yield 'movie res_acodec_source_year' => [MovieNameChecker::class, 'Movie.Name.1080p.DTS.BluRay.2023-GROUP', 'Title.resolution.acodec.eptitle.source.year.group', 'Movie.Name.1080p.DTS.BluRay.2023-GROUP'];
        yield 'movie multi_language' => [MovieNameChecker::class, 'Movie.Name.FRENCH.2023.DTS.BluRay-GROUP', 'Title.language.year.acodec.src', 'Movie.Name.FRENCH.2023.DTS.BluRay-GROUP'];
        yield 'movie generic' => [MovieNameChecker::class, 'Movie.Name.2023.1080p.Extended.BluRay-GROUP', 'Title.year.res.source.group', 'Movie.Name.2023.1080p.Extended.BluRay-GROUP'];
        yield 'tv streaming_4k_hdr' => [TvNameChecker::class, 'Show.Name.S01E01.2160p.AMZN.WEB-DL.DV.HEVC-GROUP', 'Title.SxxExx.4K.streaming.source.hdr.vcodec', 'Show.Name.S01E01.2160p.AMZN.WEB-DL.DV.HEVC-GROUP'];
        yield 'tv streaming_hd' => [TvNameChecker::class, 'Show.Name.S01E01.1080p.NF.WEB-DL-GROUP', 'Title.SxxExx.res.streaming.source', 'Show.Name.S01E01.1080p.NF.WEB-DL-GROUP'];
        yield 'tv tv_res_source_vcodec' => [TvNameChecker::class, 'Show.Name.S01E01.720p.HDTV.x264-GROUP', 'Title.SxxExx.Text.resolution.source.vcodec.group', 'Show.Name.S01E01.720p.HDTV.x264-GROUP'];
        yield 'tv tv_audio_source_res_vcodec' => [TvNameChecker::class, 'Show.Name.S01E01.DD5.1.HDTV.720p.x264-GROUP', 'Title.SxxExx.acodec.source.res.vcodec.group', 'Show.Name.S01E01.DD5.1.HDTV.720p.x264-GROUP'];
        yield 'tv tv_source_vcodec' => [TvNameChecker::class, 'Show.Name.S01E01.HDTV.x264-GROUP', 'Title.SxxExx.source.vcodec.group', 'Show.Name.S01E01.HDTV.x264-GROUP'];
        yield 'tv tv_source_group' => [TvNameChecker::class, 'Show.Name.S01E01.Episode.Title.HDTV.GROUP', 'Title.SxxExx.Text.source.group', 'Show.Name.S01E01.Episode.Title.HDTV.GROUP'];
        yield 'tv tv_year_season' => [TvNameChecker::class, 'Show.Name.2023.1x01.HDTV-GROUP', 'Title.year.###(season/episode).source.group', 'Show.Name.2023.1x01.HDTV-GROUP'];
        yield 'tv tv_with_year' => [TvNameChecker::class, 'Show.Name.S01E01.Title.2023.GROUP', 'Title.SxxExx.Text.year.group', 'Show.Name.S01E01.Title.2023.GROUP'];
        yield 'tv daily_show' => [TvNameChecker::class, 'Daily.Show.2023.12.15.720p.HDTV-GROUP', 'Daily show with date', 'Daily.Show.2023.12.15.720p.HDTV-GROUP'];
        yield 'tv sports' => [TvNameChecker::class, 'NBA_2023.12.15.NBA.Lakers.vs.Celtics.720p', 'Sports', '_2023.12.15.NBA.Lakers.vs.Celtics.720p'];
        yield 'tv complete_season' => [TvNameChecker::class, 'Show.Name.S01.COMPLETE.1080p.WEB-DL-GROUP', 'Complete season', 'Show.Name.S01.COMPLETE.1080p.WEB-DL-GROUP'];
        yield 'tv anime' => [TvNameChecker::class, 'Anime.Name.001.1080p.HEVC.10bit-GROUP', 'Anime episode', 'Anime.Name.001.1080p.HEVC.10bit-GROUP'];
        yield 'game modern_console' => [GameNameChecker::class, 'Game.Name.NSW.Update-VENOM', 'Modern console release', 'Game.Name.NSW.Update-VENOM'];
        yield 'game region_console' => [GameNameChecker::class, 'Game.Name.USA.PSP.Something', 'Videogames with region', 'Game.Name.USA.PSP.Something'];
        yield 'game console_scene_group' => [GameNameChecker::class, 'Game.Name.NSW.PLAZA.Something', 'Console with scene group', 'Game.Name.NSW.PLAZA.Something'];
        yield 'game pc_scene_group' => [GameNameChecker::class, 'Game.Name.PC.CODEX.Edition', 'PC game with scene group', 'Game.Name.PC.CODEX.Edition'];
        yield 'game dlc_update' => [GameNameChecker::class, 'Game.Name.Update.v1.2.CODEX.Fix', 'DLC/Update', 'Game.Name.Update.v1.2.CODEX.Fix'];
        yield 'game outlaws' => [GameNameChecker::class, 'Game.Name.Something-OUTLAWS', 'PC Games -OUTLAWS', 'Game.Name.Something-PC GAME OUTLAWS'];
        yield 'game alias' => [GameNameChecker::class, 'Game.Name.Something-ALiAS', 'PC Games -ALiAS', 'Game.Name.Something PC GAME ALiAS'];
        yield 'game gog' => [GameNameChecker::class, 'Game.Name.GOG.Galaxy.Edition', 'GOG release', 'Game.Name.GOG.Galaxy.Edition'];
        yield 'game repack' => [GameNameChecker::class, 'Game.Name.REPACK.FitGirl.Edition', 'Game REPACK', 'Game.Name.REPACK.FitGirl.Edition'];
        yield 'app with_keygen' => [AppNameChecker::class, 'Some.App.v1.2.Incl.Keygen.Something', 'Apps with keygen/patch', 'Some.App.v1.2.Incl.Keygen.Something'];
        yield 'app adobe' => [AppNameChecker::class, 'Adobe.Photoshop.2023.x64.Full', 'Adobe apps', 'Adobe.Photoshop.2023.x64.Full'];
        yield 'app microsoft' => [AppNameChecker::class, 'Microsoft.Office.2021.Pro.Plus', 'Microsoft apps', 'Microsoft.Office.2021.Pro.Plus'];
        yield 'app microsoft over windows' => [AppNameChecker::class, 'Microsoft.Office.2021.x64.Pro', 'Microsoft apps', 'Microsoft.Office.2021.x64.Pro'];
        yield 'app windows' => [AppNameChecker::class, 'Some.Tool.123.win64.portable.Edition', 'Windows apps', 'Some.Tool.123.win64.portable.Edition'];
        yield 'app macos' => [AppNameChecker::class, 'Some.Tool.MacOS.Edition', 'macOS apps', 'Some.Tool.MacOS.Edition'];
        yield 'app linux' => [AppNameChecker::class, 'Some.Tool.Ubuntu.x64.Edition', 'Linux apps', 'Some.Tool.Ubuntu.x64.Edition'];
        yield 'app with_version' => [AppNameChecker::class, 'Some.Tool.v1.2.3.Portable.Edition', 'Software with version', 'Some.Tool.v1.2.3.Portable.Edition'];
    }

    /** @param class-string<AbstractNameChecker> $checker */
    #[DataProvider('patternMatches')]
    public function test_the_first_matching_pattern_names_the_release(string $checker, string $text, string $method, string $newName): void
    {
        $instance = new $checker;
        $result = $instance->check((object) [], $text);

        $this->assertNotNull($result);
        $this->assertSame($method, $result->method);
        $this->assertSame($newName, $result->newName);
        $this->assertSame($instance->getName(), $result->checkerName);
    }

    /** @return iterable<string, array{class-string<AbstractNameChecker>}> */
    public static function checkers(): iterable
    {
        yield 'movie' => [MovieNameChecker::class];
        yield 'tv' => [TvNameChecker::class];
        yield 'game' => [GameNameChecker::class];
        yield 'app' => [AppNameChecker::class];
    }

    /** @param class-string<AbstractNameChecker> $checker */
    #[DataProvider('checkers')]
    public function test_text_no_pattern_matches_gives_no_result(string $checker): void
    {
        $this->assertNull((new $checker)->check((object) [], 'plain words'));
    }
}
