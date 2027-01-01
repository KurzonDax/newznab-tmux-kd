<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\Google2FAMiddleware;
use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Services\BlacklistSweepService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\TestCase;

final class AdminBlacklistSweepControllerTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;

    private string $sweepDirectory;

    private BlacklistSweepService $sweeps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->createSchema();
        $this->withoutMiddleware([
            Google2FAMiddleware::class,
            TrustedDevice2FAMiddleware::class,
        ]);

        $this->sweepDirectory = $this->makeTempDirectory('admin-blacklist-sweeps');
        $this->sweeps = new BlacklistSweepService($this->sweepDirectory);
        app()->instance(BlacklistSweepService::class, $this->sweeps);
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_sweep_routes_are_admin_and_two_factor_protected(): void
    {
        $middleware = Route::getRoutes()->getByName('admin.binaryblacklist-sweep.start')?->gatherMiddleware() ?? [];
        $this->assertContains('role:Admin', $middleware);
        $this->assertContains('2fa', $middleware);

        $this->actingAs($this->createUserWithRole('User'))
            ->postJson(route('admin.binaryblacklist-sweep.start'), ['mode' => 'dry-run'])
            ->assertForbidden();
    }

    public function test_admin_can_start_dry_run_poll_status_and_cannot_start_a_second_run(): void
    {
        Process::fake(fn () => Process::result(output: getmypid()."\n"));
        $admin = $this->createUserWithRole('Admin');

        $started = $this->actingAs($admin)
            ->postJson(route('admin.binaryblacklist-sweep.start'), ['mode' => 'dry-run'])
            ->assertAccepted()
            ->assertJsonPath('run.mode', 'dry-run')
            ->assertJsonPath('run.rule_id', null);
        $this->assertArrayNotHasKey('log_path', $started->json('run'));

        $this->actingAs($admin)
            ->postJson(route('admin.binaryblacklist-sweep.start'), ['mode' => 'delete'])
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'A blacklist sweep is already running.']);

        $internal = $this->sweeps->status();
        file_put_contents($internal['current']['log_path'], "Would be deleting: Blacklist [1]: Match\n");

        $status = $this->actingAs($admin)
            ->getJson(route('admin.binaryblacklist-sweep.status'))
            ->assertOk()
            ->assertJsonPath('running', true)
            ->assertJsonPath('current.matched_count', 1);
        $this->assertArrayNotHasKey('log_path', $status->json('current'));
    }

    public function test_admin_can_start_a_per_rule_delete_and_validation_rejects_unknown_rules(): void
    {
        $commands = [];
        Process::fake(function (PendingProcess $process) use (&$commands) {
            $commands[] = $process->command;

            return Process::result(output: getmypid()."\n");
        });
        $admin = $this->createUserWithRole('Admin');
        $ruleId = DB::table('binaryblacklist')->insertGetId([
            'groupname' => 'alt.binaries.*',
            'regex' => 'example',
            'description' => 'Example rule',
            'status' => 1,
            'optype' => 1,
            'msgcol' => 1,
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.binaryblacklist-sweep.start'), ['mode' => 'delete', 'rule_id' => $ruleId])
            ->assertAccepted()
            ->assertJsonPath('run.mode', 'delete')
            ->assertJsonPath('run.rule_id', $ruleId);

        $this->assertStringContainsString('--blacklist-id='.$ruleId, $commands[0]);
        $this->assertStringContainsString('--delete', $commands[0]);

        $this->sweeps->complete((string) $this->sweeps->status()['current']['id'], 0);
        $this->actingAs($admin)
            ->postJson(route('admin.binaryblacklist-sweep.start'), ['mode' => 'dry-run', 'rule_id' => 999999])
            ->assertUnprocessable();
    }

    private function createSchema(): void
    {
        Schema::create('binaryblacklist', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('groupname');
            $table->text('regex');
            $table->string('description')->nullable();
            $table->integer('status')->default(1);
            $table->integer('optype')->default(1);
            $table->integer('msgcol')->default(1);
            $table->timestamp('last_activity')->nullable();
        });
    }
}
