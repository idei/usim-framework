<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Translation;

use Idei\Usim\Contracts\Repositories\TranslationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\TranslationValueRecord;

class TranslationValueResolver
{
    public function __construct(
        private readonly TranslationRepositoryInterface $translationRepository,
    ) {}

    /**
     * @return array{text: string|null, needs_review: bool, media_url: string|null, media_meta: array<string, mixed>|null, language_code: string, key: string}|null
     */
    public function getDirectEntry(string $key, string $languageCode): ?array
    {
        return $this->translationRepository
            ->findValue($key, $languageCode, activeOnly: true)
            ?->toEntryArray();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function getValue(string $key, array $params = [], ?string $languageCode = null): string
    {
        $entry = $this->resolveValueRecord($key, $languageCode);
        $textValue = $entry?->text;

        if ($textValue === null || $textValue === '') {
            return $key;
        }

        return $this->replaceParams($textValue, $params);
    }

    /**
     * @return array{text: string|null, needs_review: bool, media_url: string|null, media_meta: array<string, mixed>|null, language_code: string, key: string}|null
     */
    public function getEntry(string $key, ?string $languageCode = null): ?array
    {
        return $this->resolveValueRecord($key, $languageCode)?->toEntryArray();
    }

    private function resolveValueRecord(string $key, ?string $languageCode): ?TranslationValueRecord
    {
        $targetLocale = $this->resolveLocale($languageCode);
        $fallbackLocale = $this->resolveFallbackLocale();
        $candidates = array_values(array_unique([$targetLocale, $fallbackLocale]));

        foreach ($candidates as $candidateLocale) {
            $entry = $this->translationRepository->findValue($key, $candidateLocale, activeOnly: true);
            if ($entry !== null && $entry->text !== null && $entry->text !== '') {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function replaceParams(string $value, array $params): string
    {
        if ($params === []) {
            return $value;
        }

        $replacePairs = [];
        foreach ($params as $name => $replacement) {
            $replacePairs[':'.$name] = $this->stringifyReplacement($replacement);
        }

        return strtr($value, $replacePairs);
    }

    private function stringifyReplacement(mixed $replacement): string
    {
        if (is_scalar($replacement) || $replacement === null || $replacement instanceof \Stringable) {
            return (string) $replacement;
        }

        return is_array($replacement) ? 'Array' : '';
    }

    private function resolveLocale(?string $languageCode): string
    {
        if ($languageCode !== null && $languageCode !== '') {
            return $languageCode;
        }

        $locale = app()->getLocale();
        if ($locale !== '') {
            return $locale;
        }

        $defaultLocale = config('usim.i18n.default_locale', 'en');

        return is_string($defaultLocale) && $defaultLocale !== '' ? $defaultLocale : 'en';
    }

    private function resolveFallbackLocale(): string
    {
        $fallbackLocale = config('usim.i18n.fallback_locale', 'en');

        return is_string($fallbackLocale) && $fallbackLocale !== '' ? $fallbackLocale : 'en';
    }
}
