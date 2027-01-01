<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

trait ForksConcurrentWorkers
{
    /**
     * Forks $workers children that each run $operation($worker) on a fresh $connection and waits for all of them.
     *
     * @param  \Closure(int): string  $operation
     * @return list<string> what each worker returned, or its error message
     */
    protected function concurrently(string $connection, int $workers, \Closure $operation): array
    {
        $this->assertTrue(function_exists('pcntl_fork'));
        $directory = $this->makeTempDirectory('concurrent-workers');
        DB::disconnect($connection);
        $children = [];
        for ($worker = 0; $worker < $workers; $worker++) {
            $pid = pcntl_fork();
            $this->assertGreaterThanOrEqual(0, $pid);
            if ($pid === 0) {
                DB::purge($connection);
                try {
                    file_put_contents($directory.'/'.$worker, $operation($worker));
                    exit(0);
                } catch (\Throwable $error) {
                    file_put_contents($directory.'/'.$worker, $error->getMessage());
                    exit(1);
                }
            }
            $children[] = $pid;
        }
        $results = [];
        $statuses = [];
        foreach ($children as $worker => $pid) {
            pcntl_waitpid($pid, $status);
            $result = (string) file_get_contents($directory.'/'.$worker);
            $statuses[] = $status;
            $results[] = $result;
        }
        DB::purge($connection);
        foreach ($statuses as $worker => $status) {
            $this->assertTrue(pcntl_wifexited($status));
            $this->assertSame(0, pcntl_wexitstatus($status), $results[$worker]);
        }

        return $results;
    }
}
