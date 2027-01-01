<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GdprAuditLog extends Model
{
    const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'gdpr_request_id',
        'user_id',
        'actor_id',
        'event',
        'description',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
