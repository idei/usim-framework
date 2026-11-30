<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

use Idei\Usim\Support\Config\MenuGroupConfig;
use Idei\Usim\Support\Config\NavigationConfig;
use Idei\Usim\Support\Config\NavigationDiscoveryMode;
use Illuminate\Support\Str;

/**
 * Resolves enablement, translated label, icon, ordering, and layout options for a folder group.
 */
final readonly class MenuGroupResolver
{
    public function __construct(
        private MenuTextResolver $textResolver = new MenuTextResolver,
        private MenuIconResolver $iconResolver = new MenuIconResolver,
    ) {}

    public function isFolderEnabled(string $folderPath, NavigationConfig $config): bool
    {
        $groupConfig = $config->groupFor($folderPath);

        if ($groupConfig !== null && ! $groupConfig->enabled) {
            return false;
        }

        if ($config->discoveryMode === NavigationDiscoveryMode::ONLY) {
            return $groupConfig !== null;
        }

        return true;
    }

    /**
     * @return array{
     *     key: string,
     *     label: string,
     *     icon: string,
     *     order: int,
     *     flatten: bool,
     *     collapse_single: bool,
     *     items_order: list<string>,
     * }
     */
    public function resolve(string $folderPath, NavigationConfig $config): array
    {
        $normalized = NavigationConfig::normalizeFolderPath($folderPath);
        $groupConfig = $config->groupFor($normalized);

        return [
            'key' => MenuIconResolver::folderSlug($normalized),
            'label' => $this->resolveLabel($normalized, $groupConfig),
            'icon' => $this->iconResolver->resolveForGroup($normalized, $groupConfig, $config),
            'order' => $groupConfig !== null ? $groupConfig->order : NavigationConfig::DEFAULT_ORDER,
            'flatten' => $groupConfig !== null ? $groupConfig->flatten : false,
            'collapse_single' => ($groupConfig !== null && $groupConfig->collapseSingle !== null)
                ? $groupConfig->collapseSingle
                : $config->collapseSingleItem,
            'items_order' => $groupConfig !== null ? $groupConfig->itemsOrder : [],
        ];
    }

    private function resolveLabel(string $folderPath, ?MenuGroupConfig $groupConfig): string
    {
        $leaf = basename($folderPath);
        $conventionKey = 'screens.menu.groups.'.MenuIconResolver::folderSlug($folderPath);

        return $this->textResolver->resolveLabel(
            $groupConfig?->label,
            $conventionKey,
            Str::headline($leaf)
        );
    }
}
