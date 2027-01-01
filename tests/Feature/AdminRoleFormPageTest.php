<?php

declare(strict_types=1);

namespace Tests\Feature;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\TestCase;

/**
 * The role add and edit pages share one form partial (#1326). The edit page must tick every
 * permission the role holds: an unticked box posts nothing, and saving then revokes it.
 */
final class AdminRoleFormPageTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;

    /** Input name => permission name, in the order the form renders them. */
    private const PERMISSIONS = [
        'canpreview' => 'preview',
        'hideads' => 'hideads',
        'editrelease' => 'edit release',
        'viewconsole' => 'view console',
        'viewmovies' => 'view movies',
        'viewaudio' => 'view audio',
        'viewpc' => 'view pc',
        'viewtv' => 'view tv',
        'viewadult' => 'view adult',
        'viewbooks' => 'view books',
        'viewother' => 'view other',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_the_add_page_renders_every_permission_box_unticked_with_the_create_defaults(): void
    {
        $html = (string) $this->actingAs($this->admin())->get(route('admin.role-add'))
            ->assertOk()->assertViewIs('admin.roles.add')->getContent();

        foreach (array_keys(self::PERMISSIONS) as $input) {
            $box = $this->checkbox($html, $input);
            $this->assertStringNotContainsString('checked', $box, $input.' must start unticked.');
        }
        $this->assertSame(11, substr_count($html, 'type="checkbox"'));
        $this->assertDoesNotMatchRegularExpression('/name="isdefault"/', $html, 'The add form has no Default Role select.');
        $this->assertMatchesRegularExpression('/<input[^>]*name="rate_limit"[^>]*value="60"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="apirequests"[^>]*value="0"/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="name"[^>]*value=/', $html);
        $this->assertStringContainsString('Create Role', $html);
    }

    public function test_the_edit_page_ticks_every_permission_the_role_holds(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::query()->create(['name' => $permission, 'guard_name' => 'web']);
        }
        $role = Role::query()->create(['name' => 'Everything', 'guard_name' => 'web', 'rate_limit' => 75]);
        $role->givePermissionTo(array_values(self::PERMISSIONS));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $html = (string) $this->actingAs($this->admin())->get(route('admin.role-edit', ['id' => $role->id]))
            ->assertOk()->assertViewIs('admin.roles.edit')->getContent();

        foreach (array_keys(self::PERMISSIONS) as $input) {
            $this->assertStringContainsString('checked', $this->checkbox($html, $input), $input.' must be ticked.');
        }
        $this->assertMatchesRegularExpression('/<input[^>]*name="name"[^>]*value="Everything"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="rate_limit"[^>]*value="75"/', $html);
        $this->assertMatchesRegularExpression('/<select[^>]*name="isdefault"/', $html);
        $this->assertStringContainsString('Update Role', $html);
    }

    public function test_the_edit_page_leaves_permissions_the_role_lacks_unticked(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::query()->create(['name' => $permission, 'guard_name' => 'web']);
        }
        $role = Role::query()->create(['name' => 'Viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('view tv');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $html = (string) $this->actingAs($this->admin())->get(route('admin.role-edit', ['id' => $role->id]))
            ->assertOk()->getContent();

        foreach (array_keys(self::PERMISSIONS) as $input) {
            $box = $this->checkbox($html, $input);
            $input === 'viewtv'
                ? $this->assertStringContainsString('checked', $box)
                : $this->assertStringNotContainsString('checked', $box, $input.' must stay unticked.');
        }
    }

    public function test_the_edit_page_without_a_role_shows_the_not_found_state(): void
    {
        $this->actingAs($this->admin())->get(route('admin.role-edit'))
            ->assertOk()->assertSee('Role not found')->assertSee('Back to Role List');
    }

    /**
     * The opening tag of the checkbox with a given name, and the label that follows it.
     */
    private function checkbox(string $html, string $name): string
    {
        $pattern = '/<input type="checkbox"\s+id="'.$name.'"\s+name="'.$name.'"\s+value="1"[^>]*>\s*<label for="'.$name.'"/';
        $this->assertSame(1, preg_match($pattern, $html, $match), 'No checkbox was rendered for '.$name.'.');

        return $match[0];
    }
}
