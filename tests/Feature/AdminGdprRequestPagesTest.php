<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Models\GdprRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Issue #1326: the admin GDPR request list and detail pages render through the shared admin
 * components, and the detail page offers actions only while the request is still open.
 */
final class AdminGdprRequestPagesTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;

    private ?User $administrator = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        ProductionTables::fromAuthority()->create('gdpr_requests');
        ProductionTables::fromAuthority()->create('gdpr_audit_logs');
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_the_list_renders_without_requests(): void
    {
        $this->page(route('admin.gdpr-requests.index'))
            ->assertSee('No GDPR requests found.')
            ->assertSee('Retention Summary');
    }

    public function test_the_list_renders_a_request_row_with_its_status_pill(): void
    {
        $id = $this->gdprRequest(GdprRequest::TYPE_EXPORT, GdprRequest::STATUS_PENDING);

        $this->page(route('admin.gdpr-requests.index', ['status' => GdprRequest::STATUS_PENDING]))
            ->assertSee('#'.$id)
            ->assertSee('invented_requester')
            ->assertSee('Pending')
            ->assertSee('<option value="pending" selected', false)
            ->assertSee(route('admin.gdpr-requests.show', $id), false)
            ->assertDontSee('No GDPR requests found.');
    }

    public function test_an_open_export_request_offers_export_and_rejection(): void
    {
        $id = $this->gdprRequest(GdprRequest::TYPE_EXPORT, GdprRequest::STATUS_PROCESSING);

        $this->page(route('admin.gdpr-requests.show', $id))
            ->assertSee('GDPR Request #'.$id)
            ->assertSee(route('admin.gdpr-requests.generate-export', $id), false)
            ->assertDontSee(route('admin.gdpr-requests.complete-erasure', $id), false)
            ->assertSee(route('admin.gdpr-requests.reject', $id), false)
            ->assertSee('name="admin_notes"', false)
            ->assertDontSee('No actions available');
    }

    public function test_a_closed_erasure_request_offers_no_actions(): void
    {
        $id = $this->gdprRequest(GdprRequest::TYPE_ERASURE, GdprRequest::STATUS_COMPLETED);

        $this->page(route('admin.gdpr-requests.show', $id))
            ->assertDontSee(route('admin.gdpr-requests.complete-erasure', $id), false)
            ->assertDontSee(route('admin.gdpr-requests.reject', $id), false)
            ->assertSee('No actions available for completed, cancelled, or rejected requests.');
    }

    public function test_is_open_is_true_only_for_pending_and_processing_requests(): void
    {
        foreach ([
            GdprRequest::STATUS_PENDING => true,
            GdprRequest::STATUS_PROCESSING => true,
            GdprRequest::STATUS_COMPLETED => false,
            GdprRequest::STATUS_REJECTED => false,
            GdprRequest::STATUS_CANCELLED => false,
        ] as $status => $open) {
            $this->assertSame($open, (new GdprRequest(['status' => $status]))->isOpen(), $status);
        }

        $this->gdprRequest(GdprRequest::TYPE_EXPORT, GdprRequest::STATUS_PENDING);
        $this->gdprRequest(GdprRequest::TYPE_EXPORT, GdprRequest::STATUS_COMPLETED);
        $this->gdprRequest(GdprRequest::TYPE_ERASURE, GdprRequest::STATUS_PROCESSING);
        $this->assertSame(
            [GdprRequest::STATUS_PENDING, GdprRequest::STATUS_PROCESSING],
            GdprRequest::query()->open()->orderBy('id')->pluck('status')->all(),
        );
    }

    private function gdprRequest(string $type, string $status): int
    {
        return (int) DB::table('gdpr_requests')->insertGetId([
            'requester_username' => 'invented_requester',
            'requester_email' => 'requester@example.test',
            'type' => $type,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function page(string $url): TestResponse
    {
        $this->administrator ??= $this->admin();

        return $this->actingAs($this->administrator)->get($url)->assertOk();
    }
}
