<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Invitation;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\TestCase;

/** The admin "clean up expired invitations" action deactivates the expired active ones and counts them (issue #1330). */
final class InvitationCleanupTest extends TestCase
{
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        (require database_path('migrations/2025_01_01_000000_create_invitations_table.php'))->up();
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_cleanup_deactivates_expired_active_invitations_and_returns_their_count(): void
    {
        $invite = static fn (string $name, string $expires, bool $active): Invitation => Invitation::query()->create([
            'invited_by' => 1, 'token' => hash('sha256', $name), 'email' => $name.'@example.test', 'expires_at' => $expires, 'is_active' => $active,
        ]);
        $expired = [$invite('one', now()->subDay()->toDateTimeString(), true), $invite('two', now()->subHour()->toDateTimeString(), true)];
        $alreadyInactive = $invite('three', now()->subDay()->toDateTimeString(), false);
        $current = $invite('four', now()->addDay()->toDateTimeString(), true);

        $this->assertSame(2, Invitation::cleanupExpired());

        foreach ($expired as $invitation) {
            $this->assertFalse((bool) $invitation->fresh()->is_active);
        }
        $this->assertFalse((bool) $alreadyInactive->fresh()->is_active);
        $this->assertTrue((bool) $current->fresh()->is_active);
        $this->assertSame(0, Invitation::cleanupExpired());
    }
}
