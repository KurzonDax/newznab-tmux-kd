<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Facades\Search;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class FailedReleasesControllerSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'cache.default' => 'array',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
        ]);
        DB::purge();
        DB::reconnect();
        $this->createSchema();
        $this->seedSettings();
    }

    public function test_failed_callback_rejects_userid_without_session_or_api_token(): void
    {
        $this->createUser(1, 'rss-token');
        Search::shouldReceive('searchReleases')->never();
        $this->get(route('failed', [
            'guid' => 'failed-guid',
            'userid' => 1,
        ]))->assertStatus(401)
            ->assertHeader('X-DNZB-RCode', 401);
    }

    public function test_failed_callback_uses_api_token_user_and_preserves_token_for_alternate_download(): void
    {
        $this->createUser(1, 'rss-token');
        $this->createUser(999, 'other-token');
        $this->createRelease(10, 'failed-guid', 'Show.Name.1080p.WEB-DL-GROUP', 5000, '2026-06-11 00:00:00');
        $this->createRelease(20, 'alternate-guid', 'Show.Name.1080p.PROPER-GROUP', 5000, '2026-06-12 00:00:00');
        Search::shouldReceive('searchReleases')
            ->once()
            ->with('Show.Name.1080p', 10)
            ->andReturn([20]);
        $response = $this->get(route('failed', [
            'guid' => 'failed-guid',
            'userid' => 999,
            'api_token' => 'rss-token',
        ]));
        $response->assertOk();
        $this->assertSame(
            url('/getnzb').'?id=alternate-guid&r=rss-token',
            $response->headers->get('Location'),
        );
        $this->assertDatabaseHas('dnzb_failures', [
            'release_id' => 10,
            'users_id' => 1,
            'failed' => 1,
        ]);
        $this->assertDatabaseMissing('dnzb_failures', [
            'release_id' => 10,
            'users_id' => 999,
        ]);
    }

    private function createSchema(): void
    {
        foreach (['settings', 'users', 'releases', 'dnzb_failures'] as $table) {
            ProductionTables::fromAuthority()->create($table);
        }
    }

    private function seedSettings(): void
    {
        DB::table('settings')->insert([
            ['name' => 'innerfileblacklist', 'value' => ''],
            ['name' => 'categorizeforeign', 'value' => '0'],
            ['name' => 'catwebdl', 'value' => '0'],
        ]);
    }

    private function createUser(int $id, string $apiToken): void
    {
        DB::table('users')->insert([
            'id' => $id,
            'username' => 'user'.$id,
            'email' => 'user'.$id.'@example.test',
            'password' => 'unused',
            'roles_id' => 1,
            'api_token' => $apiToken,
            'verified' => true,
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createRelease(int $id, string $guid, string $searchName, int $categoryId, string $postDate): void
    {
        DB::table('releases')->insert([
            'id' => $id,
            'guid' => $guid,
            'searchname' => $searchName,
            'categories_id' => $categoryId,
            'postdate' => $postDate,
        ]);
    }
}
