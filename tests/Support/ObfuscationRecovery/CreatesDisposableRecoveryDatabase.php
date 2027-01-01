<?php

declare(strict_types=1);

namespace Tests\Support\ObfuscationRecovery;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates and drops the disposable MariaDB database named by the using class's $fixtureDatabase.
 */
trait CreatesDisposableRecoveryDatabase
{
    /**
     * Creates the fixture database through the recovery_admin connection.
     *
     * @return array<string, mixed> the admin connection config, without a database
     */
    protected function createDisposableRecoveryDatabase(): array
    {
        $config = ['driver' => 'mariadb', 'host' => 'mariadb', 'port' => 3306, 'database' => null,
            'username' => 'root', 'password' => 'password', 'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
        config(['database.connections.recovery_admin' => $config]);
        DB::connection('recovery_admin')->statement('CREATE DATABASE `'.$this->fixtureDatabase.'`');

        return $config;
    }

    protected function createRecoverySettingsAndGroupTables(): void
    {
        Schema::create('settings', function (Blueprint $table): void {
            $table->string('name')->primary();
            $table->text('value')->nullable();
        });
        Schema::create('usenet_groups', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name')->unique();
        });
    }

    protected function dropDisposableRecoveryDatabase(string $connection): void
    {
        DB::disconnect($connection);
        if ($this->fixtureDatabase !== '') {
            DB::connection('recovery_admin')->statement('DROP DATABASE IF EXISTS `'.$this->fixtureDatabase.'`');
        }
        DB::disconnect('recovery_admin');
    }
}
