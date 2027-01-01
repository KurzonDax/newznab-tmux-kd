<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Models\User;
use Tests\Support\Admin\InteractsWithAdminDashboard;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\TestCase;

final class AdminDashboardUserCountTest extends TestCase
{
    use InteractsWithAdminDashboard;
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminDashboard();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_dashboard_snapshot_excludes_soft_deleted_users_from_active_count(): void
    {
        $admin = $this->admin();
        $this->createUserWithRole('User');
        $this->createUserWithRole('User');
        User::withoutEvents(fn () => $this->createUserWithRole('User')->delete());
        User::withoutEvents(fn () => $this->createUserWithRole('User')->delete());

        $this->actingAs($admin)
            ->getJson(route('admin.api.dashboard-data'))
            ->assertOk()
            ->assertJsonPath('stats.users', 3)
            ->assertJsonPath('stats.soft_deleted_users', 2);
    }
}
