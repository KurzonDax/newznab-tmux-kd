<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Services\Runners\PostProcessRunner;
use App\Services\Tmux\TmuxPaneSupervisor;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Process\Process;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

use function Termwind\renderUsing;

class PostProcessRunnerAmazonTest extends TestCase
{
    use IsolatedSqliteDatabase;

    /**
     * @return array<string, string>
     */
    protected function bootstrapSettings(): array
    {
        return [
            'categorizeforeign' => '0',
            'catwebdl' => '0',
            'lookupbooks' => '1',
            'lookupgames' => '1',
            'postthreadsamazon' => '2',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();

        config(['nntmux.stream_fork_output' => false, 'nntmux.echocli' => false]);

        $this->createSchema();
        $this->insertRelease(1, 'a', Category::BOOKS_EBOOK);
        $this->insertRelease(2, 'd', Category::BOOKS_EBOOK);
        $this->insertRelease(3, 'b', Category::GAME_XBOX360);
        $this->insertRelease(4, 'c', Category::PC_GAMES);
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_amazon_runs_each_task_with_its_own_type_on_the_process_pool(): void
    {
        $runner = $this->poolRunner([]);
        $progress = new BufferedOutput;
        renderUsing($progress);

        try {
            ob_start();
            $runner->processAmazon();
            $output = (string) ob_get_clean();
        } finally {
            renderUsing(null);
        }

        $this->assertEqualsCanonicalizing([
            [PHP_BINARY, 'artisan', 'postprocess:guid', 'books', 'a'],
            [PHP_BINARY, 'artisan', 'postprocess:guid', 'books', 'd'],
            [PHP_BINARY, 'artisan', 'postprocess:guid', 'console', 'b'],
            [PHP_BINARY, 'artisan', 'postprocess:guid', 'games', 'c'],
        ], $runner->started);
        $this->assertSame(2, $runner->maximumRunning, 'at most postthreadsamazon children run at once');
        foreach (['books a', 'books d', 'console b', 'games c'] as $task) {
            $this->assertStringContainsString('ran '.$task, $output);
        }
        $this->assertSame(4, substr_count($progress->fetch(), 'Finished task for amazon (books+console+games)'));
    }

    public function test_a_failed_amazon_child_is_tallied_and_the_other_children_still_print(): void
    {
        $childrenFile = $this->makeTempPath('nntmux-children');
        putenv(TmuxPaneSupervisor::CHILDREN_ENV.'='.$childrenFile);
        $runner = $this->poolRunner(['console b' => 1]);
        renderUsing(new BufferedOutput);

        try {
            ob_start();
            $runner->processAmazon();
            $duringRun = (string) ob_get_clean();

            ob_start();
            $this->app->terminate();
            $atFinish = (string) ob_get_clean();
        } finally {
            renderUsing(null);
            putenv(TmuxPaneSupervisor::CHILDREN_ENV);
        }

        foreach (['books a', 'books d', 'games c'] as $task) {
            $this->assertStringContainsString('ran '.$task, $duringRun);
        }
        $this->assertSame('1 of 4 child processes failed'.PHP_EOL, $atFinish);
        $this->assertSame('1/4', file_get_contents($childrenFile));
    }

    /**
     * A runner whose pool children are fakes that finish at once, printing
     * "ran <type> <char>" and exiting with the code given for that task.
     *
     * @param  array<string, int>  $exitCodes  keyed by "<type> <char>"; missing tasks exit 0
     */
    private function poolRunner(array $exitCodes): PostProcessRunner
    {
        return new class($exitCodes) extends PostProcessRunner
        {
            /** @var list<list<string>|string> */
            public array $started = [];

            public int $running = 0;

            public int $maximumRunning = 0;

            /** @param array<string, int> $exitCodes */
            public function __construct(private readonly array $exitCodes) {}

            public function processMusic(): void {}

            protected function createProcess(array|string $command): Process
            {
                $this->started[] = $command;
                $task = is_array($command) ? $command[3].' '.$command[4] : $command;

                return new class($this, 'ran '.$task.PHP_EOL, $this->exitCodes[$task] ?? 0) extends Process
                {
                    private bool $started = false;

                    public function __construct(private readonly object $runner, private readonly string $fakeOutput, private readonly int $fakeExitCode)
                    {
                        parent::__construct([PHP_BINARY, '-r', '']);
                    }

                    public function start(?callable $callback = null, array $env = []): void
                    {
                        $this->started = true;
                        $this->runner->running++;
                        $this->runner->maximumRunning = max($this->runner->maximumRunning, $this->runner->running);
                    }

                    public function checkTimeout(): void {}

                    public function isRunning(): bool
                    {
                        // Also asked before start(); only a started child counts as running.
                        if ($this->started) {
                            $this->started = false;
                            $this->runner->running--;
                        }

                        return false;
                    }

                    public function getOutput(): string
                    {
                        return $this->fakeOutput;
                    }

                    public function getExitCode(): ?int
                    {
                        return $this->fakeExitCode;
                    }
                };
            }

            protected function runConcurrentTasks(array $tasks): array
            {
                throw new \LogicException('Amazon post-processing must run on the process pool, not in batches.');
            }

            protected function pauseBetweenPolls(int $microseconds): void {}
        };
    }

    private function insertRelease(int $id, string $leftguid, int $categoryId): void
    {
        DB::table('releases')->insert([
            'id' => $id,
            'name' => 'Release '.$id,
            'searchname' => 'Release '.$id,
            'groups_id' => 1,
            'size' => 1,
            'postdate' => now(),
            'adddate' => now(),
            'guid' => str_repeat($leftguid, 39).$id,
            'leftguid' => $leftguid,
            'fromname' => 'poster@example.com',
            'categories_id' => $categoryId,
            'bookinfo_id' => null,
            'consoleinfo_id' => null,
            'gamesinfo_id' => 0,
            'isrenamed' => 1,
        ]);
    }

    private function createSchema(): void
    {
        ProductionTables::fromAuthority()->create('releases', [
            'id', 'name', 'searchname', 'groups_id', 'size', 'postdate', 'adddate', 'guid', 'leftguid',
            'fromname', 'categories_id', 'bookinfo_id', 'consoleinfo_id', 'gamesinfo_id', 'isrenamed',
        ]);
    }
}
