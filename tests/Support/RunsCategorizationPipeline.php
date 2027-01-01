<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Categorization\Pipes\BookPipe;
use App\Services\Categorization\Pipes\CategorizationPassable;
use App\Services\Categorization\Pipes\ConsolePipe;
use App\Services\Categorization\Pipes\GroupNamePipe;
use App\Services\Categorization\Pipes\GroupObfuscatedRoutingPipe;
use App\Services\Categorization\Pipes\MiscPipe;
use App\Services\Categorization\Pipes\MiscSafetyNetPipe;
use App\Services\Categorization\Pipes\MoviePipe;
use App\Services\Categorization\Pipes\MusicPipe;
use App\Services\Categorization\Pipes\PcPipe;
use App\Services\Categorization\Pipes\TvPipe;
use App\Services\Categorization\Pipes\XxxPipe;
use App\Services\Categorization\ReleaseContext;

/**
 * Runs a release name through the default categorization pipes without the Laravel
 * container. The name goes in as given: there is no pre-extraction step.
 */
trait RunsCategorizationPipeline
{
    /**
     * The ordered list of pipes that matches CategorizationPipeline::createDefault().
     * Sorted by priority: MiscPipe(1), GroupObfuscatedRoutingPipe(2),
     * GroupNamePipe(5), XxxPipe(10), TvPipe(20), MoviePipe(25), BookPipe,
     * MusicPipe, PcPipe, ConsolePipe, MiscSafetyNetPipe.
     *
     * @return list<object>
     */
    protected function buildPipes(): array
    {
        return [
            new MiscPipe,
            new GroupObfuscatedRoutingPipe,
            new GroupNamePipe,
            new XxxPipe,
            new TvPipe,
            new MoviePipe,
            new BookPipe,
            new MusicPipe,
            new PcPipe,
            new ConsolePipe,
            new MiscSafetyNetPipe,
        ];
    }

    /**
     * Run a release name through the full pipe chain and return the passable.
     */
    protected function runPipeline(
        string $releaseName,
        string $groupName = '',
        bool $routeObfuscatedNames = false,
        ?int $obfuscatedDefaultRootCategoryId = null,
    ): CategorizationPassable {
        $context = new ReleaseContext(
            releaseName: $releaseName,
            groupName: $groupName,
            poster: '',
            routeObfuscatedNames: $routeObfuscatedNames,
            obfuscatedDefaultRootCategoryId: $obfuscatedDefaultRootCategoryId,
        );

        $passable = new CategorizationPassable($context, debug: true);
        $pipes = $this->buildPipes();

        // Manually run through each pipe in order (avoids needing Laravel app container)
        foreach ($pipes as $pipe) {
            $passable = $pipe->handle($passable, fn ($p) => $p);
        }

        return $passable;
    }
}
