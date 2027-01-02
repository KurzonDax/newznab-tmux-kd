<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Category;
use App\Services\Categorization\Categorizers\XxxCategorizer;
use App\Services\Categorization\ReleaseContext;
use App\Services\NameFixing\Extractors\ObfuscatedSubjectExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tests\Support\RunsCategorizationPipeline;

class XxxCategorizationTest extends TestCase
{
    use RunsCategorizationPipeline;

    /**
     * @return array<string, array{0: string, 1: int, 2: string}>
     */
    public static function vrReleasesProvider(): array
    {
        return [
            'StockingsVR GearVR release' => [
                'StockingsVR.com.Lady.Lyne.You.Can.Watch.with.DD.Cup.Lady.Lyne.GearVR.1080p',
                Category::XXX_VR,
                'vr_site',
            ],
            'Known VR site with VR180' => [
                'SexBabesVR.23.10.20.Virtual.Reality.VR180.3D.SBS.2160p-VRSins',
                Category::XXX_VR,
                'vr_site',
            ],
            'Generic VR site with GearVR' => [
                'SomeNewSiteVR.com.Performer.GearVR.1080p',
                Category::XXX_VR,
                'vr_site_generic',
            ],
            'VR device with known studio' => [
                'Brazzers.24.01.15.Performer.Oculus.Quest3.1080p',
                Category::XXX_VR,
                'vr_device',
            ],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function nonVrReleasesProvider(): array
    {
        return [
            'Regular movie release' => [
                'Some.Movie.2024.1080p.BluRay.x264-GROUP',
                Category::MOVIE_HD,
            ],
        ];
    }

    #[DataProvider('vrReleasesProvider')]
    public function test_vr_releases_are_categorized_as_xxx_vr(string $releaseName, int $expectedCategoryId, string $expectedMatchedBy): void
    {
        $categorizer = new XxxCategorizer;
        $context = new ReleaseContext(releaseName: $releaseName);
        $result = $categorizer->categorize($context);

        $this->assertTrue($result->isSuccessful(), "Expected successful match for: {$releaseName}");
        $this->assertSame($expectedCategoryId, $result->categoryId, "Wrong category for: {$releaseName}");
        $this->assertSame($expectedMatchedBy, $result->matchedBy, "Wrong matched_by for: {$releaseName}");
    }

    #[DataProvider('vrReleasesProvider')]
    public function test_vr_releases_through_full_pipeline(string $releaseName, int $expectedCategoryId, string $expectedMatchedBy): void
    {
        $passable = $this->runPipeline($releaseName);

        $this->assertSame($expectedCategoryId, $passable->bestResult->categoryId, "Pipeline wrong category for: {$releaseName}");
        $this->assertSame($expectedMatchedBy, $passable->bestResult->matchedBy, "Pipeline wrong matched_by for: {$releaseName}");
    }

    #[DataProvider('nonVrReleasesProvider')]
    public function test_non_vr_releases_are_not_categorized_as_xxx_vr(string $releaseName, int $expectedCategoryId): void
    {
        $passable = $this->runPipeline($releaseName);

        $this->assertNotSame(Category::XXX_VR, $passable->bestResult->categoryId, "Should not be XXX VR: {$releaseName}");
        $this->assertSame($expectedCategoryId, $passable->bestResult->categoryId, "Wrong category for: {$releaseName}");
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function onlyFansReleasesProvider(): array
    {
        return [
            'onlyfans in the name' => ['Model.Name.OnlyFans.2024.1080p.mp4'],
            'onlyfans first' => ['OnlyFans.Model.Name.Solo.2160p.mp4'],
        ];
    }

    #[DataProvider('onlyFansReleasesProvider')]
    public function test_onlyfans_releases_are_filed_in_another_xxx_category(string $releaseName): void
    {
        $result = (new XxxCategorizer)->categorize(new ReleaseContext(releaseName: $releaseName));
        $pipelineCategory = $this->runPipeline($releaseName, 'alt.binaries.multimedia')->bestResult->categoryId;

        $this->assertNotSame(6047, $result->categoryId, "'{$releaseName}' filed in the dropped OnlyFans category");
        $this->assertNotSame(6047, $pipelineCategory, "'{$releaseName}' filed in the dropped OnlyFans category");
        $this->assertSame(Category::XXX_ROOT, Category::rootCategoryFor($pipelineCategory), "'{$releaseName}' left the XXX root");
    }

    public function test_no_category_constant_names_the_dropped_onlyfans_category(): void
    {
        $this->assertNotContains(6047, (new ReflectionClass(Category::class))->getConstants());
    }

    public function test_lady_lyne_dotted_name_is_recognized_as_adult(): void
    {
        $categorizer = new XxxCategorizer;
        $context = new ReleaseContext(
            releaseName: 'Lady.Lyne.24.01.15.Performer.Title.1080p',
        );
        $result = $categorizer->categorize($context);

        $this->assertTrue($result->isSuccessful());
        $this->assertSame(Category::XXX_CLIPHD, $result->categoryId);
    }

    public function test_lady_and_lyne_as_separate_tokens_do_not_trigger_xxx(): void
    {
        $categorizer = new XxxCategorizer;
        $context = new ReleaseContext(
            releaseName: 'The.Lady.and.the.Lyne.2022.1080p.WEB-DL.x264-GROUP',
        );
        $result = $categorizer->categorize($context);

        $this->assertFalse($result->isSuccessful());
    }

    /**
     * Adult releases that must never fall through to a non-XXX category (#135).
     *
     * @return array<string, array{0: string, 1?: string}>
     */
    public static function adultReleaseProvider(): array
    {
        return [
            'club sweethearts 540p ice cream van' => ['ClubSweethearts.2016.11.24.Alexis.fucked.in.the.back.of.an.ice.cream.van-Alexis.Love.540p'],
            'club sweethearts 540p ice cream truck' => ['ClubSweethearts.2016.12.17.Kylee.Reese.banged.in.ice.cream.truck-Kylee.Reese.540p'],
            'cuckold sessions' => ['Cuckold.Sessions.Sadie.Summers.2026.07.11.2160p.mp4'],
            'cuckold inside a larger word' => ['SubmissiveCuckolds - Lexi Noir - Update 01.08.2023 2160p'],
            'deepthroat' => ['WB.21063.Candee.Licious.Her.First.Deepthroat.Apr.12.2026.720p.mp4'],
            'standalone cum without a video marker' => ['(Porn Video) Rough Sex Cum In Pussy Compilation Erotic Porn'],
            'deepthroating substring' => ['SomeSite.24.03.02.Performer.Deepthroating.Practice.480p'],
            'hookup hotshot studio' => ['HookupHotshot - 2020 Flashback Highlight Compilation'],
            'ambiguous studio with xxx tag and adult release group' => ['Deeper.Kenzie.Anne.XXX.1080p.MP4-WRB'],
            'ambiguous studio with adult release group' => ['Deeper.Kenzie.Anne.1080p.MP4-WRB'],
            'ambiguous studio with date and performer shape' => ['Deeper.24.01.15.Performer.Name.1080p.mp4'],
            'ambiguous studio with independent explicit marker' => ['Private.OnlyFans.Model.1080p.mp4'],
            'vixen with adult keyword' => ['Vixen.Performer.Hardcore.1080p.mp4'],
            'blacked with adult keyword' => ['Blacked.Performer.Anal.2160p.mp4'],
            'unambiguous studio without corroboration' => ['Brazzers.Performer.Name.1080p.mp4'],
            'explicit adult tag with parenthesized episode' => ['XXX - Episode Title (S03E05) 1080p'],
            'adult studio episodic name' => ['Brazzers.S01E01.Name.XXX.1080p.MP4-XXX'],
            'episode title porn with explicit evidence' => ['Brazzers.Exxtra.S01E12.Porn.Star.Games.XXX.1080p.MP4-KTR'],
            'episode with adult release group' => ['Deeper.S01E03.Performer.Name.1080p.MP4-WRB'],
            'episode with adult newsgroup' => ['Vixen.S01E01.Performer.Anal.1080p.mp4', 'alt.binaries.erotica'],
            'porn in show title' => ['Porn.Star.Diaries.S02E03.Some.Title.1080p.WEB-DL'],
            'porn after resolution' => ['Show.S01E01.Title.1080p.Porn.mp4'],
            'hard word in episode title' => ['Show.S01E01.Creampie.Surprise.1080p.mp4'],
            'studio containing porn' => ['WowPorn.S01E01.Title.1080p.mp4'],
            'episode without resolution' => ['Friends S04E17 The One with the Free Porn'],
            'prose archive subject' => ['(Porn Video) Step Son Gets Caught By Stepmom S9e6 Erotic Porn.part01.rar'],
            'studio date without episode' => ['Nubiles.13.11.01.Uliane.Caught.Watching.Porn'],
            'porn inside and outside episode title' => ['Show.S01E01.Porn.Title.1080p.Porn.mp4'],
            'resolution before episode only' => ['Show.1080p.S01E01.Porn.Title'],
            'keyword before episode title' => ['Vixen.Anal.S01E01.Title.1080p.mp4'],
            'keyword after episode title' => ['Vixen.S01E01.Anal.Title.1080p.Hardcore.mp4'],
            'hard trigger in episode title' => ['First.Wave.S02E02.Deepthroat.480p.SDTV'],
            'adult studio with parenthesized episode' => ['Brazzers - Episode Title (S03E05) 1080p'],
            // Ordinary-release tags do not hide real adult evidence (#984)
            'trailing xxx group without ordinary tags' => ['Teensexmovs.izi.izi-14.07.16-720p-wmv-XXX'],
            'common word clip with trailing xxx group' => ['Anal-beauty.dila.dila-13.11.28-1080p-wmv-XXX'],
            'common word clip without ordinary tags' => ['Pussy And Ass.avi'],
            'explicit xxx with ordinary tag' => ['Nasty Black Amateurs 7 XXX WEBRIP WMV-GUSH'],
            'explicit xxx with ordinary tag and release group' => ['Bubble.Butt.Babysitters.4.XXX.720p.WEBRip.MP4-VSEX'],
            'hard trigger with ordinary tag' => ['Cum On Baby Bite My Black Wire 2 720P WEBRIP MP4-GUSH'],
            'ambiguous studio corroborated by adult newsgroup with ordinary tag' => ['Penthouse.Assrageous.2011.HDTV.720p.X264-SHDXXX', 'alt.binaries.town.xxx'],
            'xxx in episode title without ordinary tags' => ['Some.Series.S01E02.Scene.Title.XXX.1080p.mp4'],
            // Dated clips without an ordinary-release tag stay in XXX (#1111)
            'site with four-digit date and performer' => ['SomeSite.2024.03.02.Jane.Doe.1080p.mp4'],
        ];
    }

    #[DataProvider('adultReleaseProvider')]
    public function test_adult_releases_resolve_to_an_xxx_category(string $releaseName, string $groupName = 'alt.binaries.multimedia'): void
    {
        $passable = $this->runPipeline($releaseName, $groupName);
        $categoryId = $passable->bestResult->categoryId;

        $this->assertSame(
            Category::XXX_ROOT,
            Category::rootCategoryFor($categoryId),
            "'{$releaseName}' resolved to {$categoryId} via {$passable->bestResult->matchedBy}"
        );
    }

    /**
     * Dated TV shows and sports games whose words after the date are not a
     * performer's name (#1111).
     *
     * @return array<string, array{0: string}>
     */
    public static function datedTvAndSportReleaseProvider(): array
    {
        return [
            'nhl game with ordinary tag' => ['NHL.2026.10.15.Buffalo.Sabres.Vs.Toronto.Maple.Leafs.720p.WEB.H264-NiGHTNiNJAS'],
            'danish daily show with ordinary tag' => ['Presselogen.2026.10.10.Bitter.Strid.Og.Beskyldninger.Efter.Hoejskolen.DANiSH.720p.WEB.h264-DontDoDrugs'],
            'nfl game without ordinary tag' => ['nfl.2017.11.16.titans.vs.steelers.720p-dhd'],
        ];
    }

    #[DataProvider('datedTvAndSportReleaseProvider')]
    public function test_dated_tv_and_sport_releases_leave_xxx(string $releaseName): void
    {
        $passable = $this->runPipeline($releaseName, 'alt.binaries.multimedia');
        $categoryId = $passable->bestResult->categoryId;

        $this->assertSame(
            Category::TV_ROOT,
            Category::rootCategoryFor($categoryId),
            "'{$releaseName}' resolved to {$categoryId} via {$passable->bestResult->matchedBy}"
        );
    }

    /**
     * Dated site clips and dated sport games, named as posters name them (#1372).
     *
     * @return array<string, array{0: string, 1: int, 2: ?string}>
     */
    public static function datedSiteAndSportNameProvider(): array
    {
        return [
            'site with two-digit date and performer' => ['SomeSite.24.03.02.Jane.Doe.1080p.mp4', Category::XXX_CLIPHD, 'clip_hd_date'],
            'site with two-digit date, performer and title' => ['MySite.23.11.15.Jane.Doe.Scene.Title.720p.mp4', Category::XXX_CLIPHD, 'clip_hd_date'],
            'site with four-digit date and performer' => ['SomeSite.2024.03.02.Jane.Doe.1080p.mp4', Category::XXX_CLIPHD, 'clip_hd_date_4digit'],
            'nhl game with two-digit date' => ['NHL.24.10.15.Buffalo.Sabres.Vs.Toronto.Maple.Leafs.720p.WEB.H264-NiGHTNiNJAS', Category::TV_ROOT, null],
            'nfl game with two-digit date' => ['nfl.17.11.16.titans.vs.steelers.720p-dhd', Category::TV_ROOT, null],
        ];
    }

    /**
     * The pipeline cleans every name before the categorizers see it, so the
     * names here are cleaned the same way first.
     */
    #[DataProvider('datedSiteAndSportNameProvider')]
    public function test_dated_names_cleaned_as_production_cleans_them(string $releaseName, int $expectedCategory, ?string $expectedMatchedBy): void
    {
        $cleaned = (new ObfuscatedSubjectExtractor)->extract($releaseName) ?? $releaseName;
        $result = $this->runPipeline($cleaned, 'alt.binaries.multimedia')->bestResult;
        $message = "'{$cleaned}' resolved to {$result->categoryId} via {$result->matchedBy}";

        if ($expectedMatchedBy === null) {
            $this->assertSame($expectedCategory, Category::rootCategoryFor($result->categoryId), $message);

            return;
        }

        $this->assertSame([$expectedCategory, $expectedMatchedBy], [$result->categoryId, $result->matchedBy], $message);
    }

    /**
     * Names that must never be dragged into XXX by the hard trigger words (#135).
     *
     * @return array<string, array{0: string}>
     */
    public static function nonAdultReleaseProvider(): array
    {
        return [
            'classic movie' => ['The.Shawshank.Redemption.1994.1080p.BluRay.x264'],
            // Ambiguous studio words: the fallback must not drag these into XXX
            'score as a title word' => ['The.Score.2001.1080p.BluRay.x264-AMIABLE'],
            'wicked the musical' => ['Wicked.2024.1080p.WEB-DL.DDP5.1.H.264-GROUP'],
            'private eyes episode' => ['Private.Eyes.S01E01.1080p.WEB-DL-GROUP'],
            'bang bang film' => ['Bang.Bang.2014.1080p.BluRay.x264-GROUP'],
            'babes in toyland' => ['Babes.In.Toyland.1986.720p.WEB-DL'],
            'toy story film' => ['Toy.Story.1995.1080p.BluRay.x264-GROUP'],
            'casting title word' => ['Casting.2023.1080p.WEB-DL.x264-GROUP'],
            'couch title word' => ['The.Couch.2024.1080p.WEB-DL.x264-GROUP'],
            'compilation title word' => ['The.Compilation.2022.1080p.WEB-DL.x264-GROUP'],
            'ambiguous words do not corroborate each other' => ['Casting.Couch.2024.1080p.WEB-DL.x264-GROUP'],
            'bound title word' => ['Bound.1996.1080p.BluRay.x264-GROUP'],
            'kink documentary title' => ['Kink.2013.1080p.WEB-DL.x264-GROUP'],
            'cumulative windows update' => ['Cumulative.Update.Windows.11.KB5043080'],
            'circumstance movie' => ['Circumstance.2011.1080p.WEB-DL'],
            'document substring' => ['Document.Everything.2023.720p'],
        ];
    }

    #[DataProvider('nonAdultReleaseProvider')]
    public function test_non_adult_releases_never_resolve_to_xxx(string $releaseName): void
    {
        $passable = $this->runPipeline($releaseName, 'alt.binaries.multimedia');
        $categoryId = $passable->bestResult->categoryId;

        $this->assertNotSame(
            Category::XXX_ROOT,
            Category::rootCategoryFor($categoryId),
            "'{$releaseName}' resolved to {$categoryId} via {$passable->bestResult->matchedBy}"
        );
    }

    /**
     * Ordinary movie and TV releases whose only adult signal is a common word
     * or a release-group name (#984).
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function ordinaryReleaseWithAdultWordProvider(): array
    {
        return [
            'independent keyword in a uhd web-dl film' => ['Teenage.Sex.and.Death.at.Camp.Miasma.2026.2160p.AMZN.WEB-DL.DDP5.1.H.265-Kitsune', Category::MOVIE_ROOT],
            'weak keyword as the title' => ['MILF.2018.1080p.NF.WEB-DL.AAC5.1.H.264-Rizuzu', Category::MOVIE_ROOT],
            'weak keyword inside the title' => ["So.My.Grandma's.a.Lesbian.2020.1080p.NF.WEB-DL.DDP5.1.x264-SiGLA", Category::MOVIE_ROOT],
            'dick as a name' => ['Fun.with.Dick.&.Jane.2005.1080p.NF.WEB-DL.DDP5.1.AV1-Saon', Category::MOVIE_ROOT],
            'hardcore as the title' => ['Hardcore.1979.720p.Bluray.x264.950MB-Pahe.in', Category::MOVIE_ROOT],
            'threesome release group' => ['Harry.Potter.And.The.Sorcerers.Stone.2001.MULTi.2160p.UHD.BluRay.x265-THREESOME', Category::MOVIE_ROOT],
            'handjob release group' => ['O.Ritual.2017.1080p.BluRay.DTS-HD.MA5.1.x264-HANDJOB.DUAL-UPD', Category::MOVIE_ROOT],
            'vr device word in a documentary title' => ['Never.Surrender.A.Galaxy.Quest.Documentary.2019.1080p.WEB-DL.h264-NTb', Category::MOVIE_ROOT],
            'weak keyword with a bare web tag' => ['The.Threesome.2025.German.Dubbed.DL.2160p.WEB.H265-NEXUS', Category::MOVIE_ROOT],
            'xxx release group on a tv episode' => ['Flex.x.Cop.S01E13.1080p.DSNP.WEB-DL.AAC2.0.H.264-XXX', Category::TV_ROOT],
            'xxx in a tv episode title' => ['The.Simpsons.(1989).-.S31E04.-.Treehouse.Of.Horror.XXX.[DSNP][WEBDL-1080p][EAC3.5.1][h264]-HONE', Category::TV_ROOT],
        ];
    }

    #[DataProvider('ordinaryReleaseWithAdultWordProvider')]
    public function test_ordinary_releases_with_an_adult_word_leave_xxx(string $releaseName, int $expectedRoot): void
    {
        $context = new ReleaseContext(releaseName: $releaseName, groupName: 'alt.binaries.multimedia');
        $passable = $this->runPipeline($releaseName, 'alt.binaries.multimedia');

        $this->assertFalse($context->hasAdultMarkers(), "Adult markers detected for: {$releaseName}");
        $this->assertSame(
            $expectedRoot,
            Category::rootCategoryFor($passable->bestResult->categoryId),
            "'{$releaseName}' resolved to {$passable->bestResult->categoryId} via {$passable->bestResult->matchedBy}"
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function ambiguousStudioTvReleaseProvider(): array
    {
        return [
            'yu-gi-oh episode 11 full name' => ["Yu-Gi-Oh!.5D's.S02E11.Digging.Deeper.Part.1.1080p.WEBRip.10bit.EAC3.2.0.x265-iVy"],
            'yu-gi-oh episode 11 truncated search name' => ["Yu-Gi-Oh!.5D's.S02E11.Digging.Deeper.Part.1.1080p.WEBRip.x265"],
            'yu-gi-oh episode 12' => ["Yu-Gi-Oh!.5D's.S02E12.Digging.Deeper.Part.2.1080p.WEBRip.10bit.EAC3.2.0.X265-IVy"],
            'yu-gi-oh episode 12 truncated search name' => ["Yu-Gi-Oh!.5D's.S02E12.Digging.Deeper.Part.2.1080p.WEBRip.x265"],
            'yu-gi-oh episode 13' => ["Yu-Gi-Oh!.5D's.S02E13.Digging.Deeper.Part.3.1080p.WEBRip.10bit.EAC3.2.0.X265-IVy"],
            'yu-gi-oh episode 13 truncated search name' => ["Yu-Gi-Oh!.5D's.S02E13.Digging.Deeper.Part.3.1080p.WEBRip.x265"],
            'private lessons episode title' => ['Show.Name.S01E05.Private.Lessons.1080p.WEB-DL.x264-GROUP'],
        ];
    }

    #[DataProvider('ambiguousStudioTvReleaseProvider')]
    public function test_uncorroborated_ambiguous_studio_words_remain_tv(string $releaseName): void
    {
        $context = new ReleaseContext(releaseName: $releaseName, groupName: 'alt.binaries.multimedia');
        $passable = $this->runPipeline($releaseName, 'alt.binaries.multimedia');

        $this->assertFalse($context->hasAdultMarkers(), "Adult markers detected for: {$releaseName}");
        $this->assertSame(
            Category::TV_ROOT,
            Category::rootCategoryFor($passable->bestResult->categoryId),
            "'{$releaseName}' resolved to {$passable->bestResult->categoryId} via {$passable->bestResult->matchedBy}"
        );
    }

    public function test_ambiguous_studio_is_corroborated_by_an_adult_newsgroup(): void
    {
        $releaseName = 'Vixen.Performer.Name.1080p.mp4';
        $context = new ReleaseContext(
            releaseName: $releaseName,
            groupName: 'alt.binaries.multimedia.erotica.amateur',
        );
        $passable = $this->runPipeline($releaseName, $context->groupName);

        $this->assertTrue($context->hasAdultMarkers());
        $this->assertSame(Category::XXX_ROOT, Category::rootCategoryFor($passable->bestResult->categoryId));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function adultPublicationMarkerProvider(): array
    {
        return [
            'magazine 18 after the extractor dropped the plus' => ['Magazine 18 - FHM South Africa – September 2026', true],
            '18 ampersand with no other marker' => ['EFG Presents 18 & Purely Legal', true],
            'erotic magazine with 18 ampersand' => ['Erotic Magazine - EFG Presents 18 & Purely Legal', true],
            'adult magazine brand' => ['Playboy USA Monthly - Issue 12 2026', true],
            'weekly news magazine' => ['USA Us Weekly - September 21 2026', false],
            'health magazine' => ['Magazine - Women’s Health UK – October 2026', false],
            'day range starting on the 18th' => ['TV Guide Magazine - August 18 - 24 2026', false],
            'ambiguous adult word alone' => ['Private Eye - Issue 1630 2026', false],
        ];
    }

    #[DataProvider('adultPublicationMarkerProvider')]
    public function test_adult_publication_marker_separates_adult_from_general_interest_magazines(string $releaseName, bool $expected): void
    {
        $context = new ReleaseContext(releaseName: $releaseName, groupName: 'alt.binaries.multimedia');

        $this->assertSame($expected, $context->hasAdultPublicationMarker(), "Wrong adult publication marker for: {$releaseName}");
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function lowResolutionClipProvider(): array
    {
        return [
            'site dotted date' => ['ClubSweethearts.2016.11.24.Alexis.fucked.in.the.back.of.an.ice.cream.van-Alexis.Love.540p'],
            'studio short date' => ['Brazzers.24.01.15.Performer.Title.480p'],
            'jav compact date' => ['10musume.121025.480p'],
        ];
    }

    #[DataProvider('lowResolutionClipProvider')]
    public function test_low_resolution_studio_clip_is_categorized_as_clip_sd(string $releaseName): void
    {
        $categorizer = new XxxCategorizer;
        $result = $categorizer->categorize(new ReleaseContext(releaseName: $releaseName));

        $this->assertSame(
            [Category::XXX_CLIPSD, 'clip_sd_low_res'],
            [$result->categoryId, $result->matchedBy],
            "Wrong low-res subcategory for: {$releaseName}"
        );
    }

    public function test_hd_studio_clips_are_unaffected_by_the_low_resolution_branch(): void
    {
        $categorizer = new XxxCategorizer;
        $result = $categorizer->categorize(
            new ReleaseContext(releaseName: 'Brazzers.24.01.15.Performer.Title.1080p')
        );

        $this->assertSame(
            [Category::XXX_CLIPHD, 'clip_hd_studio_date'],
            [$result->categoryId, $result->matchedBy],
        );
    }

    public function test_adult_positive_name_without_a_subcategory_falls_back_to_xxx_other(): void
    {
        $categorizer = new XxxCategorizer;
        $context = new ReleaseContext(
            releaseName: 'SubmissiveCuckolds - Lexi Noir - Update 01.08.2023 2160p',
        );
        $result = $categorizer->categorize($context);

        $this->assertSame(
            [Category::XXX_OTHER, 0.75, 'xxx_fallback'],
            [$result->categoryId, $result->confidence, $result->matchedBy],
        );
    }

    public function test_names_without_adult_signals_still_produce_no_match(): void
    {
        $categorizer = new XxxCategorizer;
        $context = new ReleaseContext(
            releaseName: 'The.Shawshank.Redemption.1994.1080p.BluRay.x264',
        );

        $this->assertFalse($categorizer->categorize($context)->isSuccessful());
    }
}
