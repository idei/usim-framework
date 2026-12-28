<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Persistence\Support\PackageMigrationPathResolver;
use Idei\Usim\Persistence\Support\PhpArrayFileExporter;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Driver-aware installer access-control seeder supporting both Eloquent models and POPO repositories.
 */
class SeedAccessControl
{
    /**
     * @param  array<string, string>  $rootUserEnvValues
     * @return array{permissions_created:int,permissions_total:int,roles_created:int,roles_total:int,users_created:int,users_updated:int,languages_created:int,languages_updated:int}
     */
    public function seed(array $rootUserEnvValues, string $userModelClass = '', ?callable $line = null): array
    {
        $stats = [
            'permissions_created' => 0,
            'permissions_total' => 0,
            'roles_created' => 0,
            'roles_total' => 0,
            'users_created' => 0,
            'users_updated' => 0,
            'languages_created' => 0,
            'languages_updated' => 0,
        ];

        $isEloquentUsers = PackageMigrationPathResolver::isEloquentDriver(
            config('usim.repositories.users', 'eloquent')
        );

        $runner = function () use (&$stats, $rootUserEnvValues, $userModelClass, $line, $isEloquentUsers): void {
            if ($isEloquentUsers) {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            }

            $guardName = $isEloquentUsers
                ? $this->resolveGuardNameForUserModel($userModelClass)
                : $this->resolveAuthGuardName();

            $this->syncRolesAndPermissions($stats, $guardName, $line);
            $this->upsertUnits($line);
            $this->upsertRootUser($stats, $rootUserEnvValues, $userModelClass, $guardName, $isEloquentUsers);
            $this->upsertConfiguredUsers($stats, $userModelClass, $guardName, $isEloquentUsers);
            $this->upsertLanguages($stats);
            $this->upsertRoleAndPermissionTranslations($line);
        };

        if ($isEloquentUsers) {
            DB::transaction($runner);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        } else {
            $runner();
        }

        return [
            'permissions_created' => (int) ($stats['permissions_created'] ?? 0),
            'permissions_total' => (int) ($stats['permissions_total'] ?? 0),
            'roles_created' => (int) ($stats['roles_created'] ?? 0),
            'roles_total' => (int) ($stats['roles_total'] ?? 0),
            'users_created' => (int) ($stats['users_created'] ?? 0),
            'users_updated' => (int) ($stats['users_updated'] ?? 0),
            'languages_created' => (int) ($stats['languages_created'] ?? 0),
            'languages_updated' => (int) ($stats['languages_updated'] ?? 0),
        ];
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function syncRolesAndPermissions(array &$stats, string $guardName, ?callable $line): void
    {
        if (is_callable($line)) {
            $line('  ↳ Synchronizing roles and permissions...');
        }

        $roleStats = app(RoleAndPermissionSyncService::class)->sync($guardName);
        $stats['permissions_created'] = $roleStats->permissionsCreated;
        $stats['roles_created'] = $roleStats->rolesCreated;

        $usimConfig = $this->loadUsimConfig();
        $rolesConfig = $usimConfig['roles'] ?? config('usim.roles', []);
        $permissionsConfig = $usimConfig['permissions'] ?? config('usim.permissions', []);

        $stats['roles_total'] = is_array($rolesConfig) ? count($rolesConfig) : 0;
        $stats['permissions_total'] = is_array($permissionsConfig) ? count($permissionsConfig) : 0;

        if (is_callable($line)) {
            $line('    ✓ Roles and permissions synchronized via service.');
        }
    }

    private function upsertUnits(?callable $line): void
    {
        if (! (bool) config('permission.teams', false)) {
            return;
        }

        $usimConfig = $this->loadUsimConfig();
        $unitsConfig = $usimConfig['units'] ?? config('usim.units', []);
        $explicitlyDisabled = $unitsConfig === false
            || $unitsConfig === null
            || (is_array($unitsConfig) && array_key_exists('enabled', $unitsConfig) && ! (bool) $unitsConfig['enabled']);

        if ($explicitlyDisabled) {
            $structure = [
                'main' => [
                    'parent' => null,
                    'type' => 'system',
                    'default_translations' => [
                        'en' => ['display_name' => 'Initial', 'description' => 'Default system unit.'],
                        'es' => ['display_name' => 'Inicial', 'description' => 'Unidad base del sistema.'],
                    ],
                ],
            ];
        } else {
            $structure = is_array($unitsConfig) && is_array($unitsConfig['structure'] ?? null)
                ? $unitsConfig['structure']
                : [];
        }

        if ($structure === []) {
            return;
        }

        if (is_callable($line)) {
            $line('  ↳ Synchronizing organizational units...');
        }

        /** @var UnitRepositoryInterface $unitRepo */
        $unitRepo = app(UnitRepositoryInterface::class);

        foreach ($structure as $slug => $data) {
            if (! is_string($slug) || trim($slug) === '') {
                continue;
            }
            $type = is_array($data) && is_string($data['type'] ?? null) ? $data['type'] : null;
            $icon = is_array($data) && is_string($data['icon'] ?? null) ? $data['icon'] : null;
            $unitRepo->upsert(new UnitRecord(slug: trim($slug), type: $type, icon: $icon, isPredefined: true));
        }

        foreach ($structure as $slug => $data) {
            if (! is_string($slug) || trim($slug) === '' || ! is_array($data)) {
                continue;
            }
            $cleanSlug = trim($slug);
            $type = is_string($data['type'] ?? null) ? $data['type'] : null;
            $parent = is_string($data['parent'] ?? null) && trim($data['parent']) !== '' ? trim($data['parent']) : null;
            $icon = is_string($data['icon'] ?? null) && trim($data['icon']) !== '' ? trim($data['icon']) : null;
            $unitRepo->upsert(new UnitRecord(slug: $cleanSlug, type: $type, parentSlug: $parent, icon: $icon, isPredefined: true));
            $this->syncUnitDefaultTranslations($cleanSlug, $data['default_translations'] ?? null);
        }

        if (is_callable($line)) {
            $line('    ✓ Organizational units synchronized successfully.');
        }
    }

    private function syncUnitDefaultTranslations(string $slug, mixed $rawTranslations): void
    {
        foreach ($this->normalizeDefaultTranslations($rawTranslations) as $locale => $meta) {
            if (isset($meta['display_name'])) {
                $this->upsertLangValueByKey($locale, "unit.{$slug}.display_name", $meta['display_name']);
            }
            if (isset($meta['description'])) {
                $this->upsertLangValueByKey($locale, "unit.{$slug}.description", $meta['description']);
            }
        }
    }

    /**
     * @param  array<string, int>  $stats
     * @param  array<string, string>  $rootUserEnvValues
     */
    private function upsertRootUser(
        array &$stats,
        array $rootUserEnvValues,
        string $userModelClass,
        string $guardName,
        bool $isEloquentUsers,
    ): void {
        if ($isEloquentUsers) {
            $this->assertValidEloquentUserModel($userModelClass);
        }

        $usersConfig = $this->resolveUsersConfig();
        $rootConfig = is_array($usersConfig['root'] ?? null) ? $usersConfig['root'] : [];
        $rootUnitRoles = $rootConfig['unit_roles']
            ?? ($rootConfig['units_roles'] ?? config('usim.users.root.unit_roles', config('usim.users.root.units_roles')));

        $rootValues = $rootUserEnvValues !== []
            ? $rootUserEnvValues
            : [
                'first_name' => $this->normalizeStringConfigValue($rootConfig['first_name'] ?? config('usim.users.root.first_name', 'Root'), 'Root'),
                'last_name' => $this->normalizeStringConfigValue($rootConfig['last_name'] ?? config('usim.users.root.last_name', 'User'), 'User'),
                'email' => $this->normalizeStringConfigValue($rootConfig['email'] ?? config('usim.users.root.email', ''), ''),
                'password' => $this->normalizeStringConfigValue($rootConfig['password'] ?? config('usim.users.root.password', ''), ''),
                'unit' => $this->normalizeStringConfigValue($rootConfig['unit'] ?? config('usim.users.root.unit', 'main'), 'main'),
            ];

        $rawRootUsername = $rootValues['username'] ?? ($rootConfig['username'] ?? config('usim.users.root.username'));
        $rootUsername = is_string($rawRootUsername) && trim($rawRootUsername) !== '' ? trim($rawRootUsername) : null;

        $rootPayload = [
            'first_name' => $rootValues['first_name'] ?? 'Root',
            'last_name' => $rootValues['last_name'] ?? 'User',
            'username' => $rootUsername,
            'email' => $rootValues['email'] ?? '',
            'password' => $rootValues['password'] ?? '',
            'unit' => $rootValues['unit'] ?? 'main',
            'unit_roles' => $rootUnitRoles ?? ['main' => ['root']],
        ];

        $this->upsertSingleUser($stats, $userModelClass, 'root', $rootPayload, 'root', true, $guardName, $isEloquentUsers);
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function upsertConfiguredUsers(
        array &$stats,
        string $userModelClass,
        string $guardName,
        bool $isEloquentUsers,
    ): void {
        if ($isEloquentUsers) {
            $this->assertValidEloquentUserModel($userModelClass);
        }

        foreach ($this->resolveUsersConfig() as $rawKey => $userConfig) {
            $key = (string) $rawKey;
            if ($key === '' || $key === 'root' || $key === 'roles' || ! is_array($userConfig)) {
                continue;
            }

            /** @var array<string, mixed> $userConfig */
            $this->upsertSingleUser($stats, $userModelClass, $key, $userConfig, $key, false, $guardName, $isEloquentUsers);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveUsersConfig(): array
    {
        $usimConfig = $this->loadUsimConfig();
        $usersConfig = $usimConfig['users'] ?? config('usim.users', []);

        return is_array($usersConfig) ? $usersConfig : [];
    }

    /**
     * @param  array<string, int>  $stats
     * @param  array<string, mixed>  $userConfig
     */
    private function upsertSingleUser(
        array &$stats,
        string $userModelClass,
        string $key,
        array $userConfig,
        string $fallbackRole,
        bool $forceRootRules,
        string $guardName,
        bool $isEloquentUsers,
    ): void {
        $credentials = $this->validateCredentials($userConfig, $forceRootRules);
        if ($credentials === null) {
            return;
        }

        [$email, $password] = $credentials;
        $name = $this->resolveUserFullName($userConfig, $key);
        $username = is_string($userConfig['username'] ?? null)
            ? UsernameNormalizer::normalize($userConfig['username'])
            : null;
        $rawUnitRoles = $this->extractRawUnitRoles($userConfig, $fallbackRole);

        if ($isEloquentUsers) {
            /** @var class-string<Model> $userModelClass */
            $created = $this->persistEloquentUser($userModelClass, $email, $password, $name, $username, $rawUnitRoles, $forceRootRules, $guardName);
        } else {
            $created = $this->persistRepositoryUser($email, $password, $name, $username, $rawUnitRoles, $forceRootRules, $guardName);
        }

        $stats[$created ? 'users_created' : 'users_updated']++;
    }

    /**
     * @param  array<string, mixed>  $userConfig
     * @return array{0: string, 1: string}|null
     */
    private function validateCredentials(array $userConfig, bool $forceRootRules): ?array
    {
        $email = is_string($userConfig['email'] ?? null) ? trim($userConfig['email']) : '';
        $password = is_string($userConfig['password'] ?? null) ? trim($userConfig['password']) : '';

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if ($forceRootRules) {
                throw new \RuntimeException('ROOT_EMAIL must be a valid email to install USIM.');
            }

            return null;
        }

        if ($password === '' || strtoupper($password) === 'CHANGE_ME') {
            if ($forceRootRules) {
                throw new \RuntimeException('ROOT_PASSWORD must be set (not CHANGE_ME) to install USIM.');
            }

            return null;
        }

        return [$email, $password];
    }

    /**
     * @param  array<string, mixed>  $userConfig
     */
    private function resolveUserFullName(array $userConfig, string $key): string
    {
        $firstName = is_string($userConfig['first_name'] ?? null) ? trim($userConfig['first_name']) : ucfirst($key);
        $lastName = is_string($userConfig['last_name'] ?? null) ? trim($userConfig['last_name']) : 'User';
        $combined = trim("{$firstName} {$lastName}");

        return $combined !== '' ? $combined : ucfirst($key);
    }

    /**
     * @param  class-string<Model>  $userModelClass
     * @param  array<string, list<string>>  $unitRoles
     */
    private function persistEloquentUser(
        string $userModelClass,
        string $email,
        string $password,
        string $name,
        ?string $username,
        array $unitRoles,
        bool $forceRootRules,
        string $guardName,
    ): bool {
        /** @var Model|null $user */
        $user = $userModelClass::query()->where('email', $email)->first();
        $created = $user === null;

        if ($user === null) {
            $user = new $userModelClass;
            $user->setAttribute('email', $email);
            $user->setAttribute('remember_token', Str::random(10));
        }

        $user->setAttribute('name', $name);
        if ($username !== null && Schema::hasColumn($user->getTable(), 'username')) {
            $user->setAttribute('username', $username);
        }
        $user->setAttribute('password', bcrypt($password));
        if ($user->getAttribute('email_verified_at') === null) {
            $user->setAttribute('email_verified_at', now());
        }
        $user->save();

        if (! method_exists($user, 'syncRoles')) {
            throw new \RuntimeException('User model must use Spatie HasRoles trait to sync roles.');
        }

        $effectiveGuard = $this->resolveGuardNameForUser($user, $guardName);
        $this->syncEloquentUserUnitsAndRoles($user, $unitRoles, $forceRootRules, $effectiveGuard);

        return $created;
    }

    /**
     * @param  array<string, list<string>>  $unitRoles
     */
    private function syncEloquentUserUnitsAndRoles(
        Model $user,
        array $unitRoles,
        bool $forceRootRules,
        string $guardName,
    ): void {
        if ((bool) config('permission.teams', false)) {
            foreach ($unitRoles as $unitSlug => $roles) {
                $unitModel = UsimUnit::firstOrCreate(['slug' => $unitSlug]);
                setPermissionsTeamId($unitModel->id);

                if (method_exists($user, 'usimUnits')) {
                    $user->usimUnits()->syncWithoutDetaching([$unitModel->id]);
                } elseif (method_exists($user, 'units')) {
                    $user->units()->syncWithoutDetaching([$unitModel->id]);
                }

                $effectiveRoles = $forceRootRules ? ['root'] : $roles;
                $this->ensureRepositoryRoles($effectiveRoles, $guardName);
                $this->invokeSyncRoles($user, $effectiveRoles);
            }

            return;
        }

        $merged = [];
        foreach ($unitRoles as $roles) {
            foreach ($roles as $r) {
                $merged[$r] = true;
            }
        }
        $effectiveRoles = $forceRootRules ? ['root'] : array_keys($merged);
        $this->ensureRepositoryRoles($effectiveRoles, $guardName);
        $this->invokeSyncRoles($user, $effectiveRoles);
    }

    /**
     * @param  list<string>  $roles
     */
    private function invokeSyncRoles(Model $user, array $roles): void
    {
        $callable = [$user, 'syncRoles'];
        if (is_callable($callable)) {
            $callable($roles);
        }
    }

    /**
     * @param  array<string, list<string>>  $rawUnitRoles
     */
    private function persistRepositoryUser(
        string $email,
        string $password,
        string $name,
        ?string $username,
        array $rawUnitRoles,
        bool $forceRootRules,
        string $guardName,
    ): bool {
        /** @var UnitRepositoryInterface $unitRepo */
        $unitRepo = app(UnitRepositoryInterface::class);
        $preparedUnitRoles = [];
        $globalRoles = [];

        foreach ($rawUnitRoles as $unitSlug => $roles) {
            if ((bool) config('permission.teams', false) && $unitRepo->findBySlug($unitSlug) === null) {
                $unitRepo->upsert(new UnitRecord(
                    slug: $unitSlug,
                    type: in_array($unitSlug, ['main', 'lobby'], true) ? 'system' : null,
                    isPredefined: true,
                ));
            }

            $effectiveRoles = $forceRootRules ? ['root'] : $roles;
            $this->ensureRepositoryRoles($effectiveRoles, $guardName);
            $preparedUnitRoles[$unitSlug] = $effectiveRoles;
            foreach ($effectiveRoles as $r) {
                $globalRoles[$r] = true;
            }
        }

        /** @var UserRepositoryInterface $userRepo */
        $userRepo = app(UserRepositoryInterface::class);
        $existing = $userRepo->findByEmail($email);

        $verifiedAt = $existing !== null && $existing->emailVerifiedAt !== null
            ? $existing->emailVerifiedAt
            : now()->toAtomString();

        $userRepo->upsert(new UserRecord(
            name: $name,
            email: $email,
            passwordHash: Hash::make($password),
            profileImage: $existing?->profileImage,
            emailVerifiedAt: $verifiedAt,
            termsAcceptedAt: $existing?->termsAcceptedAt,
            unitRoles: (bool) config('permission.teams', false) ? $preparedUnitRoles : [],
            globalRoles: array_keys($globalRoles),
            attributes: $existing !== null ? $existing->attributes : [],
            id: $existing?->id,
            username: $username ?? $existing?->username,
            unitJoinedAt: $existing !== null ? $existing->unitJoinedAt : [],
        ));

        return $existing === null;
    }

    /**
     * @param  list<string>  $roleNames
     */
    private function ensureRepositoryRoles(array $roleNames, string $guardName): void
    {
        /** @var RoleRepositoryInterface $roleRepo */
        $roleRepo = app(RoleRepositoryInterface::class);

        foreach ($roleNames as $roleName) {
            if ($roleRepo->findByName($roleName, $guardName) === null) {
                $roleRepo->upsert(new RoleRecord(
                    name: $roleName,
                    guardName: $guardName,
                    priority: 100,
                    homeScreen: 'welcome',
                ));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $userConfig
     * @return array<string, list<string>>
     */
    private function extractRawUnitRoles(array $userConfig, string $fallbackRole): array
    {
        $rawUnitRoles = $userConfig['unit_roles'] ?? ($userConfig['units_roles'] ?? null);
        if (is_array($rawUnitRoles) && $rawUnitRoles !== []) {
            $normalized = [];
            foreach ($rawUnitRoles as $unitSlug => $roles) {
                $cleanUnit = is_string($unitSlug) && trim($unitSlug) !== '' ? trim($unitSlug) : 'main';
                $normalized[$cleanUnit] = $this->cleanRoleList($roles, $fallbackRole);
            }

            return $normalized;
        }

        $unitSlug = is_string($userConfig['unit'] ?? null) && trim($userConfig['unit']) !== ''
            ? trim($userConfig['unit'])
            : 'main';

        return [$unitSlug => $this->cleanRoleList($userConfig['roles'] ?? [$fallbackRole], $fallbackRole)];
    }

    /**
     * @return list<string>
     */
    private function cleanRoleList(mixed $rawRoles, string $fallbackRole): array
    {
        $items = is_array($rawRoles) ? $rawRoles : (is_string($rawRoles) ? [$rawRoles] : []);
        $clean = [];

        foreach ($items as $item) {
            if (is_string($item) && trim($item) !== '') {
                $clean[trim($item)] = true;
            }
        }

        return $clean !== [] ? array_keys($clean) : [$fallbackRole];
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function upsertLanguages(array &$stats): void
    {
        $usimConfig = $this->loadUsimConfig();
        $i18n = is_array($usimConfig['i18n'] ?? null) ? $usimConfig['i18n'] : [];
        $languages = $i18n['languages'] ?? config('usim.i18n.languages', []);
        $languages = is_array($languages) ? $languages : [];

        $rawFallback = $i18n['fallback_locale'] ?? config('usim.i18n.fallback_locale', config('app.fallback_locale', 'en'));
        $fallbackCode = is_string($rawFallback) && trim($rawFallback) !== '' ? trim($rawFallback) : 'en';

        /** @var LanguageRepositoryInterface $langRepo */
        $langRepo = app(LanguageRepositoryInterface::class);
        $touchedFallback = false;

        foreach ($languages as $item) {
            if (! is_array($item) || ! is_string($item['code'] ?? null) || trim($item['code']) === '') {
                continue;
            }

            $code = trim($item['code']);
            $name = is_string($item['name'] ?? null) && trim($item['name']) !== '' ? trim($item['name']) : strtoupper($code);
            $native = is_string($item['native_name'] ?? null) ? trim($item['native_name']) : null;
            $active = array_key_exists('active', $item) ? (bool) $item['active'] : true;
            $isFallback = $code === $fallbackCode;

            $existed = $langRepo->findByCode($code) !== null;
            $langRepo->upsert(new LanguageRecord(code: $code, name: $name, nativeName: $native, isActive: $active, isFallback: $isFallback));

            $touchedFallback = $touchedFallback || $isFallback;
            $stats[$existed ? 'languages_updated' : 'languages_created']++;
        }

        if (! $touchedFallback) {
            $existing = $langRepo->findByCode($fallbackCode);
            $langRepo->upsert(new LanguageRecord(
                code: $fallbackCode,
                name: $existing !== null && $existing->name !== '' ? $existing->name : strtoupper($fallbackCode),
                nativeName: $existing !== null && $existing->nativeName !== null && $existing->nativeName !== ''
                    ? $existing->nativeName
                    : strtoupper($fallbackCode),
                isActive: true,
                isFallback: true,
                id: $existing?->id,
            ));
            $stats[$existing !== null ? 'languages_updated' : 'languages_created']++;
        }
    }

    private function upsertRoleAndPermissionTranslations(?callable $line): void
    {
        $usimConfig = $this->loadUsimConfig();
        $i18n = is_array($usimConfig['i18n'] ?? null) ? $usimConfig['i18n'] : [];
        $prefixes = $i18n['i18n_key_prefixes'] ?? config('usim.i18n.i18n_key_prefixes', []);
        $prefixes = is_array($prefixes) ? $prefixes : [];

        $rolePrefix = $this->normalizeTranslationPrefix(
            array_key_exists('role', $prefixes) ? $prefixes['role'] : 'role.'
        );
        $permPrefix = $this->normalizeTranslationPrefix(
            array_key_exists('permission', $prefixes) ? $prefixes['permission'] : 'permission.'
        );

        $roles = $usimConfig['roles'] ?? config('usim.roles', []);
        if (is_array($roles)) {
            foreach ($roles as $roleName => $roleMeta) {
                if (is_string($roleName) && trim($roleName) !== '' && is_array($roleMeta)) {
                    $this->writeEntityTranslations($rolePrefix.trim($roleName), trim($roleName), $roleMeta['default_translations'] ?? null);
                }
            }
        }

        $permissions = $usimConfig['permissions'] ?? config('usim.permissions', []);
        if (is_array($permissions)) {
            foreach ($permissions as $permName => $permMeta) {
                if (is_string($permName) && trim($permName) !== '') {
                    $meta = is_array($permMeta) ? ($permMeta['default_translations'] ?? null) : null;
                    $this->writeEntityTranslations($permPrefix.trim($permName), trim($permName), $meta);
                }
            }
        }

        if (is_callable($line)) {
            $line('  ↳ Role and permission default translations synced into lang files.');
        }
    }

    private function writeEntityTranslations(string $baseKey, string $fallbackLabel, mixed $rawTranslations): void
    {
        foreach ($this->normalizeDefaultTranslations($rawTranslations) as $locale => $meta) {
            $this->upsertLangValueByKey($locale, "{$baseKey}.name", $meta['display_name'] ?? $fallbackLabel);
            $this->upsertLangValueByKey($locale, "{$baseKey}.description", $meta['description'] ?? '');
        }
    }

    /**
     * @return array<string, array{display_name?: string, description?: string}>
     */
    private function normalizeDefaultTranslations(mixed $translations): array
    {
        if (! is_array($translations)) {
            return [];
        }

        $normalized = [];
        foreach ($translations as $locale => $meta) {
            if (! is_string($locale) || trim($locale) === '' || ! is_array($meta)) {
                continue;
            }
            $cleanLocale = trim($locale);
            $normalized[$cleanLocale] = [];
            if (is_string($meta['display_name'] ?? null)) {
                $normalized[$cleanLocale]['display_name'] = $meta['display_name'];
            }
            if (is_string($meta['description'] ?? null)) {
                $normalized[$cleanLocale]['description'] = $meta['description'];
            }
        }

        return $normalized;
    }

    private function normalizeTranslationPrefix(mixed $prefix): string
    {
        if (! is_string($prefix) || trim($prefix) === '') {
            return '';
        }

        $trimmed = trim($prefix);

        return str_ends_with($trimmed, '.') ? $trimmed : $trimmed.'.';
    }

    private function normalizeStringConfigValue(mixed $value, string $default): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return $default;
    }

    private function upsertLangValueByKey(string $locale, string $translationKey, string $value): void
    {
        $cleanLocale = trim($locale);
        $segments = array_values(array_filter(explode('.', trim($translationKey)), static fn (string $s): bool => $s !== ''));
        if ($cleanLocale === '' || count($segments) < 2) {
            return;
        }

        $file = array_shift($segments);
        $langFile = lang_path($cleanLocale).'/'.$file.'.php';

        $payload = PhpArrayFileExporter::load($langFile);
        Arr::set($payload, implode('.', $segments), $value);
        PhpArrayFileExporter::write($langFile, $payload);
    }

    private function assertValidEloquentUserModel(string $userModelClass): void
    {
        if (! class_exists($userModelClass) || ! is_subclass_of($userModelClass, Model::class)) {
            throw new \RuntimeException("Configured user model [{$userModelClass}] is invalid.");
        }
    }

    private function resolveAuthGuardName(): string
    {
        $guard = config('auth.defaults.guard', 'web');

        return is_string($guard) && trim($guard) !== '' ? trim($guard) : 'web';
    }

    private function resolveGuardNameForUserModel(string $userModelClass): string
    {
        $defaultGuard = $this->resolveAuthGuardName();
        if (! class_exists($userModelClass) || ! is_subclass_of($userModelClass, Model::class)) {
            return $defaultGuard;
        }

        try {
            /** @var Model $user */
            $user = new $userModelClass;

            return $this->resolveGuardNameForUser($user, $defaultGuard);
        } catch (\Throwable) {
            return $defaultGuard;
        }
    }

    private function resolveGuardNameForUser(Model $user, string $fallbackGuard): string
    {
        try {
            $guard = method_exists($user, 'getDefaultGuardName')
                ? $user->getDefaultGuardName()
                : $fallbackGuard;

            return is_string($guard) && trim($guard) !== '' ? trim($guard) : $fallbackGuard;
        } catch (\Throwable) {
            return $fallbackGuard;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function loadUsimConfig(): array
    {
        $packageConfig = PhpArrayFileExporter::load(dirname(__DIR__, 4).'/config/usim.php');
        $publishedConfig = PhpArrayFileExporter::load(config_path('usim.php'));

        /** @var array<string, mixed> $merged */
        $merged = array_replace_recursive($packageConfig, $publishedConfig);

        if ($publishedConfig !== []) {
            foreach (['roles', 'permissions', 'users', 'devices'] as $ownedKey) {
                if (array_key_exists($ownedKey, $publishedConfig)) {
                    $merged[$ownedKey] = $publishedConfig[$ownedKey];
                }
            }

            if (is_array($publishedConfig['i18n'] ?? null) && array_key_exists('languages', $publishedConfig['i18n'])) {
                $mergedI18n = is_array($merged['i18n'] ?? null) ? $merged['i18n'] : [];
                $mergedI18n['languages'] = $publishedConfig['i18n']['languages'];
                $merged['i18n'] = $mergedI18n;
            }

            if (! array_key_exists('units', $publishedConfig)) {
                $merged['units'] = ['enabled' => false];
            } elseif (is_array($publishedConfig['units']) && array_key_exists('structure', $publishedConfig['units'])) {
                $mergedUnits = is_array($merged['units'] ?? null) ? $merged['units'] : [];
                $mergedUnits['structure'] = $publishedConfig['units']['structure'];
                $merged['units'] = $mergedUnits;
            }
        }

        return $merged;
    }
}
