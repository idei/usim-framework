<?php

declare(strict_types=1);

namespace Idei\Usim\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string|null $label
 * @property list<string> $roles
 * @property string $unit_slug
 * @property int|null $created_by
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property int|null $used_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UsimUserInvitation extends Model
{
    protected $table = 'usim_user_invitations';

    protected $fillable = [
        'code',
        'label',
        'roles',
        'unit_slug',
        'created_by',
        'expires_at',
        'used_at',
        'used_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'roles' => 'array',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function isUsed(): bool
    {
        return $this->used_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isActive(): bool
    {
        return ! $this->isUsed() && ! $this->isExpired();
    }
}
