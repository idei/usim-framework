<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Models\UsimUser;
use Illuminate\Database\Eloquent\Model;

/**
 * Resolves the active Eloquent user model configured for authentication
 * without hardcoding `App\Models\User` inside the package.
 */
final class UsimUserModelResolver
{
    /**
     * @return class-string<Model>
     */
    public static function resolveClass(): string
    {
        $configured = config('auth.providers.users.model', 'App\\Models\\User');
        if (is_string($configured) && $configured !== '' && class_exists($configured) && is_subclass_of($configured, Model::class)) {
            return $configured;
        }

        return UsimUser::class;
    }

    public static function newInstance(): Model
    {
        $class = self::resolveClass();

        return new $class;
    }

    public static function table(): string
    {
        return self::newInstance()->getTable();
    }
}
