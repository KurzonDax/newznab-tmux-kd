<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Three Website settings rows nothing reads.
     *
     * The meta description, footer and terms fields were offered on the settings hub, but no
     * page renders their values: the layouts take their meta description from the controller,
     * no view prints a footer setting, and the terms page is a static view.
     *
     * @var list<string>
     */
    public const array DEAD_SETTINGS = [
        'footer',
        'metadescription',
        'tandc',
    ];

    /**
     * Idempotent: a DELETE over a fixed name list is a no-op once the rows are gone.
     */
    public function up(): void
    {
        DB::table('settings')->whereIn('name', self::DEAD_SETTINGS)->delete();
    }

    /**
     * Deliberately irreversible: no code path reads these rows, so there is no value to restore.
     */
    public function down(): void
    {
        // No-op: these rows have no reader, so there is nothing to restore them for.
    }
};
