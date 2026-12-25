<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts;

use Idei\Usim\Screen;
use Illuminate\Contracts\Auth\Authenticatable;

interface AuthSessionServiceInterface
{
    public function issueToken(Authenticatable $user, bool $remember = false): string;

    public function establishSession(
        Authenticatable $user,
        ?string $unit = null,
        ?string $token = null,
        ?string $homeScreen = null
    ): string;

    /**
     * Terminate the user session, revoke auth tokens, and dispatch domain logout event.
     *
     * @return class-string<Screen>
     */
    public function logout(?Authenticatable $user = null): string;

    /**
     * Resolve the home screen for a user based on their roles and unit context.
     *
     * @return class-string<Screen>
     */
    public function resolveHomeScreen(Authenticatable $user, ?string $unit = null): string;

    public function resolvePostLoginRedirect(Authenticatable $user, ?string $unit = null): string;
}
