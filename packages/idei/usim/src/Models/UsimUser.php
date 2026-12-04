<?php

declare(strict_types=1);

namespace Idei\Usim\Models;

use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\UsimUserInterface;
use Idei\Usim\Models\Concerns\InteractsWithUsim;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Ready-to-use package Eloquent User model when an application chooses not to maintain a custom User class.
 */
class UsimUser extends Authenticatable implements AuthorizableActorInterface, CanResetPassword, MustVerifyEmail, UsimUserInterface
{
    use InteractsWithUsim;
    use Notifiable;

    protected $table = 'users';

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
