<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\SystemMetricsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Pins the admin dashboard's hourly and daily metric history (#1327).
 */
class SystemMetricsServiceHistoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-30 10:30:00');
        ProductionTables::fromAuthority()->create('system_metrics', ['id', 'metric_type', 'value', 'recorded_at']);
        foreach ([
            ['cpu', 5, '2026-12-29 08:00:00'],
            ['cpu', 10, '2026-12-30 09:10:00'],
            ['cpu', 21, '2026-12-30 09:50:00'],
            ['ram', 99, '2026-12-30 10:00:00'],
            ['cpu', 30, '2026-12-30 10:05:00'],
        ] as [$type, $value, $recordedAt]) {
            DB::table('system_metrics')->insert(['metric_type' => $type, 'value' => $value, 'recorded_at' => $recordedAt]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_hourly_metrics_average_each_hour_under_its_first_reading_time(): void
    {
        $this->assertSame([
            ['time' => '09:10', 'value' => 15.5],
            ['time' => '10:05', 'value' => 30.0],
        ], (new SystemMetricsService)->getHourlyMetrics('cpu'));
    }

    public function test_hourly_metrics_without_readings_fill_every_hour_with_zero(): void
    {
        $this->assertSame([
            ['time' => '08:30', 'value' => 0],
            ['time' => '09:30', 'value' => 0],
            ['time' => '10:30', 'value' => 0],
        ], (new SystemMetricsService)->getHourlyMetrics('disk', 3));
    }

    public function test_daily_metrics_average_each_day_under_its_date(): void
    {
        $this->assertSame([
            ['time' => 'Dec 29', 'value' => 5.0],
            ['time' => 'Dec 30', 'value' => 20.33],
        ], (new SystemMetricsService)->getDailyMetrics('cpu'));
    }

    public function test_daily_metrics_without_readings_are_empty(): void
    {
        $this->assertSame([], (new SystemMetricsService)->getDailyMetrics('disk'));
    }
}
