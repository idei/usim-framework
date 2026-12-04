<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

use Idei\Usim\Screen;
use Illuminate\Support\Str;
use ReflectionClass;

/**
 * Registry resolving Screen classes, relative paths, and route slugs across
 * cascading Screen roots (Application `App\UI\Screens` first, USIM Package `Idei\Usim\Screens` second).
 */
final class ScreenRootRegistry
{
    public const PACKAGE_SCREENS_NAMESPACE = 'Idei\\Usim\\Screens';

    /** @var list<array{namespace: string, path: string, is_package: bool}> */
    private static array $additionalRoots = [];

    public static function registerRoot(string $namespace, string $path, bool $isPackage = false): void
    {
        $cleanNs = trim($namespace, '\\');
        if ($cleanNs === '' || trim($path) === '') {
            return;
        }

        self::$additionalRoots[] = [
            'namespace' => $cleanNs,
            'path' => $path,
            'is_package' => $isPackage,
        ];
    }

    public static function clearAdditionalRoots(): void
    {
        self::$additionalRoots = [];
    }

    /**
     * Ordered Screen roots: consuming application root first (override priority),
     * followed by any registered additional roots and the built-in USIM package Screen root when enabled.
     *
     * @return list<array{namespace: string, path: string, is_package: bool}>
     */
    public static function roots(?UsimConfig $usimConfig = null): array
    {
        $appNamespace = self::resolveAppNamespace($usimConfig);
        $appPath = self::resolveAppPath($usimConfig);

        $roots = [
            [
                'namespace' => $appNamespace,
                'path' => $appPath,
                'is_package' => false,
            ],
            ...self::$additionalRoots,
        ];

        if (self::packageScreensEnabled()) {
            $roots[] = [
                'namespace' => self::PACKAGE_SCREENS_NAMESPACE,
                'path' => self::packageScreensPath(),
                'is_package' => true,
            ];
        }

        return $roots;
    }

    public static function packageScreensPath(): string
    {
        return dirname(__DIR__).DIRECTORY_SEPARATOR.'Screens';
    }

    public static function packageScreensEnabled(): bool
    {
        return (bool) config('usim.package_screens.enabled', true);
    }

    /**
     * Resolve a route slug (e.g. "admin/languages-manager") to an instantiable Screen FQCN,
     * preferring an application override over a built-in package Screen.
     *
     * @return class-string<Screen>|null
     */
    public static function resolveScreenClass(string $screenRoute, ?UsimConfig $usimConfig = null): ?string
    {
        $trimmed = trim($screenRoute, '/');
        if ($trimmed === '') {
            return null;
        }

        $segments = array_map(
            static fn (string $segment): string => Str::studly($segment),
            explode('/', $trimmed)
        );
        $relativeClass = implode('\\', $segments);

        foreach (self::roots($usimConfig) as $root) {
            $candidate = $root['namespace'].'\\'.$relativeClass;
            if (self::isInstantiableScreen($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Extract the namespace suffix relative to any registered Screen root
     * (e.g. "Admin\LanguagesManager"), or null if the class belongs to neither root.
     */
    public static function extractRelativeClass(string $screenClass, ?string $appNamespace = null): ?string
    {
        $trimmedClass = ltrim($screenClass, '\\');
        $extraNamespaces = array_map(
            static fn (array $root): string => $root['namespace'],
            self::$additionalRoots,
        );
        $namespaces = array_values(array_unique([
            trim($appNamespace ?? self::resolveAppNamespace(), '\\'),
            ...$extraNamespaces,
            self::PACKAGE_SCREENS_NAMESPACE,
        ]));

        foreach ($namespaces as $ns) {
            if ($ns === '') {
                continue;
            }

            $prefix = $ns.'\\';
            if (str_starts_with($trimmedClass, $prefix)) {
                return substr($trimmedClass, strlen($prefix));
            }
        }

        return null;
    }

    /**
     * Compute the leading-slash route path (e.g. "/admin/languages-manager") for a Screen class.
     */
    public static function resolveRoutePath(string $screenClass, ?string $appNamespace = null): string
    {
        $relative = self::extractRelativeClass($screenClass, $appNamespace);
        if ($relative === null || trim($relative, '\\') === '') {
            return '/';
        }

        $segments = explode('\\', trim($relative, '\\'));
        $urlSegments = array_map(static fn (string $s): string => Str::kebab($s), $segments);

        return '/'.implode('/', $urlSegments);
    }

    /**
     * Deduplicate candidate Screen classes by relative path so application overrides
     * shadow built-in package Screens with the same relative path.
     *
     * @param  list<class-string<Screen>>  $screenClasses
     * @return list<class-string<Screen>>
     */
    public static function deduplicateByRelativePath(array $screenClasses, ?string $appNamespace = null): array
    {
        $seenRelative = [];
        $deduplicated = [];

        foreach ($screenClasses as $screenClass) {
            $relative = self::extractRelativeClass($screenClass, $appNamespace) ?? $screenClass;
            $key = strtolower(ltrim($relative, '\\'));

            if (isset($seenRelative[$key])) {
                continue;
            }

            $seenRelative[$key] = true;
            $deduplicated[] = $screenClass;
        }

        return $deduplicated;
    }

    public static function isPackageScreen(string $screenClass): bool
    {
        return str_starts_with(ltrim($screenClass, '\\'), self::PACKAGE_SCREENS_NAMESPACE.'\\');
    }

    /**
     * @phpstan-assert-if-true class-string<Screen> $className
     */
    public static function isInstantiableScreen(string $className): bool
    {
        if (! class_exists($className)) {
            return false;
        }

        $reflection = new ReflectionClass($className);

        return $reflection->isSubclassOf(Screen::class) && ! $reflection->isAbstract();
    }

    private static function resolveAppNamespace(?UsimConfig $usimConfig = null): string
    {
        if ($usimConfig !== null && trim($usimConfig->screensNamespace, '\\') !== '') {
            return trim($usimConfig->screensNamespace, '\\');
        }

        $raw = config('usim.screens_namespace', 'App\\UI\\Screens');

        return is_string($raw) && trim($raw, '\\') !== '' ? trim($raw, '\\') : 'App\\UI\\Screens';
    }

    private static function resolveAppPath(?UsimConfig $usimConfig = null): string
    {
        if ($usimConfig !== null && trim($usimConfig->screensPath) !== '') {
            return $usimConfig->screensPath;
        }

        $raw = config('usim.screens_path', app_path('UI/Screens'));

        return is_string($raw) && trim($raw) !== '' ? $raw : app_path('UI/Screens');
    }
}
