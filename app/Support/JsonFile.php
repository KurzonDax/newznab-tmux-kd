<?php

declare(strict_types=1);

namespace App\Support;

use JsonException;
use RuntimeException;

/**
 * Reads and decodes a JSON file, naming the file by its label when it cannot be read or parsed.
 */
final class JsonFile
{
    /**
     * @param  string  $label  What the file holds, as the error messages name it ("category criteria").
     *
     * @throws RuntimeException When the file cannot be read or is not valid JSON.
     */
    public static function decode(string $path, string $label): mixed
    {
        $contents = is_file($path) ? file_get_contents($path) : false;
        if ($contents === false) {
            throw new RuntimeException("The {$label} file [{$path}] cannot be read.");
        }

        try {
            return json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException("The {$label} file [{$path}] is not valid JSON.", previous: $e);
        }
    }
}
