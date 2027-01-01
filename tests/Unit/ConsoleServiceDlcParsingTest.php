<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ConsoleService;
use ReflectionClass;
use Tests\TestCase;

class ConsoleServiceDlcParsingTest extends TestCase
{
    private ConsoleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = (new ReflectionClass(ConsoleService::class))->newInstanceWithoutConstructor();
    }

    public function test_dlc_title_with_hyphen_splits_on_first_hyphen(): void
    {
        $result = $this->service->parseTitle('Guitar.Hero.DLC.Some-Song.X360');

        $this->assertIsArray($result);
        $this->assertSame('1', $result['dlc']);
        $this->assertSame('Guitar Hero DLC Some', $result['title']);
    }

    public function test_dlc_title_with_multiple_hyphens_takes_first_segment(): void
    {
        $result = $this->service->parseTitle('Forza.DLC.Track-Pack-Extra.X360');

        $this->assertIsArray($result);
        $this->assertSame('1', $result['dlc']);
        $this->assertSame('Forza DLC Track', $result['title']);
    }

    public function test_rock_band_network_dlc_sets_title_to_rock_band(): void
    {
        $result = $this->service->parseTitle('Rock.Band.Network.DLC.Song.X360');

        $this->assertIsArray($result);
        $this->assertSame('1', $result['dlc']);
        $this->assertSame('Rock Band', $result['title']);
    }

    public function test_dlc_title_without_hyphen_keeps_dlc_suffix(): void
    {
        $result = $this->service->parseTitle('SomeGame.DLC.X360');

        $this->assertIsArray($result);
        $this->assertSame('1', $result['dlc']);
        $this->assertSame('SomeGame DLC', $result['title']);
    }

    public function test_non_dlc_title_has_no_dlc_flag(): void
    {
        $result = $this->service->parseTitle('Halo.3.X360-PROPER');

        $this->assertIsArray($result);
        $this->assertArrayNotHasKey('dlc', $result);
        $this->assertSame('Halo 3', $result['title']);
    }

    public function test_simple_game_title_extracts_title_and_platform(): void
    {
        $result = $this->service->parseTitle('Gears.of.War.4.X360-REPACK');

        $this->assertIsArray($result);
        $this->assertSame('Gears of War 4', $result['title']);
        $this->assertSame('X360', $result['platform']);
    }

    public function test_title_with_spaces_and_platform(): void
    {
        $result = $this->service->parseTitle('The.Witcher.3.Wild.Hunt.PS4');

        $this->assertIsArray($result);
        $this->assertSame('The Witcher 3 Wild Hunt', $result['title']);
        $this->assertSame('PS4', $result['platform']);
    }

    public function test_xbla_dlc_platform_upgrades_to_xbox360(): void
    {
        $result = $this->service->parseTitle('Some.Game.DLC.XBLA');

        $this->assertIsArray($result);
        $this->assertSame('1', $result['dlc']);
        $this->assertSame('XBOX360', $result['platform']);
    }
}
