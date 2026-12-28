<?php

declare(strict_types=1);

namespace Idei\Usim\Auth;

use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\DelegatedDeviceActorInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Lightweight POPO Authenticatable + DelegatedDeviceActorInterface adapter
 * for non-Eloquent DeviceRecord runtimes.
 */
final class UsimDeviceActor implements Authenticatable, AuthorizableActorInterface, DelegatedDeviceActorInterface
{
    public string $name;

    private ?string $rememberToken = null;

    public function __construct(
        public readonly DeviceRecord $record,
        private readonly ?RoleRepositoryInterface $roles = null,
    ) {
        $this->name = $record->name;
    }

    public function isPaired(): bool
    {
        return $this->record->isPaired();
    }

    public function isRoot(): bool
    {
        return false;
    }

    public function getDeviceIdentifier(): int|string
    {
        return $this->record->identifier();
    }

    public function getDeviceName(): string
    {
        return $this->record->name;
    }

    public function isPersonalDevice(): bool
    {
        return $this->record->isPersonal();
    }

    public function getOwnerUserId(): int|string|null
    {
        return $this->record->ownerUserId;
    }

    /**
     * @return list<string>
     */
    public function getDelegatedScopes(): array
    {
        return $this->record->delegatedScopes;
    }

    public function allowsDelegatedScope(string $permission): bool
    {
        return $this->record->allowsDelegatedScope($permission);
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
        return 'device_token';
    }

    public function getAuthPassword(): string
    {
        return $this->record->deviceToken ?? '';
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

    public function hasPermissionTo(string $permission): bool
    {
        $repo = $this->roles ?? app(RoleRepositoryInterface::class);
        foreach ($this->record->roles as $roleName) {
            $role = $repo->findByName($roleName, 'device');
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
        $candidates = is_array($roles) ? $roles : [$roles];

        foreach ($candidates as $role) {
            if (is_string($role) && in_array($role, $this->record->roles, true)) {
                return true;
            }
        }

        return false;
    }
}
