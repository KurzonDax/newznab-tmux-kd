<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\TestCase;

/**
 * Issue #1326: the admin category list renders with and without categories after its
 * status and parent pills moved to x-admin.badge.
 */
final class AdminCategoryListPageTest extends TestCase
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
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_the_list_renders_without_categories(): void
    {
        DB::table('categories')->delete();

        $this->actingAs($this->admin())
            ->get(route('admin.category-list'))
            ->assertOk()
            ->assertSee('No categories found')
            ->assertSee('Total: 0 categories');
    }

    public function test_each_category_shows_its_parent_and_status_pill(): void
    {
        DB::table('categories')->insert([
            'id' => 2,
            'title' => 'Invented Inactive',
            'root_categories_id' => null,
            'description' => 'Invented category',
            'status' => 0,
        ]);

        $html = (string) $this->actingAs($this->admin())
            ->get(route('admin.category-list'))
            ->assertOk()
            ->getContent();

        $this->assertSame('General', $this->cellFor($html, 'category-edit?id=1"', 2));
        $this->assertSame('Active', $this->cellFor($html, 'category-edit?id=1"', 3));
        $this->assertSame('N/A', $this->cellFor($html, 'category-edit?id=2"', 2));
        $this->assertSame('Inactive', $this->cellFor($html, 'category-edit?id=2"', 3));
        $this->assertStringContainsString('Total: 2 categories', $html);
    }
}
