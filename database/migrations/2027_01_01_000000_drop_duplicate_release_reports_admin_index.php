<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DUPLICATE_INDEX = 'ix_release_reports_status_created_admin';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('release_reports') || ! Schema::hasIndex('release_reports', self::DUPLICATE_INDEX)) {
            return;
        }

        Schema::table('release_reports', static function (Blueprint $table): void {
            $table->dropIndex(self::DUPLICATE_INDEX);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Nothing to restore: release_reports_status_created_at_index covers the same columns.
    }
};
