<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Renders the admin user pages whose markup moved onto the shared form, table and pager
 * components (#1326): the deleted-user list, the user add/edit form and the user list.
 */
final class AdminUserPagesRenderTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        ProductionTables::fromAuthority()->create('passkeys');
        ProductionTables::fromAuthority()->create('user_role_history');
        // the user list counts each user's API requests and downloads of the last day
        ProductionTables::fromAuthority()->create('user_requests');
        ProductionTables::fromAuthority()->create('user_downloads');
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_the_deleted_user_list_renders_its_empty_state(): void
    {
        $this->actingAs($this->admin())->get(route('admin.deleted.users.index'))
            ->assertOk()->assertViewIs('admin.users.deleted')->assertSee('No deleted users found');
    }

    public function test_the_deleted_user_list_renders_a_deleted_user_with_its_filters_and_bulk_select(): void
    {
        $gone = $this->createUserWithRole('User');
        $gone->delete();

        $html = (string) $this->actingAs($this->admin())->get(route('admin.deleted.users.index', ['username' => $gone->username]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('value="'.$gone->id.'" class="user-checkbox', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*id="username"[^>]*name="username"[^>]*value="'.preg_quote($gone->username, '/').'"/', $html);
        $this->assertMatchesRegularExpression('/<select[^>]*ui-select-compact[^>]*name="action"[^>]*id="bulkAction"/', $html);
        $this->assertStringContainsString('data-user-id="'.$gone->id.'"', $html);
    }

    public function test_the_add_user_form_requires_a_password(): void
    {
        $html = (string) $this->actingAs($this->admin())->get(route('admin.user-edit', ['action' => 'add']))
            ->assertOk()->assertViewIs('admin.users.edit')->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*x-ref="field"[^>]*id="password"[^>]*required/', $html);
        $this->assertDoesNotMatchRegularExpression('/View Role History/', $html);
        $this->assertMatchesRegularExpression('/<textarea[^>]*w-full[^>]*id="notes"[^>]*name="notes"/', $html);
    }

    public function test_the_edit_user_form_fills_the_user_and_keeps_the_password_optional(): void
    {
        $user = $this->createUserWithRole('User');
        DB::table('users')->where('id', $user->id)->update(['notes' => 'Long-time member', 'invites' => 3]);

        $html = (string) $this->actingAs($this->admin())->get(route('admin.user-edit', ['id' => $user->id]))
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*id="username"[^>]*value="'.preg_quote($user->username, '/').'"[^>]*required/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*id="invites"[^>]*value="3"/', $html);
        $this->assertMatchesRegularExpression('/<textarea[^>]*name="notes"[^>]*>Long-time member<\/textarea>/', $html);
        $this->assertSame(1, preg_match('/<input[^>]*id="password"[^>]*>/', $html, $password));
        $this->assertStringNotContainsString('required', $password[0]);
        $this->assertStringContainsString('class="ui-control', $password[0]);
        $this->assertStringContainsString('pr-12', $password[0]);
        $this->assertMatchesRegularExpression('/<option value="'.$user->roles_id.'"\s+selected>/', $html);
        $this->assertStringContainsString('View Role History', $html);
    }

    public function test_the_user_list_renders_its_empty_state_and_the_sortable_headers(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.user-list', ['username' => 'nobody-'.Str::random(6)]))
            ->assertOk()->assertSee('No users found');

        $html = (string) $this->actingAs($admin)->get(route('admin.user-list', ['ob' => 'username_asc']))
            ->assertOk()->getContent();

        foreach (['username' => 'Username', 'apiaccess' => 'Status', 'rolechangedate' => 'Role Expiry', 'createdat' => 'Created'] as $key => $label) {
            $next = $key === 'username' ? 'username_desc' : $key.'_asc';
            $this->assertStringContainsString('ob='.$next, $html, $label);
        }
        $this->assertStringContainsString('<i class="fas fa-sort-up ml-1"></i>', $html);
        $this->assertMatchesRegularExpression('/<select[^>]*md:w-auto[^>]*name="action"[^>]*id="bulkUserAction"/', $html);
    }
}
