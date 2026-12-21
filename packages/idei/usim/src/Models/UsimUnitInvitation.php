<?php

declare(strict_types=1);

namespace Idei\Usim\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $unit_slug
 * @property int $invitee_user_id
 * @property int|null $inviter_user_id
 * @property list<string> $roles
 * @property string $status
 * @property Carbon $expires_at
 * @property Carbon|null $responded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UsimUnitInvitation extends Model
{
    protected $table = 'usim_unit_invitations';

    /** @var list<string> */
    protected $fillable = [
        'unit_slug',
        'invitee_user_id',
        'inviter_user_id',
        'roles',
        'status',
        'expires_at',
        'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'roles' => 'array',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }
}
