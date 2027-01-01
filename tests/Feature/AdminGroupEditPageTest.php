<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\Support\ReadsRenderedMarkup;
use Tests\TestCase;

/**
 * Issue #1326: the group edit form renders every field through the shared form components.
 * Each control keeps its own name, id and stored value, and each radio pair checks the stored value.
 */
final class AdminGroupEditPageTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;
    use ReadsRenderedMarkup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        ProductionTables::fromAuthority()->create('usenet_groups');
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_every_group_field_keeps_its_name_id_and_stored_value(): void
    {
        $groupId = (int) DB::table('usenet_groups')->insertGetId([
            'name' => 'alt.binaries.invented',
            'description' => 'Invented <group> & description',
            'backfill_target' => 45,
            'minfilestoformrelease' => 7,
            'first_record' => 1001,
            'last_record' => 2002,
            'active' => 0,
            'backfill' => 1,
        ]);

        $html = (string) $this->actingAs($this->admin())
            ->get('/admin/group-edit?id='.$groupId)
            ->assertOk()
            ->getContent();
        $xpath = $this->xpath($html);

        foreach ([
            'name' => 'alt.binaries.invented',
            'backfill_target' => '45',
            'minfilestoformrelease' => '7',
            'first_record' => '1001',
            'last_record' => '2002',
        ] as $field => $value) {
            $inputs = $this->elements($xpath, '//form[@id="groupForm"]//input[@name="'.$field.'"]');
            $this->assertCount(1, $inputs, $field);
            $this->assertSame($field, $inputs[0]->getAttribute('id'), $field);
            $this->assertSame($value, $inputs[0]->getAttribute('value'), $field);
        }

        $descriptions = $this->elements($xpath, '//form[@id="groupForm"]//textarea[@name="description"]');
        $this->assertCount(1, $descriptions);
        $this->assertSame('description', $descriptions[0]->getAttribute('id'));
        $this->assertSame('Invented <group> & description', $descriptions[0]->textContent);

        foreach (['active' => '0', 'backfill' => '1'] as $field => $storedValue) {
            $radios = $this->elements($xpath, '//form[@id="groupForm"]//input[@type="radio"][@name="'.$field.'"]');
            $this->assertSame(['1', '0'], array_map(static fn (\DOMElement $radio): string => $radio->getAttribute('value'), $radios), $field);
            $this->assertSame([$field.'_1', $field.'_0'], array_map(static fn (\DOMElement $radio): string => $radio->getAttribute('id'), $radios), $field);

            $checked = array_values(array_filter($radios, static fn (\DOMElement $radio): bool => $radio->hasAttribute('checked')));
            $this->assertCount(1, $checked, $field);
            $this->assertSame($storedValue, $checked[0]->getAttribute('value'), $field);
        }
    }
}
