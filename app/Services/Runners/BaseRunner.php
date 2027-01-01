<?php

declare(strict_types=1);

namespace App\Services\Runners;

use App\Services\Tmux\TmuxPaneSupervisor;
use Illuminate\Concurrency\ProcessDriver;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

abstract class BaseRunner
{
    /**
     * Resolve the configured timeout (seconds) for Laravel's Concurrency::run() calls.
     */
    protected function concurrencyTimeout(): int
    {
        $configured = config('nntmux.concurrency_timeout');

        return (int) ($configured ?? config('nntmux.multiprocessing_max_child_time', 1800));
    }

    /** @param list<string>|string $command */
    protected function executeCommand(array|string $command): string
    {
        $process = $this->createProcess($command);
        $process->setTimeout($this->concurrencyTimeout());

        try {
            $process->run(function ($type, $buffer) {
                if ($type === Process::ERR) {
                    echo $buffer;
                }
            });
        } catch (ProcessTimedOutException $e) {
            // Rethrow as RuntimeException: Laravel's Concurrency ProcessDriver cannot
            // reconstruct ProcessTimedOutException (its constructor requires a Process
            // object), which would otherwise surface as an unrelated TypeError.
            throw new RuntimeException($e->getMessage());
        }

        return $process->getOutput();
    }

    /** @param list<string>|string $command */
    protected function createProcess(array|string $command): Process
    {
        return new OwnedProcess(is_array($command) ? $command : ['/bin/sh', '-c', $command]);
    }

    /**
     * @param  array<array-key, \Closure>  $tasks
     * @return array<array-key, mixed>
     */
    protected function runConcurrentTasks(array $tasks): array
    {
        $factory = new OwnedProcessFactory;
        try {
            return (new ProcessDriver($factory))->run($tasks, $this->concurrencyTimeout());
        } finally {
            $factory->stopAll();
        }
    }

    /** @param list<string> $command */
    protected function taskForCommand(array $command): \Closure
    {
        $timeout = $this->concurrencyTimeout();

        return static fn (): string => (new CommandRunner($timeout))->run($command);
    }

    /**
     * Run one command per item through {@see self::runConcurrentTasks()}, $batchSize at a
     * time. Each output is echoed and its task key handed to $onFinished; a failed batch is
     * logged under $failureLabel and reported, and the next batch still runs.
     *
     * @template TItem
     *
     * @param  array<array-key, TItem>  $items
     * @param  \Closure(TItem): list<string>  $command
     * @param  \Closure(array-key): void  $onFinished
     * @param  (\Closure(TItem, array-key): array-key)|null  $taskKey  Defaults to the item's key within its batch.
     */
    protected function runCommandBatches(
        array $items,
        int $batchSize,
        \Closure $command,
        \Closure $onFinished,
        string $failureLabel,
        ?\Closure $taskKey = null,
        bool $preserveKeys = false,
    ): void {
        foreach (array_chunk($items, max(1, $batchSize), $preserveKeys) as $batchIndex => $batch) {
            $tasks = [];
            foreach ($batch as $idx => $item) {
                $tasks[$taskKey === null ? $idx : $taskKey($item, $idx)] = $this->taskForCommand($command($item));
            }

            try {
                $results = $this->runConcurrentTasks($tasks);

                foreach ($results as $key => $output) {
                    echo $output;
                    $onFinished($key);
                }
            } catch (\Throwable $e) {
                Log::error($failureLabel.' '.$e->getMessage());
                cli()->error('Batch '.($batchIndex + 1).' failed: '.$e->getMessage());
            }
        }
    }

    /** @return list<string> */
    protected function buildDnrArguments(string $args): array
    {
        $parts = explode('  ', trim($args));
        $command = array_shift($parts);
        $first = $parts[0] ?? '';
        $rest = $parts[1] ?? '';
        $arguments = match ($command) {
            // A seventh field names the secondary provider the range belongs to.
            'get_range' => ['articles:get-range', $first, $rest, $parts[2] ?? '0', $parts[3] ?? '0',
                ...(($parts[5] ?? '') === '' ? [] : ['--provider='.$parts[5]])],
            'part_repair' => ['binaries:part-repair', $first],
            'update_group_headers' => ['group:update-headers', $first],
            default => throw new RuntimeException('Unrecognized multiprocessing command: '.$command),
        };

        return [PHP_BINARY, 'artisan', ...$arguments];
    }

    protected function headerStart(string $workType, int $count, int $maxProcesses): void
    {
        if (config('nntmux.echocli')) {
            cli()->header(
                'Multi-processing started at '.now()->toRfc2822String().' for '.$workType.' with '.$count.
                ' job(s) to do using a max of '.max(1, $maxProcesses).' child process(es).'
            );
        }
    }

    protected function headerNone(): void
    {
        if (config('nntmux.echocli')) {
            cli()->header('No work to do!');
        }
    }

    /**
     * Run multiple commands in parallel with real process forking and configurable timeout.
     *
     * @param  array<string|int, list<string>|string>  $commands  Array of shell commands keyed by identifier
     * @param  int  $maxProcesses  Maximum concurrent processes
     * @param  int|null  $timeout  Timeout in seconds (null = use config default)
     * @param  callable(string|int, string, int): void|null  $onComplete
     * @return array<string|int, string> Command outputs keyed by the same identifiers
     */
    protected function runParallelCommands(
        array $commands,
        int $maxProcesses,
        ?int $timeout = null,
        ?callable $onComplete = null,
    ): array {
        return $this->runProcessPool(
            $commands,
            $maxProcesses,
            $timeout ?? (int) config('nntmux.multiprocessing_max_child_time', 1800),
            $onComplete,
        );
    }

    /**
     * Run multiple shell commands concurrently and stream their output in real-time.
     *
     * @param  array<string|int, list<string>|string>  $commands
     * @param  callable(string|int, string, int): void|null  $onComplete
     */
    protected function runStreamingCommands(
        array $commands,
        int $maxProcesses,
        string $desc,
        ?callable $onComplete = null,
    ): void {
        $this->runProcessPool(
            $commands,
            $maxProcesses,
            (int) config('nntmux.multiprocessing_max_child_time', 1800),
            $onComplete,
            $desc,
        );
    }

    /**
     * Start every command through {@see self::createProcess()}, at most
     * $maxProcesses at a time, refilling a slot as soon as its child is reaped.
     *
     * Collect mode ($streamAs null) echoes only STDERR, returns each child's
     * output and polls every 50 ms. Stream mode echoes both streams live,
     * prints the start header and a "Finished task" line per child, returns
     * nothing and polls every 100 ms. Each child's exit code (124 when it
     * timed out) goes to $onComplete and to the run's {@see ChildProcessTally}.
     *
     * @param  array<string|int, list<string>|string>  $commands
     * @param  callable(string|int, string, int): void|null  $onComplete
     * @return array<string|int, string>
     */
    private function runProcessPool(
        array $commands,
        int $maxProcesses,
        int $timeout,
        ?callable $onComplete,
        ?string $streamAs = null,
    ): array {
        $stream = $streamAs !== null;
        $maxProcesses = max(1, $maxProcesses);
        $results = [];
        $running = [];
        $queue = $commands;
        $total = \count($commands);
        $finished = 0;
        $tally = app(ChildProcessTally::class);

        if ($stream) {
            $this->headerStart('postprocess: '.$streamAs, $total, $maxProcesses);
        }

        $startNext = function () use (&$queue, &$running, $timeout, $stream): void {
            if (empty($queue)) {
                return;
            }
            $key = array_key_first($queue);
            $cmd = $queue[$key];
            unset($queue[$key]);

            $proc = $this->createProcess($cmd);
            $proc->setTimeout($timeout);
            // Children report to their own tally, never to this pane step's file.
            $proc->start(static function ($type, $buffer) use ($stream): void {
                if ($stream || $type === Process::ERR) {
                    echo $buffer;
                }
            }, [TmuxPaneSupervisor::CHILDREN_ENV => false]);
            $running[$key] = $proc;
        };

        // Prime initial processes
        for ($i = 0; $i < $maxProcesses && ! empty($queue); $i++) {
            $startNext();
        }

        // Event loop
        while (! empty($running)) {
            foreach ($running as $key => $proc) {
                $timedOut = false;
                try {
                    $proc->checkTimeout();
                    $isRunning = $proc->isRunning();
                } catch (ProcessTimedOutException $e) {
                    echo $e->getMessage().PHP_EOL;
                    $isRunning = false;
                    $timedOut = true;
                }

                if (! $isRunning) {
                    $exitCode = $timedOut ? 124 : ($proc->getExitCode() ?? 1);
                    $output = $proc->getOutput();
                    if (! $stream) {
                        $results[$key] = $output;
                    }
                    unset($running[$key]);
                    $finished++;
                    $tally->record($exitCode);
                    if (! empty($queue)) {
                        $startNext();
                    }
                    if ($onComplete !== null) {
                        $onComplete($key, $output, $exitCode);
                    }
                    if ($stream && config('nntmux.echocli')) {
                        cli()->primary('Finished task #'.($total - $finished + 1).' for '.$streamAs);
                    }
                }
            }
            $this->pauseBetweenPolls($stream ? 100000 : 50000);
        }

        return $results;
    }

    protected function pauseBetweenPolls(int $microseconds): void
    {
        usleep($microseconds);
    }
}
