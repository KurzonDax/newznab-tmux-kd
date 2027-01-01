<?php

declare(strict_types=1);

namespace Tests\Support\ObfuscationRecovery;

use App\Services\ObfuscationRecovery\RecoveryIdentity;
use App\Services\ObfuscationRecovery\RecoveryStage;
use App\Services\ObfuscationRecovery\RecoveryWork;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Seeds recovery work for a named owner: production always queues work against a bundle it built. */
final class RecoveryWorkFixture
{
    /**
     * Queue work for an owner, creating the owner's bundle at that revision first.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function enqueue(RecoveryWork $work, RecoveryStage $stage, string $owner, int $revision, string $purpose, array $payload): int
    {
        if ($revision < 1 || strlen($purpose) > 40) {
            throw new InvalidArgumentException('invalid_work_revision');
        }
        $digest = self::ownerDigest($owner);

        return DB::transaction(function () use ($work, $stage, $digest, $revision, $purpose, $payload): int {
            DB::table('obfuscation_recovery_bundles')->upsert([[
                'owner_digest' => $digest, 'revision' => $revision, 'created_at' => now(), 'updated_at' => now(),
            ]], ['owner_digest'], ['updated_at']);
            $bundleId = (int) DB::table('obfuscation_recovery_bundles')->where('owner_digest', $digest)->value('id');

            return $work->enqueueForBundle($stage, $bundleId, $revision, $purpose, $payload);
        }, 1);
    }

    /** Move an owner's bundle to a newer revision, obsoleting the work queued for older ones. */
    public static function invalidate(string $owner, int $revision): void
    {
        DB::transaction(function () use ($owner, $revision): void {
            $bundle = DB::table('obfuscation_recovery_bundles')
                ->where('owner_digest', self::ownerDigest($owner))->lockForUpdate()->first();
            if ($bundle === null || $revision <= (int) $bundle->revision) {
                return;
            }
            DB::table('obfuscation_recovery_bundles')->where('id', $bundle->id)->update([
                'revision' => $revision, 'sealed_plan' => null, 'manifest_verified_at' => null, 'snapshot_digest' => null,
                'state' => 'collecting', 'updated_at' => now(),
            ]);
            DB::table('obfuscation_recovery_work')->where('bundle_id', $bundle->id)->where('revision', '<', $revision)
                ->update(['status' => 'obsolete', 'claim_token' => null, 'claim_expires_at' => null, 'updated_at' => now()]);
        }, 1);
    }

    private static function ownerDigest(string $owner): string
    {
        return (new RecoveryIdentity)->digest(['work-owner', $owner]);
    }
}
