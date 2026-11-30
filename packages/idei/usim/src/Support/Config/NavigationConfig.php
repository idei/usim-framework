<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

/**
 * Typed configuration for USIM's permission-aware navigation auto-discovery.
 */
final readonly class NavigationConfig
{
    public const int DEFAULT_ORDER = 500;

    /** @var list<string> */
    public const array DEFAULT_EXCLUDE_FOLDERS = [
        'Auth',
        'Device',
        'Testing',
        'Concerns',
        'Modals',
    ];

    /** @var list<string> */
    public const array DEFAULT_EXCLUDE_SCREENS = [
        'Menu',
        'MenuStub',
        'HomeStub',
        'SidebarMenu',
        'SidebarSubmenuPanel',
        'StatusBar',
        'ConfirmDialog',
    ];

    /** @var list<string> */
    public const array DEFAULT_EXCLUDE_SUFFIXES = [
        'Dialog',
        'Modal',
        'Inspector',
        'Stub',
    ];

    /**
     * @param  list<string>  $excludeFolders
     * @param  list<string>  $excludeScreens
     * @param  list<string>  $excludeSuffixes
     * @param  array<string, MenuGroupConfig>  $groups
     * @param  array<string, MenuScreenConfig>  $screens
     */
    public function __construct(
        public NavigationDiscoveryMode $discoveryMode = NavigationDiscoveryMode::AUTO,
        public bool $collapseSingleItem = false,
        public int $maxDepth = 1,
        public string $defaultScreenIcon = 'file',
        public string $defaultGroupIcon = 'folder',
        public array $excludeFolders = self::DEFAULT_EXCLUDE_FOLDERS,
        public array $excludeScreens = self::DEFAULT_EXCLUDE_SCREENS,
        public array $excludeSuffixes = self::DEFAULT_EXCLUDE_SUFFIXES,
        public array $groups = [],
        public array $screens = [],
    ) {}

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reader = new ConfigReader($data);

        return new self(
            discoveryMode: NavigationDiscoveryMode::fromMixed($data['discovery_mode'] ?? null),
            collapseSingleItem: $reader->bool('collapse_single_item', false),
            maxDepth: max(1, $reader->int('max_depth', 1)),
            defaultScreenIcon: $reader->nonEmptyString('default_screen_icon') ?? 'file',
            defaultGroupIcon: $reader->nonEmptyString('default_group_icon') ?? 'folder',
            excludeFolders: $reader->hasKey('exclude_folders')
                ? $reader->stringList('exclude_folders')
                : self::DEFAULT_EXCLUDE_FOLDERS,
            excludeScreens: $reader->hasKey('exclude_screens')
                ? $reader->stringList('exclude_screens')
                : self::DEFAULT_EXCLUDE_SCREENS,
            excludeSuffixes: $reader->hasKey('exclude_suffixes')
                ? $reader->stringList('exclude_suffixes')
                : self::DEFAULT_EXCLUDE_SUFFIXES,
            groups: self::parseGroups($reader->array('groups')),
            screens: self::parseScreens($reader->array('screens')),
        );
    }

    public static function normalizeFolderPath(string $folder): string
    {
        $normalized = str_replace('\\', '/', trim($folder));
        $segments = array_filter(explode('/', $normalized), static fn (string $s): bool => trim($s) !== '');

        return implode('/', array_map('trim', $segments));
    }

    public function groupFor(string $folder): ?MenuGroupConfig
    {
        $target = strtolower(self::normalizeFolderPath($folder));

        return $this->groups[$target] ?? null;
    }

    public function screenFor(string $screenClass, string $screensNamespace): ?MenuScreenConfig
    {
        $fqcnKey = strtolower(ltrim($screenClass, '\\'));
        if (isset($this->screens[$fqcnKey])) {
            return $this->screens[$fqcnKey];
        }

        $relative = self::extractRelativePath($screenClass, $screensNamespace);
        $relativeKey = strtolower($relative);

        return $this->screens[$relativeKey] ?? null;
    }

    public function isFolderExcluded(string $segment): bool
    {
        $lower = strtolower($segment);

        foreach ($this->excludeFolders as $excluded) {
            if (strtolower($excluded) === $lower) {
                return true;
            }
        }

        return false;
    }

    public function isScreenExcluded(string $baseName): bool
    {
        if (in_array($baseName, $this->excludeScreens, true)) {
            return true;
        }

        foreach ($this->excludeSuffixes as $suffix) {
            if (str_ends_with($baseName, $suffix)) {
                return true;
            }
        }

        return false;
    }

    public static function extractRelativePath(string $screenClass, string $screensNamespace): string
    {
        $trimmedClass = ltrim($screenClass, '\\');
        $prefix = trim($screensNamespace, '\\').'\\';

        $relative = str_starts_with($trimmedClass, $prefix)
            ? substr($trimmedClass, strlen($prefix))
            : class_basename($trimmedClass);

        return str_replace('\\', '/', $relative);
    }

    /**
     * @param  array<mixed, mixed>  $rawGroups
     * @return array<string, MenuGroupConfig>
     */
    private static function parseGroups(array $rawGroups): array
    {
        $parsed = [];

        foreach ($rawGroups as $folder => $entry) {
            if (! \is_string($folder) || ! \is_array($entry)) {
                continue;
            }

            $normalized = self::normalizeFolderPath($folder);
            if ($normalized !== '') {
                $parsed[strtolower($normalized)] = MenuGroupConfig::fromArray($normalized, $entry);
            }
        }

        return $parsed;
    }

    /**
     * @param  array<mixed, mixed>  $rawScreens
     * @return array<string, MenuScreenConfig>
     */
    private static function parseScreens(array $rawScreens): array
    {
        $parsed = [];

        foreach ($rawScreens as $screen => $entry) {
            if (! \is_string($screen) || ! \is_array($entry)) {
                continue;
            }

            $key = strtolower(trim($screen, '\\/'));
            if ($key !== '') {
                $parsed[$key] = MenuScreenConfig::fromArray($screen, $entry);
            }
        }

        return $parsed;
    }
}
