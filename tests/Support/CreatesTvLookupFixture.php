<?php

declare(strict_types=1);

namespace Tests\Support;

use Database\Factories\VideoFactory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shows, aliases and episodes a TV title lookup reads, on the default connection.
 */
trait CreatesTvLookupFixture
{
    protected function createTvLookupTables(): void
    {
        Schema::create('videos', function (Blueprint $table): void {
            $table->increments('id');
            $table->tinyInteger('type')->default(0);
            $table->string('title');
            $table->dateTime('started');
            $table->tinyInteger('source')->default(0);
            $table->unsignedInteger('tvdb')->default(0);
            $table->unsignedInteger('tvmaze')->default(0);
            $table->unsignedInteger('tmdb')->default(0);
            $table->unsignedInteger('trakt')->default(0);
        });
        ProductionTables::fromAuthority()->create('videos_aliases', ['videos_id', 'title']);
        Schema::create('tv_episodes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('videos_id');
            $table->unsignedInteger('series');
            $table->unsignedInteger('episode');
            $table->string('se_complete')->default('');
            $table->string('title')->default('');
            $table->string('firstaired')->default('');
            $table->text('summary')->default('');
            $table->unique(['videos_id', 'series', 'episode', 'firstaired']);
        });
    }

    /**
     * @param  array<string, int>  $providerIds
     */
    protected function createVideo(string $title, string $started, int $source = 0, array $providerIds = []): int
    {
        $video = VideoFactory::new()->make([
            'title' => $title,
            'type' => 0,
            'started' => $started,
            'source' => $source,
            ...$providerIds,
        ]);
        $video->saveQuietly();

        return (int) $video->getKey();
    }
}
