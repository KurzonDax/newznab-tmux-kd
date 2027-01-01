<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\NameFixing\NameFixingService;
use App\Services\NNTP\NNTPService;
use DariusIII\NetNntp\Error as NntpError;
use Illuminate\Support\Facades\Artisan;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pins which NameFixingService method each `releases:fix-names N` level runs.
 */
class FixReleaseNamesCommandTest extends TestCase
{
    private const array METHODS = [
        'fixNamesWithNfo',
        'fixNamesWithFiles',
        'fixNamesWithPar2',
        'fixNamesWithMedia',
        'fixXXXNamesWithFiles',
        'fixNamesWithSrr',
        'fixNamesWithParHash',
        'fixNamesWithMediaMovieName',
        'fixNamesWithCrc',
        'fixNamesWithSrrdb',
    ];

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function levels(): array
    {
        return [
            'level 3' => ['3', 'fixNamesWithNfo', 1],
            'level 4' => ['4', 'fixNamesWithNfo', 2],
            'level 5' => ['5', 'fixNamesWithFiles', 1],
            'level 6' => ['6', 'fixNamesWithFiles', 2],
            'level 7' => ['7', 'fixNamesWithPar2', 1],
            'level 8' => ['8', 'fixNamesWithPar2', 2],
            'level 9' => ['9', 'fixNamesWithMedia', 1],
            'level 10' => ['10', 'fixNamesWithMedia', 2],
            'level 11' => ['11', 'fixXXXNamesWithFiles', 1],
            'level 12' => ['12', 'fixXXXNamesWithFiles', 2],
            'level 13' => ['13', 'fixNamesWithSrr', 1],
            'level 14' => ['14', 'fixNamesWithSrr', 2],
            'level 15' => ['15', 'fixNamesWithParHash', 1],
            'level 16' => ['16', 'fixNamesWithParHash', 2],
            'level 17' => ['17', 'fixNamesWithMediaMovieName', 1],
            'level 18' => ['18', 'fixNamesWithMediaMovieName', 2],
            'level 19' => ['19', 'fixNamesWithCrc', 1],
            'level 20' => ['20', 'fixNamesWithCrc', 2],
            'level 21' => ['21', 'fixNamesWithSrrdb', 1],
            'level 22' => ['22', 'fixNamesWithSrrdb', 2],
            'zero-padded level 3' => ['03', 'fixNamesWithNfo', 1],
        ];
    }

    #[Test]
    #[DataProvider('levels')]
    public function each_level_runs_its_name_fixing_method_with_the_time_flag(string $level, string $method, int $time): void
    {
        $nntp = $this->connectingNntp();
        $fixer = $this->fixerSpy();

        $exitCode = Artisan::call('releases:fix-names', [
            'method' => $level,
            '--update' => true,
            '--category' => 'all',
            '--set-status' => true,
            '--show' => true,
        ]);

        $this->assertSame(0, $exitCode);

        $arguments = [$time, true, 2, true, true];
        if ($method === 'fixNamesWithPar2') {
            $arguments[] = $nntp;
        }
        $fixer->shouldHaveReceived($method, $arguments)->once();

        if (in_array($level, ['7', '8'], true)) {
            $nntp->shouldHaveReceived('doConnect')->once();
        } else {
            $nntp->shouldNotHaveReceived('doConnect');
        }

        foreach (array_diff(self::METHODS, [$method]) as $other) {
            $fixer->shouldNotHaveReceived($other);
        }
    }

    #[Test]
    public function the_default_options_pass_through_as_off_and_the_other_category(): void
    {
        $this->connectingNntp();
        $fixer = $this->fixerSpy();

        $this->assertSame(0, Artisan::call('releases:fix-names', ['method' => '10']));

        $fixer->shouldHaveReceived('fixNamesWithMedia', [2, false, 1, false, false])->once();
    }

    #[Test]
    public function an_unknown_level_prints_the_help_and_exits_one(): void
    {
        $this->connectingNntp();
        $fixer = $this->fixerSpy();

        $exitCode = Artisan::call('releases:fix-names', ['method' => '2']);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('php artisan releases:fix-names 3 : Fix release names using NFO in the past 6 hours.', Artisan::output());
        foreach (self::METHODS as $method) {
            $fixer->shouldNotHaveReceived($method);
        }
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function failedConnections(): array
    {
        return [
            'plain failure' => [false, 'Unable to connect to usenet.'],
            'NNTP error' => [new NntpError('Authentication rejected'), 'Unable to connect to usenet. Error: Authentication rejected'],
        ];
    }

    #[Test]
    #[DataProvider('failedConnections')]
    public function a_par2_level_that_cannot_connect_prints_the_error_and_exits_one(mixed $connectResult, string $message): void
    {
        $nntp = Mockery::spy(NNTPService::class);
        $nntp->allows('doConnect')->andReturn($connectResult);
        $this->app->instance(NNTPService::class, $nntp);
        $fixer = $this->fixerSpy();

        $exitCode = Artisan::call('releases:fix-names', ['method' => '8']);

        $this->assertSame(1, $exitCode);
        $this->assertSame($message.PHP_EOL, Artisan::output());
        $fixer->shouldNotHaveReceived('fixNamesWithPar2');
    }

    private function connectingNntp(): NNTPService&MockInterface
    {
        $nntp = Mockery::spy(NNTPService::class);
        $nntp->allows('doConnect')->andReturnTrue();
        $this->app->instance(NNTPService::class, $nntp);

        return $nntp;
    }

    private function fixerSpy(): NameFixingService&MockInterface
    {
        $fixer = Mockery::spy(NameFixingService::class);
        $this->app->instance(NameFixingService::class, $fixer);

        return $fixer;
    }
}
