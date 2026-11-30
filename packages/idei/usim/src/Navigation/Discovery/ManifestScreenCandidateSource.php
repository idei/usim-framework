<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

use Idei\Usim\Contracts\ScreenDiscoveryScannerInterface;
use Idei\Usim\Screen;
use Idei\Usim\Support\UsimConfig;

/**
 * Discovers candidate Screen classes from the cached `usim_screens.php` manifest
 * with a filesystem scanner fallback.
 */
final class ManifestScreenCandidateSource implements ScreenCandidateSourceInterface
{
    public function discover(UsimConfig $usimConfig): array
    {
        $fromManifest = $this->discoverFromManifest($usimConfig);
        if ($fromManifest !== []) {
            return $fromManifest;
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

        $prefix = trim($usimConfig->screensNamespace, '\\').'\\';

        /** @var list<class-string<Screen>> $screens */
        $screens = [];
        foreach (array_keys($manifest) as $class) {
            if (\is_string($class) && $this->isMatchingScreenClass($class, $prefix)) {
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

        return $scanner->scan($usimConfig->screensPath, $usimConfig->screensNamespace);
    }

    private function isMatchingScreenClass(string $class, string $namespacePrefix): bool
    {
        return str_starts_with(ltrim($class, '\\'), $namespacePrefix)
            && class_exists($class)
            && is_subclass_of($class, Screen::class);
    }
}
