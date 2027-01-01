<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** @property list<string>|null $recovery_codes */
class PasswordSecurity extends Model
{
    /** @var list<string> */
    protected $hidden = ['google2fa_secret', 'recovery_codes'];

    /**
     * @var array<string>
     */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'google2fa_enable' => 'boolean',
            'recovery_codes' => 'array',
        ];
    }
}
