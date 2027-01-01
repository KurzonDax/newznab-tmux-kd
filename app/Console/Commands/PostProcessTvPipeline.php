<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\TvProcessing\TvProcessingPipeline;
use App\Services\TvProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PostProcessTvPipeline extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'postprocess:tv-pipeline
                            {guid : First character of release guid (a-f, 0-9)}
                            {renamed? : Process renamed only (optional)}
                            {--mode=pipeline : Processing mode: pipeline, parallel, or laravel}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Post process TV releases by GUID character using pipelined providers';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $guid = $this->argument('guid');
        $renamed = $this->argument('renamed') ?? '';
        $mode = $this->option('mode') ?? 'pipeline';

        if (! PostProcessGuid::isValidChar($guid)) {
            $this->error('GUID character must be a-f or 0-9.');

            return self::FAILURE;
        }

        if (! in_array($mode, ['pipeline', 'parallel', 'laravel'], true)) {
            $this->error('Mode must be either "pipeline", "parallel", or "laravel".');

            return self::FAILURE;
        }

        try {
            if ($mode === 'laravel') {
                // Use the new Laravel Pipeline-based processor
                $pipeline = TvProcessingPipeline::createDefault(echoOutput: true);
                $pipeline->process('', $guid, $renamed);
            } else {
                // Use the legacy processor for backward compatibility
                $tvProcessor = new TvProcessor(true); // true = echo output
                $tvProcessor->process('', $guid, $renamed, $mode);
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
