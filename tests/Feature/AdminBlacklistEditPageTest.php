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
 * Issue #1326: the binary blacklist edit page renders each stored value escaped once,
 * and the Message Field, Status and Type radio groups come from one loop.
 */
final class AdminBlacklistEditPageTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;
    use ReadsRenderedMarkup;

    /**
     * Every radio each field renders, in order: value => label.
     */
    private const RADIOS = [
        'msgcol' => ['1' => 'Subject', '2' => 'Posted By', '3' => 'MessageId'],
        'status' => ['1' => 'Yes', '0' => 'No'],
        'optype' => ['1' => 'Black', '2' => 'White'],
    ];

    private ?User $administrator = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        ProductionTables::fromAuthority()->create('binaryblacklist');
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_a_stored_rule_with_markup_characters_is_escaped_exactly_once(): void
    {
        $id = (int) DB::table('binaryblacklist')->insertGetId([
            'groupname' => 'alt.binaries.a&b',
            'regex' => '^spam\<name>"x"&y$',
            'description' => 'Drops "quoted" <spam> & more',
            'msgcol' => 1,
            'optype' => 1,
            'status' => 1,
        ]);

        $html = $this->page('/admin/binaryblacklist-edit?id='.$id);

        $this->assertSame(1, substr_count($html, '>^spam\&lt;name&gt;&quot;x&quot;&amp;y$</textarea>'));
        $this->assertSame(1, substr_count($html, 'value="alt.binaries.a&amp;b"'));
        $this->assertSame(1, substr_count($html, '>Drops &quot;quoted&quot; &lt;spam&gt; &amp; more</textarea>'));
        $this->assertStringNotContainsString('&amp;lt;', $html);
        $this->assertStringNotContainsString('&amp;gt;', $html);
        $this->assertStringNotContainsString('&amp;quot;', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);

        // the browser decodes the rendered values back to the stored text, so an untouched save keeps the rule
        $xpath = $this->xpath($html);
        $this->assertSame('^spam\<name>"x"&y$', $this->elements($xpath, '//textarea[@name="regex"]')[0]->textContent);
        $this->assertSame('alt.binaries.a&b', $this->elements($xpath, '//input[@name="groupname"]')[0]->getAttribute('value'));
        $this->assertSame('Drops "quoted" <spam> & more', $this->elements($xpath, '//textarea[@name="description"]')[0]->textContent);
    }

    public function test_a_new_rule_checks_the_first_radio_of_every_field(): void
    {
        $html = $this->page('/admin/binaryblacklist-edit');

        $this->assertRadios($html, ['msgcol' => '1', 'status' => '1', 'optype' => '1']);
    }

    public function test_a_stored_rule_checks_its_own_value_in_every_field(): void
    {
        $id = (int) DB::table('binaryblacklist')->insertGetId([
            'groupname' => 'alt.binaries.invented',
            'regex' => 'invented',
            'description' => 'Invented rule',
            'msgcol' => 3,
            'optype' => 2,
            'status' => 0,
        ]);

        $html = $this->page('/admin/binaryblacklist-edit?id='.$id);

        $this->assertRadios($html, ['msgcol' => '3', 'status' => '0', 'optype' => '2']);
    }

    /**
     * @param  array<string, string>  $checked  field => the one value that must be checked
     */
    private function assertRadios(string $html, array $checked): void
    {
        $xpath = $this->xpath($html);

        foreach (self::RADIOS as $field => $expected) {
            $radios = $this->elements($xpath, '//form[@id="blacklistForm"]//input[@type="radio"][@name="'.$field.'"]');
            $this->assertCount(count($expected), $radios, $field);

            $rendered = [];
            $checkedValues = [];
            foreach ($radios as $radio) {
                $value = $radio->getAttribute('value');
                $this->assertSame($field.$value, $radio->getAttribute('id'), $field);
                $labels = $this->elements($xpath, '//label[@for="'.$field.$value.'"]');
                $this->assertCount(1, $labels, $field.$value);
                $rendered[$value] = trim($labels[0]->textContent);
                if ($radio->hasAttribute('checked')) {
                    $checkedValues[] = $value;
                }
            }

            $this->assertSame($expected, $rendered, $field);
            $this->assertSame([$checked[$field]], $checkedValues, $field);
        }
    }

    private function page(string $url): string
    {
        $this->administrator ??= $this->admin();

        return (string) $this->actingAs($this->administrator)->get($url)->assertOk()->getContent();
    }
}
