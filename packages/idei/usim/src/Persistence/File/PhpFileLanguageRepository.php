<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\Persistence\Support\TranslationCollectionEvaluator;
use Illuminate\Support\Facades\File;

/**
 * Filesystem-backed LanguageRepositoryInterface storing languages in `{langPath}/usim_languages.json`
 * and bootstrapping from `config('usim.i18n.languages')` when the manifest does not exist yet.
 */
class PhpFileLanguageRepository implements LanguageRepositoryInterface
{
    private const MANIFEST_FILENAME = 'usim_languages.json';

    private readonly string $langPath;

    public function __construct(
        ?string $langPath = null,
        private readonly bool $seedFromConfigWhenMissing = true,
    ) {
        $configured = config('usim.repositories.options.lang_path');
        $resolved = $langPath ?? (is_string($configured) && trim($configured) !== '' ? $configured : lang_path());
        $this->langPath = rtrim($resolved, '/\\');
    }

    public function all(bool $activeOnly = false): array
    {
        return TranslationCollectionEvaluator::sortLanguages($this->readAllMap(), $activeOnly);
    }

    public function findByCode(string $code): ?LanguageRecord
    {
        $normalized = trim($code);
        if ($normalized === '') {
            return null;
        }

        $map = $this->readAllMap();

        return $map[$normalized] ?? null;
    }

    public function findFallback(): ?LanguageRecord
    {
        foreach ($this->readAllMap() as $language) {
            if ($language->isFallback) {
                return $language;
            }
        }

        return null;
    }

    public function upsert(LanguageRecord $language): LanguageRecord
    {
        $code = trim($language->code);
        if ($code === '') {
            throw new \InvalidArgumentException('Language code cannot be empty.');
        }

        $map = $this->readAllMap();
        if ($language->isFallback) {
            $map = $this->demoteOtherFallbacks($map, $code);
        }

        $name = trim($language->name) !== '' ? trim($language->name) : strtoupper($code);
        $nativeName = $language->nativeName !== null && trim($language->nativeName) !== ''
            ? trim($language->nativeName)
            : null;

        $stored = new LanguageRecord(
            code: $code,
            name: $name,
            nativeName: $nativeName,
            isActive: $language->isActive,
            isFallback: $language->isFallback,
            id: $code,
        );

        $map[$code] = $stored;
        $this->writeManifest($map);

        return $stored;
    }

    public function delete(string $code): bool
    {
        $normalized = trim($code);
        $map = $this->readAllMap();
        $existing = $map[$normalized] ?? null;

        if ($existing === null || $existing->isFallback) {
            return false;
        }

        unset($map[$normalized]);
        $this->writeManifest($map);

        return true;
    }

    /**
     * @return array<string, LanguageRecord>
     */
    private function readAllMap(): array
    {
        $manifest = $this->manifestPath();
        if (! is_file($manifest)) {
            return $this->seedFromConfigWhenMissing ? $this->seedFromConfig() : [];
        }

        $raw = File::get($manifest);
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $this->seedFromConfig();
        }

        return $this->parseLanguageItems($decoded);
    }

    /**
     * @param  array<mixed>  $items
     * @return array<string, LanguageRecord>
     */
    private function parseLanguageItems(array $items): array
    {
        $fallbackDefault = $this->configuredFallbackCode();
        $map = [];

        foreach ($items as $item) {
            $record = $this->itemToRecord($item, $fallbackDefault);
            if ($record !== null) {
                $map[$record->code] = $record;
            }
        }

        return $map;
    }

    private function itemToRecord(mixed $item, string $fallbackDefault): ?LanguageRecord
    {
        if (! is_array($item) || ! is_string($item['code'] ?? null)) {
            return null;
        }

        $code = trim($item['code']);
        if ($code === '') {
            return null;
        }

        $rawName = is_string($item['name'] ?? null) ? trim($item['name']) : '';
        $rawNative = is_string($item['native_name'] ?? null) ? trim($item['native_name']) : '';
        $isActive = array_key_exists('is_active', $item)
            ? (bool) $item['is_active']
            : (bool) ($item['active'] ?? true);
        $isFallback = array_key_exists('is_fallback', $item)
            ? (bool) $item['is_fallback']
            : ($code === $fallbackDefault);

        return new LanguageRecord(
            code: $code,
            name: $rawName !== '' ? $rawName : strtoupper($code),
            nativeName: $rawNative !== '' ? $rawNative : null,
            isActive: $isActive,
            isFallback: $isFallback,
            id: $code,
        );
    }

    /**
     * @return array<string, LanguageRecord>
     */
    private function seedFromConfig(): array
    {
        $configured = config('usim.i18n.languages', []);
        $items = is_array($configured) ? $configured : [];
        $map = $this->parseLanguageItems($items);
        $fallback = $this->configuredFallbackCode();

        if (! isset($map[$fallback])) {
            $map[$fallback] = new LanguageRecord(
                code: $fallback,
                name: strtoupper($fallback),
                nativeName: strtoupper($fallback),
                isActive: true,
                isFallback: true,
                id: $fallback,
            );
        }

        return $map;
    }

    private function configuredFallbackCode(): string
    {
        $raw = config('usim.i18n.fallback_locale', 'en');

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : 'en';
    }

    /**
     * @param  array<string, LanguageRecord>  $map
     * @return array<string, LanguageRecord>
     */
    private function demoteOtherFallbacks(array $map, string $exceptCode): array
    {
        foreach ($map as $code => $record) {
            if ($code !== $exceptCode && $record->isFallback) {
                $map[$code] = new LanguageRecord(
                    code: $record->code,
                    name: $record->name,
                    nativeName: $record->nativeName,
                    isActive: $record->isActive,
                    isFallback: false,
                    id: $record->id,
                );
            }
        }

        return $map;
    }

    /**
     * @param  array<string, LanguageRecord>  $map
     */
    private function writeManifest(array $map): void
    {
        if (! File::exists($this->langPath)) {
            File::makeDirectory($this->langPath, 0755, true);
        }

        $ordered = TranslationCollectionEvaluator::sortLanguages($map, false);
        $payload = array_map(static fn (LanguageRecord $lang): array => $lang->toDatasetItem(), $ordered);

        File::put(
            $this->manifestPath(),
            (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
        );
    }

    private function manifestPath(): string
    {
        return $this->langPath.DIRECTORY_SEPARATOR.self::MANIFEST_FILENAME;
    }
}
