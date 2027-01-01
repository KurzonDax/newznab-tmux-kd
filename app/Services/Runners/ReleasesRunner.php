<?php

declare(strict_types=1);

namespace App\Services\Runners;

use App\Models\Settings;
use App\Models\UsenetGroup;
use App\Services\NameFixing\NameFixingQueryService;
use App\Services\Releases\ReleaseFormationGroupQuery;
use Illuminate\Support\Facades\DB;

class ReleasesRunner extends BaseRunner
{
    public function __construct(
        private readonly NameFixingQueryService $queries = new NameFixingQueryService,
    ) {}

    public function releases(): void
    {
        $uGroups = $this->pendingGroups();
        $maxProcesses = (int) Settings::settingValue('releasethreads');

        $count = count($uGroups);
        if ($count === 0) {
            $this->headerNone();

            return;
        }

        $command = static fn (array $group): array => [PHP_BINARY, 'artisan', 'releases:process', (string) $group['id'], '--orchestrated'];

        // Streaming mode
        if ((bool) config('nntmux.stream_fork_output', false) === true) {
            $this->runStreamingCommands(array_map($command, $uGroups), $maxProcesses, 'releases');

            return;
        }

        $this->headerStart('releases', $count, $maxProcesses);

        $this->runCommandBatches(
            $uGroups,
            $maxProcesses,
            $command,
            static fn (int|string $groupId) => cli()->primary('Finished performing release processing for group ID: '.$groupId),
            'Release processing batch failed:',
            static fn (array $group): int => $group['id'],
        );
    }

    public function updatePerGroup(): void
    {
        $groups = DB::table('usenet_groups')->where(static fn ($query) => $query->where('active', 1)->orWhere('backfill', 1))
            ->get(['id', 'name'])->map(static fn ($group): object => (object) ['id' => (int) $group->id, 'name' => $group->name, 'releaseOnly' => false])->all();
        foreach ($this->pendingGroups(array_map(static fn ($group): int => $group->id, $groups)) as $group) {
            $groups[] = (object) [...$group, 'releaseOnly' => true];
        }
        $maxProcesses = (int) Settings::settingValue('releasethreads');

        $count = count($groups);
        if ($count === 0) {
            $this->headerNone();

            return;
        }

        $command = static fn (object $group): array => [PHP_BINARY, 'artisan', $group->releaseOnly ? 'releases:process' : 'group:update-all', (string) $group->id, '--orchestrated'];

        // Streaming mode
        if ((bool) config('nntmux.stream_fork_output', false) === true) {
            $this->runStreamingCommands(array_map($command, $groups), $maxProcesses, 'update_per_group');

            return;
        }

        $this->headerStart('update_per_group', $count, $maxProcesses);

        $this->runCommandBatches(
            $groups,
            $maxProcesses,
            $command,
            static function (int|string $groupId): void {
                $name = UsenetGroup::getNameByID($groupId);
                cli()->primary('Finished updating binaries, processing releases and additional postprocessing for group: '.$name);
            },
            'Update per group batch failed:',
            static fn (object $group): int => $group->id,
        );
    }

    /**
     * @param  list<int>  $alreadyProcessed
     * @return list<array{id: int, name: string}>
     */
    private function pendingGroups(array $alreadyProcessed = []): array
    {
        return ReleaseFormationGroupQuery::query()->whereNotIn('id', $alreadyProcessed)->orderBy('id')->get(['id', 'name'])
            ->map(static fn (object $group): array => ['id' => (int) $group->id, 'name' => (string) $group->name])->all();
    }

    public function fixRelNames(string $mode, int $maxPerRun, int $maxThreads): void
    {
        $maxThreads = max(1, min(16, $maxThreads));

        $leftGuids = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', 'a', 'b', 'c', 'd', 'e', 'f'];

        if ($mode === 'predbft') {
            $preCount = $this->queries->predbCandidateCount();
            if ($preCount > 0 && $maxPerRun > 0) {
                $workerCount = min($maxThreads, (int) ceil($preCount / $maxPerRun));
                $leftGuids = \array_slice($leftGuids, 0, $workerCount);
            } else {
                $leftGuids = [];
            }
        }

        $queues = [];
        $idx = 0;
        $workerCount = count($leftGuids);
        foreach ($leftGuids as $leftGuid) {
            if ($maxPerRun > 0) {
                $idx++;
                $queues[$idx] = sprintf('%s %s %s %s %s', $mode, $leftGuid, $maxPerRun, $idx, $workerCount);
            }
        }

        $count = count($queues);
        if ($count === 0) {
            $this->headerNone();

            return;
        }

        // Updated to use new script location (modernized)
        $command = static fn (string $queue): array => [PHP_BINARY, 'app/Services/Tmux/Scripts/groupfixrelnames.php', $queue, 'true'];

        // Streaming mode
        if ((bool) config('nntmux.stream_fork_output', false) === true) {
            $this->runStreamingCommands(array_values(array_map($command, $queues)), $maxThreads, 'fixRelNames_'.$mode);

            return;
        }

        $this->headerStart('fixRelNames_'.$mode, $count, $maxThreads);

        $this->runCommandBatches(
            $queues,
            $maxThreads,
            $command,
            static fn (int|string $taskIdx) => cli()->primary('Task #'.$taskIdx.' Finished fixing releases names'),
            'Fix rel names batch failed:',
            preserveKeys: true,
        );
    }
}
