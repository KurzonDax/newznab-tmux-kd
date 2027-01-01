<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\AudioProcessing\AudioProcessingConfiguration;
use ReflectionClass;
use ReflectionProperty;

/**
 * Builds an AudioProcessingConfiguration without its constructor and sets exactly the given
 * properties by reflection; a property the caller does not pass stays uninitialised.
 */
trait BuildsAudioProcessingConfiguration
{
    /** @param array<string, mixed> $properties */
    protected static function audioConfiguration(array $properties): AudioProcessingConfiguration
    {
        $reflection = new ReflectionClass(AudioProcessingConfiguration::class);
        /** @var AudioProcessingConfiguration $config */
        $config = $reflection->newInstanceWithoutConstructor();

        foreach ($properties as $property => $value) {
            (new ReflectionProperty(AudioProcessingConfiguration::class, $property))->setValue($config, $value);
        }

        return $config;
    }
}
