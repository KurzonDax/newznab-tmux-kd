<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Issue #1326: the invitation detail page puts its Resend, Cancel and Back controls in the
 * shared admin page header.
 */
final class AdminInvitationShowPageTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        ProductionTables::fromAuthority()->create('invitations');
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_an_unused_invitation_shows_resend_cancel_and_back_in_the_header(): void
    {
        $admin = $this->admin();
        DB::table('invitations')->insert([
            'id' => 31, 'token' => 'invented-token', 'email' => 'invitee@example.test', 'invited_by' => $admin->id,
            'expires_at' => now()->addWeek(), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.invitations.show', 31))
            ->assertOk()
            ->assertSee('Invitation Details')
            ->assertSee(url('admin/invitations/31/resend'), false)
            ->assertSee(url('admin/invitations/31/cancel'), false)
            ->assertSee('x-data="confirmForm"', false)
            ->assertSee('Back to List')
            ->assertSee('invitee@example.test');
    }
}
