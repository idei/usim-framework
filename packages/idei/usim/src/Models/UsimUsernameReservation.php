<?php

declare(strict_types=1);

namespace Idei\Usim\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Atomic temporary reservation holding a validated username during registration
 * to prevent concurrent race conditions across simultaneous users.
 *
 * @property int $id
 * @property string $username
 * @property string $owner_key
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UsimUsernameReservation extends Model
{
    protected $table = 'usim_username_reservations';

    /** @var list<string> */
    protected $fillable = [
        'username',
        'owner_key',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }
}
