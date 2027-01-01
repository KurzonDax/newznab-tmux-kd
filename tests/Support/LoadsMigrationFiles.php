<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Migrations\Migration;

/**
 * Loads the one migration file under database/migrations whose name matches a glob pattern.
 */
trait LoadsMigrationFiles
{
    protected function migration(string $pattern, string $message = ''): Migration
    {
        $paths = glob(database_path('migrations/'.$pattern)) ?: [];
        $this->assertCount(1, $paths, $message);

        /** @var Migration $migration */
        $migration = require $paths[0];

        return $migration;
    }
}
