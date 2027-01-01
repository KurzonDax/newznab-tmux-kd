<?php

declare(strict_types=1);

namespace App\Models;

/**
 * How a stored preview file's container and MIME type are read for serving (ReleaseAudioTag's
 * audio preview, ReleaseVideoClip's Clip): the container only when the allow-list serves it, and
 * the recorded MIME type only when it is a well-formed media type.
 */
trait ServesMediaPreview
{
    /**
     * The stored container, lower-cased, or null when the allow-list does not serve it.
     *
     * @param  array<string, string>  $mimeTypes  the served containers and their canonical MIME types
     */
    private static function servedExtension(mixed $stored, array $mimeTypes): ?string
    {
        $extension = strtolower((string) $stored);

        return array_key_exists($extension, $mimeTypes) ? $extension : null;
    }

    /**
     * The recorded MIME type, unless it is not a well-formed media type, in which case the
     * container's canonical type; null when the container is not served.
     *
     * @param  array<string, string>  $mimeTypes  the served containers and their canonical MIME types
     */
    private static function servedMimeType(?string $extension, mixed $storedMime, array $mimeTypes): ?string
    {
        if ($extension === null) {
            return null;
        }

        $stored = (string) $storedMime;

        if (preg_match('#\A[a-z0-9][a-z0-9!\#$&^_.+-]*/[a-z0-9][a-z0-9!\#$&^_.+-]*\z#iD', $stored) === 1) {
            return $stored;
        }

        return $mimeTypes[$extension];
    }
}
