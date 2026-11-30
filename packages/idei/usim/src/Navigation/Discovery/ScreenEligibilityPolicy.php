<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

use Idei\Usim\Layout\AbstractLayout;
use Idei\Usim\Screen;
use Idei\Usim\Support\Config\MenuScreenConfig;
use Idei\Usim\Support\Config\NavigationConfig;

/**
 * Evaluates whether a discovered Screen is navigable and accessible for the current user.
 */
final readonly class ScreenEligibilityPolicy
{
    /**
     * @param  class-string<Screen>  $screenClass
     * @param  list<string>  $alreadyRegistered
     */
    public function isEligible(
        string $screenClass,
        NavigationConfig $config,
        string $screensNamespace,
        array $alreadyRegistered = []
    ): bool {
        if (in_array($screenClass, $alreadyRegistered, true)) {
            return false;
        }

        if (! $this->isNavigableScreen($screenClass)) {
            return false;
        }

        $override = $config->screenFor($screenClass, $screensNamespace);
        if ($override !== null && ! $override->visible) {
            return false;
        }

        if ($this->isExcludedByConfig($screenClass, $override, $config, $screensNamespace)) {
            return false;
        }

        return $this->allowsCurrentUser($screenClass);
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    private function isNavigableScreen(string $screenClass): bool
    {
        if (is_subclass_of($screenClass, AbstractLayout::class)) {
            return false;
        }

        if ($screenClass::$layout === null) {
            return false;
        }

        return $screenClass::shouldShowInMenu();
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    private function isExcludedByConfig(
        string $screenClass,
        ?MenuScreenConfig $override,
        NavigationConfig $config,
        string $screensNamespace
    ): bool {
        if ($override === null && $config->isScreenExcluded(class_basename($screenClass))) {
            return true;
        }

        if ($override !== null && $override->hasGroupOverride) {
            return false;
        }

        return $this->hasExcludedFolderSegment($screenClass, $config, $screensNamespace);
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    private function hasExcludedFolderSegment(
        string $screenClass,
        NavigationConfig $config,
        string $screensNamespace
    ): bool {
        $relative = NavigationConfig::extractRelativePath($screenClass, $screensNamespace);
        $segments = explode('/', $relative);
        $folderSegments = array_slice($segments, 0, max(0, \count($segments) - 1));

        foreach ($folderSegments as $segment) {
            if ($config->isFolderExcluded($segment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    private function allowsCurrentUser(string $screenClass): bool
    {
        try {
            $access = $screenClass::checkAccess();

            return ($access['allowed'] ?? false) === true;
        } catch (\Throwable) {
            return false;
        }
    }
}
