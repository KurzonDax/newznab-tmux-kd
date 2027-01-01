<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminDashboard;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ReadsRenderedMarkup;
use Tests\TestCase;

final class AdminDashboardReportedReleasesTest extends TestCase
{
    use InteractsWithAdminDashboard;
    use IsolatedSqliteDatabase;
    use ReadsRenderedMarkup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminDashboard();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);

        // Two reports still wait for review; the rest are settled and are not counted.
        foreach (['pending', 'pending', 'reviewed', 'resolved', 'dismissed'] as $index => $status) {
            DB::table('release_reports')->insert([
                'releases_id' => $index + 1,
                'users_id' => 1,
                'reason' => 'Invented reason',
                'status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_dashboard_tile_counts_the_pending_reports_and_links_to_them(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.index'));

        $response->assertOk();
        $xpath = $this->xpath((string) $response->getContent());
        $count = $this->elements($xpath, '//*[@data-stat="reported"]');
        $this->assertCount(1, $count);
        $this->assertSame('2', trim($count[0]->textContent));

        $tile = $this->elements($xpath, '//*[@data-stat="reported"]/ancestor::*[.//a[contains(@href, "/admin/release-reports")]][1]');
        $this->assertCount(1, $tile);
        $this->assertStringContainsString('Reported Releases', $tile[0]->textContent);
        $this->assertStringContainsString('View reports', $tile[0]->textContent);
    }

    public function test_dashboard_data_reports_the_pending_report_count(): void
    {
        $this->actingAs($this->admin())
            ->getJson(route('admin.api.dashboard-data'))
            ->assertOk()
            ->assertJsonPath('stats.reported', 2);
    }
}
