<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\UserActivityStat;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillUserActivityStats extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'nntmux:backfill-user-activity-stats
                            {--type=daily : Type of stats to backfill (daily or hourly)}
                            {--days=30 : Number of days to backfill (for daily stats)}
                            {--hours=24 : Number of hours to backfill (for hourly stats)}
                            {--force : Force backfill even if data already exists}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill hourly activity from raw logs or daily activity from retained hourly aggregates';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $type = $this->option('type');
        $force = $this->option('force');

        if (! in_array($type, ['daily', 'hourly'])) {
            $this->error("Invalid type '{$type}'. Must be 'daily' or 'hourly'.");

            return Command::FAILURE;
        }

        if ($type === 'daily') {
            return $this->backfillDaily($force);
        } else {
            return $this->backfillHourly($force);
        }
    }

    /**
     * Backfill daily stats
     */
    protected function backfillDaily(bool $force): int
    {
        return $this->backfill(
            'daily',
            (int) $this->option('days'),
            'days',
            $force,
            fn (int $i): string => Carbon::now()->subDays($i)->format('Y-m-d'),
            fn (string $date): bool => UserActivityStat::where('stat_date', $date)->exists(),
            fn (string $date) => UserActivityStat::collectDailyStats($date),
        );
    }

    /**
     * Backfill hourly stats
     */
    protected function backfillHourly(bool $force): int
    {
        return $this->backfill(
            'hourly',
            (int) $this->option('hours'),
            'hours',
            $force,
            fn (int $i): string => Carbon::now()->subHours($i)->startOfHour()->format('Y-m-d H:00:00'),
            fn (string $hour): bool => DB::table('user_activity_stats_hourly')->where('stat_hour', $hour)->exists(),
            fn (string $hour) => UserActivityStat::collectHourlyStats($hour),
        );
    }

    /**
     * Collect one period's stats for each of the last $periods periods, oldest first.
     *
     * @param  callable(int): string  $periodAgo  the period key $i periods back
     * @param  callable(string): bool  $exists  whether stats already exist for a period
     * @param  callable(string): mixed  $collect  collects the stats for a period
     */
    private function backfill(string $type, int $periods, string $unit, bool $force, callable $periodAgo, callable $exists, callable $collect): int
    {
        $this->info("Backfilling {$type} user activity stats for the last {$periods} {$unit}...");

        $progressBar = $this->output->createProgressBar($periods);

        $statsCollected = 0;
        $statsSkipped = 0;

        for ($i = $periods - 1; $i >= 0; $i--) {
            $period = $periodAgo($i);

            // Check if stats already exist for this period
            if (! $force && $exists($period)) {
                $statsSkipped++;
                $progressBar->advance();

                continue;
            }

            $collect($period);

            $statsCollected++;
            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine(2);

        $this->info(ucfirst($type).' backfill complete!');
        $this->info("Stats collected: {$statsCollected}");
        if ($statsSkipped > 0) {
            $this->info("Stats skipped (already existed): {$statsSkipped}");
        }

        return Command::SUCCESS;
    }
}
