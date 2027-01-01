<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Cache::remember() that survives an unreachable cache store (e.g. Redis down while
 * CACHE_STORE=redis): on any failure it runs the callback directly, logging the bypass at debug
 * level only when app.debug is on.
 */
final class CacheFallback
{
    /**
     * @template TValue
     *
     * @param  callable(): TValue  $callback
     * @param  string  $label  the caller's name, which starts the debug line ("<label> cache bypassed: …")
     * @return TValue
     */
    public static function remember(string $key, int|\DateInterval $ttl, callable $callback, string $label): mixed
    {
        try {
            return Cache::remember($key, $ttl, $callback(...));
        } catch (\Throwable $e) {
            if (config('app.debug')) {
                Log::debug($label.' cache bypassed: '.$e->getMessage());
            }

            return $callback();
        }
    }
}
