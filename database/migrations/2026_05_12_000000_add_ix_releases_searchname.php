<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('releases', 'ix_releases_searchname')) {
            return;
        }

        Schema::table('releases', function (Blueprint $table): void {
            $table->index('searchname', 'ix_releases_searchname');
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('releases', 'ix_releases_searchname')) {
            return;
        }

        Schema::table('releases', function (Blueprint $table): void {
            $table->dropIndex('ix_releases_searchname');
        });
    }
};
