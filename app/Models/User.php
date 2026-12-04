<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\UsimUserInterface;
use Idei\Usim\Models\Concerns\InteractsWithUsim;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string|null $profile_image
 * @property Carbon|null $terms_accepted_at
 */
class User extends Authenticatable implements AuthorizableActorInterface, CanResetPassword, MustVerifyEmail, UsimUserInterface
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use InteractsWithUsim;
    use Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
