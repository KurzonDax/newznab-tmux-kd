<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A secondary provider's position can stand still while its completed ranges are parked above
 * a gap. `last_advanced_at` stamps every completed range, parked or not, for the header health
 * probe; `last_moved_at` stamps only a real increase of `last_record`, for the release wait.
 * Existing rows start with no movement stamp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usenet_group_provider_cursors', function (Blueprint $table): void {
            $table->dateTime('last_moved_at')->nullable()->after('last_advanced_at')->comment('When last_record last increased');
            $table->dateTime('last_advanced_at')->nullable()->comment('When a range last completed, parked or not')->change();
        });
    }

    public function down(): void
    {
        Schema::table('usenet_group_provider_cursors', function (Blueprint $table): void {
            $table->dropColumn('last_moved_at');
            $table->dateTime('last_advanced_at')->nullable()->comment('When last_record last increased')->change();
        });
    }
};
