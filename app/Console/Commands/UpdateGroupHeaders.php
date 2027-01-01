<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\UsenetGroup;
use App\Services\Binaries\BinariesService;
use App\Services\NNTP\NNTPService;
use App\Traits\ConnectsToUsenet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class UpdateGroupHeaders extends Command
{
    use ConnectsToUsenet;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'group:update-headers {group : Group name}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update a single group\'s article headers';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $groupName = $this->argument('group');

        try {
            $nntp = $this->connectUsenet(new NNTPService);
            $groupMySQL = UsenetGroup::getByName($groupName)->toArray();

            if ($groupMySQL === null) {
                $this->error("Group not found: {$groupName}");

                return self::FAILURE;
            }

            $binaries = new BinariesService;
            $binaries->setNntp($nntp);
            $binaries->updateGroup($groupMySQL);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
