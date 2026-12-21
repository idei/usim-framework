<?php

declare(strict_types=1);

namespace Idei\Usim\Auth;

use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\UsimUserInterface;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Support\UIStateManager;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Lightweight POPO Authenticatable + AuthorizableActorInterface adapter for non-Eloquent UserRecord runtimes.
 */
final class UsimUserActor implements Authenticatable, AuthorizableActorInterface, UsimUserInterface
{
    public string $name;

    public ?string $username;

    public string $email;

    public ?string $profile_image;

    private ?string $rememberToken = null;

    public function __construct(
        public readonly UserRecord $record,
        private readonly ?RoleRepositoryInterface $roles = null,
    ) {
        $this->name = $record->name;
        $this->username = $record->username;
        $this->email = $record->email;
        $this->profile_image = $record->profileImage;
    }

    public function getUsername(): ?string
    {
        return $this->record->username;
    }

    public function getDisplayName(): string
    {
        return $this->record->name;
    }

    public function getEmail(): string
    {
        return $this->record->email;
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->record->identifier();
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return $this->record->passwordHash ?? '';
    }

    public function getRememberToken(): ?string
    {
        return $this->rememberToken;
    }

    public function setRememberToken($value): void
    {
        $this->rememberToken = is_string($value) ? $value : null;
    }

    public function getRememberTokenName(): string
    {
        return 'remember_token';
    }

    public function isRoot(): bool
    {
        return $this->record->isRoot();
    }

    public function hasPermissionTo(string $permission): bool
    {
        if ($this->isRoot()) {
            return true;
        }

        $repo = $this->roles ?? app(RoleRepositoryInterface::class);
        $activeUnit = (bool) config('permission.teams', false) ? UIStateManager::getActiveUnit() : null;
        $roleNames = $activeUnit !== null && trim($activeUnit) !== ''
            ? $this->record->rolesForUnit($activeUnit)
            : $this->record->allRoleNames();

        foreach ($roleNames as $roleName) {
            $role = ($activeUnit !== null && trim($activeUnit) !== '')
                ? $repo->findByNameForUnit($roleName, $activeUnit, 'web', fallbackToGlobal: true)
                : $repo->findByName($roleName, 'web');

            if ($role !== null && in_array($permission, $role->permissionNames, true)) {
                return true;
            }
        }

        return false;
    }

    public function hasRole(string|array $roles): bool
    {
        return $this->hasAnyRole($roles);
    }

    public function hasAnyRole(string|array $roles): bool
    {
        if ($this->isRoot()) {
            return true;
        }

        $candidates = is_array($roles) ? $roles : [$roles];
        $activeUnit = (bool) config('permission.teams', false) ? UIStateManager::getActiveUnit() : null;
        $assigned = $activeUnit !== null && trim($activeUnit) !== ''
            ? $this->record->rolesForUnit($activeUnit)
            : $this->record->allRoleNames();

        foreach ($candidates as $role) {
            if (is_string($role) && in_array($role, $assigned, true)) {
                return true;
            }
        }

        return false;
    }
}
