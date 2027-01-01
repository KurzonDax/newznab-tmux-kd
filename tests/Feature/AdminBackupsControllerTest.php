<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\CountingBackupCatalog;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class AdminBackupsControllerTest extends TestCase
{
    use InteractsWithAdminListPages;

    private string $backupLocation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupLocation = $this->makeTempDirectory('nntmux-admin-backups');
        $this->bootAdminListPage();
        ProductionTables::fromAuthority()->create('database_backups');
        $this->seedSettings();
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminListPage();

        parent::tearDown();
    }

    public function test_admin_page_renders_status_and_sets_from_disk(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.backups.index'));

        $response->assertOk();
        $response->assertSee('Database Backups');
        $response->assertSee($this->backupLocation);
        $response->assertSee('No backups found.');
        $response->assertSee('Backups on disk');
        $response->assertSee('Last backup');
        $response->assertSee('Run backup now');
        $response->assertSee('Backup time');
        $response->assertSee('Backups to keep');
        $response->assertSee('Include Working tables');
        $response->assertSee('Off-site backups to keep');
        foreach (['Backup set', 'Last Full', 'Last Daily', 'Run Full now', 'Run Daily now', 'Full backup day', 'Full backup time', 'backup_full_dow', 'backup_full_time'] as $gone) {
            $response->assertDontSee($gone);
        }
    }

    public function test_admin_page_reconciles_disk_sets_and_shows_offsite_status(): void
    {
        $setId = '20260816-020000';
        $dump = $this->writeFullSet($setId);
        $manifest = $dump.'.manifest.json';
        DB::table('database_backups')->insert([
            'set_id' => $setId,
            'path' => $manifest,
            'bytes' => filesize($dump),
            'sha256' => hash_file('sha256', $dump),
            'started_at' => '2026-08-16 07:00:00',
            'finished_at' => '2026-08-16 07:01:00',
            'status' => 'successful',
            'offsite_status' => 'copied',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.backups.index'));

        $response->assertOk();
        $response->assertSee($setId);
        $response->assertSee('Copied');
        $response->assertSee('Last backup');
        $response->assertSee('Aug 16, 2026');
        $response->assertDontSee('No backups found.');
    }

    #[DataProvider('backupEnabledValues')]
    public function test_admin_page_lists_sets_without_hashing_backups(string $enabled): void
    {
        DB::table('settings')->where('name', 'backup_enabled')->update(['value' => $enabled]);
        $this->writeFullSet('20260816-020000');
        $catalog = CountingBackupCatalog::install($this->app);

        $response = $this->actingAs($this->admin())->get(route('admin.backups.index'));

        $response->assertOk();
        $response->assertSee('20260816-020000');
        $response->assertDontSee('No backups found.');
        $response->assertSee('<td class="py-3 pr-4">Yes</td>', false);
        $this->assertSame([], $catalog->checksummed);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function backupEnabledValues(): array
    {
        return ['disabled' => ['0'], 'enabled' => ['1']];
    }

    public function test_saving_settings_returns_to_the_page_without_hashing_backups(): void
    {
        $this->writeFullSet('20260816-020000');
        $catalog = CountingBackupCatalog::install($this->app);

        $response = $this->actingAs($this->admin())
            ->followingRedirects()
            ->post(route('admin.backups.update'), $this->validSettings());

        $response->assertOk();
        $response->assertSee('Database backup settings updated successfully.');
        $response->assertSee('20260816-020000');
        $this->assertSame([], $catalog->checksummed);
    }

    public function test_admin_page_marks_a_set_with_a_missing_or_resized_dump_unverified(): void
    {
        $missing = $this->writeFullSet('20260809-020000', '2026-08-09');
        unlink($missing);
        $resized = $this->writeFullSet('20260816-020000', '2026-08-16');
        file_put_contents($resized, 'corrupt');

        $response = $this->actingAs($this->admin())->get(route('admin.backups.index'));

        $response->assertOk();
        $response->assertSee('20260809-020000');
        $response->assertSee('20260816-020000');
        $response->assertSee('<td class="py-3 pr-4">No</td>', false);
        $response->assertDontSee('<td class="py-3 pr-4">Yes</td>', false);
    }

    public function test_admin_can_save_valid_backup_settings(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.backups.update'), $this->validSettings([
            'backup_time' => '04:20',
            'backup_keep' => '6',
            'backup_incl_working' => '0',
            'backup_offsite_keep' => '9',
        ]));

        $response->assertRedirect(route('admin.backups.index'));
        $response->assertSessionHas('success');
        $this->assertSame('04:20', DB::table('settings')->where('name', 'backup_time')->value('value'));
        $this->assertSame('6', DB::table('settings')->where('name', 'backup_keep')->value('value'));
        $this->assertSame('9', DB::table('settings')->where('name', 'backup_offsite_keep')->value('value'));
        $this->assertSame('0', DB::table('settings')->where('name', 'backup_incl_working')->value('value'));
    }

    public function test_relative_backup_location_is_rejected_inline(): void
    {
        $response = $this->from(route('admin.backups.index'))
            ->actingAs($this->admin())
            ->post(route('admin.backups.update'), $this->validSettings(['backup_location' => 'relative/backups']));

        $response->assertRedirect(route('admin.backups.index'));
        $response->assertSessionHasErrors('backup_location');
        $this->assertSame($this->backupLocation, DB::table('settings')->where('name', 'backup_location')->value('value'));
    }

    public function test_public_web_root_backup_location_is_rejected_inline(): void
    {
        $response = $this->from(route('admin.backups.index'))
            ->actingAs($this->admin())
            ->post(route('admin.backups.update'), $this->validSettings(['backup_location' => public_path()]));

        $response->assertRedirect(route('admin.backups.index'));
        $response->assertSessionHasErrors('backup_location');
    }

    public function test_unwritable_backup_location_is_rejected_inline(): void
    {
        $unwritable = $this->makeTempDirectory('nntmux-unwritable-backups');
        chmod($unwritable, 0o555);

        try {
            $response = $this->from(route('admin.backups.index'))
                ->actingAs($this->admin())
                ->post(route('admin.backups.update'), $this->validSettings(['backup_location' => $unwritable]));

            $response->assertRedirect(route('admin.backups.index'));
            $response->assertSessionHasErrors('backup_location');
        } finally {
            chmod($unwritable, 0o755);
        }
    }

    public function test_run_now_records_request_for_next_tick(): void
    {
        DB::table('settings')->where('name', 'backup_enabled')->update(['value' => '1']);
        $response = $this->actingAs($this->admin())->post('/admin/backups/run');

        $response->assertRedirect(route('admin.backups.index'));
        $response->assertSessionHas('success', 'Backup requested; it will start within one minute.');
        $this->assertSame('1', DB::table('settings')->where('name', 'backup_run_request')->value('value'));
    }

    public function test_run_now_is_rejected_while_backups_are_disabled(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.backups.run'));

        $response->assertRedirect(route('admin.backups.index'));
        $response->assertSessionHas('error', 'Enable database backups before requesting a run.');
        $this->assertSame('', DB::table('settings')->where('name', 'backup_run_request')->value('value'));
    }

    public function test_a_run_request_replaces_a_pending_legacy_full_value_with_one(): void
    {
        DB::table('settings')->where('name', 'backup_enabled')->update(['value' => '1']);
        DB::table('settings')->where('name', 'backup_run_request')->update(['value' => 'full']);

        $this->actingAs($this->admin())
            ->post(route('admin.backups.run'))
            ->assertSessionHas('success', 'Backup requested; it will start within one minute.');

        $this->assertSame('1', (string) DB::table('settings')->where('name', 'backup_run_request')->value('value'));
    }

    #[DataProvider('invalidOffsiteKeeps')]
    public function test_offsite_keep_must_be_from_one_to_ten(string $keep): void
    {
        $response = $this->from(route('admin.backups.index'))
            ->actingAs($this->admin())
            ->post(route('admin.backups.update'), $this->validSettings(['backup_offsite_keep' => $keep]));

        $response->assertRedirect(route('admin.backups.index'));
        $response->assertSessionHasErrors('backup_offsite_keep');
        $this->assertSame('7', DB::table('settings')->where('name', 'backup_offsite_keep')->value('value'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidOffsiteKeeps(): array
    {
        return ['blank' => [''], 'zero' => ['0'], 'eleven' => ['11']];
    }

    public function test_run_route_no_longer_takes_a_kind(): void
    {
        DB::table('settings')->where('name', 'backup_enabled')->update(['value' => '1']);

        $this->actingAs($this->admin())->post('/admin/backups/run/full')->assertNotFound();
        $this->assertSame('', DB::table('settings')->where('name', 'backup_run_request')->value('value'));
    }

    public function test_non_admin_cannot_access_backups_page(): void
    {
        $this->actingAs($this->createUserWithRole('User'))
            ->get(route('admin.backups.index'))
            ->assertForbidden();
    }

    private function seedSettings(): void
    {
        DB::table('settings')->insert([
            ['name' => 'backup_enabled', 'value' => '0'],
            ['name' => 'backup_time', 'value' => '02:00'],
            ['name' => 'backup_location', 'value' => $this->backupLocation],
            ['name' => 'backup_keep', 'value' => '4'],
            ['name' => 'backup_pause_tmux', 'value' => '1'],
            ['name' => 'backup_incl_working', 'value' => '1'],
            ['name' => 'backup_dump_binary', 'value' => ''],
            ['name' => 'backup_offsite_path', 'value' => ''],
            ['name' => 'backup_offsite_after', 'value' => '0'],
            ['name' => 'backup_offsite_keep', 'value' => '7'],
            ['name' => 'backup_run_request', 'value' => ''],
            ['name' => 'backup_pause_marker', 'value' => ''],
        ]);
    }

    /**
     * Writes a one-file Full set whose manifest records the dump's size and hash.
     */
    private function writeFullSet(string $setId, string $day = '2026-08-16'): string
    {
        $directory = $this->backupLocation.'/'.$setId;
        mkdir($directory);
        $dump = $directory.'/full-'.str_replace('-', '', $day).'-0200.sql.gz';
        file_put_contents($dump, gzencode("backup\n"));
        file_put_contents($dump.'.manifest.json', json_encode([
            'kind' => 'full',
            'started_at' => $day.'T02:00:00-05:00',
            'finished_at' => $day.'T02:01:00-05:00',
            'tables' => ['settings'],
            'tiers_included' => ['important'],
            'bytes' => filesize($dump),
            'sha256' => hash_file('sha256', $dump),
            'app_version' => 'test',
            'db_server_version' => 'test',
            'set_id' => $setId,
        ], JSON_THROW_ON_ERROR));

        return $dump;
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function validSettings(array $overrides = []): array
    {
        return array_merge([
            'backup_enabled' => '1',
            'backup_time' => '02:00',
            'backup_location' => $this->backupLocation,
            'backup_keep' => '4',
            'backup_pause_tmux' => '1',
            'backup_incl_working' => '1',
            'backup_dump_binary' => '',
            'backup_offsite_path' => '',
            'backup_offsite_after' => '0',
            'backup_offsite_keep' => '7',
        ], $overrides);
    }
}
