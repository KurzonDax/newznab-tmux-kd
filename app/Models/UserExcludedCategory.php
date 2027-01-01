<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * App\Models\UserExcludedCategory.
 *
 * @property int $id
 * @property int $users_id
 * @property int $categories_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder|UserExcludedCategory whereUsersId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|UserExcludedCategory whereCategoriesId($value)
 *
 * @mixin \Eloquent
 */
class UserExcludedCategory extends Model
{
    protected $table = 'user_excluded_categories';

    protected $fillable = [
        'users_id',
        'categories_id',
    ];

    protected function casts(): array
    {
        return [
            'users_id' => 'integer',
            'categories_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(static function (self $excludedCategory): void {
            Cache::forget(User::categoryExclusionCacheKey($excludedCategory->users_id));
        });

        static::deleted(static function (self $excludedCategory): void {
            Cache::forget(User::categoryExclusionCacheKey($excludedCategory->users_id));
        });
    }
}
