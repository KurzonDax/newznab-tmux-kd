<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Release;
use App\Models\ReleaseAudioTag;
use App\Services\Releases\HiddenCategoryGate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Streams the audio preview clip generated for a release during post-processing.
 *
 * Separate from {@see CoverController} because that controller only ever serves
 * images: it rejects non-image MIME types and does not honour range requests,
 * which an <audio> element needs in order to seek.
 */
class AudioPreviewController extends PreviewFileController
{
    public function show(Request $request, string $guid): BinaryFileResponse
    {
        if (! $this->isValidGuid($guid)) {
            abort(404);
        }

        $tag = ReleaseAudioTag::query()
            ->join('releases', 'releases.id', '=', 'release_audio_tags.releases_id')
            ->where('releases.guid', '=', $guid)
            ->where('release_audio_tags.has_preview', '=', 1)
            ->select('release_audio_tags.*')
            ->first();

        if (! $tag instanceof ReleaseAudioTag) {
            abort(404);
        }

        $categoryId = Release::query()->whereKey((int) $tag->releases_id)->value('categories_id');
        abort_if(app(HiddenCategoryGate::class)->hides($request->user()?->id, $categoryId), 403);

        $extension = $tag->previewExtension();
        $mimeType = $tag->previewMimeType();
        if ($extension === null || $mimeType === null) {
            abort(404);
        }

        $path = $this->previewFilePath('audiosample', $guid, $extension);
        if ($path === null) {
            abort(404);
        }

        return $this->previewFileResponse($request, $path, $mimeType, $guid, $extension);
    }
}
