<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

use Idei\Usim\Screen;
use Idei\Usim\Support\Config\MenuGroupConfig;
use Idei\Usim\Support\Config\MenuScreenConfig;
use Idei\Usim\Support\Config\NavigationConfig;
use Illuminate\Support\Str;

/**
 * Resolves SVG registry names or emoji icons for Screens and folder groups.
 */
final readonly class MenuIconResolver
{
    /** @var array<string, string> */
    private const array SCREEN_KEYWORD_ICONS = [
        'home' => 'home',
        'user' => 'users',
        'role' => 'shield',
        'permission' => 'shield',
        'translat' => 'message-square',
        'lang' => 'message-square',
        'setting' => 'settings',
        'config' => 'settings',
        'dashboard' => 'layout-grid',
        'catalog' => 'layout-grid',
        'calendar' => 'calendar',
        'schedule' => 'calendar',
        'about' => 'info',
        'info' => 'info',
    ];

    /** @var array<string, string> */
    private const array GROUP_KEYWORD_ICONS = [
        'admin' => 'shield',
        'demo' => 'sparkles',
        'catalog' => 'layout-grid',
        'setting' => 'settings',
    ];

    public function __construct(
        private MenuTextResolver $textResolver = new MenuTextResolver,
    ) {}

    /**
     * @param  class-string<Screen>  $screenClass
     */
    public function resolveForScreen(
        string $screenClass,
        ?MenuScreenConfig $override,
        NavigationConfig $config,
        bool $isHome = false
    ): string {
        if ($override?->icon !== null) {
            return $override->icon;
        }

        $screenIcon = $this->resolveScreenDeclaredIcon($screenClass, $isHome);
        if ($screenIcon !== null) {
            return $screenIcon;
        }

        return $this->matchKeywordIcon(strtolower(class_basename($screenClass)), self::SCREEN_KEYWORD_ICONS)
            ?? $config->defaultScreenIcon;
    }

    public function resolveForGroup(
        string $folderPath,
        ?MenuGroupConfig $override,
        NavigationConfig $config
    ): string {
        if ($override?->icon !== null) {
            return $override->icon;
        }

        $conventionKey = 'screens.menu.groups.'.self::folderSlug($folderPath).'_icon';
        $translatedIcon = $this->textResolver->translateKey($conventionKey);
        if ($translatedIcon !== null) {
            return $translatedIcon;
        }

        $leaf = basename(str_replace('\\', '/', $folderPath));

        return $this->matchKeywordIcon(strtolower($leaf), self::GROUP_KEYWORD_ICONS)
            ?? $config->defaultGroupIcon;
    }

    public static function folderSlug(string $folderPath): string
    {
        $segments = explode('/', NavigationConfig::normalizeFolderPath($folderPath));
        $kebab = array_map(static fn (string $segment): string => Str::kebab($segment), $segments);

        return implode('.', $kebab);
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    private function resolveScreenDeclaredIcon(string $screenClass, bool $isHome): ?string
    {
        $staticIcon = trim((string) ($screenClass::$menuIcon ?? ''));
        if ($staticIcon !== '') {
            return $staticIcon;
        }

        $configured = $this->cleanTranslatedScreenIcon($screenClass);
        if ($configured === null) {
            return $isHome ? 'home' : null;
        }

        return ($isHome && $configured === '🏠') ? 'home' : $configured;
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    private function cleanTranslatedScreenIcon(string $screenClass): ?string
    {
        $configured = trim((string) $screenClass::getMenuIcon());
        if ($configured === '') {
            return null;
        }

        if (str_starts_with($configured, 'screens.') && str_ends_with($configured, '.icon')) {
            return null;
        }

        return $configured;
    }

    /**
     * @param  array<string, string>  $keywordMap
     */
    private function matchKeywordIcon(string $haystack, array $keywordMap): ?string
    {
        foreach ($keywordMap as $keyword => $icon) {
            if (str_contains($haystack, $keyword)) {
                return $icon;
            }
        }

        return null;
    }
}
