<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UserSyncResult;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\Config\UserConfig;
use Illuminate\Support\Facades\Hash;

/**
 * Synchronizes configured root and default users into the active UserRepositoryInterface.
 */
class UsersSyncService
{
    private readonly UsimConfig $usimConfig;

    private readonly UserRepositoryInterface $users;

    private readonly UnitRepositoryInterface $units;

    private readonly RoleRepositoryInterface $roles;

    public function __construct(
        ?UsimConfig $usimConfig = null,
        ?UserRepositoryInterface $users = null,
        ?UnitRepositoryInterface $units = null,
        ?RoleRepositoryInterface $roles = null,
    ) {
        $this->usimConfig = $usimConfig ?? app(UsimConfig::class);
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
    }

    public function sync(): UserSyncResult
    {
        $created = 0;
        $updated = 0;

        $rootOutcome = $this->upsertRootUser($this->usimConfig->rootUser);
        $created += $rootOutcome === 'created' ? 1 : 0;
        $updated += $rootOutcome === 'updated' ? 1 : 0;

        foreach ($this->usimConfig->users as $rawKey => $userConfig) {
            $key = (string) $rawKey;
            if ($key === '' || $key === 'root' || $key === 'roles') {
                continue;
            }

            $outcome = $this->upsertSingleUser($key, $userConfig, $key, forceRootRules: false);
            $created += $outcome === 'created' ? 1 : 0;
            $updated += $outcome === 'updated' ? 1 : 0;
        }

        return new UserSyncResult(
            usersCreated: $created,
            usersUpdated: $updated,
            usersDeleted: 0,
        );
    }

    private function upsertRootUser(?UserConfig $rootConfig): string
    {
        if ($rootConfig === null) {
            throw new \RuntimeException('ROOT_EMAIL must be a valid email to install USIM.');
        }

        return $this->upsertSingleUser('root', $rootConfig, 'root', forceRootRules: true);
    }

    private function upsertSingleUser(
        string $key,
        UserConfig $userConfig,
        string $fallbackRole,
        bool $forceRootRules,
    ): string {
        $email = trim($userConfig->email);
        $password = trim($userConfig->password);

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if ($forceRootRules) {
                throw new \RuntimeException('ROOT_EMAIL must be a valid email to install USIM.');
            }

            return 'skipped';
        }

        if ($password === '' || strtoupper($password) === 'CHANGE_ME') {
            if ($forceRootRules) {
                throw new \RuntimeException('ROOT_PASSWORD must be set (not CHANGE_ME) to install USIM.');
            }

            return 'skipped';
        }

        $name = trim(trim($userConfig->firstName).' '.trim($userConfig->lastName));
        $unitRoles = $this->prepareUnitRoles($userConfig, $fallbackRole, $forceRootRules);
        $globalRoles = $this->flattenRoles($unitRoles);

        $existing = $this->users->findByEmail($email);
        $verifiedAt = $existing !== null && $existing->emailVerifiedAt !== null
            ? $existing->emailVerifiedAt
            : now()->toAtomString();
        $resolvedUsername = $userConfig->username !== null
            ? UsernameNormalizer::normalize($userConfig->username)
            : $existing?->username;

        $this->users->upsert(new UserRecord(
            name: $name !== '' ? $name : ucfirst($key),
            email: $email,
            passwordHash: Hash::make($password),
            profileImage: $existing?->profileImage,
            emailVerifiedAt: $verifiedAt,
            termsAcceptedAt: $existing?->termsAcceptedAt,
            unitRoles: $unitRoles,
            globalRoles: $globalRoles,
            attributes: $existing !== null ? $existing->attributes : [],
            id: $existing?->id,
            username: $resolvedUsername,
            unitJoinedAt: $existing !== null ? $existing->unitJoinedAt : [],
        ));

        return $existing === null ? 'created' : 'updated';
    }

    /**
     * @return array<string, list<string>>
     */
    private function prepareUnitRoles(UserConfig $userConfig, string $fallbackRole, bool $forceRootRules): array
    {
        $rawMap = $userConfig->unitRoles !== [] ? $userConfig->unitRoles : ['main' => [$fallbackRole]];
        $normalized = [];

        foreach ($rawMap as $rawSlug => $rawRoles) {
            $slug = trim($rawSlug) !== '' ? trim($rawSlug) : 'main';
            if ($this->units->findBySlug($slug) === null) {
                $this->units->upsert(new UnitRecord(
                    slug: $slug,
                    type: in_array($slug, ['main', 'lobby'], true) ? 'system' : null,
                ));
            }

            $roles = $forceRootRules ? ['root'] : $this->sanitizeRoles($rawRoles, $fallbackRole);
            foreach ($roles as $roleName) {
                if ($this->roles->findByName($roleName, 'web') === null) {
                    $this->roles->upsert(new RoleRecord(name: $roleName, guardName: 'web'));
                }
            }

            $normalized[$slug] = $roles;
        }

        return $normalized;
    }

    /**
     * @param  array<int, string>  $roles
     * @return list<string>
     */
    private function sanitizeRoles(array $roles, string $fallbackRole): array
    {
        $clean = [];
        foreach ($roles as $role) {
            $trimmed = trim($role);
            if ($trimmed !== '') {
                $clean[$trimmed] = true;
            }
        }

        return $clean !== [] ? array_keys($clean) : [$fallbackRole];
    }

    /**
     * @param  array<string, list<string>>  $unitRoles
     * @return list<string>
     */
    private function flattenRoles(array $unitRoles): array
    {
        $unique = [];
        foreach ($unitRoles as $roles) {
            foreach ($roles as $role) {
                $unique[$role] = true;
            }
        }

        return array_keys($unique);
    }
}
