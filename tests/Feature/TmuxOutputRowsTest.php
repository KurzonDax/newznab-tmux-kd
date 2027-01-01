<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Tmux\TmuxOutput;
use Tests\TestCase;

class TmuxOutputRowsTest extends TestCase
{
    public function test_the_monitor_lists_each_category_row_from_its_own_counts(): void
    {
        $counts = [
            'now' => [
                'processnfo' => 11, 'nfo' => 1200, 'predb' => 500, 'distinct_predb_matched' => 100, 'predb_matched' => 90,
                'processrenames' => 12, 'renamed' => 1300, 'processmusic' => 13, 'audio' => 1400,
                'processbooks' => 14, 'books' => 1500, 'processconsole' => 15, 'console' => 1600,
                'work' => 16, 'misc' => 1700, 'processmovies' => 17, 'movies' => 1800,
                'processgames' => 18, 'pc' => 1900, 'processtv' => 19, 'tv' => 2000, 'xxx' => 2100,
                'total_work' => 3000, 'releases' => 40000, 'active_groups' => 3, 'all_groups' => 9,
                'backfill_groups_days' => 4, 'backfill_groups_date' => 5,
            ],
            'diff' => [
                'processnfo' => '1', 'distinct_predb_matched' => '10', 'processrenames' => '2', 'processmusic' => '3',
                'processbooks' => '4', 'processconsole' => '5', 'work' => '6', 'processmovies' => '7',
                'processgames' => '8', 'processtv' => '9', 'total_work' => '30', 'releases' => '40',
            ],
            'percent' => [
                'nfo' => '21', 'predb_matched' => '20', 'renamed' => '22', 'audio' => '23', 'books' => '24',
                'console' => '25', 'misc' => '26', 'movies' => '27', 'pc' => '28', 'tv' => '29', 'xxx' => '30',
            ],
        ];

        $plain = $this->render('_getMonitor', ['settings' => ['backfilldays' => '1'], 'counts' => $counts]);

        foreach ([
            ['Nfo', '11(1)', '1,200(21%)'],
            ['Renames', '12(2)', '1,300(22%)'],
            ['Audio', '13(3)', '1,400(23%)'],
            ['Books', '14(4)', '1,500(24%)'],
            ['Console', '15(5)', '1,600(25%)'],
            ['Misc', '16(6)', '1,700(26%)'],
            ['Movie', '17(7)', '1,800(27%)'],
            ['PC', '18(8)', '1,900(28%)'],
            ['TV', '19(9)', '2,000(29%)'],
        ] as [$label, $inProcess, $matched]) {
            $this->assertStringContainsString(
                sprintf("%-16.16s %25.25s %25.25s\n", $label, $inProcess, $matched),
                $plain,
            );
        }
    }

    public function test_the_backfill_row_counts_groups_by_days_or_by_date(): void
    {
        $counts = ['now' => ['active_groups' => 3, 'all_groups' => 9, 'backfill_groups_days' => 4, 'backfill_groups_date' => 5]];
        $header = sprintf("%-16.16s %25.25s %25.25s\n", 'Groups', 'Active', 'Backfill')
            .sprintf("%-16.16s %25.25s %25.25s\n", '======================================', '=========================', '======================================');

        $this->assertSame(
            $header.sprintf("%-16.16s %25.25s %25.25s\n", 'Activated', '3(9)', '4(9)'),
            $this->render('_getBackfill', ['settings' => ['backfilldays' => '1'], 'counts' => $counts]),
        );
        $this->assertSame(
            $header.sprintf("%-16.16s %25.25s %25.25s\n", 'Activated', '3(9)', '5(9)'),
            $this->render('_getBackfill', ['settings' => ['backfilldays' => '0'], 'counts' => $counts]),
        );
    }

    public function test_the_file_system_rows_show_used_and_free_space_in_binary_units(): void
    {
        $small = $this->makeTempDirectory('fs-small');
        $empty = $this->makeTempDirectory('fs-empty');
        $large = $this->makeTempDirectory('fs-large');
        $tib = 2 * 1024 ** 4;
        $output = new class([$small => [1536.0, 0.0], $empty => [(float) $tib, (float) $tib], $large => [(float) $tib + 1536, 1536.0]]) extends TmuxOutput
        {
            /** @param  array<string, array{float, float}>  $space */
            public function __construct(private readonly array $space)
            {
                parent::__construct();
            }

            protected function diskSpace(string $path): ?array
            {
                return $this->space[$path] ?? null;
            }
        };

        $plain = $this->render('_getPaths', ['settings' => ['monitor_path' => $small, 'monitor_path_a' => $empty, 'monitor_path_b' => $large]], $output);

        $this->assertStringContainsString(sprintf("%-16.16s %25.25s %25.25s\n", basename($small), '1.5 KiB', '0 B'), $plain);
        $this->assertStringContainsString(sprintf("%-16.16s %25.25s %25.25s\n", basename($empty), '0 B', '2 TiB'), $plain);
        $this->assertStringContainsString(sprintf("%-16.16s %25.25s %25.25s\n", basename($large), '2 TiB', '1.5 KiB'), $plain);
    }

    /**
     * @param  array<string, mixed>  $runVar
     */
    private function render(string $method, array $runVar, ?TmuxOutput $output = null): string
    {
        $output ??= new TmuxOutput;
        $property = new \ReflectionProperty(TmuxOutput::class, 'runVar');
        $property->setValue($output, $runVar);
        $masks = new \ReflectionMethod(TmuxOutput::class, '_getFormatMasks');
        (new \ReflectionProperty(TmuxOutput::class, 'tmpMasks'))->setValue($output, $masks->invoke($output, false));

        $text = (string) (new \ReflectionMethod(TmuxOutput::class, $method))->invoke($output);

        return (string) preg_replace('/\e\[[0-9;]*m/', '', $text);
    }
}
