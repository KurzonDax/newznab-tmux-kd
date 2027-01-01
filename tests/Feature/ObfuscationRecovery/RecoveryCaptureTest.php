<?php

declare(strict_types=1);

namespace Tests\Feature\ObfuscationRecovery;

use App\Enums\HeaderScanDirection;
use App\Models\Settings;
use App\Models\UsenetGroup;
use App\Services\Binaries\HeaderParser;
use App\Services\NNTP\NntpProvider;
use App\Services\ObfuscationRecovery\RecoveryCapture;
use App\Services\ObfuscationRecovery\RecoveryCaptureBatch;
use App\Services\ObfuscationRecovery\RecoveryConfig;
use App\Services\ObfuscationRecovery\RecoveryControl;
use App\Services\ObfuscationRecovery\RecoveryCoverage;
use App\Services\ObfuscationRecovery\RecoveryFrontierMembers;
use App\Services\ObfuscationRecovery\RecoveryHistoryRetention;
use App\Services\ObfuscationRecovery\RecoveryIdentity;
use App\Services\ObfuscationRecovery\RecoveryRetention;
use App\Services\ObfuscationRecovery\RecoveryScanContext;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\NeverBlacklistedService;
use Tests\TestCase;

final class RecoveryCaptureTest extends TestCase
{
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        Schema::create('usenet_groups', function (Blueprint $table): void {
            $table->increments('id');
        });
        (require database_path('migrations/2026_09_07_172435_add_obfuscation_recovery_storage.php'))->up();
        (require database_path('migrations/2026_09_13_002751_add_recovery_frontier_evidence.php'))->up();
        (require database_path('migrations/2026_09_13_155226_add_recovery_frontier_repair_allowances.php'))->up();
        (require database_path('migrations/2026_09_13_190549_add_recovery_frontier_request_attribution.php'))->up();
        (require database_path('migrations/2026_09_14_110835_add_recovery_handoff_and_process_identity.php'))->up();
        (require database_path('migrations/2026_09_18_120000_bucket_obfuscation_recovery_dirty_marks.php'))->up();
        (require database_path('migrations/2026_10_20_120000_index_obfuscation_recovery_expired_headers_by_age.php'))->up();
        DB::table('usenet_groups')->insert(['id' => 1, 'obfuscation_recovery_profile' => 'both']);
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_capture_keeps_both_inputs_without_changing_normal_parser_output(): void
    {
        $raw = [$this->header(1, '[a] - '.str_repeat('a', 32).' yEnc (1/4)'), $this->header(2, '0123456789abcdefghij')];
        $policy = new NeverBlacklistedService;
        $parsed = (new HeaderParser($policy))->parse($raw, 'alt.binaries.fixture');
        $this->assertCount(1, $parsed['headers']);
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), $policy);
        $batch = new RecoveryCaptureBatch($raw, $parsed['headers']);
        $context = new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 1, 4000000001, 4000000002, HeaderScanDirection::Head, 'scan-a');
        $report = $capture->capture($batch, $context);
        $this->assertSame('captured', $report->outcome);
        $this->assertSame(2, DB::table('obfuscation_recovery_headers')->count());
        $this->assertTrue($report->coverageComplete);
        $this->assertSame('[a] - '.str_repeat('a', 32).' yEnc', $parsed['headers'][0]['matches'][1]);
        $this->assertSame(1, DB::table('obfuscation_recovery_headers')->whereNull('original_part')->count());
        $firstTokens = DB::table('obfuscation_recovery_headers')->pluck('capture_token')->all();
        $capture->capture($batch, $context);
        $this->assertSame(0, DB::table('obfuscation_recovery_headers')->whereNotIn('capture_token', $firstTokens)->count());
        $this->assertSame(2, DB::table('obfuscation_recovery_headers')->whereIn('capture_token', $firstTokens)->count());
        $this->assertSame(2, DB::table('obfuscation_recovery_headers')->count());
    }

    public function test_capture_survives_a_subject_that_is_not_valid_utf8(): void
    {
        $raw = [
            $this->header(1, '[a] - '.str_repeat('a', 32).' yEnc (1/4)'),
            $this->header(2, "Les.Ma\xEEtres.De.L.Univers.1987 [009/181] - \"Les.Ma\xEEtres.mkv\" yEnc (1/4)"),
        ];
        $policy = new NeverBlacklistedService;
        $parsed = (new HeaderParser($policy))->parse($raw, 'alt.binaries.fixture');
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), $policy);
        $context = new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 1, 4000000001, 4000000002, HeaderScanDirection::Head, 'scan-utf8');

        $report = $capture->capture(new RecoveryCaptureBatch($raw, $parsed['headers']), $context);

        $this->assertSame('captured', $report->outcome);
        $this->assertSame(1, DB::table('obfuscation_recovery_headers')->count());
        $this->assertTrue($report->coverageComplete);
        $scan = DB::table('obfuscation_recovery_scans')->where('scan_id', 'scan-utf8')->first();
        $this->assertNotNull($scan);
        $this->assertSame('[[4000000001,4000000002]]', $scan->returned_ranges);
        $this->assertSame('[]', $scan->missing_ranges);
        $this->assertTrue((bool) $scan->complete);
        $this->assertSame(1, DB::table('obfuscation_recovery_headers')->count());
    }

    public function test_observation_digest_is_unchanged_for_valid_utf8_and_defined_for_invalid_bytes(): void
    {
        foreach (['plain ascii', 'Les.Maîtres'] as $subject) {
            $this->assertSame(
                hash('sha256', json_encode(['m1-1700000000000@nyuu', $subject, 'fixture@example.invalid', '740000'], JSON_THROW_ON_ERROR)),
                RecoveryCoverage::observationDigest($this->header(1, $subject)),
            );
        }

        $this->assertSame(
            RecoveryCoverage::observationDigest($this->header(1, "Les.Ma\u{FFFD}tres")),
            RecoveryCoverage::observationDigest($this->header(1, "Les.Ma\xEEtres")),
        );
    }

    public function test_capture_failure_warning_names_the_exception(): void
    {
        Log::spy();
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $context = new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 1, 4000000001, 4000000001, HeaderScanDirection::Head, 'scan-log');

        $report = $capture->capture(new RecoveryCaptureBatch([$this->header(2, 'ordinary')], []), $context);

        $this->assertSame('capture_failed', $report->outcome);
        Log::shouldHaveReceived('warning')->once()->with(
            'Recovery capture storage is unavailable; coverage remains unknown.',
            ['group_id' => 1, 'exception' => \InvalidArgumentException::class, 'reason' => 'invalid_overview_range'],
        );
    }

    public function test_capture_failure_on_a_long_statement_logs_its_first_300_characters(): void
    {
        [$warning, $sql] = $this->failCaptureOnInsertInto('obfuscation_recovery_headers');

        $this->assertGreaterThan(300, strlen($sql));
        $this->assertSame(['group_id', 'exception', 'reason', 'statement'], array_keys($warning));
        $this->assertSame(QueryException::class, $warning['exception']);
        $this->assertSame(300, strlen($warning['statement']));
        $this->assertSame(substr($sql, 0, 300), $warning['statement']);
        $this->assertStringNotContainsString('m1-1700000000000@nyuu', $warning['statement']);
        $this->assertStringNotContainsString('0123456789abcdefghij', $warning['statement']);
    }

    public function test_capture_failure_on_a_short_statement_logs_all_of_it(): void
    {
        [$warning, $sql] = $this->failCaptureOnInsertInto('obfuscation_recovery_scan_windows');

        $this->assertLessThanOrEqual(300, strlen($sql));
        $this->assertSame(['group_id', 'exception', 'reason', 'statement'], array_keys($warning));
        $this->assertSame(QueryException::class, $warning['exception']);
        $this->assertSame($sql, $warning['statement']);
        $this->assertStringNotContainsString('scan-statement', $warning['statement']);
    }

    public function test_fresh_capture_generation_reuses_identity_without_refreshing_retention(): void
    {
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $raw = [$this->header(1, '0123456789abcdefghij')];
        $first = new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 1, 4000000001, 4000000001, HeaderScanDirection::Head, 'generation-one');
        $this->assertSame('captured', $capture->capture(new RecoveryCaptureBatch($raw, []), $first)->outcome);
        $observed = DB::table('obfuscation_recovery_headers')->value('first_observed_at');
        $this->travel(1)->hours();
        $next = new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 2, 4000000001, 4000000001, HeaderScanDirection::Head, 'generation-two');
        $this->assertSame('captured', $capture->capture(new RecoveryCaptureBatch($raw, []), $next)->outcome);
        $this->assertSame(2, (int) DB::table('obfuscation_recovery_headers')->value('capture_generation'));
        $this->assertSame($observed, DB::table('obfuscation_recovery_headers')->value('first_observed_at'));
        $this->assertSame(1, DB::table('obfuscation_recovery_headers')->count());
        $this->assertSame(1, DB::table('obfuscation_recovery_dirty')->where('capture_generation', 2)->count());
    }

    public function test_capture_accepts_zero_media_bytes_but_rejects_invalid_bytes_and_zero_rar_bytes(): void
    {
        $policy = new NeverBlacklistedService;
        $raw = [];
        foreach ([0, -1, 'not-a-number', 100] as $i => $bytes) {
            $raw[] = [...$this->header($i + 1, '[a] - '.str_repeat('a', 32).' yEnc (1/4)'), 'Bytes' => $bytes];
            $raw[] = [...$this->header($i + 5, '0123456789abcdefghij'), 'Bytes' => $bytes];
        }
        $parsed = (new HeaderParser($policy))->parse($raw, 'alt.binaries.fixture');
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), $policy);
        $result = $capture->capture(new RecoveryCaptureBatch($raw, $parsed['headers']),
            new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 1, 4000000001, 4000000008, HeaderScanDirection::Head, 'byte-controls'));
        $this->assertSame('captured', $result->outcome);
        $this->assertSame(3, DB::table('obfuscation_recovery_headers')->count());
        $this->assertSame([0, 100, 100], DB::table('obfuscation_recovery_headers')->orderBy('article_number')->pluck('advertised_bytes')->map(intval(...))->all());
        $this->assertSame(1, DB::table('obfuscation_recovery_headers')->where('profile', 'nyuu-rar-sequential-v1')->count());
    }

    public function test_purged_headers_cannot_restart_their_retention_window_on_recapture(): void
    {
        $config = RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]);
        $capture = new RecoveryCapture($config, new NeverBlacklistedService);
        $raw = [$this->header(1, '0123456789abcdefghij')];
        $context = fn (string $scan): RecoveryScanContext => new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 1,
            4000000001, 4000000001, HeaderScanDirection::Head, $scan);
        $capture->capture(new RecoveryCaptureBatch($raw, []), $context('original'));
        $this->assertSame(1, DB::table('obfuscation_recovery_headers')->count());
        $this->travel(145)->hours();
        $this->assertSame(1, app(RecoveryRetention::class)->purge($config)['headers']);
        $again = $capture->capture(new RecoveryCaptureBatch($raw, []), $context('replayed'));
        $this->assertSame(0, DB::table('obfuscation_recovery_headers')->count());
        $this->assertSame('raw_expired', DB::table('obfuscation_recovery_scans')->where('scan_id', 'replayed')->value('capture_outcome'));
        $this->assertFalse($again->coverageComplete);
        $this->assertSame(0, DB::table('obfuscation_recovery_headers')->count());
    }

    public function test_marker_blocks_recapture_until_twice_retention_then_allows_it(): void
    {
        $config = RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]);
        $capture = new RecoveryCapture($config, new NeverBlacklistedService);
        $raw = [$this->header(1, '0123456789abcdefghij')];
        $context = fn (string $scan): RecoveryScanContext => new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 1,
            4000000001, 4000000001, HeaderScanDirection::Head, $scan);
        $history = new RecoveryHistoryRetention;
        $capture->capture(new RecoveryCaptureBatch($raw, []), $context('original'));
        $this->assertSame(1, DB::table('obfuscation_recovery_headers')->count());
        $this->travel(145)->hours();
        $this->assertSame(1, app(RecoveryRetention::class)->purge($config)['headers']);

        $this->travel(142)->hours();
        $this->assertSame(0, $history->step($config)['expired_markers']);
        $capture->capture(new RecoveryCaptureBatch($raw, []), $context('blocked'));
        $this->assertSame(0, DB::table('obfuscation_recovery_headers')->count());
        $this->assertSame('raw_expired', DB::table('obfuscation_recovery_scans')->where('scan_id', 'blocked')->value('capture_outcome'));

        $this->travel(2)->hours();
        $this->assertSame(1, $history->step($config)['expired_markers']);
        $capture->capture(new RecoveryCaptureBatch($raw, []), $context('allowed'));
        $this->assertSame(1, DB::table('obfuscation_recovery_headers')->count());
        $this->assertSame(now()->format('Y-m-d H:i:s'), DB::table('obfuscation_recovery_headers')->value('first_observed_at'));
        $this->travelBack();
    }

    public function test_new_membership_fences_a_ready_revision_but_preserves_an_existing_publication(): void
    {
        $identity = new RecoveryIdentity;
        $key = $identity->digest(['0123456789abcdefghij', 'fixture@example.invalid']);
        $bundle = DB::table('obfuscation_recovery_bundles')->insertGetId([
            'owner_digest' => str_repeat('a', 64), 'profile' => 'nyuu-rar-sequential-v1', 'groups_id' => 1,
            'source_epoch' => 'epoch', 'capture_generation' => 1, 'key_digest' => $key, 'revision' => 1,
            'start_ms' => 1700000000000, 'end_ms' => 1700000000000, 'state' => 'ready', 'sealed_plan' => '{}',
            'manifest_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $context = fn (int $id): RecoveryScanContext => new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 1,
            4000000000 + $id, 4000000000 + $id, HeaderScanDirection::Head, 'late-'.$id);
        $this->assertSame('captured', $capture->capture(new RecoveryCaptureBatch([$this->header(1, '0123456789abcdefghij')], []), $context(1))->outcome);
        $row = DB::table('obfuscation_recovery_bundles')->where('id', $bundle)->first();
        $this->assertSame(2, (int) $row->revision);
        $this->assertNull($row->sealed_plan);
        $this->assertNull($row->manifest_verified_at);
        $this->assertSame('collecting', $row->state);
        $capture->capture(new RecoveryCaptureBatch([$this->header(1, '0123456789abcdefghij')], []), $context(1));
        $this->assertSame(2, (int) DB::table('obfuscation_recovery_bundles')->value('revision'));
        DB::table('obfuscation_recovery_bundles')->where('id', $bundle)->update(['state' => 'published', 'sealed_plan' => '{"immutable":true}']);
        $capture->capture(new RecoveryCaptureBatch([$this->header(2, '0123456789abcdefghij')], []), $context(2));
        $row = DB::table('obfuscation_recovery_bundles')->where('id', $bundle)->first();
        $this->assertSame('published', $row->state);
        $this->assertSame('{"immutable":true}', $row->sealed_plan);
        $this->assertSame(2, (int) $row->revision);
        $this->assertSame('late_membership_conflict', $row->reason);
    }

    public function test_recovery_failure_cannot_replace_or_rollback_an_ordinary_transaction(): void
    {
        $raw = [$this->header(1, '0123456789abcdefghij')];
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $ordinary = DB::connection();
        $ordinary->statement('PRAGMA busy_timeout=100');
        $ordinary->beginTransaction();
        $ordinary->table('settings')->insert(['name' => 'ordinary_progress', 'value' => 'retained']);
        $report = $capture->capture(new RecoveryCaptureBatch($raw, []), new RecoveryScanContext(
            1, 'alt.binaries.fixture', 'epoch', 1, 4000000001, 4000000001, HeaderScanDirection::Head, 'scan-lock',
        ));
        $this->assertSame('capture_failed', $report->outcome);
        $this->assertSame($ordinary, DB::connection());
        $this->assertSame(1, $ordinary->transactionLevel());
        $ordinary->commit();
        $this->assertSame('retained', DB::table('settings')->where('name', 'ordinary_progress')->value('value'));
        $this->assertSame(0, DB::table('obfuscation_recovery_scans')->count());
    }

    public function test_disabled_group_does_not_record_positive_coverage(): void
    {
        DB::table('usenet_groups')->update(['obfuscation_recovery_profile' => 'disabled']);
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $report = $capture->capture(new RecoveryCaptureBatch([], []), new RecoveryScanContext(
            1, 'alt.binaries.fixture', 'epoch', 1, 1, 100, HeaderScanDirection::Head, 'scan-off',
        ));
        $this->assertSame('disabled', $report->outcome);
        $this->assertSame(0, DB::table('obfuscation_recovery_scans')->count());
    }

    public function test_reversed_chunks_require_every_durable_chunk_including_empty_matches(): void
    {
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $context = fn (int $ordinal): RecoveryScanContext => new RecoveryScanContext(
            1, 'alt.binaries.fixture', 'epoch', 1, 4000000001, 4000000003, HeaderScanDirection::Head, 'scan-chunks', $ordinal, 2,
        );
        $last = $capture->capture(new RecoveryCaptureBatch([$this->header(3, 'ordinary text')], []), $context(1));
        $this->assertSame('captured', $last->outcome);
        $this->assertFalse($last->coverageComplete);
        $this->assertSame(0, DB::table('obfuscation_recovery_scans')->where('complete', true)->count());
        $first = $capture->capture(new RecoveryCaptureBatch([$this->header(1, 'ordinary text')], []), $context(0));
        $this->assertTrue($first->coverageComplete);
        $this->assertSame(0, DB::table('obfuscation_recovery_headers')->count());
        $this->assertSame(2, DB::table('obfuscation_recovery_scans')->where('complete', true)->count());
        $this->assertSame([[4000000002, 4000000002]], json_decode(DB::table('obfuscation_recovery_scans')->value('missing_ranges'), true));
    }

    public function test_context_collision_and_out_of_range_response_cannot_create_coverage(): void
    {
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $context = fn (int $last): RecoveryScanContext => new RecoveryScanContext(
            1, 'alt.binaries.fixture', 'epoch', 1, 4000000001, $last, HeaderScanDirection::Head, 'scan-conflict', 0, 2,
        );
        $this->assertSame('captured', $capture->capture(new RecoveryCaptureBatch([], []), $context(4000000001))->outcome);
        $this->assertSame('capture_failed', $capture->capture(new RecoveryCaptureBatch([], []), $context(4000000002))->outcome);
        $this->assertSame('capture_failed', $capture->capture(new RecoveryCaptureBatch([$this->header(2, 'ordinary')], []), $context(4000000001))->outcome);
        $this->assertSame(0, DB::table('obfuscation_recovery_scans')->where('complete', true)->count());
    }

    public function test_provider_changes_and_switch_cycles_fence_old_scan_contexts(): void
    {
        $config = RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]);
        $begin = fn (string $host): ?RecoveryScanContext => (new RecoveryControl)->begin($config,
            NntpProvider::fromConfig(['position' => 1, 'name' => 'fixture', 'host' => $host]),
            1, 'alt.binaries.fixture', 1, 100, HeaderScanDirection::Head, 1);
        $first = $begin('one.invalid');
        $same = $begin('one.invalid');
        $this->assertNotNull($first);
        $this->assertSame($first->sourceEpoch, $same->sourceEpoch);
        $this->assertSame($first->generation, $same->generation);
        $capture = new RecoveryCapture($config, new NeverBlacklistedService);
        UsenetGroup::updateSelected([1], ['obfuscation_recovery_profile' => 'disabled']);
        UsenetGroup::updateSelected([1], ['obfuscation_recovery_profile' => 'both']);
        $this->assertSame('capture_failed', $capture->capture(new RecoveryCaptureBatch([], []), $first)->outcome);
        $reenabled = $begin('one.invalid');
        $this->assertGreaterThan($first->generation, $reenabled->generation);
        DB::table('obfuscation_recovery_controls')->insert([
            'scope' => 'budget-owners', 'fingerprint' => str_repeat('a', 64), 'epoch' => 'budget', 'generation' => 1, 'updated_at' => now(),
        ]);
        Settings::settingsUpsert(['obfuscation_recovery_enabled' => 1]);
        Settings::settingsUpsert(['obfuscation_recovery_enabled' => 0]);
        Settings::settingsUpsert(['obfuscation_recovery_enabled' => 1]);
        $this->assertSame('capture_failed', $capture->capture(new RecoveryCaptureBatch([], []), $reenabled)->outcome);
        $this->assertSame(1, (int) DB::table('obfuscation_recovery_controls')->where('scope', 'budget-owners')->value('generation'));
        $other = $begin('two.invalid');
        $this->assertNotSame($first->sourceEpoch, $other->sourceEpoch);
        $returned = $begin('one.invalid');
        $this->assertNotSame($first->sourceEpoch, $returned->sourceEpoch);
        $this->assertSame('captured', $capture->capture(new RecoveryCaptureBatch([], []), $returned)->outcome);
    }

    public function test_a_recapture_that_changes_only_the_size_keeps_the_header_and_writes_no_dirty_mark(): void
    {
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $header = $this->header(1, '0123456789abcdefghij');
        $this->assertSame('captured', $capture->capture(new RecoveryCaptureBatch([$header], []), $this->sizeContext('scan-size-1'))->outcome);
        $firstToken = DB::table('obfuscation_recovery_headers')->sole()->capture_token;
        $dirty = DB::table('obfuscation_recovery_dirty')->orderBy('id')->get(['id', 'version'])->all();
        $this->assertNotSame([], $dirty);

        $report = $capture->capture(new RecoveryCaptureBatch([array_replace($header, ['Bytes' => 740075])], []), $this->sizeContext('scan-size-2'));

        $this->assertSame('captured', $report->outcome);
        $this->assertSame(1, DB::table('obfuscation_recovery_headers')->where('capture_token', $firstToken)->count());
        $stored = DB::table('obfuscation_recovery_headers')->sole();
        $this->assertFalse((bool) $stored->metadata_conflict);
        $this->assertSame(740000, (int) $stored->advertised_bytes);
        $this->assertEquals($dirty, DB::table('obfuscation_recovery_dirty')->orderBy('id')->get(['id', 'version'])->all());
    }

    public function test_a_recapture_with_another_subject_still_flags_the_header(): void
    {
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $header = $this->header(1, '0123456789abcdefghij');
        $capture->capture(new RecoveryCaptureBatch([$header], []), $this->sizeContext('scan-subject-1'));

        $report = $capture->capture(new RecoveryCaptureBatch([array_replace($header, ['Subject' => 'abcdefghij0123456789'])], []), $this->sizeContext('scan-subject-2'));

        $this->assertSame('captured', $report->outcome);
        $this->assertTrue((bool) DB::table('obfuscation_recovery_headers')->sole()->metadata_conflict);
    }

    public function test_a_recapture_under_another_article_number_still_flags_the_header(): void
    {
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $header = $this->header(1, '0123456789abcdefghij');
        $capture->capture(new RecoveryCaptureBatch([$header], []), $this->sizeContext('scan-number-1'));

        $report = $capture->capture(new RecoveryCaptureBatch([array_replace($header, ['Number' => '4000000002'])], []), $this->sizeContext('scan-number-2'));

        $this->assertSame('captured', $report->outcome);
        $stored = DB::table('obfuscation_recovery_headers')->sole();
        $this->assertTrue((bool) $stored->metadata_conflict);
        $this->assertSame(4000000001, (int) $stored->article_number);
    }

    public function test_one_batch_holding_a_message_id_twice_with_only_the_size_changed_keeps_the_first_size(): void
    {
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $header = $this->header(1, '0123456789abcdefghij');

        $report = $capture->capture(new RecoveryCaptureBatch([$header, array_replace($header, ['Bytes' => 740002])], []), $this->sizeContext('scan-batch'));

        $this->assertSame('captured', $report->outcome);
        $stored = DB::table('obfuscation_recovery_headers')->sole();
        $this->assertFalse((bool) $stored->metadata_conflict);
        $this->assertSame(740000, (int) $stored->advertised_bytes);
    }

    public function test_overview_ignores_a_size_only_difference_on_one_article_number(): void
    {
        $header = $this->header(1, '0123456789abcdefghij');

        $sizeOnly = RecoveryCoverage::overview([$header, array_replace($header, ['Bytes' => 740075])], 4000000001, 4000000002);
        $subject = RecoveryCoverage::overview([$header, array_replace($header, ['Subject' => 'abcdefghij0123456789'])], 4000000001, 4000000002);

        $this->assertSame([], $sizeOnly['date_conflicts']);
        $this->assertSame([4000000001], $subject['date_conflicts']);
    }

    public function test_overview_date_points_keep_the_observation_digest(): void
    {
        $header = $this->header(1, '0123456789abcdefghij');

        $overview = RecoveryCoverage::overview([$header], 4000000001, 4000000002);

        $this->assertSame(RecoveryCoverage::observationDigest($header), $overview['date_points'][0][2]);
    }

    public function test_raw_invalidation_ignores_a_size_only_difference_and_flags_another_subject(): void
    {
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $header = $this->header(1, '0123456789abcdefghij');
        $context = $this->sizeContext('scan-raw');
        $capture->capture(new RecoveryCaptureBatch([$header], []), $context);
        $members = new RecoveryFrontierMembers;

        $members->invalidateRaw(DB::connection(), $context, RecoveryCoverage::overview([array_replace($header, ['Bytes' => 740075])], 4000000001, 4000000002));
        $this->assertFalse((bool) DB::table('obfuscation_recovery_headers')->sole()->metadata_conflict);

        $members->invalidateRaw(DB::connection(), $context, RecoveryCoverage::overview([array_replace($header, ['Subject' => 'abcdefghij0123456789'])], 4000000001, 4000000002));
        $this->assertTrue((bool) DB::table('obfuscation_recovery_headers')->sole()->metadata_conflict);
    }

    private function sizeContext(string $scanId): RecoveryScanContext
    {
        return new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 1, 4000000001, 4000000002, HeaderScanDirection::Head, $scanId);
    }

    /**
     * Fail one capture with a trigger on the table, then rerun it without the trigger to read the failed statement's SQL.
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function failCaptureOnInsertInto(string $table): array
    {
        DB::statement('create trigger recovery_capture_fixture_failure before insert on "'.$table.'" begin select raise(abort, \'fixture_capture_failure\'); end');
        Log::spy();
        $capture = new RecoveryCapture(RecoveryConfig::fromValues(['obfuscation_recovery_enabled' => 1]), new NeverBlacklistedService);
        $context = new RecoveryScanContext(1, 'alt.binaries.fixture', 'epoch', 1, 4000000001, 4000000001, HeaderScanDirection::Head, 'scan-statement');
        $batch = new RecoveryCaptureBatch([$this->header(1, '0123456789abcdefghij')], []);

        $this->assertSame('capture_failed', $capture->capture($batch, $context)->outcome);
        $warning = null;
        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use (&$warning): bool {
            $warning = $context;

            return $message === 'Recovery capture storage is unavailable; coverage remains unknown.';
        });
        DB::statement('drop trigger recovery_capture_fixture_failure');
        $statements = [];
        DB::listen(function (QueryExecuted $query) use (&$statements, $table): void {
            if (preg_match('/^insert (or ignore )?into "'.preg_quote($table, '/').'"/', $query->sql) === 1) {
                $statements[] = $query->sql;
            }
        });
        $this->assertSame('captured', $capture->capture($batch, $context)->outcome);
        $this->assertCount(1, $statements);
        $this->assertIsArray($warning);

        return [$warning, $statements[0]];
    }

    /** @return array<string, mixed> */
    private function header(int $ordinal, string $subject): array
    {
        return [
            'Number' => (string) (4000000000 + $ordinal), 'Subject' => $subject,
            'From' => 'fixture@example.invalid', 'Message-ID' => 'm'.$ordinal.'-1700000000000@nyuu',
            'Date' => 'Tue, 14 Nov 2023 22:13:20 +0000', 'Bytes' => 740000, 'Xref' => '',
        ];
    }
}
