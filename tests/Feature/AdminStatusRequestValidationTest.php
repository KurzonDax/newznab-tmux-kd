<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\IncidentImpactEnum;
use App\Enums\IncidentStatusEnum;
use App\Enums\ServiceStatusEnum;
use App\Http\Requests\Admin\StoreIncidentRequest;
use App\Http\Requests\Admin\UpdateServiceHealthRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * The admin status forms accept every case of their enums and refuse anything else with the
 * framework's "The selected … is invalid." message (issue #1330).
 */
class AdminStatusRequestValidationTest extends TestCase
{
    public function test_incident_impact_and_status_accept_every_enum_case(): void
    {
        $rules = Arr::only((new StoreIncidentRequest)->rules(), ['impact', 'status']);
        foreach (IncidentImpactEnum::cases() as $impact) {
            foreach (IncidentStatusEnum::cases() as $status) {
                $validator = Validator::make(['impact' => $impact->value, 'status' => $status->value], $rules);
                $this->assertFalse($validator->fails(), $impact->value.' / '.$status->value);
            }
        }
    }

    public function test_incident_impact_and_status_refuse_an_unknown_value(): void
    {
        $rules = Arr::only((new StoreIncidentRequest)->rules(), ['impact', 'status']);
        $validator = Validator::make(['impact' => 'bogus', 'status' => 'bogus'], $rules);

        $this->assertTrue($validator->fails());
        $this->assertSame(['The selected impact is invalid.'], $validator->errors()->get('impact'));
        $this->assertSame(['The selected status is invalid.'], $validator->errors()->get('status'));
    }

    public function test_service_health_status_accepts_every_enum_case_and_refuses_anything_else(): void
    {
        $rules = (new UpdateServiceHealthRequest)->rules();
        foreach (ServiceStatusEnum::cases() as $status) {
            $this->assertFalse(Validator::make(['status' => $status->value], $rules)->fails(), $status->value);
        }
        $validator = Validator::make(['status' => 'bogus'], $rules);

        $this->assertTrue($validator->fails());
        $this->assertSame(['The selected status is invalid.'], $validator->errors()->get('status'));
    }
}
