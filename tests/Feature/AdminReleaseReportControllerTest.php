<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Models\ReleaseReport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class AdminReleaseReportControllerTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;

    /**
     * @return array<string, string>
     */
    protected function bootstrapSettings(): array
    {
        return [
            'categorizeforeign' => '0',
            'catwebdl' => '0',
            'innerfileblacklist' => '',
            'title' => 'NNTmux Test',
            'home_link' => '/',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        ProductionTables::fromAuthority()->create('release_reports');
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_revert_moves_a_resolved_or_dismissed_report_back_to_reviewed(): void
    {
        $admin = $this->admin();
        $resolved = $this->report('resolved');
        $pending = $this->report('pending');

        $this->actingAs($admin)->from(route('admin.release-reports'))
            ->post(route('admin.release-reports.revert', $resolved))
            ->assertSessionHas('success', 'Report reverted to reviewed status successfully.');
        $reverted = ReleaseReport::query()->findOrFail($resolved);
        $this->assertSame('reviewed', $reverted->status);
        $this->assertSame($admin->id, (int) $reverted->reviewed_by);

        $this->actingAs($admin)->from(route('admin.release-reports'))
            ->post(route('admin.release-reports.revert', $pending))
            ->assertSessionHas('error', 'Only resolved or dismissed reports can be reverted.');
        $this->assertSame('pending', ReleaseReport::query()->findOrFail($pending)->status);
    }

    public function test_bulk_revert_reverts_only_resolved_and_dismissed_reports(): void
    {
        $ids = [
            'resolved' => $this->report('resolved'),
            'dismissed' => $this->report('dismissed'),
            'pending' => $this->report('pending'),
        ];

        $this->actingAs($this->admin())->from(route('admin.release-reports'))
            ->post(route('admin.release-reports.bulk'), ['action' => 'revert', 'report_ids' => array_values($ids)])
            ->assertSessionHas('success', '2 report(s) reverted to reviewed successfully.');

        $this->assertSame('reviewed', ReleaseReport::query()->findOrFail($ids['resolved'])->status);
        $this->assertSame('reviewed', ReleaseReport::query()->findOrFail($ids['dismissed'])->status);
        $this->assertSame('pending', ReleaseReport::query()->findOrFail($ids['pending'])->status);
    }

    public function test_revert_route_posts_to_the_report_address(): void
    {
        $id = $this->report('dismissed');

        $this->assertSame(url('/admin/release-reports/'.$id.'/revert'), route('admin.release-reports.revert', $id));
        $this->actingAs($this->admin())->from(route('admin.release-reports'))
            ->post('/admin/release-reports/'.$id.'/revert')
            ->assertRedirect(route('admin.release-reports'));
        $this->assertSame('reviewed', ReleaseReport::query()->findOrFail($id)->status);
    }

    /**
     * Test that the admin view includes revert button for resolved/dismissed reports.
     */
    public function test_admin_view_has_revert_button(): void
    {
        $viewPath = resource_path('views/admin/release-reports/index.blade.php');

        $this->assertFileExists($viewPath);

        $content = file_get_contents($viewPath);

        // Check that the view contains the revert button with proper data attributes
        $this->assertStringContainsString('revert-report-btn', $content);
        $this->assertStringContainsString('data-action-url', $content);
        $this->assertStringContainsString('admin.release-reports.revert', $content);
        $this->assertStringContainsString('fa-undo', $content);
        $this->assertStringContainsString('Revert', $content);
        $this->assertStringContainsString("in_array(\$report->status, ['resolved', 'dismissed'])", $content);
    }

    /**
     * Test that the admin view has revert confirmation modal.
     */
    public function test_admin_view_has_revert_confirmation_modal(): void
    {
        $viewPath = resource_path('views/admin/release-reports/index.blade.php');

        $this->assertFileExists($viewPath);

        $content = file_get_contents($viewPath);

        // Check that the view contains the revert confirmation modal
        $this->assertStringContainsString('revertConfirmModal', $content);
        $this->assertStringContainsString('revertConfirmForm', $content);
        $this->assertStringContainsString('Confirm Revert', $content);
        $this->assertStringContainsString('revert-modal-close', $content);
    }

    /**
     * Test that the admin view mounts the Alpine component that drives the modals.
     */
    public function test_admin_view_mounts_release_reports_component(): void
    {
        $viewPath = resource_path('views/admin/release-reports/index.blade.php');

        $this->assertFileExists($viewPath);

        $content = file_get_contents($viewPath);

        $this->assertStringContainsString('x-data="adminReleaseReports"', $content);
        $this->assertStringContainsString('@click="showDescription(', $content);
        $this->assertStringContainsString('@click="showRevert(', $content);
    }

    public function test_verify_user_component_is_split_from_legacy_admin_features_bundle(): void
    {
        $loaderPath = resource_path('js/alpine/lazy-loader.js');
        $featuresPath = resource_path('js/alpine/components/admin/features.js');
        $verifyPath = resource_path('js/alpine/components/admin/verify-user.js');

        $this->assertFileExists($loaderPath);
        $this->assertFileExists($featuresPath);
        $this->assertFileExists($verifyPath);

        $loaderContent = file_get_contents($loaderPath);
        $featuresContent = file_get_contents($featuresPath);
        $verifyContent = file_get_contents($verifyPath);

        $this->assertStringContainsString("'verifyUser':      () => import('./components/admin/verify-user.js')", $loaderContent);
        $this->assertStringNotContainsString("Alpine.data('verifyUser'", $featuresContent);
        $this->assertStringContainsString("Alpine.data('verifyUser'", $verifyContent);
    }

    public function test_release_report_list_uses_column_scoped_eager_loading(): void
    {
        $modelPath = app_path('Models/ReleaseReport.php');

        $this->assertFileExists($modelPath);

        $content = file_get_contents($modelPath);

        $this->assertStringContainsString("'release:id,guid,searchname,size'", $content);
        $this->assertStringContainsString("'user:id,username'", $content);
        $this->assertStringContainsString("->orderByDesc('created_at')", $content);
    }

    /**
     * Test that release report bulk-selection JS queries from the component root.
     */
    public function test_release_report_component_uses_root_scoped_selection_queries(): void
    {
        // #1326: the selection is shared with the admin release list (tests/js/admin-release-selection.test.js)
        $scriptPath = resource_path('js/alpine/components/release-report.js');
        $selectionPath = resource_path('js/alpine/components/admin/release-selection.js');

        $this->assertFileExists($scriptPath);
        $this->assertFileExists($selectionPath);

        $content = file_get_contents($scriptPath);
        $selection = file_get_contents($selectionPath);

        $this->assertStringContainsString('...releaseReportSelection(),', $content);
        $this->assertStringContainsString('rootEl: null', $selection);
        $this->assertStringContainsString('this.rootEl = this.$root;', $selection);
        $this->assertStringContainsString('return root ? [...root.querySelectorAll(selector)] : [];', $selection);
        $this->assertStringContainsString("export const releaseReportSelection = () => checkboxSelection('.report-checkbox');", $selection);
        $this->assertStringNotContainsString('this.$el.querySelectorAll(', $content.$selection);
    }

    /**
     * Test that bulk action dropdown includes revert option.
     */
    public function test_bulk_action_dropdown_has_revert_option(): void
    {
        $viewPath = resource_path('views/admin/release-reports/index.blade.php');

        $this->assertFileExists($viewPath);

        $content = file_get_contents($viewPath);

        // Check that the bulk action dropdown contains revert option
        $this->assertStringContainsString('<option value="revert">Revert to Reviewed</option>', $content);
    }

    /**
     * Test that bulk selection controls are rendered above the table and
     * row checkboxes are associated to the bulk form.
     */
    public function test_bulk_selection_controls_use_a_dedicated_bulk_form(): void
    {
        $viewPath = resource_path('views/admin/release-reports/index.blade.php');

        $this->assertFileExists($viewPath);

        $content = file_get_contents($viewPath);

        $this->assertStringContainsString('id="bulk-action-form"', $content);
        $this->assertStringContainsString('Select All', $content);
        $this->assertStringContainsString('Clear Selection', $content);
        $this->assertStringContainsString('form="bulk-action-form"', $content);
        $this->assertStringContainsString('x-text="selectedCount"', $content);
    }

    /**
     * Test that ReleaseBrowseService includes resolved status in report query.
     */
    public function test_browse_service_includes_resolved_status(): void
    {
        $servicePath = app_path('Services/Releases/ReleaseBrowseService.php');

        $this->assertFileExists($servicePath);

        $content = file_get_contents($servicePath);

        // Check that the active report count includes resolved status.
        $this->assertStringContainsString("status IN ('pending', 'reviewed', 'resolved')", $content);
    }

    /**
     * Test that ReleaseSearchService includes resolved status in report query.
     */
    public function test_search_service_includes_resolved_status(): void
    {
        $servicePath = app_path('Services/Releases/ReleaseSearchService.php');

        $this->assertFileExists($servicePath);

        $content = file_get_contents($servicePath);

        // Check that the active report count includes resolved status.
        $this->assertStringContainsString("status IN ('pending', 'reviewed', 'resolved')", $content);
    }

    /**
     * Test that ReleaseBrowseService includes resolved status in report query.
     */
    public function test_release_browse_service_includes_resolved_status(): void
    {
        $servicePath = app_path('Services/Releases/ReleaseBrowseService.php');

        $this->assertFileExists($servicePath);

        $content = file_get_contents($servicePath);

        // Check that the active report count includes resolved status.
        $this->assertStringContainsString("status IN ('pending', 'reviewed', 'resolved')", $content);
    }

    public function test_a_report_response_is_stored_with_its_responder_and_visibility(): void
    {
        $admin = $this->admin();
        $report = ReleaseReport::query()->create([
            'releases_id' => 7,
            'users_id' => $admin->id,
            'reason' => 'fake',
            'response' => 'Invented staff reply',
            'responded_by' => $admin->id,
            'responded_at' => '2026-08-20 12:00:00',
            'response_is_public' => false,
        ]);

        $stored = ReleaseReport::query()->findOrFail($report->id);
        $this->assertSame('Invented staff reply', $stored->response);
        $this->assertFalse($stored->response_is_public);
        $this->assertSame('2026-08-20 12:00:00', $stored->responded_at?->format('Y-m-d H:i:s'));
        $this->assertTrue($stored->responder?->is($admin));
    }

    public function test_update_response_saves_and_clears_the_staff_response(): void
    {
        $admin = $this->admin();
        $id = $this->report('pending');
        $version = (int) Cache::get('releases:cache_version', 1);

        $this->actingAs($admin)->from(route('admin.release-reports'))
            ->post('/admin/release-reports/'.$id.'/response', ['response' => '  Invented staff reply  '])
            ->assertRedirect(route('admin.release-reports'))
            ->assertSessionHas('success', 'Report response saved successfully.');
        $saved = ReleaseReport::query()->findOrFail($id);
        $this->assertSame('Invented staff reply', $saved->response);
        $this->assertSame($admin->id, (int) $saved->responded_by);
        $this->assertNotNull($saved->responded_at);
        $this->assertFalse($saved->response_is_public);
        $this->assertSame($version + 1, (int) Cache::get('releases:cache_version'));

        $this->actingAs($admin)->from(route('admin.release-reports'))
            ->post(route('admin.release-reports.update-response', $id), ['response' => str_repeat('x', 2001)])
            ->assertSessionHasErrors('response');
        $this->assertSame('Invented staff reply', ReleaseReport::query()->findOrFail($id)->response);

        $this->actingAs($admin)->from(route('admin.release-reports'))
            ->post(route('admin.release-reports.update-response', $id), ['response' => ''])
            ->assertSessionHas('success', 'Report response cleared successfully.');
        $cleared = ReleaseReport::query()->findOrFail($id);
        $this->assertNull($cleared->response);
        $this->assertNull($cleared->responded_by);
        $this->assertTrue($cleared->response_is_public);
    }

    /**
     * Test that the admin release reports view includes response UI.
     */
    public function test_admin_view_has_response_ui(): void
    {
        $viewPath = resource_path('views/admin/release-reports/index.blade.php');
        $scriptPath = resource_path('js/alpine/components/release-report.js');

        $this->assertFileExists($viewPath);
        $this->assertFileExists($scriptPath);

        $view = file_get_contents($viewPath);
        $script = file_get_contents($scriptPath);

        $this->assertStringContainsString('reportResponseModal', $view);
        $this->assertStringContainsString('reportResponseForm', $view);
        $this->assertStringContainsString('response-report-btn', $view);
        $this->assertStringContainsString('admin.release-reports.update-response', $view);
        $this->assertStringContainsString('showResponse(', $script);
        $this->assertStringContainsString('submitResponse()', $script);
    }

    /**
     * Test that details and browse views expose public report responses.
     */
    public function test_details_and_browse_views_show_report_responses(): void
    {
        // The generic release page (issue #1051): its Overview tab holds the report note with the staff-response line.
        $detailsViewPath = resource_path('views/details/shelf/tabs.blade.php');
        $browseServicePath = app_path('Services/Releases/ReleaseBrowseService.php');

        $this->assertFileExists($detailsViewPath);
        $this->assertFileExists($browseServicePath);

        $detailsView = file_get_contents($detailsViewPath);
        $browseService = file_get_contents($browseServicePath);

        $this->assertStringContainsString('data-report-note', $detailsView);
        $this->assertStringContainsString('A staff response was posted.', $detailsView);
        $this->assertStringContainsString('total_report_count', $browseService);
        $this->assertStringContainsString('latest_report_description', $browseService);
        $this->assertStringContainsString('all_report_reasons', $browseService);
        $this->assertStringContainsString('report_response_count', $browseService);
        $this->assertStringContainsString('response_is_public = 1', $browseService);
    }

    private function report(string $status): int
    {
        return (int) DB::table('release_reports')->insertGetId([
            'releases_id' => 7,
            'users_id' => 1,
            'reason' => 'fake',
            'status' => $status,
            'response_is_public' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
