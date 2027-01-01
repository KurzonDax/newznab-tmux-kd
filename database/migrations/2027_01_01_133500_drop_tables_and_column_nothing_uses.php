<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables nothing writes or reads.
     *
     * The three telescope tables and personal_access_tokens belong to Laravel Telescope and
     * Sanctum, which are no longer installed. gdpr_consents never had a writer.
     * telescope_entries_tags comes first: its foreign key references telescope_entries.
     *
     * @var list<string>
     */
    public const array DEAD_TABLES = [
        'telescope_entries_tags',
        'telescope_entries',
        'telescope_monitoring',
        'personal_access_tokens',
        'gdpr_consents',
    ];

    /**
     * Idempotent: every drop is guarded, so a rerun changes nothing.
     */
    public function up(): void
    {
        foreach (self::DEAD_TABLES as $table) {
            Schema::dropIfExists($table);
        }

        // users.movie_layout has no reader or writer. Installs migrated before its add
        // migration was deleted have it; the rest never got it.
        if (Schema::hasColumn('users', 'movie_layout')) {
            Schema::table('users', static function (Blueprint $table): void {
                $table->dropColumn('movie_layout');
            });
        }
    }

    /**
     * Deliberately irreversible: nothing used these tables or the column.
     */
    public function down(): void
    {
        // No-op: there is no reader to restore them for.
    }
};
