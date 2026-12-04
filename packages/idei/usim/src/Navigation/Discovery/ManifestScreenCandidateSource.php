<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

use Idei\Usim\Contracts\ScreenDiscoveryScannerInterface;
use Idei\Usim\Screen;
use Idei\Usim\Support\ScreenRootRegistry;
use Idei\Usim\Support\UsimConfig;

/**
 * Discovers candidate Screen classes from the cached `usim_screens.php` manifest
 * merged with enabled built-in package Screens (application overrides taking precedence),
 * with a filesystem scanner fallback when no manifest exists.
 */
final class ManifestScreenCandidateSource implements ScreenCandidateSourceInterface
{
    public function discover(UsimConfig $usimConfig): array
    {
        $fromManifest = $this->discoverFromManifest($usimConfig);
        if ($fromManifest !== []) {
            $merged = array_merge($fromManifest, $this->discoverPackageScreens());

            return ScreenRootRegistry::deduplicateByRelativePath($merged, $usimConfig->screensNamespace);
        }

        return $this->discoverFromScanner($usimConfig);
    }

    /**
     * @return list<class-string<Screen>>
     */
    private function discoverFromManifest(UsimConfig $usimConfig): array
    {
        $manifest = $this->readManifest();
        if ($manifest === []) {
            return [];
        }

        $prefixes = [trim($usimConfig->screensNamespace, '\\').'\\'];
        if (ScreenRootRegistry::packageScreensEnabled()) {
            $prefixes[] = ScreenRootRegistry::PACKAGE_SCREENS_NAMESPACE.'\\';
        }

        /** @var list<class-string<Screen>> $screens */
        $screens = [];
        foreach (array_keys($manifest) as $class) {
            if (\is_string($class) && $this->isMatchingScreenClass($class, $prefixes)) {
                /** @var class-string<Screen> $class */
                $screens[] = $class;
            }
        }

        return $screens;
    }

    /**
     * @return array<mixed, mixed>
     */
    private function readManifest(): array
    {
        $manifestPath = app()->bootstrapPath('cache/usim_screens.php');
        if (! is_file($manifestPath)) {
            return [];
        }

        $manifest = require $manifestPath;

        return \is_array($manifest) ? $manifest : [];
    }

    /**
     * @return list<class-string<Screen>>
     */
    private function discoverFromScanner(UsimConfig $usimConfig): array
    {
        if (! app()->bound(ScreenDiscoveryScannerInterface::class)) {
            return [];
        }

        /** @var ScreenDiscoveryScannerInterface $scanner */
        $scanner = app(ScreenDiscoveryScannerInterface::class);
        $appScreens = $scanner->scan($usimConfig->screensPath, $usimConfig->screensNamespace);
        $merged = array_merge($appScreens, $this->discoverPackageScreens());

        return ScreenRootRegistry::deduplicateByRelativePath($merged, $usimConfig->screensNamespace);
    }

    /**
     * @return list<class-string<Screen>>
     */
    private function discoverPackageScreens(): array
    {
        if (! ScreenRootRegistry::packageScreensEnabled() || ! app()->bound(ScreenDiscoveryScannerInterface::class)) {
            return [];
        }

        /** @var ScreenDiscoveryScannerInterface $scanner */
        $scanner = app(ScreenDiscoveryScannerInterface::class);

        return $scanner->scan(
            ScreenRootRegistry::packageScreensPath(),
            ScreenRootRegistry::PACKAGE_SCREENS_NAMESPACE
        );
    }

    /**
     * @param  list<string>  $namespacePrefixes
     */
    private function isMatchingScreenClass(string $class, array $namespacePrefixes): bool
    {
        $trimmed = ltrim($class, '\\');
        $matchesAny = false;

        foreach ($namespacePrefixes as $prefix) {
            if (str_starts_with($trimmed, $prefix)) {
                $matchesAny = true;
                break;
            }
        }

        return $matchesAny
            && class_exists($class)
            && is_subclass_of($class, Screen::class);
    }
}
