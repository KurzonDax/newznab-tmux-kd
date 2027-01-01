<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Middleware\ContentSecurityPolicy;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Laravel\Horizon\Horizon;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

class ContentSecurityPolicyTest extends TestCase
{
    private ?Container $originalContainer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalContainer = Container::getInstance();

        $container = new Container;
        $container->instance('config', new Repository([
            'captcha' => [
                'provider' => null,
                'turnstile' => ['enabled' => false],
            ],
        ]));
        $container->instance(Vite::class, new Vite);

        Container::setInstance($container);
        Facade::setFacadeApplication($container);
    }

    protected function tearDown(): void
    {
        Horizon::$nonceAttribute = '';
        Container::setInstance($this->originalContainer);
        Facade::setFacadeApplication($this->originalContainer);

        parent::tearDown();
    }

    public function test_csp_header_contains_no_legacy_editor_hosts(): void
    {
        $response = (new ContentSecurityPolicy)->handle(
            Request::create('/admin'),
            static fn (): Response => new Response,
        );

        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertNotSame('', $csp);
        // Covers both retired editor CDN hosts (cdn + telemetry).
        $this->assertStringNotContainsStringIgnoringCase('tiny', $csp);
    }

    public function test_the_three_security_headers_are_set_with_turnstile_on_and_off(): void
    {
        foreach ([false, true] as $turnstile) {
            Container::getInstance()->make('config')->set('captcha', ['provider' => $turnstile ? 'turnstile' : null, 'turnstile' => ['enabled' => $turnstile]]);

            $response = (new ContentSecurityPolicy)->handle(Request::create('/admin'), static fn (): Response => new Response);

            $label = $turnstile ? 'Turnstile on' : 'Turnstile off';
            $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'), $label);
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'), $label);
            $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'), $label);
            // Turnstile's sandboxed iframes skip the policy itself.
            $this->assertSame($turnstile, $response->headers->get('Content-Security-Policy') === null, $label);
        }
    }

    public function test_release_details_allow_the_trailer_embed_without_changing_other_page_policies(): void
    {
        $middleware = new ContentSecurityPolicy;
        $details = $middleware->handle(Request::create('/details/example'), static fn (): Response => new Response);
        $this->assertStringContainsString('https://www.youtube-nocookie.com', (string) $details->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('https://v.traileraddict.com', (string) $details->headers->get('Content-Security-Policy'));
        foreach (['/admin', '/api', '/browse/movies', '/title/tv/12', '/title/movies/1234567', '/movies', '/movies/film/1'] as $path) {
            $response = $middleware->handle(Request::create($path), static fn (): Response => new Response);
            $this->assertStringNotContainsString('youtube', (string) $response->headers->get('Content-Security-Policy'));
        }
    }

    public function test_horizon_inline_assets_receive_the_csp_nonce(): void
    {
        $response = (new ContentSecurityPolicy)->handle(
            Request::create('/horizon'),
            static fn (): Response => new Response(Horizon::css().Horizon::js()),
        );

        $nonce = app('csp_nonce');

        $this->assertStringContainsString("script-src 'self' 'nonce-{$nonce}'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('https://fonts.bunny.net', (string) $response->headers->get('Content-Security-Policy'));
        $this->assertSame(4, substr_count((string) $response->getContent(), 'nonce="'.$nonce.'"'));
    }
}
