<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\Support\ReadsRenderedMarkup;
use Tests\TestCase;

/**
 * Issue #1326: the three regex lists and the three regex editors render through one shared
 * list page and one shared edit form.
 */
final class AdminRegexPagesTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;
    use ReadsRenderedMarkup;

    private const SLUGS = ['category_regexes', 'collection_regexes', 'release_naming_regexes'];

    private ?User $administrator = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage(itemsPerPage: 25);
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        foreach (self::SLUGS as $table) {
            ProductionTables::fromAuthority()->create($table);
        }
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_each_regex_list_renders_empty_and_with_a_row(): void
    {
        foreach (self::SLUGS as $slug) {
            $empty = $this->adminPage('/admin/'.$slug.'-list');
            $this->assertStringContainsString('No regex patterns found', $empty, $slug);

            DB::table($slug)->insert(['id' => 7, 'group_regex' => 'alt\.binaries\.invented', 'regex' => '/^invented$/i', 'description' => 'Invented rule', 'status' => 0, 'ordinal' => 3, ...($slug === 'category_regexes' ? ['categories_id' => 1] : [])]);
            $html = $this->adminPage('/admin/'.$slug.'-list');
            $xpath = $this->xpath($html);

            $this->assertStringNotContainsString('No regex patterns found', $html, $slug);
            $this->assertCount(1, $this->elements($xpath, '//tr[@id="row-7"]'), $slug);
            $this->assertCount(1, $this->elements($xpath, '//tr[@id="row-7"]//a[@href="'.url('/admin/'.$slug.'-edit?id=7').'"]'), $slug);
            $this->assertCount(1, $this->elements($xpath, '//tr[@id="row-7"]//*[@x-data="adminRowDelete"][@data-ajax-action="'.str_replace('regexes', 'regex', $slug).'_delete"]'), $slug);
            $this->assertStringContainsString('Disabled', $html, $slug);

            $isCategory = $slug === 'category_regexes';
            $this->assertCount($isCategory ? 1 : 0, $this->elements($xpath, '//thead//th[normalize-space(.)="Category"]'), $slug);
            $this->assertCount($isCategory ? 0 : 1, $this->elements($xpath, '//a[@href="'.url('/admin/'.$slug.'-test').'"][contains(normalize-space(.), "Test Regex")]'), $slug);
        }
    }

    public function test_each_regex_editor_renders_new_and_existing_rules(): void
    {
        foreach (self::SLUGS as $slug) {
            $isCategory = $slug === 'category_regexes';

            $xpath = $this->xpath($this->adminPage('/admin/'.$slug.'-edit'));
            $this->assertCount(1, $this->elements($xpath, '//form[@id="regexForm"][@action="'.url('/admin/'.$slug.'-edit?action=submit').'"]'), $slug);
            $this->assertCount(1, $this->elements($xpath, '//input[@id="status1"][@checked]'), $slug);
            $this->assertCount($isCategory ? 1 : 0, $this->elements($xpath, '//select[@id="categories_id"]'), $slug);

            DB::table($slug)->insert(['id' => 5, 'group_regex' => 'alt\.binaries\.invented', 'regex' => '/^invented$/i', 'description' => 'Invented rule', 'status' => 0, 'ordinal' => 4, ...($isCategory ? ['categories_id' => 1] : [])]);
            $xpath = $this->xpath($this->adminPage('/admin/'.$slug.'-edit?id=5'));

            $this->assertCount(1, $this->elements($xpath, '//input[@id="group_regex"][@value="alt\.binaries\.invented"]'), $slug);
            $this->assertCount(1, $this->elements($xpath, '//input[@id="ordinal"][@value="4"]'), $slug);
            $this->assertSame('/^invented$/i', trim((string) $this->elements($xpath, '//textarea[@id="regex"]')[0]->textContent), $slug);
            $this->assertSame('Invented rule', trim((string) $this->elements($xpath, '//textarea[@id="description"]')[0]->textContent), $slug);
            $this->assertCount(1, $this->elements($xpath, '//input[@id="status0"][@checked]'), $slug);
            $this->assertCount(0, $this->elements($xpath, '//input[@id="status1"][@checked]'), $slug);
            if ($isCategory) {
                $this->assertCount(1, $this->elements($xpath, '//select[@id="categories_id"]/option[@value="1"][@selected]'), $slug);
            }
        }
    }

    private function adminPage(string $url): string
    {
        $this->administrator ??= $this->admin();

        return (string) $this->actingAs($this->administrator)->get($url)->assertOk()->getContent();
    }
}
