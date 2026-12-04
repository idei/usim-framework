<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

use Idei\Usim\Contracts\LangSyncResult;
use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\Persistence\Support\PhpArrayFileExporter;
use Illuminate\Support\Arr;

class LangSyncService
{
    private readonly LanguageRepositoryInterface $languageRepository;

    public function __construct(
        protected UsimConfig $usimConfig,
        protected ?string $baseLangPath = null,
        ?LanguageRepositoryInterface $languageRepository = null,
    ) {
        $this->languageRepository = $languageRepository ?? app(LanguageRepositoryInterface::class);
    }

    public function sync(): LangSyncResult
    {
        $stats = [
            'languages_created' => 0,
            'languages_updated' => 0,
        ];

        $this->upsertLanguages($stats);
        $this->upsertRoleAndPermissionTranslations();

        return new LangSyncResult(
            languagesCreated: $stats['languages_created'],
            languagesUpdated: $stats['languages_updated']
        );
    }

    /**
     * @param  array{languages_created: int, languages_updated: int}  $stats
     */
    private function upsertLanguages(array &$stats): void
    {
        $fallbackCode = $this->resolveFallbackCode();
        $touchedFallback = false;

        foreach ($this->usimConfig->i18n->languages as $languageConfig) {
            $code = trim($languageConfig->code);
            if ($code === '') {
                continue;
            }

            $rawName = trim($languageConfig->name);
            $rawNative = trim($languageConfig->nativeName);
            $isFallback = $code === $fallbackCode;

            $existed = $this->languageRepository->findByCode($code) !== null;
            $this->languageRepository->upsert(new LanguageRecord(
                code: $code,
                name: $rawName !== '' ? $rawName : strtoupper($code),
                nativeName: $rawNative !== '' ? $rawNative : null,
                isActive: $languageConfig->active,
                isFallback: $isFallback,
            ));

            if ($isFallback) {
                $touchedFallback = true;
            }

            if ($existed) {
                $stats['languages_updated']++;
            } else {
                $stats['languages_created']++;
            }
        }

        if (! $touchedFallback) {
            $this->ensureFallbackLanguage($fallbackCode, $stats);
        }
    }

    /**
     * @param  array{languages_created: int, languages_updated: int}  $stats
     */
    private function ensureFallbackLanguage(string $fallbackCode, array &$stats): void
    {
        $existing = $this->languageRepository->findByCode($fallbackCode);
        $defaultLabel = strtoupper($fallbackCode);

        $this->languageRepository->upsert(new LanguageRecord(
            code: $fallbackCode,
            name: $existing !== null && $existing->name !== '' ? $existing->name : $defaultLabel,
            nativeName: $existing->nativeName ?? $defaultLabel,
            isActive: true,
            isFallback: true,
            id: $existing?->id,
        ));

        if ($existing !== null) {
            $stats['languages_updated']++;
        } else {
            $stats['languages_created']++;
        }
    }

    private function resolveFallbackCode(): string
    {
        $fallbackCode = trim($this->usimConfig->i18n->fallbackLocale);
        if ($fallbackCode !== '') {
            return $fallbackCode;
        }

        $appFallback = config('app.fallback_locale', 'en');

        return is_string($appFallback) && trim($appFallback) !== '' ? trim($appFallback) : 'en';
    }

    private function upsertRoleAndPermissionTranslations(): void
    {
        $prefixes = $this->usimConfig->i18n->keyPrefixes;
        $rolePrefix = $this->normalizeTranslationPrefix($prefixes['role'] ?? 'role.');
        $permissionPrefix = $this->normalizeTranslationPrefix($prefixes['permission'] ?? 'permission.');

        $this->syncCatalogTranslations($this->usimConfig->roles, $rolePrefix);
        $this->syncCatalogTranslations($this->usimConfig->permissions, $permissionPrefix);
    }

    /**
     * @param  array<string, object{defaultTranslations: array<string, array{display_name: string, description: string}>}>  $catalog
     */
    private function syncCatalogTranslations(array $catalog, string $prefix): void
    {
        foreach ($catalog as $rawName => $entryConfig) {
            $name = trim((string) $rawName);
            if ($name === '') {
                continue;
            }

            foreach ($entryConfig->defaultTranslations as $rawLocale => $meta) {
                $locale = trim((string) $rawLocale);
                if ($locale === '') {
                    continue;
                }

                $this->upsertLangValueByKey(
                    $locale,
                    $prefix.$name.'.name',
                    $meta['display_name'] !== '' ? $meta['display_name'] : $name
                );
                $this->upsertLangValueByKey(
                    $locale,
                    $prefix.$name.'.description',
                    $meta['description']
                );
            }
        }
    }

    private function normalizeTranslationPrefix(string $prefix): string
    {
        $trimmed = trim($prefix);
        if ($trimmed === '') {
            return '';
        }

        return str_ends_with($trimmed, '.') ? $trimmed : $trimmed.'.';
    }

    private function upsertLangValueByKey(string $locale, string $translationKey, string $value): void
    {
        $normalizedLocale = trim($locale);
        $normalizedKey = trim($translationKey);
        if ($normalizedLocale === '' || $normalizedKey === '') {
            return;
        }

        $segments = array_values(array_filter(
            explode('.', $normalizedKey),
            static fn (string $segment): bool => $segment !== ''
        ));
        if (count($segments) < 2) {
            return;
        }

        $file = array_shift($segments);
        $langDir = $this->baseLangPath !== null
            ? rtrim($this->baseLangPath, '/\\').DIRECTORY_SEPARATOR.$normalizedLocale
            : lang_path($normalizedLocale);
        $langFile = $langDir.DIRECTORY_SEPARATOR.$file.'.php';

        $payload = PhpArrayFileExporter::load($langFile);
        Arr::set($payload, implode('.', $segments), $value);
        PhpArrayFileExporter::write($langFile, $payload);
    }
}
