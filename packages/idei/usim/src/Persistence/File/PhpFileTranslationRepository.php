<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\Contracts\Repositories\TranslationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\RepositoryPageResult;
use Idei\Usim\DTOs\Persistence\TranslationKeyRecord;
use Idei\Usim\DTOs\Persistence\TranslationQueryCriteria;
use Idei\Usim\DTOs\Persistence\TranslationValueRecord;
use Idei\Usim\Persistence\Support\PhpArrayFileExporter;
use Idei\Usim\Persistence\Support\TranslationCollectionEvaluator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;

/**
 * Filesystem-backed TranslationRepositoryInterface reading and writing `lang/{locale}/*.php` (recursively)
 * while storing review/activation/media metadata in `{langPath}/.usim_translations_meta.json`.
 */
class PhpFileTranslationRepository implements TranslationRepositoryInterface
{
    private const META_FILENAME = '.usim_translations_meta.json';

    private readonly string $langPath;

    public function __construct(
        private readonly ?LanguageRepositoryInterface $languageRepository = null,
        ?string $langPath = null,
    ) {
        $configured = config('usim.repositories.options.lang_path');
        $resolved = $langPath ?? (is_string($configured) && trim($configured) !== '' ? $configured : lang_path());
        $this->langPath = rtrim($resolved, '/\\');
    }

    public function paginate(TranslationQueryCriteria $criteria): RepositoryPageResult
    {
        return TranslationCollectionEvaluator::paginateKeys($this->loadAllRecords(), $criteria);
    }

    public function listGroups(bool $activeOnly = true): array
    {
        return TranslationCollectionEvaluator::listGroups($this->loadAllRecords(), $activeOnly);
    }

    public function findByPrefix(string $prefix, array $languageCodes = [], bool $activeOnly = true): array
    {
        $allowedCodes = $this->filterActiveLanguageCodes($languageCodes, $activeOnly);

        return TranslationCollectionEvaluator::filterByPrefix($this->loadAllRecords(), $prefix, $allowedCodes, $activeOnly);
    }

    public function findKey(string $key): ?TranslationKeyRecord
    {
        $normalized = trim($key);
        if ($normalized === '') {
            return null;
        }

        $records = $this->loadAllRecords();

        return $records[$normalized] ?? null;
    }

    public function findValue(string $key, string $languageCode, bool $activeOnly = true): ?TranslationValueRecord
    {
        $record = $this->findKey($key);
        if ($record === null || ($activeOnly && ! $record->isActive)) {
            return null;
        }

        if ($activeOnly && ! $this->isLanguageActive($languageCode)) {
            return null;
        }

        return $record->valueFor(trim($languageCode));
    }

    public function upsertKey(string $key, ?string $group = null, ?bool $isActive = null): TranslationKeyRecord
    {
        $normalizedKey = trim($key);
        if ($normalizedKey === '') {
            throw new \InvalidArgumentException('Translation key cannot be empty.');
        }

        $meta = $this->readMeta();
        $existingEntry = is_array($meta[$normalizedKey] ?? null) ? $meta[$normalizedKey] : [];

        $resolvedGroup = $group !== null
            ? (trim($group) !== '' ? trim($group) : null)
            : (is_string($existingEntry['group'] ?? null) ? $existingEntry['group'] : TranslationKeyRecord::inferGroup($normalizedKey));

        $resolvedActive = $isActive ?? (bool) ($existingEntry['is_active'] ?? true);

        $existingEntry['group'] = $resolvedGroup;
        $existingEntry['is_active'] = $resolvedActive;
        $meta[$normalizedKey] = $existingEntry;
        $this->writeMeta($meta);

        return $this->findKey($normalizedKey) ?? new TranslationKeyRecord(
            key: $normalizedKey,
            group: $resolvedGroup,
            isActive: $resolvedActive,
            id: $normalizedKey,
        );
    }

    public function upsertValue(TranslationValueRecord $value, ?string $group = null): TranslationValueRecord
    {
        $keyRecord = $this->upsertKey($value->key, $group);
        $locale = trim($value->languageCode);

        $this->writePhpTranslationEntry($locale, $keyRecord->key, $value->text);
        $this->updateValueMetadata($keyRecord->key, $locale, $value);

        return new TranslationValueRecord(
            key: $keyRecord->key,
            languageCode: $locale,
            text: $value->text,
            needsReview: $value->needsReview,
            mediaUrl: $value->mediaUrl,
            mediaMeta: $value->mediaMeta,
        );
    }

    public function deleteKey(string $key): bool
    {
        $normalizedKey = trim($key);
        if ($this->findKey($normalizedKey) === null) {
            return false;
        }

        foreach ($this->discoverLocales() as $locale) {
            $this->writePhpTranslationEntry($locale, $normalizedKey, null);
        }

        $meta = $this->readMeta();
        unset($meta[$normalizedKey]);
        $this->writeMeta($meta);

        return true;
    }

    public function deleteValue(string $key, string $languageCode): bool
    {
        $normalizedKey = trim($key);
        $locale = trim($languageCode);
        $record = $this->findKey($normalizedKey);

        if ($record === null || $record->valueFor($locale) === null) {
            return false;
        }

        $this->writePhpTranslationEntry($locale, $normalizedKey, null);
        $this->removeValueMetadata($normalizedKey, $locale);

        return true;
    }

    /**
     * @return array<string, TranslationKeyRecord>
     */
    private function loadAllRecords(): array
    {
        $meta = $this->readMeta();
        $textsByKeyAndLocale = $this->scanAllLocaleFiles();
        $allKeys = array_unique(array_merge(array_keys($textsByKeyAndLocale), array_keys($meta)));
        $records = [];

        foreach ($allKeys as $rawKey) {
            $key = (string) $rawKey;
            $records[$key] = $this->buildKeyRecord(
                key: $key,
                localeTexts: $textsByKeyAndLocale[$key] ?? [],
                keyMeta: is_array($meta[$key] ?? null) ? $meta[$key] : []
            );
        }

        return $records;
    }

    /**
     * @param  array<string, string>  $localeTexts
     * @param  array<mixed>  $keyMeta
     */
    private function buildKeyRecord(string $key, array $localeTexts, array $keyMeta): TranslationKeyRecord
    {
        $metaValues = is_array($keyMeta['values'] ?? null) ? $keyMeta['values'] : [];
        $locales = array_unique(array_merge(array_keys($localeTexts), array_keys($metaValues)));
        /** @var array<string, TranslationValueRecord> $values */
        $values = [];

        foreach ($locales as $rawLocale) {
            $locale = (string) $rawLocale;
            $vMeta = is_array($metaValues[$locale] ?? null) ? $metaValues[$locale] : [];
            /** @var array<string, mixed>|null $mediaMeta */
            $mediaMeta = is_array($vMeta['media_meta'] ?? null) ? $vMeta['media_meta'] : null;

            $values[$locale] = new TranslationValueRecord(
                key: $key,
                languageCode: $locale,
                text: $localeTexts[$locale] ?? null,
                needsReview: (bool) ($vMeta['needs_review'] ?? false),
                mediaUrl: is_string($vMeta['media_url'] ?? null) ? $vMeta['media_url'] : null,
                mediaMeta: $mediaMeta,
            );
        }

        $group = is_string($keyMeta['group'] ?? null)
            ? $keyMeta['group']
            : TranslationKeyRecord::inferGroup($key);

        return new TranslationKeyRecord(
            key: $key,
            group: $group,
            isActive: array_key_exists('is_active', $keyMeta) ? (bool) $keyMeta['is_active'] : true,
            values: $values,
            id: $key,
        );
    }

    /**
     * @return array<string, array<string, string>> Map of [key => [locale => text]]
     */
    private function scanAllLocaleFiles(): array
    {
        $byKey = [];
        foreach ($this->discoverLocales() as $locale) {
            $localeDir = $this->langPath.DIRECTORY_SEPARATOR.$locale;
            if (! is_dir($localeDir)) {
                continue;
            }

            foreach ($this->scanSingleLocaleDirectory($localeDir) as $key => $text) {
                $byKey[$key][$locale] = $text;
            }
        }

        return $byKey;
    }

    /**
     * @return array<string, string>
     */
    private function scanSingleLocaleDirectory(string $localeDir): array
    {
        $entries = [];
        $finder = Finder::create()->files()->in($localeDir)->name('*.php');

        foreach ($finder as $file) {
            $relPath = str_replace('\\', '/', $file->getRelativePathname());
            $prefix = str_replace('/', '.', substr($relPath, 0, -4));
            $loaded = PhpArrayFileExporter::load($file->getRealPath() ?: $file->getPathname());

            foreach (PhpArrayFileExporter::flattenStrings($loaded, $prefix) as $key => $text) {
                $entries[$key] = $text;
            }
        }

        return $entries;
    }

    private function writePhpTranslationEntry(string $locale, string $key, ?string $text): void
    {
        [$filePath, $innerKey] = $this->resolveTargetFileAndInnerKey($locale, $key);
        if ($filePath === null || $innerKey === '') {
            return;
        }

        $payload = PhpArrayFileExporter::load($filePath);
        if ($text === null) {
            if (! is_file($filePath)) {
                return;
            }
            Arr::forget($payload, $innerKey);
            $this->pruneEmptyArrays($payload);
        } else {
            Arr::set($payload, $innerKey, $text);
        }

        PhpArrayFileExporter::write($filePath, $payload);
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private function resolveTargetFileAndInnerKey(string $locale, string $key): array
    {
        $segments = array_values(array_filter(
            explode('.', $key),
            static fn (string $s): bool => $s !== ''
        ));

        if (count($segments) < 2) {
            return [null, ''];
        }

        $localeDir = $this->langPath.DIRECTORY_SEPARATOR.$locale;
        for ($depth = count($segments) - 1; $depth >= 1; $depth--) {
            $relFile = implode(DIRECTORY_SEPARATOR, array_slice($segments, 0, $depth)).'.php';
            $candidate = $localeDir.DIRECTORY_SEPARATOR.$relFile;
            if (is_file($candidate)) {
                return [$candidate, implode('.', array_slice($segments, $depth))];
            }
        }

        $defaultFile = $localeDir.DIRECTORY_SEPARATOR.$segments[0].'.php';

        return [$defaultFile, implode('.', array_slice($segments, 1))];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function pruneEmptyArrays(array &$payload): void
    {
        foreach ($payload as $k => &$val) {
            if (is_array($val)) {
                /** @var array<string, mixed> $val */
                $this->pruneEmptyArrays($val);
                if ($val === []) {
                    unset($payload[$k]);
                }
            }
        }
    }

    private function updateValueMetadata(string $key, string $locale, TranslationValueRecord $value): void
    {
        $meta = $this->readMeta();
        $entry = is_array($meta[$key] ?? null) ? $meta[$key] : [];
        $values = is_array($entry['values'] ?? null) ? $entry['values'] : [];

        if (! $value->needsReview && $value->mediaUrl === null && $value->mediaMeta === null) {
            unset($values[$locale]);
        } else {
            $values[$locale] = [
                'needs_review' => $value->needsReview,
                'media_url' => $value->mediaUrl,
                'media_meta' => $value->mediaMeta,
            ];
        }

        $entry['values'] = $values;
        $meta[$key] = $entry;
        $this->writeMeta($meta);
    }

    private function removeValueMetadata(string $key, string $locale): void
    {
        $meta = $this->readMeta();
        if (! isset($meta[$key]) || ! is_array($meta[$key])) {
            return;
        }

        if (isset($meta[$key]['values']) && is_array($meta[$key]['values'])) {
            unset($meta[$key]['values'][$locale]);
        }

        $this->writeMeta($meta);
    }

    /**
     * @return list<string>
     */
    private function discoverLocales(): array
    {
        $locales = [];
        if (is_dir($this->langPath)) {
            foreach (File::directories($this->langPath) as $dir) {
                $locales[basename((string) $dir)] = true;
            }
        }

        if ($this->languageRepository !== null) {
            foreach ($this->languageRepository->all(false) as $lang) {
                $locales[$lang->code] = true;
            }
        }

        return array_keys($locales);
    }

    private function isLanguageActive(string $languageCode): bool
    {
        if ($this->languageRepository === null) {
            return true;
        }

        $lang = $this->languageRepository->findByCode(trim($languageCode));

        return $lang !== null && $lang->isActive;
    }

    /**
     * @param  list<string>  $languageCodes
     * @return list<string>
     */
    private function filterActiveLanguageCodes(array $languageCodes, bool $activeOnly): array
    {
        if (! $activeOnly || $this->languageRepository === null || $languageCodes === []) {
            return $languageCodes;
        }

        return array_values(array_filter(
            $languageCodes,
            fn (string $code): bool => $this->isLanguageActive($code)
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function readMeta(): array
    {
        $path = $this->metaPath();
        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) File::get($path), true);

        if (! is_array($decoded)) {
            return [];
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function writeMeta(array $meta): void
    {
        if (! File::exists($this->langPath)) {
            File::makeDirectory($this->langPath, 0755, true);
        }

        ksort($meta);
        File::put(
            $this->metaPath(),
            (string) json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
        );
    }

    private function metaPath(): string
    {
        return $this->langPath.DIRECTORY_SEPARATOR.self::META_FILENAME;
    }
}
