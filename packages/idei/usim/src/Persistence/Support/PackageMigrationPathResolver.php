<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Support;

use Idei\Usim\Persistence\Eloquent\EloquentDeviceRepository;
use Idei\Usim\Persistence\Eloquent\EloquentJobRepository;
use Idei\Usim\Persistence\Eloquent\EloquentLanguageRepository;
use Idei\Usim\Persistence\Eloquent\EloquentPermissionRepository;
use Idei\Usim\Persistence\Eloquent\EloquentRoleRepository;
use Idei\Usim\Persistence\Eloquent\EloquentTranslationRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUnitRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUserRepository;

/**
 * Resolves which package migration directories should be registered based on active repository drivers.
 */
final class PackageMigrationPathResolver
{
    /**
     * @param  array<string, mixed>  $repositoriesConfig
     * @return list<string>
     */
    public static function resolve(string $migrationsRoot, array $repositoriesConfig, bool $includeCore = true): array
    {
        $root = rtrim($migrationsRoot, '/\\');
        $paths = [];

        $languagesEloquent = self::isEloquent($repositoriesConfig['languages'] ?? 'eloquent', EloquentLanguageRepository::class);
        $translationsEloquent = self::isEloquent($repositoriesConfig['translations'] ?? 'eloquent', EloquentTranslationRepository::class);
        $unitsEloquent = self::isEloquent($repositoriesConfig['units'] ?? 'eloquent', EloquentUnitRepository::class);
        $permissionsEloquent = self::isEloquent($repositoriesConfig['permissions'] ?? 'eloquent', EloquentPermissionRepository::class);
        $rolesEloquent = self::isEloquent($repositoriesConfig['roles'] ?? 'eloquent', EloquentRoleRepository::class);
        $usersEloquent = self::isEloquent($repositoriesConfig['users'] ?? 'eloquent', EloquentUserRepository::class);
        $devicesEloquent = self::isEloquent($repositoriesConfig['devices'] ?? 'eloquent', EloquentDeviceRepository::class);
        $jobsEloquent = self::isEloquent(self::resolveJobsDriver($repositoriesConfig), EloquentJobRepository::class);

        $anyDomainEloquent = $languagesEloquent
            || $translationsEloquent
            || $unitsEloquent
            || $permissionsEloquent
            || $rolesEloquent
            || $usersEloquent
            || $devicesEloquent
            || $jobsEloquent;

        if ($includeCore && $anyDomainEloquent) {
            $paths[] = $root.'/core';
        }

        if ($languagesEloquent || $translationsEloquent) {
            $paths[] = $root.'/i18n/languages';
        }

        if ($translationsEloquent) {
            $paths[] = $root.'/i18n/translations';
        }

        if ($unitsEloquent || $usersEloquent || $devicesEloquent) {
            $paths[] = $root.'/units';
        }

        if ($permissionsEloquent || $rolesEloquent || $usersEloquent || $devicesEloquent) {
            $paths[] = $root.'/access';
        }

        if ($usersEloquent) {
            $paths[] = $root.'/users';
        }

        if ($devicesEloquent) {
            $paths[] = $root.'/devices';
        }

        if ($jobsEloquent) {
            $paths[] = $root.'/jobs';
        }

        return array_values(array_filter($paths, 'is_dir'));
    }

    /**
     * Resolve the effective `jobs` repository driver while staying backwards-compatible
     * with partial 7-key repository arrays that omit `'jobs'`.
     *
     * @param  array<string, mixed>  $repositoriesConfig
     */
    public static function resolveJobsDriver(array $repositoriesConfig): mixed
    {
        if (array_key_exists('jobs', $repositoriesConfig)) {
            return $repositoriesConfig['jobs'];
        }

        if ($repositoriesConfig === []) {
            return 'eloquent';
        }

        $knownKeys = ['languages', 'translations', 'units', 'permissions', 'roles', 'users', 'devices'];
        $provided = [];
        foreach ($knownKeys as $key) {
            if (array_key_exists($key, $repositoriesConfig)) {
                $provided[] = $repositoriesConfig[$key];
            }
        }

        if ($provided === []) {
            return 'eloquent';
        }

        $allEloquent = true;
        $allFile = true;
        foreach ($provided as $driver) {
            if (! self::isEloquentDriver($driver)) {
                $allEloquent = false;
            }
            if (! is_string($driver) || ! in_array($driver, ['file', 'php'], true)) {
                $allFile = false;
            }
        }

        if ($allEloquent) {
            return 'eloquent';
        }

        if ($allFile) {
            return 'file';
        }

        return 'memory';
    }

    /**
     * @param  array<string, mixed>  $repositoriesConfig
     */
    public static function hasAnyEloquentDriver(array $repositoriesConfig): bool
    {
        return self::resolve(__DIR__.'/../../../database/migrations', $repositoriesConfig, includeCore: true) !== [];
    }

    public static function isEloquentDriver(mixed $driver): bool
    {
        if ($driver === null || $driver === '' || $driver === 'eloquent') {
            return true;
        }

        if (! is_string($driver)) {
            return false;
        }

        $normalized = ltrim($driver, '\\');

        return in_array($normalized, [
            EloquentLanguageRepository::class,
            EloquentTranslationRepository::class,
            EloquentUnitRepository::class,
            EloquentPermissionRepository::class,
            EloquentRoleRepository::class,
            EloquentUserRepository::class,
            EloquentDeviceRepository::class,
            EloquentJobRepository::class,
        ], true);
    }

    private static function isEloquent(mixed $driver, string $eloquentClass): bool
    {
        if ($driver === null || $driver === '' || $driver === 'eloquent') {
            return true;
        }

        return is_string($driver) && ltrim($driver, '\\') === ltrim($eloquentClass, '\\');
    }
}
