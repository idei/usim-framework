<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

use Idei\Usim\Screen;
use Idei\Usim\Support\Config\MenuScreenConfig;
use Idei\Usim\Support\Config\NavigationConfig;
use Illuminate\Support\Str;

/**
 * Resolves display metadata, icon, ordering, modal behavior, and target group for a Screen.
 */
final readonly class ScreenMenuMetaResolver
{
    public function __construct(
        private MenuTextResolver $textResolver = new MenuTextResolver,
        private MenuIconResolver $iconResolver = new MenuIconResolver,
    ) {}

    /**
     * @param  class-string<Screen>  $screenClass
     */
    public function resolve(
        string $screenClass,
        NavigationConfig $config,
        string $screensNamespace
    ): DiscoveredScreenItem {
        $override = $config->screenFor($screenClass, $screensNamespace);
        $isHome = $screenClass === trim($screensNamespace, '\\').'\\Home';

        return new DiscoveredScreenItem(
            screenClass: $screenClass,
            label: $this->resolveLabel($screenClass, $override),
            icon: $this->iconResolver->resolveForScreen($screenClass, $override, $config, $isHome),
            order: $this->resolveOrder($screenClass, $override, $isHome),
            modal: $override !== null && $override->modal,
            groupPath: $this->resolveGroupPath($screenClass, $override, $config, $screensNamespace),
        );
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    private function resolveLabel(string $screenClass, ?MenuScreenConfig $override): string
    {
        $fallback = Str::headline(class_basename($screenClass));

        if ($override !== null && $override->label !== null) {
            return $this->textResolver->resolveLabel($override->label, '', $fallback);
        }

        $declared = trim($screenClass::getMenuLabel());
        $isUntranslatedKey = str_starts_with($declared, 'screens.') && str_ends_with($declared, '.menu_title');

        if ($declared === '' || $isUntranslatedKey) {
            return $fallback;
        }

        return $declared;
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    private function resolveOrder(string $screenClass, ?MenuScreenConfig $override, bool $isHome): int
    {
        if ($override?->order !== null) {
            return $override->order;
        }

        $screenOrder = $screenClass::getMenuOrder();
        if ($screenOrder !== null) {
            return $screenOrder;
        }

        return $isHome ? 0 : NavigationConfig::DEFAULT_ORDER;
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    private function resolveGroupPath(
        string $screenClass,
        ?MenuScreenConfig $override,
        NavigationConfig $config,
        string $screensNamespace
    ): ?string {
        if ($override !== null && $override->hasGroupOverride) {
            return $override->group;
        }

        $relative = NavigationConfig::extractRelativePath($screenClass, $screensNamespace);
        $segments = explode('/', $relative);
        if (\count($segments) <= 1) {
            return null;
        }

        $folderSegments = array_slice($segments, 0, min(\count($segments) - 1, $config->maxDepth));

        return implode('/', $folderSegments);
    }
}
