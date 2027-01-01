<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Middleware\Google2FAMiddleware;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Passkey;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\PasskeyTestFixtures;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class PasskeyManagementTest extends TestCase
{
    use PasskeyTestFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'session.driver' => 'array',
        ]);

        DB::purge();
        DB::reconnect();

        $this->createSchema();
        $this->seedPasskeySettings();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(Google2FAMiddleware::class);

        config()->set('passkeys.actions.generate_passkey_register_options', FakeGeneratePasskeyRegisterOptionsAction::class);
        config()->set('passkeys.actions.store_passkey', FakeStorePasskeyAction::class);
    }

    public function test_verified_user_can_generate_options_store_and_delete_a_passkey(): void
    {
        $user = $this->createUser('passkey-manage@example.test');

        $optionsResponse = $this
            ->actingAs($user)
            ->postJson(route('passkeys.register_options'), ['name' => 'MacBook']);
        $optionsResponse->assertOk()->assertJsonPath('ok', true);

        $storeResponse = $this
            ->actingAs($user)
            ->withSession([
                'passkey-registration-options' => '{}',
            ])
            ->postJson(route('passkeys.store'), [
                'name' => 'MacBook',
                'passkey' => json_encode(['id' => 'credential-1'], JSON_THROW_ON_ERROR),
            ]);

        $storeResponse->assertOk()->assertJsonPath('ok', true);
        $passkeyId = (int) $storeResponse->json('passkey.id');
        $this->assertDatabaseHas('passkeys', ['id' => $passkeyId, 'authenticatable_id' => $user->id]);

        $deleteResponse = $this
            ->actingAs($user)
            ->deleteJson(route('passkeys.destroy', ['passkey' => $passkeyId]));

        $deleteResponse->assertOk()->assertJson(['ok' => true]);
        $this->assertDatabaseMissing('passkeys', ['id' => $passkeyId]);
    }

    public function test_guest_cannot_hit_passkey_management_routes(): void
    {
        $this->post(route('passkeys.register_options'), ['name' => 'Guest key'])->assertRedirect(route('login'));
        $this->post(route('passkeys.store'), ['name' => 'Guest key', 'passkey' => '{}'])->assertRedirect(route('login'));
    }

    private function createSchema(): void
    {
        foreach (['settings', 'roles', 'permissions', 'users', 'model_has_roles', 'model_has_permissions',
            'role_has_permissions', 'user_activities', 'passkeys'] as $table) {
            ProductionTables::fromAuthority()->create($table);
        }
    }
}

class FakeGeneratePasskeyRegisterOptionsAction extends GeneratePasskeyRegisterOptionsAction
{
    public function execute(HasPasskeys $authenticatable, bool $asJson = true): string
    {
        return json_encode([
            'challenge' => 'test-challenge',
            'rp' => ['name' => 'NNTmux'],
            'user' => ['id' => (string) $authenticatable->id],
        ], JSON_THROW_ON_ERROR);
    }
}

class FakeStorePasskeyAction extends StorePasskeyAction
{
    public function execute(
        HasPasskeys $authenticatable,
        string $passkeyJson,
        string $passkeyOptionsJson,
        string $hostName,
        array $additionalProperties = []
    ): Passkey {
        DB::table('passkeys')->insertGetId([
            'authenticatable_id' => $authenticatable->id,
            'name' => $additionalProperties['name'] ?? 'Unnamed',
            'credential_id' => 'credential-'.md5($passkeyJson),
            'data' => json_encode(['host' => $hostName], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Passkey::query()->where('authenticatable_id', $authenticatable->id)->latest('id')->firstOrFail();
    }
}
