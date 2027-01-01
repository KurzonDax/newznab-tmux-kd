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
 * Issue #1326: the payment list renders with and without payments, and its sortable column
 * headers come from one loop that keeps the display order and each column's sort links.
 */
final class AdminPaymentListPageTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;
    use ReadsRenderedMarkup;

    /**
     * Header label => sort key, or null for a plain header.
     */
    private const COLUMNS = [
        'ID' => 'id',
        'Date' => 'created_at',
        'Username' => 'username',
        'Email' => 'email',
        'Item' => null,
        'Order ID' => 'order_id',
        'Amount' => 'invoice_amount',
        'Method' => null,
        'Pay. status' => 'payment_status',
        'Inv. status' => 'invoice_status',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        ProductionTables::fromAuthority()->create('payments');
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_the_list_renders_without_payments(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.payment-list'))
            ->assertOk()
            ->assertSee('id="filter-username"', false)
            ->assertDontSee('Inv. status');
    }

    public function test_the_headers_keep_their_order_and_each_sortable_header_links_both_directions(): void
    {
        DB::table('payments')->insert([
            'created_at' => now(),
            'updated_at' => now(),
            'email' => 'buyer@example.test',
            'username' => 'invented_buyer',
            'item_description' => 'Invented upgrade',
            'order_id' => 'order-1',
            'payment_id' => 'payment-1',
            'payment_status' => 'Settled',
            'invoice_status' => 'Settled',
            'invoice_amount' => '10',
            'payment_method' => 'BTC',
            'payment_value' => '10',
            'webhook_id' => 'webhook-1',
            'invoice_id' => 'invoice-1',
        ]);

        $html = (string) $this->actingAs($this->admin())
            ->get(route('admin.payment-list', ['sort' => 'username', 'order' => 'asc']))
            ->assertOk()
            ->getContent();
        $xpath = $this->xpath($html);

        // the payments table comes after the per-method summary table
        $headers = $this->elements($xpath, '(//thead)[last()]//th');
        $this->assertSame(
            array_keys(self::COLUMNS),
            array_map(static fn (\DOMElement $th): string => trim(preg_replace('/\s+/', ' ', $th->textContent) ?? ''), $headers),
        );

        foreach (array_values(self::COLUMNS) as $index => $sortKey) {
            $links = $this->elements($xpath, './/a', $headers[$index]);
            if ($sortKey === null) {
                $this->assertCount(0, $links, (string) $index);

                continue;
            }

            $this->assertCount(2, $links, $sortKey);
            foreach ([['asc', 'Sort Ascending'], ['desc', 'Sort Descending']] as $position => [$direction, $title]) {
                parse_str((string) parse_url($links[$position]->getAttribute('href'), PHP_URL_QUERY), $query);
                $this->assertSame($sortKey, $query['sort'] ?? null, $sortKey.' '.$direction);
                $this->assertSame($direction, $query['order'] ?? null, $sortKey.' '.$direction);
                $this->assertArrayNotHasKey('page', $query);
                $this->assertSame($title, $links[$position]->getAttribute('title'));

                $active = str_contains(' '.$links[$position]->getAttribute('class').' ', ' text-primary-600 ');
                $this->assertSame($sortKey === 'username' && $direction === 'asc', $active, $sortKey.' '.$direction);
            }
        }

        $this->assertStringContainsString('justify-center', $headers[0]->getElementsByTagName('div')->item(0)?->getAttribute('class') ?? '');
        $this->assertStringContainsString('w-16', $headers[0]->getAttribute('class'));
        $this->assertStringContainsString('text-center', $headers[0]->getAttribute('class'));
    }
}
