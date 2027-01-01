<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\InteractsWithReleaseBrowser;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\Support\ReadsRenderedMarkup;
use Tests\TestCase;

/**
 * Issue #1326: the auth pages share their header, error box, captcha and copyright partials,
 * and the RSS help page builds its parameter rows from one list.
 */
final class AuthAndHelpPagePartialsTest extends TestCase
{
    use InteractsWithAdminListPages;
    use InteractsWithReleaseBrowser;
    use IsolatedSqliteDatabase;
    use ReadsRenderedMarkup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        ProductionTables::fromAuthority()->create('registration_periods');
        DB::table('settings')->upsert([['name' => 'registerstatus', 'value' => '0']], ['name'], ['value']);
        config(['captcha.enabled' => false, 'captcha.recaptcha.enabled' => false, 'captcha.turnstile.enabled' => false]);
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_the_forgotten_password_page_lists_errors_without_a_heading(): void
    {
        $this->get(route('forgottenpassword'))->assertOk()->assertSee('Send Password Reset Link')
            ->assertDontSee('list-disc list-inside', false);

        $html = (string) $this->withSession(['errors' => $this->errors('Please enter your email address.')])
            ->get(route('forgottenpassword'))->assertOk()->getContent();

        $this->assertStringContainsString('<ul class="text-sm text-red-700 dark:text-red-300 list-disc list-inside">', $html);
        $this->assertStringContainsString('<li>Please enter your email address.</li>', $html);
        $this->assertStringNotContainsString('There were some errors', $html);
    }

    public function test_the_password_reset_page_lists_errors_under_its_own_heading(): void
    {
        $this->get(route('password.reset', ['token' => 'reset-token-1326']))->assertOk()
            ->assertSee('value="reset-token-1326"', false)->assertDontSee('There were some errors');

        $html = (string) $this->withSession(['errors' => $this->errors('The password is too short.')])
            ->get(route('password.reset', ['token' => 'reset-token-1326']))->assertOk()->getContent();

        $this->assertStringContainsString('<p class="text-sm font-medium text-red-800 dark:text-red-200">There were some errors:</p>', $html);
        $this->assertStringContainsString('<ul class="mt-2 text-sm text-red-700 dark:text-red-300 list-disc list-inside">', $html);
        $this->assertStringContainsString('<li>The password is too short.</li>', $html);
    }

    public function test_sign_in_and_registration_share_the_header_error_box_and_copyright(): void
    {
        foreach (['/login' => 'Sign in to your account', '/register' => 'Create your account'] as $url => $subtitle) {
            $html = (string) $this->withSession(['errors' => $this->errors('Something went wrong.')])
                ->get($url)->assertOk()->getContent();
            $xpath = $this->xpath($html);

            $this->assertSame($subtitle, trim($this->elements($xpath, '//div[contains(@class, "text-center")]/h2/following-sibling::p[1]')[0]->textContent), $url);
            $this->assertStringContainsString('<p class="text-sm font-medium text-red-800 dark:text-red-200">There were some errors with your submission:</p>', $html, $url);
            $this->assertStringContainsString('<li>Something went wrong.</li>', $html, $url);
            $this->assertStringContainsString('. All rights reserved.', $html, $url);
        }
    }

    public function test_the_rss_help_parameter_table_lists_its_five_rows_in_order(): void
    {
        $this->createReleaseSchema();
        $user = $this->browserUser();

        $xpath = $this->xpath((string) $this->actingAs($user)->get(route('rsshelp'))->assertOk()->getContent());
        $rows = array_map(
            fn ($row): array => array_map(
                static fn ($cell): string => trim(preg_replace('/\s+/', ' ', $cell->textContent) ?? ''),
                $this->elements($xpath, './td', $row),
            ),
            $this->elements($xpath, '(//table)[1]/tbody/tr'),
        );

        $this->assertSame([
            ['api_token', 'Add this to your feed URL to allow NZB downloads without logging in', '&api_token='.$user->api_token],
            ['del=1', 'Remove NZB from your cart after download', '&del=1'],
            ['dl=1', 'Change the default link to download an NZB', '&dl=1'],
            ['num=50', 'Change the number of results returned (default: 25, max: 100)', '&num=50'],
            ['airdate=20', 'Return TV shows only aired in the last x days (default: all)', '&airdate=20'],
        ], $rows);
    }

    private function errors(string $message): ViewErrorBag
    {
        return (new ViewErrorBag)->put('default', new MessageBag(['field' => [$message]]));
    }
}
