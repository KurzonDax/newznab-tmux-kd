<?php

declare(strict_types=1);

namespace App\Data;

/**
 * The file-count rule the details facts and Similar releases use on the Adult, Audio,
 * Console, Generic and Shelf rows: "—" when no count is stored. Tv and Movie rows print
 * the raw count and do not use this trait.
 */
trait ReleaseRowFileCount
{
    /** Whether the release has a stored file count; without one the details page reads "Files" and "—" (SPEC 5A.2, appendix A). */
    public function hasFileCount(): bool
    {
        return $this->files > 0;
    }

    /** The file count as the details page's facts and Similar releases show it: "—" when none is stored. */
    public function filesShown(): string
    {
        return $this->hasFileCount() ? (string) $this->files : '—';
    }
}
