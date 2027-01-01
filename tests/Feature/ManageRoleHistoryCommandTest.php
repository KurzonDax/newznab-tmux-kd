<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Pins the rows `role:manage history <user>` prints, including the fallbacks
 * for a missing old role, new role and changer.
 */
class ManageRoleHistoryCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge();
        DB::reconnect();

        $tables = ProductionTables::fromAuthority();
        $tables->create('users', ['id', 'username', 'deleted_at']);
        $tables->create('roles', ['id', 'name', 'guard_name']);
        $tables->create('user_role_history', null);

        DB::table('users')->insert([
            ['id' => 1, 'username' => 'subject_user'],
            ['id' => 2, 'username' => 'admin_user'],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'User', 'guard_name' => 'web'],
            ['id' => 2, 'name' => 'Admin', 'guard_name' => 'web'],
        ]);
    }

    #[Test]
    public function history_prints_each_change_with_role_and_changer_names_or_their_fallbacks(): void
    {
        $this->insertHistory([
            'old_role_id' => 1,
            'new_role_id' => 2,
            'effective_date' => '2026-12-03 10:30:00',
            'is_stacked' => 1,
            'change_reason' => 'promotion',
            'changed_by' => 2,
        ]);
        $this->insertHistory([
            'old_role_id' => null,
            'new_role_id' => 99,
            'effective_date' => '2026-12-02 09:00:00',
            'is_stacked' => 0,
            'change_reason' => null,
            'changed_by' => null,
        ]);
        $this->insertHistory([
            'old_role_id' => 77,
            'new_role_id' => 1,
            'effective_date' => '2026-12-01 08:15:00',
            'is_stacked' => 0,
            'change_reason' => 'expiry',
            'changed_by' => 55,
        ]);

        $this->artisan('role:manage', ['action' => 'history', 'user' => 'subject_user'])
            ->expectsOutput('Role Change History for: subject_user (ID: 1)')
            ->expectsTable(
                ['Date', 'From Role', 'To Role', 'Type', 'Reason', 'Changed By'],
                [
                    ['2026-12-03 10:30', 'User', 'Admin', 'Stacked', 'promotion', 'admin_user'],
                    ['2026-12-02 09:00', 'None', 'Unknown', 'Immediate', 'N/A', 'System'],
                    ['2026-12-01 08:15', 'None', 'User', 'Immediate', 'expiry', 'System'],
                ],
            )
            ->expectsOutput('Total changes: 3')
            ->expectsOutput('Stacked role changes: 1')
            ->assertExitCode(0);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function insertHistory(array $values): void
    {
        DB::table('user_role_history')->insert(array_merge([
            'user_id' => 1,
            'created_at' => '2026-12-01 00:00:00',
            'updated_at' => '2026-12-01 00:00:00',
        ], $values));
    }
}
