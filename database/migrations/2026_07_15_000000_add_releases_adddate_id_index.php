<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string INDEX = 'ix_releases_adddate_id';

    public function up(): void
    {
        if (Schema::hasIndex('releases', self::INDEX)) {
            return;
        }

        Schema::table('releases', function (Blueprint $table): void {
            $table->index(['adddate', 'id'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('releases', self::INDEX)) {
            return;
        }

        Schema::table('releases', function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
        });
    }
};
