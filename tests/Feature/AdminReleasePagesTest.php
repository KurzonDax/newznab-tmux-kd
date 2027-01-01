<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\InteractsWithReleaseBrowser;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\Support\ReadsRenderedMarkup;
use Tests\TestCase;

/**
 * Issue #1326: the release list, release edit and release report pages after their markup moved
 * onto the shared admin components.
 */
final class AdminReleasePagesTest extends TestCase
{
    use InteractsWithAdminListPages;
    use InteractsWithReleaseBrowser;
    use IsolatedSqliteDatabase;
    use ReadsRenderedMarkup;

    private ?User $administrator = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage(itemsPerPage: 25);
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        $this->createReleaseSchema();
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_release_list_renders_empty_and_with_a_release(): void
    {
        $empty = $this->adminPage(route('admin.release-list'));
        $this->assertStringContainsString('No releases found', $empty);

        $this->release('Invented.Listed.Release', ['categories_id' => 1]);
        $html = $this->adminPage(route('admin.release-list', ['category_id' => 1]));
        $xpath = $this->xpath($html);

        $this->assertStringNotContainsString('No releases found', $html);
        $this->assertStringContainsString('Invented.Listed.Release', $html);
        $this->assertCount(1, $this->elements($xpath, '//input[@name="search"]'));
        $this->assertCount(1, $this->elements($xpath, '//select[@name="category_id"]/option[@value="1"][@selected]'));
        $this->assertCount(1, $this->elements($xpath, '//select[@name="categories_id"][@form="bulk-category-form" or ancestor::form[@id="bulk-category-form"]]'));
        $this->assertCount(1, $this->elements($xpath, '//input[contains(concat(" ", @class, " "), " release-checkbox ")]'));
    }

    public function test_release_edit_fills_every_field_from_the_release(): void
    {
        foreach ([
            'videos' => ['id', 'title', 'tvdb', 'trakt', 'tvrage', 'tvmaze', 'source'],
            'tv_info' => ['videos_id', 'summary', 'image'],
            'tv_episodes' => ['id', 'title', 'firstaired', 'se_complete'],
            'releases_groups' => ['releases_id', 'groups_id'],
        ] as $table => $columns) {
            ProductionTables::fromAuthority()->create($table, $columns);
        }
        $this->release('Invented.Edited.Release', [
            'categories_id' => 1, 'fromname' => 'poster@example.test', 'totalpart' => 12, 'grabs' => 3,
            'size' => 2147483648, 'videos_id' => 8, 'tv_episodes_id' => 9, 'imdbid' => '0133093', 'anidbid' => 4,
        ]);

        $html = $this->adminPage(route('admin.release-edit', ['id' => md5('Invented.Edited.Release')]));
        $xpath = $this->xpath($html);

        foreach ([
            'name' => 'Invented.Edited.Release', 'searchname' => 'Invented.Edited.Release', 'fromname' => 'poster@example.test',
            'totalpart' => '12', 'grabs' => '3', 'size' => '2147483648', 'postdate' => '2026-09-12T23:30',
            'adddate' => '2026-09-13T12:00', 'videos_id' => '8', 'tv_episodes_id' => '9', 'imdbid' => '0133093', 'anidbid' => '4',
        ] as $field => $value) {
            $inputs = $this->elements($xpath, '//input[@id="'.$field.'"][@name="'.$field.'"]');
            $this->assertCount(1, $inputs, $field);
            $this->assertSame($value, $inputs[0]->getAttribute('value'), $field);
            $this->assertCount(1, $this->elements($xpath, '//label[@for="'.$field.'"]'), $field);
        }
        $this->assertCount(1, $this->elements($xpath, '//select[@id="category"][@name="category"]/option[@value="1"][@selected]'));
        $this->assertStringContainsString('Current: 2.00 GB', $html);
    }

    public function test_release_reports_render_pending_and_reviewed_reports(): void
    {
        ProductionTables::fromAuthority()->create('release_reports');
        $pendingRelease = $this->release('Invented.Pending.Release');
        $reviewedRelease = $this->release('Invented.Reviewed.Release');
        $reporter = $this->admin();
        foreach ([[1, $pendingRelease, 'pending'], [2, $reviewedRelease, 'reviewed']] as [$id, $releaseId, $status]) {
            DB::table('release_reports')->insert([
                'id' => $id, 'releases_id' => $releaseId, 'users_id' => $reporter->id, 'reason' => 'fake',
                'status' => $status, 'response_is_public' => 1, 'created_at' => now()->subMinutes($id), 'updated_at' => now(),
            ]);
        }

        $pendingOnly = $this->adminPage(route('admin.release-reports'));
        $this->assertStringContainsString('Invented.Pending.Release', $pendingOnly);
        $this->assertStringNotContainsString('Invented.Reviewed.Release', $pendingOnly);

        $html = $this->adminPage(route('admin.release-reports', ['status' => 'all']));
        $xpath = $this->xpath($html);

        $this->assertStringContainsString('Invented.Reviewed.Release', $html);
        $this->assertCount(2, $this->elements($xpath, '//form[contains(@action, "/dismiss")]//button[@title="Dismiss Report"]'));
        $this->assertCount(1, $this->elements($xpath, '//form[@action="'.route('admin.release-reports.dismiss', 1).'"]'));
        $this->assertCount(1, $this->elements($xpath, '//form[@action="'.route('admin.release-reports.dismiss', 2).'"]'));
        $this->assertCount(1, $this->elements($xpath, '//button[@title="Mark as Reviewed"]'));
        $this->assertCount(1, $this->elements($xpath, '//button[@title="Mark as Resolved"]'));
        $this->assertCount(1, $this->elements($xpath, '//select[@name="action"]'));
        foreach (['reportDescriptionModal' => 'Report Details', 'reportResponseModal' => 'Staff Response', 'revertConfirmModal' => 'Confirm Revert'] as $id => $title) {
            $dialogs = $this->elements($xpath, '//div[@id="'.$id.'"]');
            $this->assertCount(1, $dialogs, $id);
            $this->assertStringContainsString($title, $dialogs[0]->textContent, $id);
        }
        $this->assertCount(1, $this->openingTags($html, 'div', 'x-show="revertModalOpen"'));
        $this->assertCount(1, $this->elements($xpath, '//textarea[@id="reportResponseText"][@name="response"]'));
    }

    public function test_release_reports_render_the_empty_state(): void
    {
        ProductionTables::fromAuthority()->create('release_reports');

        $html = $this->adminPage(route('admin.release-reports'));

        $this->assertStringContainsString('No Reports Found', $html);
        $this->assertStringContainsString('No pending reports at this time.', $html);
    }

    private function adminPage(string $url): string
    {
        $this->administrator ??= $this->admin();

        return (string) $this->actingAs($this->administrator)->get($url)->assertOk()->getContent();
    }
}
