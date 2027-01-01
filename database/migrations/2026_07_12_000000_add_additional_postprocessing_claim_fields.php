<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string RELEASES_CLAIM_INDEX = 'ix_releases_add_pp_claim_queue';

    public function up(): void
    {
        if (Schema::hasTable('releases')) {
            Schema::table('releases', function (Blueprint $table): void {
                if (! Schema::hasColumn('releases', 'additional_pp_claimed_at')) {
                    $table->timestamp('additional_pp_claimed_at')->nullable()->after('pp_timeout_count');
                }

                if (! Schema::hasColumn('releases', 'additional_pp_claim_token')) {
                    $table->string('additional_pp_claim_token', 64)->nullable()->after('additional_pp_claimed_at');
                }
            });

            if (! Schema::hasIndex('releases', self::RELEASES_CLAIM_INDEX)) {
                $this->createAdditionalClaimIndex();
            }
        }

        if (Schema::hasTable('release_files')) {
            $this->ensureReleaseFilesPrimaryKey();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('releases')) {
            if (Schema::hasIndex('releases', self::RELEASES_CLAIM_INDEX)) {
                Schema::table('releases', function (Blueprint $table): void {
                    $table->dropIndex(self::RELEASES_CLAIM_INDEX);
                });
            }

            Schema::table('releases', function (Blueprint $table): void {
                if (Schema::hasColumn('releases', 'additional_pp_claim_token')) {
                    $table->dropColumn('additional_pp_claim_token');
                }

                if (Schema::hasColumn('releases', 'additional_pp_claimed_at')) {
                    $table->dropColumn('additional_pp_claimed_at');
                }
            });
        }
    }

    private function createAdditionalClaimIndex(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('releases', function (Blueprint $table): void {
                $table->index([
                    'passwordstatus',
                    'haspreview',
                    'nzbstatus',
                    'leftguid',
                    'additional_pp_claimed_at',
                    'postdate',
                ], self::RELEASES_CLAIM_INDEX);
            });

            return;
        }

        DB::statement(
            'CREATE INDEX `'.self::RELEASES_CLAIM_INDEX.'` ON `releases` '.
            '(`passwordstatus`, `haspreview`, `nzbstatus`, `leftguid`, `additional_pp_claimed_at`, `postdate` DESC)'
        );
    }

    private function ensureReleaseFilesPrimaryKey(): void
    {
        if (Schema::hasIndex('release_files', ['releases_id', 'name'])) {
            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE `release_files` ADD PRIMARY KEY (`releases_id`, `name`)');
    }
};
