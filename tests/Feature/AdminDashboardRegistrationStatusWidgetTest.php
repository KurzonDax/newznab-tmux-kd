<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Models\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminDashboard;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ReadsRenderedMarkup;
use Tests\TestCase;

final class AdminDashboardRegistrationStatusWidgetTest extends TestCase
{
    use InteractsWithAdminDashboard;
    use IsolatedSqliteDatabase;
    use ReadsRenderedMarkup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminDashboard();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);

        Carbon::setTestNow('2026-08-20 12:00:00');
        DB::table('settings')->upsert([
            ['name' => 'registerstatus', 'value' => (string) Settings::REGISTER_STATUS_INVITE],
        ], ['name'], ['value']);
        DB::table('registration_periods')->insert([
            'name' => 'Invented autumn intake',
            'starts_at' => '2026-09-01 09:00:00',
            'ends_at' => '2026-09-03 18:00:00',
            'is_enabled' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_dashboard_renders_the_registration_status_widget(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.index'));

        $response->assertOk();
        $xpath = $this->xpath((string) $response->getContent());
        $widget = $this->elements($xpath, '//*[@data-widget="registration-status"]');
        $this->assertCount(1, $widget);
        $this->assertStringContainsString('Site Registration Status', $widget[0]->textContent);
        $this->assertSame('Invite', trim($this->elements($xpath, './/*[@data-registration="effective-badge"]', $widget[0])[0]->textContent));
        $this->assertSame('Invite', trim($this->elements($xpath, './/*[@data-registration="manual-badge"]', $widget[0])[0]->textContent));
        $this->assertStringContainsString('Next Scheduled Open Period', $widget[0]->textContent);
        $this->assertStringContainsString('Invented autumn intake', $widget[0]->textContent);
        $this->assertCount(1, $this->elements($xpath, './/a[@href="'.route('admin.registrations.index').'"][contains(., "Manage Registrations")]', $widget[0]));
    }

    public function test_dashboard_data_serialises_the_registration_status_and_the_next_period(): void
    {
        $response = $this->actingAs($this->admin())->getJson(route('admin.api.dashboard-data'));

        $response->assertOk();
        $response->assertJsonPath('registrationStatus.manual_status', Settings::REGISTER_STATUS_INVITE);
        $response->assertJsonPath('registrationStatus.manual_status_label', 'Invite');
        $response->assertJsonPath('registrationStatus.effective_status_label', 'Invite');
        $response->assertJsonPath('registrationStatus.scheduled_override_active', false);
        $response->assertJsonPath('registrationStatus.active_period', null);
        $response->assertJsonPath('nextRegistrationPeriod.name', 'Invented autumn intake');
        $response->assertJsonPath('nextRegistrationPeriod.starts_at', '2026-09-01 09:00');
        $response->assertJsonPath('nextRegistrationPeriod.ends_at', '2026-09-03 18:00');
    }
}
