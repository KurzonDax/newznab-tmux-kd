<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Api\ApiQueryParameters;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

final class ApiQueryParametersTest extends TestCase
{
    private ApiQueryParameters $parameters;

    protected function setUp(): void
    {
        $this->parameters = new ApiQueryParameters;
    }

    public function test_common_defaults_match_both_api_versions(): void
    {
        $request = Request::create('/', 'GET');

        self::assertSame([-1], $this->parameters->categories($request));
        self::assertSame(100, $this->parameters->limit($request));
        self::assertSame(0, $this->parameters->offset($request));
    }

    public function test_numeric_pagination_is_normalized(): void
    {
        $request = Request::create('/', 'GET', [
            'limit' => '25',
            'offset' => '50',
        ]);

        self::assertSame(25, $this->parameters->limit($request));
        self::assertSame(50, $this->parameters->offset($request));
    }

    public function test_categories_default_for_a_null_cat(): void
    {
        $request = Request::create('/', 'GET', ['cat' => null]);

        self::assertSame([-1], $this->parameters->categories($request));
    }

    public function test_categories_decode_a_url_encoded_cat_string(): void
    {
        $request = Request::create('/', 'GET', ['cat' => '2030%2C2040']);

        self::assertSame(['2030', '2040'], $this->parameters->categories($request));
    }

    public function test_categories_normalize_array_input(): void
    {
        $request = Request::create('/', 'GET', ['cat' => ['2030', '', null, '2040']]);

        self::assertSame(['2030', '2040'], $this->parameters->categories($request));
    }
}
