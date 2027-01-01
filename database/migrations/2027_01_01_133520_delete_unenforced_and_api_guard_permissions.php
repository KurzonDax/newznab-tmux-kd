<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Web-guard permissions nothing enforces: no gate, policy or view checks them.
     *
     * @var list<string>
     */
    public const array UNENFORCED_WEB_PERMISSIONS = ['preview', 'hideads'];

    /**
     * Every api-guard permission the seeder used to create. Nothing outside the forum uses the
     * api guard, and no role or user holds any of them.
     *
     * @var list<string>
     */
    public const array API_PERMISSIONS = [
        'preview',
        'hideads',
        'edit release',
        'view console',
        'view movies',
        'view audio',
        'view pc',
        'view tv',
        'view adult',
        'view books',
        'view other',
    ];

    /**
     * Role and user bindings go with the rows through the ON DELETE CASCADE keys of
     * role_has_permissions and model_has_permissions. Idempotent: a rerun deletes nothing.
     */
    public function up(): void
    {
        DB::table('permissions')
            ->where(static function ($query): void {
                $query->where('guard_name', 'web')->whereIn('name', self::UNENFORCED_WEB_PERMISSIONS);
            })
            ->orWhere(static function ($query): void {
                $query->where('guard_name', 'api')->whereIn('name', self::API_PERMISSIONS);
            })
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Deliberately irreversible: nothing checks these permissions, so there is nothing to restore.
     */
    public function down(): void
    {
        // No-op: no code path checks these permissions.
    }
};
