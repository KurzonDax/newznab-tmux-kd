<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PopulateAniListService;
use Illuminate\Console\Command;

class NntmuxPopulateAniDB extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'nntmux:populate-anidb
    {--info : Populate info only}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Populate AniList table (replaces AniDB)';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $palist = new PopulateAniListService;

        if ($this->option('info')) {
            $palist->populateTable('info');
        } else {
            $this->error('Please specify --info option');

            return;
        }

        $this->info('AniList tables populated with requested data');
    }
}
