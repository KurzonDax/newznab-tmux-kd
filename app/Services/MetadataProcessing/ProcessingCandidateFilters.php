<?php

declare(strict_types=1);

namespace App\Services\MetadataProcessing;

use App\Models\Release;
use Illuminate\Database\Eloquent\Builder;

/**
 * The lookup-mode, group, guid and renamed-only filters shared by the games admission queries.
 */
final class ProcessingCandidateFilters
{
    /**
     * Lookup mode 0 or below admits nothing; mode 2 admits renamed releases only.
     *
     * @param  Builder<Release>  $query
     * @return Builder<Release>
     */
    public static function apply(Builder $query, int $lookupMode, string $groupId, string $guidChar): Builder
    {
        if ($lookupMode <= 0) {
            return $query->whereRaw('0 = 1');
        }

        if ($groupId !== '') {
            $query->where('groups_id', $groupId);
        }

        if ($guidChar !== '') {
            $query->where('leftguid', 'like', $guidChar.'%');
        }

        if ($lookupMode === 2) {
            $query->where('isrenamed', 1);
        }

        return $query;
    }
}
