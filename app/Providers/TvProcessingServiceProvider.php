<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\TvProcessing\TvProcessingPipeline;
use Illuminate\Support\ServiceProvider;

class TvProcessingServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(TvProcessingPipeline::class, function ($app) {
            return TvProcessingPipeline::createDefault();
        });
    }
}
