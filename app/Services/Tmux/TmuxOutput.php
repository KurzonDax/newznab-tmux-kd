<?php

declare(strict_types=1);

namespace App\Services\Tmux;

use Illuminate\Support\Facades\Process;

/**
 * Tmux output functions for printing monitor data.
 *
 *
 * Class TmuxOutput
 */
class TmuxOutput extends Tmux
{
    protected mixed $_colourMasks;

    private mixed $runVar;

    private mixed $tmpMasks;

    private ?string $gitVersion = null;

    private ?string $gitBranch = null;

    /**
     * TmuxOutput constructor.
     *
     * @throws \Exception
     */
    public function __construct()
    {
        parent::__construct();

        $this->_setColourMasks();
    }

    public function updateMonitorPane(mixed &$runVar): void
    {
        $this->runVar = $runVar;
        $this->tmpMasks = $this->_getFormatMasks(config('nntmux_nntp.compressed_headers'));

        $buffer = $this->_getHeader();

        if ($runVar['settings']['monitor'] > 0) {
            $buffer .= $this->_getMonitor();
        }

        if ((int) $runVar['settings']['show_query'] === 1) {
            $buffer .= $this->_getQueries();
        }

        $buffer .= $this->renderOperationalStatistics($runVar['reconciliation'] ?? [], $runVar['recovery'] ?? []);
        $buffer .= $this->renderSupervision($runVar['supervision'] ?? []);

        // begin update display with screen clear
        passthru('clear');
        echo $buffer;
    }

    /**
     * @param  array<string, mixed>  $reconciliation
     * @param  array<string, mixed>  $recovery
     */
    public function renderOperationalStatistics(array $reconciliation, array $recovery): string
    {
        $this->tmpMasks = $this->_getFormatMasks(config('nntmux_nntp.compressed_headers'));
        $buffer = '';
        if ($reconciliation['available'] ?? false) {
            $buffer .= "\n".sprintf($this->tmpMasks[3], 'Reconciliation', 'This Hour', 'Today').$this->_getSeparator();
            $hour = $reconciliation['hour'];
            $day = $reconciliation['day'];
            $buffer .= sprintf($this->tmpMasks[4], 'Budget Used',
                self::compactBytes($hour['used']).' / '.self::compactBytes($hour['limit']),
                self::compactBytes($day['used']).' / '.self::compactBytes($day['limit']));
            $buffer .= sprintf($this->tmpMasks[4], 'Budget Deferrals', $hour['deferrals'], $day['deferrals']);
        }
        if ($recovery['available'] ?? false) {
            $buffer .= "\n".sprintf($this->tmpMasks[3], 'Recovery', 'State', 'Slots').$this->_getSeparator();
            $buffer .= sprintf($this->tmpMasks[4], 'Workers', $recovery['enabled'] ? 'enabled' : 'disabled',
                $recovery['occupied_slots'].' / '.$recovery['worker_limit']);
            $buffer .= sprintf($this->tmpMasks[4], 'Opens', sprintf('%.2f/s', $recovery['opens_per_second']), '');
            $buffer .= sprintf($this->tmpMasks[4], 'Observed', self::compactBytes($recovery['observed_bytes_per_second']).'/s', '');
            $buffer .= sprintf($this->tmpMasks[4], 'Accounted', self::compactBytes($recovery['accounted_bytes_per_second']).'/s', '');
        }

        return $buffer;
    }

    /**
     * One line per supervised worker pane: its last counted cycle's exit and
     * duration, and how many cycles in a row have failed.
     *
     * @param  array<string, array{label: string, last: array<string, mixed>|null, failures: int}>  $supervision
     */
    public function renderSupervision(array $supervision): string
    {
        if ($supervision === []) {
            return '';
        }

        $this->tmpMasks = $this->_getFormatMasks(config('nntmux_nntp.compressed_headers'));
        $buffer = "\n".sprintf($this->tmpMasks[3], 'Workers', 'Last Run', 'Failed In A Row').$this->_getSeparator();
        foreach ($supervision as $pane) {
            $last = $pane['last'];
            $buffer .= $last === null
                ? sprintf($this->tmpMasks[4], $pane['label'], 'no runs yet', '')
                : sprintf($this->tmpMasks[4], $pane['label'],
                    'exit '.(int) $last['exit'].' in '.self::compactDuration((int) $last['duration']),
                    (string) $pane['failures']);
        }

        return $buffer;
    }

    private static function compactDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }
        if ($seconds < 3600) {
            return intdiv($seconds, 60).'m '.($seconds % 60).'s';
        }

        return intdiv($seconds, 3600).'h '.intdiv($seconds % 3600, 60).'m';
    }

    private static function compactBytes(int|float $bytes): string
    {
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB', 'EiB'];
        $unit = 0;
        while ($bytes >= 1024 && $unit < count($units) - 1) {
            $bytes /= 1024;
            $unit++;
        }

        return rtrim(rtrim(sprintf('%.2f', $bytes), '0'), '.').' '.$units[$unit];
    }

    protected function _getBackfill(): string
    {
        $buffer = sprintf($this->tmpMasks[3], 'Groups', 'Active', 'Backfill');
        $buffer .= $this->_getSeparator();

        $backfillGroups = $this->runVar['settings']['backfilldays'] === '1' ? 'backfill_groups_days' : 'backfill_groups_date';
        $buffer .= sprintf(
            $this->tmpMasks[4],
            'Activated',
            sprintf(
                '%d(%d)',
                $this->runVar['counts']['now']['active_groups'],
                $this->runVar['counts']['now']['all_groups']
            ),
            sprintf(
                '%d(%d)',
                $this->runVar['counts']['now'][$backfillGroups],
                $this->runVar['counts']['now']['all_groups']
            )
        );

        return $buffer;
    }

    /**
     * @return array<int, mixed>
     */
    protected function _getFormatMasks(mixed $compressed): array
    {
        $index = ($compressed === true ? '2.1' : '2.0');

        return [
            1 => &$this->_colourMasks[1],
            2 => &$this->_colourMasks[$index],
            3 => &$this->_colourMasks[3],
            4 => &$this->_colourMasks[4],
        ];
    }

    protected function _getHeader(): string
    {
        $buffer = '';
        $state = ((int) $this->runVar['settings']['is_running'] === 1) ? 'Running' : 'Disabled';
        $this->gitVersion ??= trim(Process::run('git describe --tags')->output());
        $this->gitBranch ??= trim(Process::run('git branch --show-current')->output());

        $version = $this->gitVersion;
        $branch = $this->gitBranch;

        $buffer .= sprintf(
            $this->tmpMasks[2],
            "Monitor $state $version [".$branch.'] :',
            $this->relativeTime($this->runVar['timers']['timer1'])
        );

        foreach ($this->runVar['connections'] as $connection) {
            $counts = $this->runVar['conncounts'][$connection['name']] ?? ['active' => 0, 'total' => 0];

            $buffer .= sprintf(
                $this->tmpMasks[1],
                'USP '.$connection['name'].':',
                sprintf(
                    '%d active (%d total) - %s:%d%s',
                    $counts['active'],
                    $counts['total'],
                    $connection['host'],
                    $connection['port'],
                    $connection['enabled'] ? '' : ' [disabled]'
                )
            );
        }

        $buffer .= sprintf(
            $this->tmpMasks[1],
            'Newest Release:',
            $this->runVar['timers']['newOld']['newestrelname']
        );
        $buffer .= sprintf(
            $this->tmpMasks[1],
            'Release Added:',
            sprintf(
                '%s',
                (isset($this->runVar['timers']['newOld']['newestrelease'])
                    ? $this->relativeTime($this->runVar['timers']['newOld']['newestrelease'])
                    : 0)
            )
        );
        $buffer .= sprintf(
            $this->tmpMasks[1],
            'Predb Updated:',
            sprintf(
                '%s',
                (isset($this->runVar['timers']['newOld']['newestpre'])
                    ? $this->relativeTime($this->runVar['timers']['newOld']['newestpre'])
                    : 0)
            )
        );
        $buffer .= sprintf(
            $this->tmpMasks[1],
            sprintf(
                'Collection Age[%d]:',
                $this->runVar['constants']['delaytime']
            ),
            sprintf(
                '%s',
                (isset($this->runVar['timers']['newOld']['oldestcollection'])
                    ? $this->relativeTime($this->runVar['timers']['newOld']['oldestcollection'])
                    : 0)
            )
        );
        $buffer .= sprintf(
            $this->tmpMasks[1],
            'Parts in Repair:',
            number_format((int) ($this->runVar['counts']['now']['missed_parts_table'] ?? 0))
        );

        if ((int) $this->runVar['settings']['post'] === 1 || (int) $this->runVar['settings']['post'] === 3) {
            $buffer .= sprintf(
                $this->tmpMasks[1],
                'Postprocess:',
                'stale for '.$this->relativeTime($this->runVar['timers']['timer3'])
            );
        }

        return $buffer.PHP_EOL;
    }

    protected function _getMonitor(): string
    {
        if (array_key_exists('display_snapshot', $this->runVar) && $this->runVar['display_snapshot'] === null) {
            $buffer = 'Display totals unavailable'.PHP_EOL.$this->_getPaths();
            foreach ($this->runVar['counts']['now'] as $name => $count) {
                if (str_starts_with($name, 'process') || in_array($name, ['work', 'audio_work'], true)) {
                    $buffer .= $name.': '.number_format((int) $count).PHP_EOL;
                }
            }

            return $buffer;
        }
        $observed = $this->runVar['display_snapshot']['observed_at'] ?? null;
        $buffer = $observed === null ? '' : 'Exact totals observed '.date('Y-m-d H:i:s T', $observed).PHP_EOL;
        $buffer .= $this->_getTableCounts();
        $buffer .= $this->_getPaths();

        $buffer .= sprintf($this->tmpMasks[3], 'PP Lists', 'Unmatched', 'Matched');
        $buffer .= $this->_getSeparator();

        $buffer .= $this->countRow('Nfo', 'processnfo', 'nfo');
        $buffer .= sprintf(
            $this->tmpMasks[4],
            'PreDB',
            sprintf(
                '%s(%s)',
                number_format((int) ($this->runVar['counts']['now']['predb'] ?? 0) -
                    (int) ($this->runVar['counts']['now']['distinct_predb_matched'] ?? 0)),
                $this->runVar['counts']['diff']['distinct_predb_matched']
            ),
            sprintf(
                '%s(%d%%)',
                number_format((int) ($this->runVar['counts']['now']['predb_matched'] ?? 0)),
                $this->runVar['counts']['percent']['predb_matched']
            )
        );
        $buffer .= $this->countRow('Renames', 'processrenames', 'renamed');

        $buffer .= PHP_EOL;
        $buffer .= sprintf($this->tmpMasks[3], 'Category', 'In Process', 'In Database');
        $buffer .= $this->_getSeparator();

        foreach ([
            ['Audio', 'processmusic', 'audio'],
            ['Books', 'processbooks', 'books'],
            ['Console', 'processconsole', 'console'],
            ['Misc', 'work', 'misc'],
            ['Movie', 'processmovies', 'movies'],
            ['PC', 'processgames', 'pc'],
            ['TV', 'processtv', 'tv'],
        ] as [$label, $inProcess, $matched]) {
            $buffer .= $this->countRow($label, $inProcess, $matched);
        }
        $buffer .= sprintf(
            $this->tmpMasks[4],
            'XXX',
            sprintf(
                '%s(%s)',
                '0',
                '0'
            ),
            sprintf(
                '%s(%d%%)',
                number_format((int) ($this->runVar['counts']['now']['xxx'] ?? 0)),
                $this->runVar['counts']['percent']['xxx'] ?? 0
            )
        );
        $buffer .= $this->_getSeparator();

        $buffer .= sprintf(
            $this->tmpMasks[4],
            'Total',
            sprintf(
                '%s(%s)',
                number_format((int) ($this->runVar['counts']['now']['total_work'] ?? 0)),
                $this->runVar['counts']['diff']['total_work']
            ),
            sprintf(
                '%s(%s)',
                number_format((int) ($this->runVar['counts']['now']['releases'] ?? 0)),
                $this->runVar['counts']['diff']['releases']
            )
        );
        $buffer .= PHP_EOL;

        $buffer .= $this->_getBackfill();

        return $buffer;
    }

    /**
     * One monitor row: the in-process count with its change since start, and the matched
     * count with its percentage.
     */
    private function countRow(string $label, string $inProcess, string $matched): string
    {
        return sprintf(
            $this->tmpMasks[4],
            $label,
            sprintf(
                '%s(%s)',
                number_format((int) ($this->runVar['counts']['now'][$inProcess] ?? 0)),
                $this->runVar['counts']['diff'][$inProcess]
            ),
            sprintf(
                '%s(%d%%)',
                number_format((int) ($this->runVar['counts']['now'][$matched] ?? 0)),
                $this->runVar['counts']['percent'][$matched]
            )
        );
    }

    protected function _getPaths(): string
    {
        $paths = array_values(array_unique(array_filter([
            $this->runVar['settings']['monitor_path'] ?? null,
            $this->runVar['settings']['monitor_path_a'] ?? null,
            $this->runVar['settings']['monitor_path_b'] ?? null,
        ], static fn (mixed $path): bool => is_string($path) && $path !== '' && file_exists($path))));

        if ($paths === []) {
            return PHP_EOL;
        }

        $buffer = PHP_EOL;
        $buffer .= sprintf($this->tmpMasks[3], 'File System', 'Used', 'Free');
        $buffer .= $this->_getSeparator();

        foreach ($paths as $path) {
            $space = $this->diskSpace($path);
            if ($space === null) {
                continue;
            }

            [$total, $free] = $space;
            $name = basename($path) ?: '/';
            $buffer .= sprintf(
                $this->tmpMasks[4],
                $name,
                self::compactBytes($total - $free),
                self::compactBytes($free),
            );
        }

        return $buffer.PHP_EOL;
    }

    /**
     * @return array{float, float}|null Total and free bytes, or null when either cannot be read.
     */
    protected function diskSpace(string $path): ?array
    {
        $total = disk_total_space($path);
        $free = disk_free_space($path);

        return $total === false || $free === false ? null : [$total, $free];
    }

    protected function _getQueries(): string
    {
        $buffer = PHP_EOL;
        $buffer .= sprintf($this->tmpMasks[3], 'Query Block', 'Time', 'Cumulative');
        $buffer .= $this->_getSeparator();
        $buffer .= sprintf(
            $this->tmpMasks[4],
            'Combined',
            sprintf(
                '%.3f %.3f %.3f %.3f %.3f %.3f %.3f',
                $this->runVar['timers']['query']['tmux_time'],
                $this->runVar['timers']['query']['split_time'],
                $this->runVar['timers']['query']['init_time'],
                $this->runVar['timers']['query']['proc1_time'],
                $this->runVar['timers']['query']['proc2_time'],
                $this->runVar['timers']['query']['proc3_time'],
                $this->runVar['timers']['query']['tpg_time']
            ),
            sprintf(
                '%.3f %.3f %.3f %.3f %.3f %.3f %.3f',
                $this->runVar['timers']['query']['tmux_time'],
                $this->runVar['timers']['query']['split1_time'],
                $this->runVar['timers']['query']['init1_time'],
                $this->runVar['timers']['query']['proc11_time'],
                $this->runVar['timers']['query']['proc21_time'],
                $this->runVar['timers']['query']['proc31_time'],
                $this->runVar['timers']['query']['tpg1_time']
            )
        );

        $info = $this->pdo->getAttribute(\PDO::ATTR_SERVER_INFO);
        $pieces = [];
        foreach ([
            ['Threads', '/.*\bThreads: (\d+)\b.*/'],
            ['Opens', '/.*\bOpens[^:]*?: (\d+)\b.*/'],
            ['Tables', '/.* tables: (\d+)\b.*/'],
            ['Slow', '/.*\bSlow[^:]*?: (\d+)\b.*/'],
            ['QPS', '/.*\bQueries[^:]*?: (\d+)\b.*/'],
        ] as $v) {
            $pieces[] = cli()->ansiString($v[0].' = ', 'green').
                cli()->ansiString(preg_replace($v[1], '$1', $info), 'yellow');
        }
        $buffer .= PHP_EOL.implode(', ', $pieces).PHP_EOL;

        return $buffer;
    }

    protected function _getSeparator(): string
    {
        return sprintf(
            $this->tmpMasks[3],
            '======================================',
            '=========================',
            '======================================'
        );
    }

    protected function _getTableCounts(): string
    {
        $buffer = sprintf($this->tmpMasks[3], 'Collections', 'Binaries (approx.)', 'Parts (approx.)');
        $buffer .= $this->_getSeparator();
        $buffer .= sprintf(
            $this->tmpMasks[3],
            number_format((int) ($this->runVar['counts']['now']['collections_table'] ?? 0)),
            number_format((int) ($this->runVar['counts']['now']['binaries_table'] ?? 0)),
            number_format((int) ($this->runVar['counts']['now']['parts_table'] ?? 0))
        );

        return $buffer;
    }

    protected function _setColourMasks(): void
    {
        $this->_colourMasks[1] = cli()->ansiString('%-18s', 'yellow').' '.cli()->ansiString('%-60.60s', 'yellow').PHP_EOL;
        $this->_colourMasks['2.0'] = cli()->ansiString('%-20s', 'magenta').' '.cli()->ansiString('%-33.33s', 'yellow').PHP_EOL;
        $this->_colourMasks['2.1'] = cli()->ansiString('%-20s', 'yellow').' '.cli()->ansiString('%-33.33s', 'yellow').PHP_EOL;
        $this->_colourMasks[3] = cli()->ansiString('%-16.16s %25.25s %25.25s', 'yellow').PHP_EOL;
        $this->_colourMasks[4] = cli()->ansiString('%-16.16s', 'green').' '.cli()->ansiString('%25.25s %25.25s', 'yellow').PHP_EOL;
    }
}
