<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\NameFixing\NameFixingService;
use App\Services\NNTP\NNTPService;
use App\Traits\ConnectsToUsenet;
use Illuminate\Console\Command;

class FixReleaseNames extends Command
{
    use ConnectsToUsenet;

    /**
     * NameFixingService method run by each level. Odd levels look back over
     * the past 6 hours (first argument 1); even levels cover everything (2).
     *
     * @var array<int, string>
     */
    private const array LEVEL_METHODS = [
        3 => 'fixNamesWithNfo',
        4 => 'fixNamesWithNfo',
        5 => 'fixNamesWithFiles',
        6 => 'fixNamesWithFiles',
        7 => 'fixNamesWithPar2',
        8 => 'fixNamesWithPar2',
        9 => 'fixNamesWithMedia',
        10 => 'fixNamesWithMedia',
        11 => 'fixXXXNamesWithFiles',
        12 => 'fixXXXNamesWithFiles',
        13 => 'fixNamesWithSrr',
        14 => 'fixNamesWithSrr',
        15 => 'fixNamesWithParHash',
        16 => 'fixNamesWithParHash',
        17 => 'fixNamesWithMediaMovieName',
        18 => 'fixNamesWithMediaMovieName',
        19 => 'fixNamesWithCrc',
        20 => 'fixNamesWithCrc',
        21 => 'fixNamesWithSrrdb',
        22 => 'fixNamesWithSrrdb',
    ];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'releases:fix-names
                                 {method : The method number (3-22) to use for fixing names}
                                 {--update : Actually update the names, otherwise just display results}
                                 {--category=other : Category to process: "other", "all", or "predb_id"}
                                 {--set-status : Set releases as checked after processing}
                                 {--show : Display detailed release changes rather than just counters}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fix release names using various methods (NFO, file name, Par2, etc.)';

    /**
     * Execute the console command.
     */
    public function handle(NameFixingService $nameFixingService, NNTPService $nntp): int
    {
        $method = $this->argument('method');
        $update = (bool) $this->option('update');
        $setStatus = (bool) $this->option('set-status');
        $show = $this->option('show');

        // Set category option
        $categoryOption = $this->option('category');
        $other = 1;
        if ($categoryOption === 'all') {
            $other = 2;
        } elseif ($categoryOption === 'predb_id') {
            $other = 3;
        }

        // Connect to NNTP if method requires it
        if ($method === '7' || $method === '8') {
            $message = $this->usenetConnectError($nntp);
            if ($message !== null) {
                $this->error($message);

                return 1;
            }
        }

        $level = null;
        foreach (array_keys(self::LEVEL_METHODS) as $candidate) {
            // Loose comparison, as the switch it replaces used ('03' runs level 3).
            if ($method == (string) $candidate) {
                $level = $candidate;
                break;
            }
        }

        if ($level === null) {
            $this->showHelp();

            return 1;
        }

        $fixMethod = self::LEVEL_METHODS[$level];
        $time = $level % 2 === 1 ? 1 : 2;

        if ($fixMethod === 'fixNamesWithPar2') {
            $nameFixingService->fixNamesWithPar2($time, $update, $other, $setStatus, $show, $nntp);
        } else {
            $nameFixingService->{$fixMethod}($time, $update, $other, $setStatus, $show);
        }

        return 0;
    }

    /**
     * Display detailed help information.
     */
    protected function showHelp(): void
    {
        $this->info('');
        $this->info('Usage Examples:');
        $this->info('');
        $this->info('php artisan releases:fix-names 3 : Fix release names using NFO in the past 6 hours.');
        $this->info('php artisan releases:fix-names 4 : Fix release names using NFO.');
        $this->info('php artisan releases:fix-names 5 : Fix release names in misc categories using File Name in the past 6 hours.');
        $this->info('php artisan releases:fix-names 6 : Fix release names in misc categories using File Name.');
        $this->info('php artisan releases:fix-names 7 : Fix release names in misc categories using Par2 Files in the past 6 hours.');
        $this->info('php artisan releases:fix-names 8 : Fix release names in misc categories using Par2 Files.');
        $this->info('php artisan releases:fix-names 9 : Fix release names in misc categories using UID in the past 6 hours.');
        $this->info('php artisan releases:fix-names 10 : Fix release names in misc categories using UID.');
        $this->info('php artisan releases:fix-names 11 : Fix SDPORN XXX release names using specific File Name in the past 6 hours.');
        $this->info('php artisan releases:fix-names 12 : Fix SDPORN XXX release names using specific File Name.');
        $this->info('php artisan releases:fix-names 13 : Fix release names using SRR files in the past 6 hours.');
        $this->info('php artisan releases:fix-names 14 : Fix release names using SRR files.');
        $this->info('php artisan releases:fix-names 15 : Fix release names using PAR2 hash_16K block in the past 6 hours.');
        $this->info('php artisan releases:fix-names 16 : Fix release names using PAR2 hash_16K block.');
        $this->info('php artisan releases:fix-names 17 : Fix release names using Mediainfo in the past 6 hours.');
        $this->info('php artisan releases:fix-names 18 : Fix release names using Mediainfo.');
        $this->info('php artisan releases:fix-names 19 : Fix release names using CRC32 in the past 6 hours.');
        $this->info('php artisan releases:fix-names 20 : Fix release names using CRC32.');
        $this->info('php artisan releases:fix-names 21 : Fix release names using SRRDB archive CRC in the past 6 hours.');
        $this->info('php artisan releases:fix-names 22 : Fix release names using SRRDB archive CRC.');
        $this->info('');
        $this->info('Options:');
        $this->info('  --update           Actually update the names (default: only display potential changes)');
        $this->info('  --category=VALUE   Process "other" categories (default), "all" categories, or "predb_id" for unmatched');
        $this->info('  --set-status       Mark releases as checked so they won\'t be processed again');
        $this->info('  --show             Display detailed release changes (default: only show counters)');
        $this->info('');
    }
}
