<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ContentTableSeeder extends Seeder
{
    /**
     * Auto generated seed file.
     */
    public function run(): void
    {
        DB::table('content')->delete();

        DB::table('content')->insert([
            0 => [
                'id' => 1,
                'title' => 'Welcome to NNTmux.',
                'url' => 'NULL',
                'body' => '<p>Since NNTmux is a fork of newznab, the API is compatible with sonarr, sickbeard, couchpotato, etc...</p>',
                'metadescription' => '""',
                'metakeywords' => '""',
                'contenttype' => 3,
                'status' => 1,
                'ordinal' => 0,
                'role' => 0,
            ],
        ]);
    }
}
