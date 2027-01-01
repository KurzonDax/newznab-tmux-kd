<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Models\User;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\Support\ReadsRenderedMarkup;
use Tests\TestCase;

/**
 * Issue #1326: the promotion pages render through one shared form, period filter and stat card.
 */
final class AdminPromotionPagesTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;
    use ReadsRenderedMarkup;

    private ?User $administrator = null;

    private int $supporterRoleId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage(itemsPerPage: 25);
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        ProductionTables::fromAuthority()->create('role_promotions');
        ProductionTables::fromAuthority()->create('role_promotion_stats');
        $this->supporterRoleId = (int) DB::table('roles')->insertGetId([
            'name' => 'Invented Supporter', 'guard_name' => 'web', 'rate_limit' => 60, 'isdefault' => 0, 'defaultinvites' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_create_page_keeps_the_create_defaults(): void
    {
        $xpath = $this->xpath($this->adminPage(route('admin.promotions.create')));

        $this->assertSame('0', $this->field($xpath, 'additional_days')->getAttribute('value'));
        $this->assertTrue($this->field($xpath, 'is_active')->hasAttribute('checked'));
        $this->assertSame('', $this->field($xpath, 'name')->getAttribute('value'));
        $this->assertSame('', trim($this->field($xpath, 'description', 'textarea')->textContent));
        $this->assertCount(0, $this->elements($xpath, '//select[@id="applicable_roles"]/option[@selected]'));
        $this->assertCount(1, $this->elements($xpath, '//select[@id="applicable_roles"]/option[@value="'.$this->supporterRoleId.'"]'));
        $this->assertCount(1, $this->elements($xpath, '//form[@action="'.route('admin.promotions.store').'"]'));
        $this->assertCount(0, $this->elements($xpath, '//input[@name="_method"]'));
        $this->assertStringContainsString('Uncheck to create as inactive', $xpath->document->textContent);
        $this->assertCount(1, $this->elements($xpath, '//button[@type="submit"][contains(normalize-space(.), "Create Promotion")]'));
    }

    public function test_create_page_after_a_validation_failure_keeps_the_submitted_values(): void
    {
        $html = (string) $this->actingAs($this->administrator())
            ->from(route('admin.promotions.create'))
            ->followingRedirects()
            ->post(route('admin.promotions.store'), [
                'name' => '',
                'additional_days' => '12',
                'applicable_roles' => [$this->supporterRoleId],
            ])
            ->assertOk()
            ->getContent();
        $xpath = $this->xpath($html);

        $this->assertSame('12', $this->field($xpath, 'additional_days')->getAttribute('value'));
        $this->assertCount(1, $this->elements($xpath, '//select[@id="applicable_roles"]/option[@value="'.$this->supporterRoleId.'"][@selected]'));
        $this->assertStringContainsString('The name field is required.', $html);
        $this->assertCount(1, $this->elements($xpath, '//button[@type="submit"][contains(normalize-space(.), "Create Promotion")]'));
    }

    public function test_edit_page_fills_the_form_from_the_promotion(): void
    {
        $id = $this->promotion(['additional_days' => 30, 'is_active' => 0, 'start_date' => '2026-03-01', 'end_date' => '2026-04-01']);

        $xpath = $this->xpath($this->adminPage(route('admin.promotions.edit', $id)));

        $this->assertSame('Invented Spring Bonus', $this->field($xpath, 'name')->getAttribute('value'));
        $this->assertSame('Invented description', trim($this->field($xpath, 'description', 'textarea')->textContent));
        $this->assertSame('30', $this->field($xpath, 'additional_days')->getAttribute('value'));
        $this->assertSame(formatDate('2026-03-01'), $this->field($xpath, 'start_date')->getAttribute('value'));
        $this->assertSame(formatDate('2026-04-01'), $this->field($xpath, 'end_date')->getAttribute('value'));
        $this->assertFalse($this->field($xpath, 'is_active')->hasAttribute('checked'));
        $this->assertCount(1, $this->elements($xpath, '//select[@id="applicable_roles"]/option[@value="'.$this->supporterRoleId.'"][@selected]'));
        $this->assertCount(1, $this->elements($xpath, '//form[@action="'.route('admin.promotions.update', $id).'"]//input[@name="_method"][@value="PUT"]'));
        $this->assertStringContainsString('Uncheck to deactivate this promotion', $xpath->document->textContent);
        $this->assertCount(1, $this->elements($xpath, '//button[@type="submit"][contains(normalize-space(.), "Update Promotion")]'));
    }

    public function test_edit_page_after_a_validation_failure_keeps_the_submitted_values(): void
    {
        $id = $this->promotion(['additional_days' => 30, 'is_active' => 1]);

        $html = (string) $this->actingAs($this->administrator())
            ->from(route('admin.promotions.edit', $id))
            ->followingRedirects()
            ->put(route('admin.promotions.update', $id), [
                'name' => '',
                'additional_days' => '45',
            ])
            ->assertOk()
            ->getContent();
        $xpath = $this->xpath($html);

        $this->assertSame('45', $this->field($xpath, 'additional_days')->getAttribute('value'));
        $this->assertSame('', (string) $this->field($xpath, 'name')->getAttribute('value'));
        $this->assertStringContainsString('The name field is required.', $html);
        $this->assertCount(1, $this->elements($xpath, '//button[@type="submit"][contains(normalize-space(.), "Update Promotion")]'));
    }

    public function test_index_page_renders_empty_and_with_a_promotion(): void
    {
        $this->assertStringContainsString('No promotions found', $this->adminPage(route('admin.promotions.index')));

        $this->promotion(['is_active' => 1]);
        $html = $this->adminPage(route('admin.promotions.index'));
        $this->assertStringContainsString('Invented Spring Bonus', $html);
        $this->assertStringNotContainsString('No promotions found', $html);
    }

    public function test_statistics_pages_render_with_no_applications(): void
    {
        $html = $this->adminPage(route('admin.promotions.statistics'));
        $this->assertStringContainsString('No promotions available', $html);
        $this->assertStringContainsString('No recent activity', $html);

        $id = $this->promotion(['is_active' => 1]);
        $this->assertStringContainsString(
            'No applications found for this promotion',
            $this->adminPage(route('admin.promotions.show-statistics', $id)),
        );
    }

    public function test_statistics_page_renders_the_period_filter_and_cards(): void
    {
        $id = $this->promotion(['is_active' => 1]);
        $this->stats($id, 1);

        $html = $this->adminPage(route('admin.promotions.statistics', ['period' => '90days']));
        $xpath = $this->xpath($html);

        $this->assertCount(1, $this->elements($xpath, '//form[@action="'.route('admin.promotions.statistics').'"]//select[@name="period"]/option[@value="90days"][@selected]'));
        $this->assertStringContainsString('Quick Select', $html);
        foreach (['Total Promotions', 'Active Promotions', 'Total Applications', 'Unique Users', 'Total Days Added'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
    }

    public function test_show_statistics_pager_keeps_the_period_and_dates(): void
    {
        $id = $this->promotion(['is_active' => 1]);
        $this->stats($id, 21);
        $query = ['period' => 'custom', 'start_date' => now()->subDays(10)->toDateString(), 'end_date' => now()->addDay()->toDateString()];

        $html = $this->adminPage(route('admin.promotions.show-statistics', $id));
        $this->assertStringContainsString('Time Period', $html);

        $html = $this->adminPage(route('admin.promotions.show-statistics', ['id' => $id, ...$query, 'page' => 2]));
        $xpath = $this->xpath($html);

        $this->assertCount(1, $this->elements($xpath, '//select[@name="period"]/option[@value="custom"][@selected]'));
        $links = array_filter(
            array_map(static fn ($link): string => html_entity_decode($link->getAttribute('href')), $this->elements($xpath, '//a[@href]')),
            static fn (string $href): bool => str_contains($href, 'page=1'),
        );
        $this->assertNotEmpty($links, 'the pager links back to page 1');
        foreach ($links as $href) {
            parse_str((string) parse_url($href, PHP_URL_QUERY), $params);
            $this->assertSame($query['period'], $params['period'] ?? null);
            $this->assertSame($query['start_date'], $params['start_date'] ?? null);
            $this->assertSame($query['end_date'], $params['end_date'] ?? null);
        }
    }

    private function administrator(): User
    {
        return $this->administrator ??= $this->admin();
    }

    private function adminPage(string $url): string
    {
        return (string) $this->actingAs($this->administrator())->get($url)->assertOk()->getContent();
    }

    private function field(DOMXPath $xpath, string $id, string $element = 'input'): \DOMElement
    {
        $fields = $this->elements($xpath, '//'.$element.'[@id="'.$id.'"]');
        $this->assertCount(1, $fields, 'one '.$element.' with id '.$id);

        return $fields[0];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function promotion(array $overrides): int
    {
        return (int) DB::table('role_promotions')->insertGetId([
            'name' => 'Invented Spring Bonus',
            'description' => 'Invented description',
            'applicable_roles' => json_encode([$this->supporterRoleId]),
            'additional_days' => 7,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            ...$overrides,
        ]);
    }

    private function stats(int $promotionId, int $count): void
    {
        $userId = $this->administrator()->id;
        for ($i = 0; $i < $count; $i++) {
            DB::table('role_promotion_stats')->insert([
                'user_id' => $userId,
                'role_promotion_id' => $promotionId,
                'role_id' => $this->supporterRoleId,
                'days_added' => 7,
                'applied_at' => now()->subDays(2)->subMinutes($i),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
