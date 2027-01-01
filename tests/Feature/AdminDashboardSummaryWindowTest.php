<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Models\RegistrationPeriod;
use App\Models\Settings;
use App\Services\AdminDashboardSnapshotService;
use App\Services\RegistrationStatusService;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminDashboard;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Locks in the "(7d) = last 7 calendar days inclusive of today" semantics
 * and the source layering used by the headline summary tiles:
 *
 *  - Every completed hour comes from `user_activity_stats_hourly`.
 *  - The current in-progress hour comes from the live `user_downloads` /
 *    `user_requests` tables (which are pruned hourly to ~24h).
 *
 * The window assertions read the service source; the endpoint, schedule and
 * snapshot-invalidation tests run the code.
 */
class AdminDashboardSummaryWindowTest extends TestCase
{
    use InteractsWithAdminDashboard;
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminDashboard();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        ProductionTables::fromAuthority()->create('registration_status_history');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_summary_window_layers_hourly_and_live_sources(): void
    {
        $servicePath = app_path('Services/UserStatsService.php');

        $this->assertFileExists($servicePath);

        $content = (string) file_get_contents($servicePath);

        // 7-day window inclusive of today (today-6 .. today).
        $this->assertStringContainsString(
            '$weekStart = Carbon::now()->subDays(6)->startOfDay();',
            $content,
            'Summary window must be the last 7 calendar days inclusive of today.'
        );

        // Every completed hour in the seven-day window comes from the retained
        // hourly aggregate, including completed hours from today.
        $this->assertStringContainsString(
            "->where('stat_hour', '>=', \$weekStart->format('Y-m-d H:00:00'))",
            $content
        );
        $this->assertStringContainsString(
            "->where('stat_hour', '<', \$currentHourStart->format('Y-m-d H:00:00'))",
            $content
        );
    }

    public function test_dashboard_data_endpoint_returns_stats_and_registration(): void
    {
        Carbon::setTestNow('2026-08-20 12:34:56');
        DB::table('settings')->upsert([
            ['name' => 'registerstatus', 'value' => (string) Settings::REGISTER_STATUS_CLOSED],
        ], ['name'], ['value']);
        DB::table('registration_periods')->insert([
            'name' => 'Invented winter intake',
            'starts_at' => '2026-12-01 09:00:00',
            'ends_at' => '2026-12-02 09:00:00',
            'is_enabled' => 1,
        ]);

        // The auto-refresh JS reads these keys to update the headline tiles and the
        // registration panel without a page reload.
        $this->actingAs($this->admin())
            ->getJson(route('admin.api.dashboard-data'))
            ->assertOk()
            ->assertJsonPath('stats.users', 1)
            ->assertJsonPath('stats.reported', 0)
            ->assertJsonPath('registrationStatus.effective_status_label', 'Closed')
            ->assertJsonPath('nextRegistrationPeriod.name', 'Invented winter intake')
            ->assertJsonPath('generated_at_time', '12:34:56');
    }

    public function test_collect_stats_runs_every_fifteen_minutes(): void
    {
        $event = collect(app(Schedule::class)->events())->first(
            static fn (Event $event): bool => str_contains($event->command ?? '', 'nntmux:collect-stats'),
        );

        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame(
            '*/15 * * * *',
            $event->expression,
            'The user activity stats collector should run every 15 minutes so '
            .'the hourly aggregate catches up shortly after each hour boundary.'
        );
    }

    public function test_registration_writes_invalidate_dashboard_snapshot(): void
    {
        Carbon::setTestNow('2026-08-20 12:00:00');
        $service = app(RegistrationStatusService::class);
        $period = ['name' => 'Invented intake', 'starts_at' => '2026-09-01 09:00:00', 'ends_at' => '2026-09-02 09:00:00', 'is_enabled' => true];
        $expired = RegistrationPeriod::query()->create(['name' => 'Invented past intake', 'starts_at' => '2026-08-01 09:00:00', 'ends_at' => '2026-08-02 09:00:00', 'is_enabled' => true]);

        $writes = [
            'updateManualStatus' => static fn () => $service->updateManualStatus(Settings::REGISTER_STATUS_INVITE),
            'createPeriod' => static fn () => $service->createPeriod($period),
            'updatePeriod' => static fn () => $service->updatePeriod(RegistrationPeriod::query()->where('name', 'Invented intake')->firstOrFail(), ['name' => 'Invented intake', 'starts_at' => '2026-09-01 10:00:00', 'ends_at' => '2026-09-02 10:00:00', 'is_enabled' => true]),
            'togglePeriod' => static fn () => $service->togglePeriod(RegistrationPeriod::query()->where('name', 'Invented intake')->firstOrFail()),
            'disableExpiredPeriods' => static fn () => $service->disableExpiredPeriods(),
            'deletePeriod' => static fn () => $service->deletePeriod(RegistrationPeriod::query()->where('name', 'Invented intake')->firstOrFail()),
        ];

        foreach ($writes as $name => $write) {
            Cache::forever(AdminDashboardSnapshotService::CACHE_KEY, ['stale' => true]);

            $write();

            $this->assertFalse(Cache::has(AdminDashboardSnapshotService::CACHE_KEY), $name.' must forget the dashboard snapshot.');
        }
        $this->assertFalse((bool) $expired->fresh()?->is_enabled);
    }
}
