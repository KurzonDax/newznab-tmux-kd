<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\Settings\InteractsWithSettingsHub;
use Tests\TestCase;

/**
 * A settings section requested over HTTP prints a saved card's flash once: the admin layout
 * owns the banner, so the section view no longer repeats it (#1326).
 */
final class AdminSettingsSectionPageTest extends TestCase
{
    use InteractsWithAdminListPages, InteractsWithSettingsHub {
        InteractsWithAdminListPages::resetGlobalComposerState insteadof InteractsWithSettingsHub;
    }
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->createSettingsHubSchema();
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_a_saved_card_flash_is_printed_once_by_the_layout(): void
    {
        $html = (string) $this->actingAs($this->admin())
            ->withSession(['success' => 'Branding saved.'])
            ->get(route('admin.settings.section', ['section' => 'website']))
            ->assertOk()->assertViewIs('admin.settings.section')
            ->getContent();

        $this->assertStringContainsString('Branding &amp; layout', $html);
        $this->assertSame(1, substr_count($html, '>Branding saved.'), 'The flash banner must render exactly once.');
        $this->assertStringContainsString('<i class="fas fa-check-circle mr-2"></i>Branding saved.', $html);
    }
}
