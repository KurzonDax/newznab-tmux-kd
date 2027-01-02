<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the article anchors from `releases` and `collections`.
 *
 * They were the lowest and highest `parts.number` a collection held, captured at release
 * creation for a header re-scan. That re-scan was removed in #1011 and nothing else read them.
 * The existing values are not kept.
 */
return new class extends Migration
{
    private const array ANCHORS = ['firstarticle', 'lastarticle'];

    /**
     * Idempotent: a table that no longer has the columns is left alone.
     */
    public function up(): void
    {
        foreach (['collections', 'releases'] as $table) {
            if (Schema::hasColumns($table, self::ANCHORS)) {
                Schema::table($table, static function (Blueprint $blueprint): void {
                    $blueprint->dropColumn(self::ANCHORS);
                });
            }
        }
    }

    /**
     * Restores the columns empty, as the add migration made them: the dropped values are gone.
     */
    public function down(): void
    {
        $comments = [
            'collections' => ['Lowest parts.number seen for this collection', 'Highest parts.number seen for this collection'],
            'releases' => ['Lowest article number the collection held', 'Highest article number the collection held'],
        ];

        foreach ($comments as $table => [$first, $last]) {
            if (array_intersect(self::ANCHORS, Schema::getColumnListing($table)) !== []) {
                continue;
            }
            Schema::table($table, static function (Blueprint $blueprint) use ($first, $last): void {
                $blueprint->unsignedBigInteger('firstarticle')->nullable()->after('declaredfiles')->comment($first);
                $blueprint->unsignedBigInteger('lastarticle')->nullable()->after('firstarticle')->comment($last);
            });
        }
    }
};
