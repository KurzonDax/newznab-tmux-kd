<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\TrustedDevice;
use App\Services\Auth\WebLoginSessionPolicy;
use App\Support\Google2FAAuthenticator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class Google2FAMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Direct check for trusted device cookie
        $trustedCookie = $request->cookie('2fa_trusted_device');

        if ($trustedCookie && auth()->check()) {
            try {
                if (TrustedDevice::cookieIsValidFor($trustedCookie, (int) auth()->id())) {
                    // Set the session variables for 2FA authentication
                    session([config('google2fa.session_var') => true]);
                    session([config('google2fa.session_var').'.auth.passed_at' => time()]);

                    // IMMEDIATELY allow the request to proceed - bypass all other checks
                    return $next($request);
                }
            } catch (\Exception $e) {
                // Silently handle any exceptions
            }
        }

        // Continue with normal 2FA flow if we reach this point
        /** @var Google2FAAuthenticator $authenticator */
        $authenticator = app(Google2FAAuthenticator::class)->boot($request);

        if ($authenticator->isAuthenticated()) {
            return $next($request);
        }

        if ($request->user()) {
            $request->session()->put('2fa:user:id', $request->user()->id);
            $request->session()->put('2fa:remember', (bool) $request->session()->get(WebLoginSessionPolicy::REMEMBERED_LOGIN_KEY, false));
            if ($request->isMethod('GET')) {
                $request->session()->put('url.intended', $request->fullUrl());
            }
        }

        return $authenticator->makeRequestOneTimePasswordResponse();
    }
}
