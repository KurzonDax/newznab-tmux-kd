<?php

declare(strict_types=1);

namespace Tests\Support\Admin;

use App\Services\SiteStatusService;
use App\Services\SystemMetricsService;
use App\Services\UserStatsService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;

/**
 * Shared setup for feature tests that render the admin dashboard or read its JSON payload.
 *
 * Builds on {@see InteractsWithAdminListPages} (the admin layout) and adds the tables
 * `AdminDashboardSnapshotService` counts from, so the headline tiles, the reported-releases
 * tile and the registration panel are built from real rows. The host services that read the
 * machine (CPU, RAM, disk), the traffic aggregates and the site-status monitor are replaced by
 * stubs: they are not what these tests are about, and they need tables and commands of their own.
 *
 * A class using this trait also uses {@see IsolatedSqliteDatabase}, calls
 * {@see self::bootAdminDashboard()} from `setUp()` after `bootIsolatedDatabase()`, and
 * {@see self::tearDownAdminListPage()} from `tearDown()`.
 */
trait InteractsWithAdminDashboard
{
    use InteractsWithAdminListPages;

    protected function bootAdminDashboard(): void
    {
        $this->bootAdminListPage();
        $this->withoutVite();

        $tables = ProductionTables::fromAuthority();
        $tables->create('releases', ['id', 'name', 'searchname', 'guid', 'categories_id', 'adddate', 'postdate']);
        $tables->create('usenet_groups', ['id', 'name', 'active']);
        $tables->create('dnzb_failures', ['release_id', 'users_id', 'failed']);
        $tables->create('release_reports');
        $tables->create('payments');
        $tables->create('registration_periods');
        // The admin layout builds a narrower activity table; the snapshot also reads is_permanent.
        Schema::drop('user_activities');
        $tables->create('user_activities');

        $this->stubDashboardHostServices();
    }

    private function stubDashboardHostServices(): void
    {
        $metrics = $this->createStub(SystemMetricsService::class);
        $metrics->method('getCpuInfo')->willReturn(['cores' => 4, 'threads' => 8, 'model' => 'Invented CPU']);
        $metrics->method('getRamUsage')->willReturn(['used' => 1.0, 'total' => 4.0, 'percentage' => 25.0]);
        $metrics->method('getDiskSpace')->willReturn('10 GB');
        $this->app->instance(SystemMetricsService::class, $metrics);

        $this->app->instance(UserStatsService::class, $this->createStub(UserStatsService::class));

        $siteStatus = $this->createStub(SiteStatusService::class);
        $siteStatus->method('getEnabledServices')->willReturn(new Collection);
        $siteStatus->method('getActiveIncidents')->willReturn(new Collection);
        $this->app->instance(SiteStatusService::class, $siteStatus);
    }
}
