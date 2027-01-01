<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\IncidentImpactEnum;
use App\Enums\IncidentStatusEnum;
use App\Models\ServiceIncident;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\TestCase;

/**
 * The incident create and edit pages share one fields partial (#1326). Create keeps its
 * literal defaults; edit fills every field from the incident.
 */
final class AdminStatusIncidentPagesTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        (require database_path('migrations/2026_04_01_000000_create_service_statuses_table.php'))->up();
        (require database_path('migrations/2026_04_01_000001_create_service_incidents_table.php'))->up();
        (require database_path('migrations/2026_04_01_120000_service_incidents_many_services.php'))->up();
        (require database_path('migrations/2026_04_01_130001_add_is_auto_to_service_incidents.php'))->up();
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_the_create_page_renders_the_create_defaults(): void
    {
        $html = (string) $this->actingAs($this->admin())->get(route('admin.status.create'))
            ->assertOk()->assertViewIs('admin.status.create')->getContent();

        $this->assertMatchesRegularExpression('/<option value="'.IncidentImpactEnum::Minor->value.'" selected>/', $html);
        $this->assertMatchesRegularExpression('/<option value="'.IncidentStatusEnum::Investigating->value.'" selected>/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="started_at"[^>]*value="\d{4}-\d{2}-\d{2}T\d{2}:\d{2}"/', $html);
        $this->assertStringContainsString('Resolved at (optional)', $html);
        $this->assertMatchesRegularExpression('/name="service_status_ids\[\]" value="\d+"/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="service_status_ids\[\]" value="\d+"[^>]*checked>/', $html, 'No affected service is ticked on a new incident.');
    }

    public function test_the_edit_page_fills_every_field_from_the_incident(): void
    {
        $serviceId = (int) DB::table('service_statuses')->orderBy('id')->value('id');
        $incident = ServiceIncident::query()->create([
            'title' => 'Search is slow',
            'description' => 'Queries time out.',
            'status' => IncidentStatusEnum::Identified->value,
            'impact' => IncidentImpactEnum::Major->value,
            'started_at' => '2026-12-01 10:15:00',
            'resolved_at' => '2026-12-01 12:30:00',
        ]);
        $incident->services()->attach($serviceId);

        $html = (string) $this->actingAs($this->admin())->get(route('admin.status.edit', $incident))
            ->assertOk()->assertViewIs('admin.status.edit')->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*name="title"[^>]*value="Search is slow"/', $html);
        $this->assertMatchesRegularExpression('/<textarea[^>]*name="description"[^>]*>Queries time out\.<\/textarea>/', $html);
        $this->assertMatchesRegularExpression('/<option value="'.IncidentImpactEnum::Major->value.'" selected>/', $html);
        $this->assertMatchesRegularExpression('/<option value="'.IncidentStatusEnum::Identified->value.'" selected>/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="started_at"[^>]*value="2026-12-01T10:15"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="resolved_at"[^>]*value="2026-12-01T12:30"/', $html);
        $this->assertMatchesRegularExpression('/name="service_status_ids\[\]" value="'.$serviceId.'"[^>]*checked>/', $html);
        $this->assertStringNotContainsString('Resolved at (optional)', $html);
    }

    public function test_the_index_lists_an_incident_and_its_service_controls(): void
    {
        ServiceIncident::query()->create([
            'title' => 'Downloads failing',
            'description' => 'NZB downloads return errors.',
            'status' => IncidentStatusEnum::Investigating->value,
            'impact' => IncidentImpactEnum::Minor->value,
            'started_at' => now(),
        ]);

        $this->actingAs($this->admin())->get(route('admin.status.index'))
            ->assertOk()->assertSee('Downloads failing')->assertDontSee('No incidents yet.');
    }
}
