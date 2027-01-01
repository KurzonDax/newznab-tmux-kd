<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * What the audio and video preview controllers share: the guid check, the lookup of a preview
 * file under the covers roots, and the private, revalidated, range-aware file response.
 *
 * Separate from {@see CoverController} because that controller only ever serves images: it
 * rejects non-image MIME types and does not honour range requests, which an <audio> or <video>
 * element needs in order to seek.
 */
abstract class PreviewFileController extends Controller
{
    /**
     * The guid is the only user input that reaches the path, so it is held to the
     * same character set {@see CoverController::isValidFilename()} allows.
     */
    protected function isValidGuid(string $guid): bool
    {
        return preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D', $guid) === 1;
    }

    /**
     * Search the same covers roots {@see CoverController} does (coverRoots()), so a preview file
     * and the picture beside it can never resolve from different trees on an install where
     * COVERS_PATH points away from storage/covers.
     */
    protected function previewFilePath(string $folder, string $guid, string $extension): ?string
    {
        foreach (coverRoots() as $root) {
            $candidate = $root.DIRECTORY_SEPARATOR.$folder.DIRECTORY_SEPARATOR.$guid.'.'.$extension;
            if (is_file($candidate) && is_readable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    protected function previewFileResponse(Request $request, string $path, string $mimeType, string $guid, string $extension): BinaryFileResponse
    {
        // public: false, or the constructor overwrites the private cache directive
        // below -- the file is gated behind auth and must not enter a shared cache.
        // no-cache, not a freshness lifetime: the file is regenerable in place
        // behind this permanent URL, so every reuse must revalidate against
        // the Last-Modified the constructor derives from the file.
        $response = new BinaryFileResponse($path, 200, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'no-cache, private',
        ], public: false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $guid.'.'.$extension);

        // Answers the revalidation no-cache demands: an unchanged file costs
        // a 304, a regenerated one streams its new bytes.
        $response->isNotModified($request);

        // Sets Accept-Ranges and turns a Range request into a 206 with the right
        // Content-Range; Laravel prepares the response again on the way out,
        // which recomputes the same values rather than compounding them.
        return $response->prepare($request);
    }
}
