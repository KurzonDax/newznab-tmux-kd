<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Release;
use App\Models\ReleaseVideoClip;
use App\Services\Releases\HiddenCategoryGate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Streams the release's video artifact: the Clip when one was stored, or the
 * legacy downscaled OGV transcode otherwise.
 *
 * Follows {@see AudioPreviewController}: {@see CoverController} only ever
 * serves images and does not honour range requests, which a <video> element
 * needs in order to seek. The extension is validated against the
 * {@see ReleaseVideoClip::VIDEO_MIME_TYPES} allow-list, so the path can never
 * be a lookup for arbitrary files.
 */
class VideoPreviewController extends PreviewFileController
{
    public function show(Request $request, string $guid): BinaryFileResponse
    {
        if (! $this->isValidGuid($guid)) {
            abort(404);
        }

        $release = Release::query()
            ->where('guid', '=', $guid)
            ->first(['id', 'videostatus', 'categories_id']);

        if (! $release instanceof Release || (int) $release->videostatus !== 1) {
            abort(404);
        }

        abort_if(app(HiddenCategoryGate::class)->hides($request->user()?->id, $release->categories_id), 403);

        $clip = ReleaseVideoClip::query()
            ->where('releases_id', '=', (int) $release->id)
            ->first();

        // A Clip row names the container it was encoded into; without one the
        // artifact is the legacy transcode's fixed OGV container.
        $extension = $clip instanceof ReleaseVideoClip ? $clip->clipExtension() : 'ogv';
        $mimeType = $clip instanceof ReleaseVideoClip ? $clip->clipMimeType() : ReleaseVideoClip::VIDEO_MIME_TYPES['ogv'];
        if ($extension === null || $mimeType === null) {
            abort(404);
        }

        $path = $this->previewFilePath('video', $guid, $extension);
        if ($path === null) {
            abort(404);
        }

        return $this->previewFileResponse($request, $path, $mimeType, $guid, $extension);
    }
}
