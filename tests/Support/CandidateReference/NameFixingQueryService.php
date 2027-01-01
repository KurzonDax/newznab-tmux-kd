<?php

declare(strict_types=1);

namespace Tests\Support\CandidateReference;

use App\Services\ObfuscationRecovery\RecoveryReleaseGate;
use App\Services\Par2Sidecar\SidecarWork;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final class NameFixingQueryService
{
    public const SOURCE_NFO = 'nfo';

    public const SOURCE_FILES = 'files';

    public const SOURCE_SRR = 'srr';

    public const SOURCE_CRC = 'crc';

    public const SOURCE_UID = 'uid';

    public const SOURCE_HASH = 'hash';

    public const SOURCE_PAR2 = 'par2';

    public const SOURCE_XXX = 'xxx';

    public const SOURCE_MEDIA_MOVIE = 'media_movie';

    public const SOURCE_SRRDB = 'srrdb';

    /**
     * SRRDB never re-derives a name the indexer already trusts. Shared by the
     * windowed candidate query and the standard sweep so the two cannot drift.
     */
    private const SRRDB_TRUST_PREDICATE = 'r.is_trusted_name = 0';

    private ConnectionInterface $database;

    /**
     * @var array<string, string>
     */
    private const SOURCE_EXISTS = [
        self::SOURCE_NFO => 'EXISTS (SELECT 1 FROM release_nfos source_nfo WHERE source_nfo.releases_id = r.id)',
        self::SOURCE_FILES => 'EXISTS (SELECT 1 FROM release_files source_file WHERE source_file.releases_id = r.id)',
        self::SOURCE_SRR => "EXISTS (SELECT 1 FROM release_files source_srr WHERE source_srr.releases_id = r.id AND (source_srr.name LIKE '%.srr' OR source_srr.name LIKE '%.srs'))",
        self::SOURCE_CRC => "EXISTS (SELECT 1 FROM release_files source_crc WHERE source_crc.releases_id = r.id AND source_crc.crc32 IS NOT NULL AND source_crc.crc32 != '')",
        self::SOURCE_UID => "EXISTS (SELECT 1 FROM media_infos source_media WHERE source_media.releases_id = r.id AND source_media.unique_id IS NOT NULL AND source_media.unique_id != '')",
        self::SOURCE_HASH => "EXISTS (SELECT 1 FROM par_hashes source_hash WHERE source_hash.releases_id = r.id AND source_hash.hash != '')",
        self::SOURCE_PAR2 => 'r.nzbstatus = 1',
        self::SOURCE_XXX => "EXISTS (SELECT 1 FROM release_files source_xxx WHERE source_xxx.releases_id = r.id AND source_xxx.name LIKE '%SDPORN%')",
        self::SOURCE_MEDIA_MOVIE => "EXISTS (SELECT 1 FROM media_infos source_movie WHERE source_movie.releases_id = r.id AND source_movie.movie_name IS NOT NULL AND source_movie.movie_name != '')",
        self::SOURCE_SRRDB => 'EXISTS (SELECT 1 FROM release_files source_srrdb WHERE source_srrdb.releases_id = r.id AND LENGTH(source_srrdb.crc32) = 8)',
    ];

    public function __construct(?ConnectionInterface $database = null)
    {
        $this->database = $database ?? DB::connection();
    }

    /**
     * One GUID-partitioned page of the standard sweep's admitted releases.
     *
     * @return list<object>
     */
    public function standardCandidateBatch(string $leftGuid, int $limit): array
    {
        return $this->database->select(
            'SELECT r.id AS releases_id, r.id, r.name, r.searchname, r.fromname, r.guid,
                    r.groups_id, r.categories_id, r.size AS relsize, r.completion, r.predb_id,
                    r.nfostatus, r.is_trusted_name, r.proc_nfo, r.proc_uid, r.proc_files,
                    r.proc_xxx, r.proc_media_movie, r.proc_par2, r.proc_hash16k,
                    r.proc_srr, r.proc_crc32, r.proc_srrdb
             FROM releases r
             WHERE r.leftguid = ?
             AND '.$this->standardSweepPredicate().'
             ORDER BY r.id DESC
             LIMIT ?',
            [$leftGuid, max(1, $limit)]
        );
    }

    /**
     * How many releases the standard sweep would admit across every GUID bucket.
     *
     * This is the tmux Fix Names pane's wake-up gate. It shares
     * {@see self::standardSweepPredicate()} with {@see self::standardCandidateBatch()}
     * so the pane sleeps exactly when the sweep has nothing to do -- the
     * hand-written copy it replaced counted only three of the sweep's sources
     * and let the pane sleep on real UID/SRR/hash/CRC work.
     */
    public function standardCandidateCount(): int
    {
        $rows = $this->database->select(
            'SELECT COUNT(*) AS aggregate FROM releases r WHERE '.$this->standardSweepPredicate()
        );

        return (int) ($rows[0]->aggregate ?? 0) + SidecarWork::pendingCount();
    }

    /**
     * The single definition of the standard sweep's admission predicate.
     *
     * Admission is per-source readiness only: the release must be unrenamed and
     * carry no PreDB identity, and at least one evidence source must be both
     * ready and unconsumed. Deliberately absent are the cross-source gates and
     * the category restriction that used to sit in front of the OR list -- a
     * pending or failed NFO lookup, an unsettled password inspection, or a typed
     * root category must not hide another source's evidence
     * (docs/architecture/release-lifecycle-gaps.md, G1a/G1b/G31).
     *
     * Sources whose evidence may not exist yet carry their own readiness:
     * NFO requires a stored NFO, PAR2 requires a written NZB, and the dedicated
     * XXX/media-movie terms require their matching file or media-info row. SRRDB
     * also requires an archive CRC, an untrusted name, and an enabled source.
     * These gates keep the pane asleep until the worker can record an honest
     * verdict.
     */
    private function standardSweepPredicate(): string
    {
        $sources = [
            '(r.nfostatus = 1 AND r.proc_nfo = 0)',
            '(r.proc_files = 0 AND '.self::SOURCE_EXISTS[self::SOURCE_FILES].')',
            '(r.proc_xxx = 0 AND '.self::SOURCE_EXISTS[self::SOURCE_XXX].')',
            '(r.proc_uid = 0 AND '.self::SOURCE_EXISTS[self::SOURCE_UID].')',
            '(r.proc_media_movie = 0 AND '.self::SOURCE_EXISTS[self::SOURCE_MEDIA_MOVIE].')',
            '(r.nzbstatus = 1 AND r.proc_par2 = 0)',
            '(r.proc_srr = 0 AND '.self::SOURCE_EXISTS[self::SOURCE_SRR].')',
            'r.proc_hash16k = 0',
            '(r.proc_crc32 = 0 AND '.self::SOURCE_EXISTS[self::SOURCE_CRC].')',
        ];

        if ($this->srrdbEnabled()) {
            $sources[] = sprintf(
                '(r.proc_srrdb = 0 AND %s AND %s)',
                self::SRRDB_TRUST_PREDICATE,
                self::SOURCE_EXISTS[self::SOURCE_SRRDB]
            );
        }

        return RecoveryReleaseGate::availableSql('r.id', $this->database).' AND r.isrenamed = 0 AND r.predb_id = 0 AND ('.implode(' OR ', $sources).')';
    }

    /**
     * Whether SRRDB is configured at all. The sweep's predicate and the worker
     * leg that settles `proc_srrdb` must agree on this, so both read it here.
     */
    public function srrdbEnabled(): bool
    {
        return (bool) config('nntmux_srrdb.enabled', false);
    }
}
