<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Idei\Usim\Components\Card;
use Idei\Usim\Components\ItemCard;
use Idei\Usim\Components\Label;
use Idei\Usim\Console\Commands\Support\Fields\FieldInsertionPosition;
use Idei\Usim\Contracts\UsimTranslatorInterface;
use Idei\Usim\Persistence\Support\PhpArrayFileExporter;
use Idei\Usim\Support\LayoutLoader\ComponentSlotResolver;
use Idei\Usim\Support\LayoutLoader\ElementPropertyApplier;
use Idei\Usim\Support\LayoutLoader\TranslationAutoHydrator;
use Idei\Usim\Support\Translation\TranslationResolver;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Finder\Finder;

/**
 * Reads, indexes, validates, and drafts declarative i18n translations directly from
 * Laravel `lang/{locale}/` PHP files (never registering missing keys in the DB).
 */
final class DesignTranslationCatalog
{
    private const MAX_SCANNED_PHP_FILES = 2000;

    /** @var array<string, list<string>>|null */
    private ?array $usageIndex = null;

    /** @var list<string>|null */
    private ?array $resolvedLocales = null;

    /**
     * @param  list<string>|null  $locales
     */
    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly ?string $langPath = null,
        private readonly ?array $locales = null,
    ) {}

    public function langPath(): string
    {
        return rtrim($this->langPath ?? lang_path(), '/\\');
    }

    /**
     * @return list<string>
     */
    public function locales(): array
    {
        if ($this->resolvedLocales !== null) {
            return $this->resolvedLocales;
        }

        if ($this->locales !== null && $this->locales !== []) {
            $list = [];
            foreach ($this->locales as $loc) {
                $trimmed = trim($loc);
                if ($trimmed !== '' && ! in_array($trimmed, $list, true)) {
                    $list[] = $trimmed;
                }
            }
            if ($list !== []) {
                return $this->resolvedLocales = $list;
            }
        }

        $active = [];
        try {
            $config = app(UsimConfig::class);
            foreach ($config->i18n->languages as $lang) {
                if ($lang->active && trim($lang->code) !== '' && ! in_array($lang->code, $active, true)) {
                    $active[] = $lang->code;
                }
            }
        } catch (\Throwable) {
            // Fall through to app locale
        }

        if ($active === []) {
            $fallback = app()->getLocale();
            $active = [is_string($fallback) && $fallback !== '' ? $fallback : 'en'];
        }

        return $this->resolvedLocales = $active;
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function localeOptions(): array
    {
        $namesByCode = [];
        try {
            $config = app(UsimConfig::class);
            foreach ($config->i18n->languages as $lang) {
                $namesByCode[$lang->code] = $lang->nativeName !== '' ? $lang->nativeName : $lang->name;
            }
        } catch (\Throwable) {
            // Fallback to uppercase codes
        }

        $options = [];
        foreach ($this->locales() as $code) {
            $options[] = [
                'code' => $code,
                'name' => $namesByCode[$code] ?? strtoupper($code),
            ];
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public function translatableProps(): array
    {
        return ElementPropertyApplier::TRANSLATABLE_TEXT_PROPERTIES;
    }

    public function screenPrefix(string $screenClass): ?string
    {
        return TranslationResolver::resolveClassPrefix($screenClass);
    }

    public function fullKeyFor(mixed $value, string $screenClass): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 't:')) {
            $raw = trim(substr($trimmed, 2));
            if ($raw === '') {
                return null;
            }

            $resolved = str_starts_with($raw, '.')
                ? TranslationResolver::resolveKey($raw, $screenClass)
                : $raw;

            return str_contains($resolved, '.') ? $resolved : null;
        }

        if (preg_match('/^\.[a-zA-Z_][a-zA-Z0-9_.-]*$/', $trimmed) === 1) {
            $resolved = TranslationResolver::resolveKey($trimmed, $screenClass);

            return str_contains($resolved, '.') ? $resolved : null;
        }

        return null;
    }

    /**
     * Resolve the target PHP lang file and inner dot key for a full translation key.
     *
     * @return array{path: string, relative_path: string, inner: string}
     */
    public function resolveTarget(string $fullKey, string $locale, ?string $screenClass = null): array
    {
        $segments = array_values(array_filter(explode('.', trim($fullKey)), static fn (string $s): bool => $s !== ''));
        if (count($segments) < 2) {
            throw new InvalidArgumentException("Translation key '{$fullKey}' must contain at least two dot-separated segments.");
        }

        $langBase = $this->langPath();
        $localeDir = "{$langBase}/{$locale}";

        // Deepest existing PHP file wins (mirrors Laravel/USIM candidate resolution).
        for ($i = count($segments) - 1; $i >= 1; $i--) {
            $relFile = implode('/', array_slice($segments, 0, $i)).'.php';
            $candidate = "{$localeDir}/{$relFile}";
            if ($this->filesystem->exists($candidate)) {
                $inner = implode('.', array_slice($segments, $i));

                return [
                    'path' => $candidate,
                    'relative_path' => $this->toRelativePath($candidate),
                    'inner' => $inner,
                ];
            }
        }

        // No existing file matched: prefer the Screen's own file when key belongs to its prefix.
        if ($screenClass !== null) {
            $prefix = $this->screenPrefix($screenClass);
            if ($prefix !== null && $prefix !== '' && str_starts_with($fullKey, $prefix.'.')) {
                $prefixFile = str_replace('.', '/', $prefix).'.php';
                $path = "{$localeDir}/{$prefixFile}";
                $inner = substr($fullKey, strlen($prefix) + 1);

                return [
                    'path' => $path,
                    'relative_path' => $this->toRelativePath($path),
                    'inner' => $inner,
                ];
            }
        }

        $fallbackPath = "{$localeDir}/{$segments[0]}.php";
        $fallbackInner = implode('.', array_slice($segments, 1));

        return [
            'path' => $fallbackPath,
            'relative_path' => $this->toRelativePath($fallbackPath),
            'inner' => $fallbackInner,
        ];
    }

    /**
     * Read all active locale values for a key directly from `lang/` files (no DB fallback).
     *
     * @return array{
     *     full_key: string,
     *     values: array<string, ?string>,
     *     files: array<string, string>,
     *     missing: list<string>
     * }
     */
    public function lookup(string $fullKey, ?string $screenClass = null): array
    {
        $values = [];
        $files = [];
        $missing = [];

        foreach ($this->locales() as $locale) {
            $target = $this->resolveTarget($fullKey, $locale, $screenClass);
            $files[$locale] = $target['relative_path'];

            $val = null;
            if ($this->filesystem->exists($target['path'])) {
                $data = PhpArrayFileExporter::load($target['path'], fresh: true);
                $raw = Arr::get($data, $target['inner']);
                if (is_string($raw)) {
                    $val = $raw;
                }
            }

            if ($val === null || $val === '') {
                $val = $this->lookupVendorValue($fullKey, $locale) ?? $val;
            }

            $values[$locale] = $val;
            if ($val === null || $val === '') {
                $missing[] = $locale;
            }
        }

        return [
            'full_key' => $fullKey,
            'values' => $values,
            'files' => $files,
            'missing' => $missing,
        ];
    }

    private function lookupVendorValue(string $fullKey, string $locale): ?string
    {
        $segments = array_values(array_filter(explode('.', trim($fullKey)), static fn (string $s): bool => $s !== ''));
        if (count($segments) < 2) {
            return null;
        }

        $vendorLocaleDir = dirname(__DIR__, 2).'/lang/'.$locale;
        for ($i = count($segments) - 1; $i >= 1; $i--) {
            $relFile = implode('/', array_slice($segments, 0, $i)).'.php';
            $candidate = "{$vendorLocaleDir}/{$relFile}";
            if (! $this->filesystem->exists($candidate)) {
                continue;
            }
            $data = PhpArrayFileExporter::load($candidate, fresh: true);
            $inner = implode('.', array_slice($segments, $i));
            $raw = Arr::get($data, $inner);
            if (is_string($raw)) {
                return $raw;
            }
        }

        return null;
    }

    /**
     * Determine whether an AST enables convention-based `i18n: auto` hydration.
     *
     * @param  array<string, mixed>  $ast
     */
    public function isAutoI18n(array $ast): bool
    {
        $i18n = $ast['i18n'] ?? null;

        return $i18n === 'auto' || $i18n === true;
    }

    /**
     * Resolve convention-based translation keys (`i18n: auto`) for AST nodes whose
     * translatable properties are omitted or empty in YAML.
     *
     * @param  array<string, mixed>  $ast
     * @return array<string, array<string, string>>
     */
    public function autoKeysForAst(array $ast, string $screenClass): array
    {
        if (! $this->isAutoI18n($ast)) {
            return [];
        }

        $prefix = $this->screenPrefix($screenClass);
        if ($prefix === null || $prefix === '') {
            return [];
        }

        $tree = $this->loadScreenTree($screenClass);
        if ($tree === []) {
            return [];
        }

        $hydrator = new TranslationAutoHydrator;
        $normalizer = new LayoutAstNormalizer;
        $translatable = $this->translatableProps();
        $autoKeys = [];

        foreach ($normalizer->flattenNodes($ast) as $node) {
            if ($node['is_container']) {
                continue;
            }

            $componentClass = $this->resolveNodeComponentClass($node);
            foreach ($translatable as $prop) {
                $raw = $node['props'][$prop] ?? null;
                if (is_string($raw) && trim($raw) !== '') {
                    continue;
                }

                $relPath = $hydrator->resolveMatchingRelativePath($tree, $node['name'], $componentClass, $prop);
                if ($relPath !== null) {
                    $autoKeys[$node['name']][$prop] = "{$prefix}.{$relPath}";
                }
            }
        }

        return $autoKeys;
    }

    /**
     * Collect all translation entries referenced by translatable props (explicit or `i18n: auto`) in an AST.
     *
     * @param  array<string, mixed>  $ast
     * @return array<string, array{
     *     full_key: string,
     *     relative: string,
     *     values: array<string, ?string>,
     *     files: array<string, string>,
     *     missing: list<string>,
     *     usage: array{count: int, files: list<string>}
     * }>
     */
    public function entriesForAst(array $ast, string $screenClass): array
    {
        $normalizer = new LayoutAstNormalizer;
        $translatable = $this->translatableProps();
        $entries = [];

        foreach ($normalizer->flattenNodes($ast) as $node) {
            foreach ($translatable as $prop) {
                $raw = $node['props'][$prop] ?? null;
                $fullKey = $this->fullKeyFor($raw, $screenClass);
                if ($fullKey === null || isset($entries[$fullKey])) {
                    continue;
                }

                $looked = $this->lookup($fullKey, $screenClass);
                $entries[$fullKey] = [
                    'full_key' => $fullKey,
                    'relative' => is_string($raw) ? trim($raw) : $fullKey,
                    'values' => $looked['values'],
                    'files' => $looked['files'],
                    'missing' => $looked['missing'],
                    'usage' => $this->usage($fullKey),
                ];
            }
        }

        $prefix = $this->screenPrefix($screenClass);
        foreach ($this->autoKeysForAst($ast, $screenClass) as $propMap) {
            foreach ($propMap as $fullKey) {
                if (isset($entries[$fullKey])) {
                    continue;
                }

                $relative = $prefix !== null && $prefix !== '' && str_starts_with($fullKey, $prefix.'.')
                    ? '.'.substr($fullKey, strlen($prefix) + 1)
                    : $fullKey;

                $looked = $this->lookup($fullKey, $screenClass);
                $entries[$fullKey] = [
                    'full_key' => $fullKey,
                    'relative' => $relative,
                    'values' => $looked['values'],
                    'files' => $looked['files'],
                    'missing' => $looked['missing'],
                    'usage' => $this->usage($fullKey),
                ];
            }
        }

        return $entries;
    }

    /**
     * Load a Screen's merged translation dictionary strictly from PHP lang files
     * (vendor fallback + app overrides, across all active locales, zero DB access).
     *
     * @return array<string, mixed>
     */
    private function loadScreenTree(string $screenClass): array
    {
        $prefix = $this->screenPrefix($screenClass);
        if ($prefix === null || $prefix === '') {
            return [];
        }

        $segments = array_values(array_filter(explode('.', trim($prefix)), static fn (string $s): bool => $s !== ''));
        if ($segments === []) {
            return [];
        }

        $vendorLangBase = dirname(__DIR__, 2).'/lang';
        $appLangBase = $this->langPath();
        /** @var array<string, mixed> $merged */
        $merged = [];

        foreach ([$vendorLangBase, $appLangBase] as $baseDir) {
            foreach ($this->locales() as $locale) {
                $localeDir = "{$baseDir}/{$locale}";
                if (! $this->filesystem->isDirectory($localeDir)) {
                    continue;
                }

                $segmentCount = count($segments);
                for ($i = 1; $i <= $segmentCount; $i++) {
                    $relFile = implode('/', array_slice($segments, 0, $i)).'.php';
                    $candidate = "{$localeDir}/{$relFile}";
                    if (! $this->filesystem->exists($candidate)) {
                        continue;
                    }

                    $data = PhpArrayFileExporter::load($candidate, fresh: true);
                    $remaining = array_slice($segments, $i);
                    $subtree = $remaining === [] ? $data : Arr::get($data, implode('.', $remaining));
                    if (is_array($subtree) && $subtree !== []) {
                        /** @var array<string, mixed> $typedSubtree */
                        $typedSubtree = $subtree;
                        $merged = array_replace_recursive($merged, $typedSubtree);
                    }
                }
            }
        }

        return $merged;
    }

    /**
     * @param  array{name: string, type: string, is_container: bool, props: array<string, mixed>, slot: string}  $node
     */
    private function resolveNodeComponentClass(array $node): ?string
    {
        $type = $node['type'];
        $extra = match ($type) {
            'label' => Label::class,
            'item_card' => ItemCard::class,
            'card' => Card::class,
            default => null,
        };
        if ($extra !== null) {
            return $extra;
        }

        $paletteClass = (new DesignComponentPalette)->componentClassForType($type);
        if ($paletteClass !== null) {
            return $paletteClass;
        }

        return (new ComponentSlotResolver)->resolveComponentClassForSlot($node['name'], $node['props']);
    }

    /**
     * @return array<string, list<string>>
     */
    public function buildUsageIndex(): array
    {
        if ($this->usageIndex !== null) {
            return $this->usageIndex;
        }

        /** @var array<string, list<string>> $index */
        $index = [];
        $translatable = $this->translatableProps();
        $normalizer = new LayoutAstNormalizer;

        try {
            $catalog = new DesignScreenCatalog($this->filesystem);
            foreach ($catalog->listScreens(includeVendor: false) as $screen) {
                if (! $this->filesystem->exists($screen['layout_path'])) {
                    continue;
                }
                $relPath = $this->toRelativePath($screen['layout_path']);
                try {
                    $ast = $normalizer->parseYamlToAst($this->filesystem->get($screen['layout_path']));
                } catch (\Throwable) {
                    continue;
                }

                foreach ($normalizer->flattenNodes($ast) as $node) {
                    foreach ($translatable as $prop) {
                        $fullKey = $this->fullKeyFor($node['props'][$prop] ?? null, $screen['screen_class']);
                        if ($fullKey !== null) {
                            $this->recordUsage($index, $fullKey, $relPath);
                        }
                    }
                }

                foreach ($this->autoKeysForAst($ast, $screen['screen_class']) as $propMap) {
                    foreach ($propMap as $autoFullKey) {
                        $this->recordUsage($index, $autoFullKey, $relPath);
                    }
                }
            }
        } catch (\Throwable) {
            // Skip layout scan in isolated unit tests
        }

        try {
            $appDir = app_path();
            if ($this->filesystem->isDirectory($appDir)) {
                $finder = (new Finder)->files()->in($appDir)->name('*.php');
                $scanned = 0;
                foreach ($finder as $file) {
                    if ($scanned >= self::MAX_SCANNED_PHP_FILES) {
                        break;
                    }
                    $scanned++;
                    $realPath = $file->getRealPath();
                    if (! is_string($realPath)) {
                        continue;
                    }
                    $content = $this->filesystem->get($realPath);
                    if (preg_match_all('/[\'"]([a-z0-9_]+(?:\.[a-z0-9_]+)+)[\'"]/i', $content, $matches) > 0) {
                        $relPhp = $this->toRelativePath($realPath);
                        foreach ($matches[1] as $candidateKey) {
                            $this->recordUsage($index, $candidateKey, $relPhp);
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Skip app scan in isolated unit tests
        }

        return $this->usageIndex = $index;
    }

    /**
     * @return array{count: int, files: list<string>}
     */
    public function usage(string $fullKey): array
    {
        $index = $this->buildUsageIndex();
        $files = $index[$fullKey] ?? [];

        return [
            'count' => count($files),
            'files' => $files,
        ];
    }

    /**
     * Suggest a conflict-free relative translation key (`.{base}.{prop}` or suffixed `_2`..`_50`).
     *
     * @return array{relative: string, full_key: string}
     */
    public function suggestKey(string $screenClass, string $component, string $prop, string $text): array
    {
        $prefix = $this->screenPrefix($screenClass);
        if ($prefix === null || $prefix === '') {
            throw new InvalidArgumentException("Cannot determine translation prefix for '{$screenClass}'.");
        }

        $stripped = FieldInsertionPosition::stripComponentPrefix($component);
        if (str_starts_with($stripped, 'btn_')) {
            $stripped = substr($stripped, 4);
        }
        $base = Str::snake($stripped);
        if ($base === '') {
            $base = Str::snake($component);
        }
        $cleanProp = Str::snake($prop);

        $candidateTemplates = [
            ".{$base}.{$cleanProp}",
            ".{$base}_{$cleanProp}",
        ];

        foreach ($candidateTemplates as $template) {
            for ($attempt = 1; $attempt <= 50; $attempt++) {
                $suffix = $attempt === 1 ? '' : "_{$attempt}";
                $relative = "{$template}{$suffix}";
                $fullKey = "{$prefix}{$relative}";

                if ($this->isKeyAvailable($fullKey, $text, $screenClass)) {
                    return [
                        'relative' => $relative,
                        'full_key' => $fullKey,
                    ];
                }
            }
        }

        throw new InvalidArgumentException("Could not find a free translation key for '{$component}.{$prop}'.");
    }

    /**
     * Return a copy of `$ast` with translatable props replaced by draft literals for preview only.
     *
     * @param  array<string, mixed>  $ast
     * @param  array<string, array<string, string>>  $drafts
     * @return array<string, mixed>
     */
    public function applyDraftTexts(array $ast, string $screenClass, array $drafts, string $locale): array
    {
        if ($drafts === []) {
            return $ast;
        }

        $copy = $ast;
        $translatable = $this->translatableProps();
        $autoKeys = $this->isAutoI18n($ast) ? $this->autoKeysForAst($ast, $screenClass) : [];

        if (isset($copy['root']) && is_array($copy['root'])) {
            $copy['root'] = $this->applyDraftsToNode($copy['root'], $screenClass, $drafts, $locale, $translatable, $autoKeys);
        }

        if (isset($copy['slots']) && is_array($copy['slots'])) {
            foreach ($copy['slots'] as $slotName => $slotData) {
                if (is_array($slotData) && isset($slotData['node']) && is_array($slotData['node'])) {
                    $slotData['node'] = $this->applyDraftsToNode($slotData['node'], $screenClass, $drafts, $locale, $translatable, $autoKeys);
                    $copy['slots'][$slotName] = $slotData;
                }
            }
        }

        return $copy;
    }

    /**
     * Temporarily switch the active USIM translator locale for preview compilation.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function withLocale(string $locale, callable $callback): mixed
    {
        if (! app()->bound(UsimTranslatorInterface::class)) {
            return $callback();
        }

        $translator = app(UsimTranslatorInterface::class);
        $previous = $translator->getLocale();
        $translator->setLocale($locale);

        try {
            return $callback();
        } finally {
            $translator->setLocale($previous);
        }
    }

    /**
     * Check placeholder (`:name`) and plural (`|`) consistency across locales for drafted keys.
     *
     * @param  array<string, array<string, string>>  $drafts
     * @return list<string>
     */
    public function translationWarnings(array $drafts, ?string $screenClass = null): array
    {
        $warnings = [];
        $locales = $this->locales();

        foreach ($drafts as $fullKey => $draftByLocale) {
            if (! is_string($fullKey) || ! str_contains($fullKey, '.')) {
                continue;
            }

            $existing = $this->lookup($fullKey, $screenClass)['values'];
            $placeholderMap = [];
            $pluralCounts = [];

            foreach ($locales as $locale) {
                $effective = array_key_exists($locale, $draftByLocale)
                    ? $draftByLocale[$locale]
                    : ($existing[$locale] ?? null);

                if (! is_string($effective) || $effective === '') {
                    continue;
                }

                $placeholders = $this->extractPlaceholders($effective);
                $placeholderMap[$locale] = $placeholders;
                $pluralCounts[$locale] = substr_count($effective, '|') + 1;
            }

            if (count($placeholderMap) > 1) {
                $uniqueSets = array_unique(array_map(static fn (array $set): string => implode(',', $set), $placeholderMap));
                if (count($uniqueSets) > 1) {
                    $details = [];
                    foreach ($placeholderMap as $loc => $set) {
                        $details[] = $loc.': '.($set !== [] ? implode(' ', $set) : '—');
                    }
                    $warnings[] = "{$fullKey}: placeholders differ (".implode('; ', $details).')';
                }
            }

            if (count($pluralCounts) > 1 && count(array_unique($pluralCounts)) > 1) {
                $details = [];
                foreach ($pluralCounts as $loc => $count) {
                    $details[] = "{$loc}: {$count}";
                }
                $warnings[] = "{$fullKey}: plural segments differ (".implode('; ', $details).')';
            }
        }

        return $warnings;
    }

    /**
     * Compute human-readable changes between on-disk `lang/` values and draft values.
     *
     * @param  array<string, array<string, string>>  $drafts
     * @return list<array{file: string, key: string, locale: string, old: ?string, new: string}>
     */
    public function describeChanges(array $drafts, ?string $screenClass = null): array
    {
        $changes = [];
        $validLocales = $this->locales();

        foreach ($drafts as $fullKey => $draftByLocale) {
            if (! is_string($fullKey) || ! str_contains($fullKey, '.')) {
                continue;
            }

            $looked = $this->lookup($fullKey, $screenClass);
            foreach ($draftByLocale as $locale => $newVal) {
                if (! in_array($locale, $validLocales, true)) {
                    continue;
                }
                $oldVal = $looked['values'][$locale] ?? null;
                if ($oldVal === $newVal) {
                    continue;
                }

                $changes[] = [
                    'file' => $looked['files'][$locale] ?? $this->resolveTarget($fullKey, $locale, $screenClass)['relative_path'],
                    'key' => $fullKey,
                    'locale' => $locale,
                    'old' => $oldVal,
                    'new' => $newVal,
                ];
            }
        }

        return $changes;
    }

    /**
     * @param  array<int|string, mixed>  $node
     * @param  array<string, array<string, string>>  $drafts
     * @param  list<string>  $translatable
     * @param  array<string, array<string, string>>  $autoKeys
     * @return array<int|string, mixed>
     */
    private function applyDraftsToNode(
        array $node,
        string $screenClass,
        array $drafts,
        string $locale,
        array $translatable,
        array $autoKeys = [],
    ): array {
        $nodeName = isset($node['name']) && is_string($node['name']) ? trim($node['name']) : '';
        $isContainer = (bool) ($node['is_container'] ?? false);
        /** @var array<string, mixed> $props */
        $props = isset($node['props']) && is_array($node['props']) ? $node['props'] : [];

        if (! $isContainer) {
            $propsChanged = false;
            foreach ($translatable as $prop) {
                $raw = $props[$prop] ?? null;
                if (is_string($raw) && trim($raw) !== '') {
                    $fullKey = $this->fullKeyFor($raw, $screenClass);
                    if ($fullKey !== null && isset($drafts[$fullKey]) && array_key_exists($locale, $drafts[$fullKey])) {
                        $props[$prop] = $drafts[$fullKey][$locale];
                        $propsChanged = true;
                    }

                    continue;
                }

                if ($nodeName !== '' && $autoKeys !== []) {
                    $autoKey = $autoKeys[$nodeName][$prop] ?? null;
                    if ($autoKey !== null && isset($drafts[$autoKey]) && array_key_exists($locale, $drafts[$autoKey])) {
                        $props[$prop] = $drafts[$autoKey][$locale];
                        $propsChanged = true;
                    }
                }
            }

            if ($propsChanged) {
                $node['props'] = $props;
            }
        }

        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $idx => $child) {
                if (is_array($child)) {
                    $node['children'][$idx] = $this->applyDraftsToNode($child, $screenClass, $drafts, $locale, $translatable, $autoKeys);
                }
            }
        }

        return $node;
    }

    private function isKeyAvailable(string $fullKey, string $text, string $screenClass): bool
    {
        foreach ($this->locales() as $locale) {
            $target = $this->resolveTarget($fullKey, $locale, $screenClass);
            if (! $this->filesystem->exists($target['path'])) {
                continue;
            }

            $data = PhpArrayFileExporter::load($target['path'], fresh: true);
            $segments = explode('.', $target['inner']);
            $cursor = $data;

            for ($i = 0; $i < count($segments); $i++) {
                $seg = $segments[$i];
                $isLast = $i === count($segments) - 1;

                if (! array_key_exists($seg, $cursor)) {
                    break;
                }

                $next = $cursor[$seg];
                if ($isLast) {
                    if (is_array($next) || (is_string($next) && $next !== $text)) {
                        return false;
                    }
                    if (! is_string($next)) {
                        return false;
                    }
                } elseif (! is_array($next)) {
                    // Intermediate segment is scalar — cannot nest inside it.
                    return false;
                } else {
                    $cursor = $next;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, list<string>>  $index
     */
    private function recordUsage(array &$index, string $key, string $file): void
    {
        if (! isset($index[$key])) {
            $index[$key] = [$file];

            return;
        }
        if (! in_array($file, $index[$key], true)) {
            $index[$key][] = $file;
        }
    }

    /**
     * @return list<string>
     */
    private function extractPlaceholders(string $text): array
    {
        if (preg_match_all('/:([a-zA-Z_][a-zA-Z0-9_]*)/', $text, $matches) === 0) {
            return [];
        }

        $placeholders = array_values(array_unique(array_map(static fn (string $name): string => ":{$name}", $matches[1])));
        sort($placeholders);

        return $placeholders;
    }

    private function toRelativePath(string $absolutePath): string
    {
        try {
            $base = base_path();
            $resolvedBase = realpath($base);
            $relative = ($resolvedBase !== false ? DesignScreenCatalog::extractRelativePath($resolvedBase, $absolutePath) : null)
                ?? DesignScreenCatalog::extractRelativePath($base, $absolutePath);
            if ($relative !== null) {
                return $relative;
            }
        } catch (\Throwable) {
            // Fall through to langPath
        }

        $langBase = $this->langPath();
        $resolvedLangBase = realpath($langBase);
        $langRelative = ($resolvedLangBase !== false ? DesignScreenCatalog::extractRelativePath($resolvedLangBase, $absolutePath) : null)
            ?? DesignScreenCatalog::extractRelativePath($langBase, $absolutePath);
        if ($langRelative !== null) {
            return 'lang/'.$langRelative;
        }

        return basename(str_replace('\\', '/', $absolutePath));
    }
}
