<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Data\ReleaseBrowserState;
use App\Enums\BrowseRoot;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ReleaseBrowserQuery
{
    public function __construct(private readonly ReleaseBrowseService $releases, private readonly ReleaseBrowserMetadata $metadata) {}

    public function matchingQuery(ReleaseBrowserState $state, User $user): Builder
    {
        return $this->baseQuery($state, $user);
    }

    private function baseQuery(ReleaseBrowserState $state, User $user): Builder
    {
        $query = DB::table('releases as r')
            ->whereRaw('r.passwordstatus '.$this->releases->showPasswords())
            ->whereNotIn('r.categories_id', (array) $user->categoryexclusions);
        if ($state->basketOnly) {
            $query->whereIn('r.id', DB::table('users_releases')->select('releases_id')->where('users_id', $user->id));
        }
        if ($state->minCompletion > 0) {
            $query->where('r.completion', '>=', $state->minCompletion);
        }
        if ($state->root->categoryId() !== null) {
            $query->whereIn('r.categories_id', DB::table('categories')->select('id')->where('root_categories_id', $state->root->categoryId()));
        }
        if ($state->group !== '') {
            $query->whereIn('r.groups_id', DB::table('usenet_groups')->select('id')->where('name', $state->group));
        }
        if ($state->watching) {
            $query->where(function (Builder $watched) use ($state, $user): void {
                foreach ([BrowseRoot::Movies, BrowseRoot::Tv] as $root) {
                    if ($state->root !== BrowseRoot::All && $state->root !== $root) {
                        continue;
                    }
                    $watched->orWhere(function (Builder $titles) use ($root, $user): void {
                        $movies = $root === BrowseRoot::Movies;
                        $key = $movies ? 'imdbid' : 'videos_id';
                        $table = $movies ? 'user_movies' : 'user_series';
                        $subscription = DB::table($table.' as watched')->selectRaw('1')
                            ->where('watched.users_id', $user->id)->whereColumn('watched.'.$key, 'r.'.$key);
                        if (Schema::hasColumn($table, 'categories')) {
                            $subscription->where(static fn (Builder $categories): Builder => self::whereInFollowCategories($categories, 'watched', 'r.categories_id', $root->categoryId()));
                        }
                        $titles->whereIn('r.categories_id', DB::table('categories')->select('id')->where('root_categories_id', $root->categoryId()))
                            ->whereExists($subscription);
                    });
                }
            });
        }
        $this->metadata->join($query, $state->root);

        return $query;
    }

    /**
     * Whether the release is in a follow's category list (`$follow.categories`, ids joined by
     * "|"): none stored, or the root's own id, means every category of the root; else the list
     * holds the release's category (`$category`).
     */
    public static function whereInFollowCategories(Builder $query, string $follow, string $category, ?int $rootId): Builder
    {
        $membership = DB::getDriverName() === 'sqlite'
            ? "INSTR('|' || ".$follow.".categories || '|', '|' || %s || '|') > 0"
            : "LOCATE(CONCAT('|', %s, '|'), CONCAT('|', ".$follow.".categories, '|')) > 0";

        return $query->whereNull($follow.'.categories')->orWhere($follow.'.categories', '')->orWhere($follow.'.categories', 'NULL')
            ->orWhereRaw(sprintf($membership, '?'), [$rootId])->orWhereRaw(sprintf($membership, $category));
    }
}
