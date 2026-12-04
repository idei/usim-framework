<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Translation;

use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\Contracts\Repositories\TranslationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\DTOs\Persistence\RepositoryPageResult;
use Idei\Usim\DTOs\Persistence\TranslationKeyRecord;
use Idei\Usim\DTOs\Persistence\TranslationQueryCriteria;
use Idei\Usim\DTOs\Persistence\TranslationValueRecord;

class TranslationKeyManager
{
    public function __construct(
        private readonly LanguageRepositoryInterface $languageRepository,
        private readonly TranslationRepositoryInterface $translationRepository,
    ) {}

    public function upsertLanguage(
        string $code,
        string $name,
        ?string $nativeName = null,
        bool $isActive = true,
        bool $isFallback = false,
    ): LanguageRecord {
        return $this->languageRepository->upsert(new LanguageRecord(
            code: $code,
            name: $name,
            nativeName: $nativeName,
            isActive: $isActive,
            isFallback: $isFallback,
        ));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createOrUpdateKey(string $key, array $attributes = []): TranslationKeyRecord
    {
        $group = null;
        if (array_key_exists('group', $attributes) && (is_string($attributes['group']) || $attributes['group'] === null)) {
            $group = $attributes['group'];
        }

        $isActive = array_key_exists('is_active', $attributes)
            ? (bool) $attributes['is_active']
            : null;

        return $this->translationRepository->upsertKey($key, $group, $isActive);
    }

    /**
     * @param  array<string, mixed>|null  $mediaMeta
     */
    public function upsertValue(
        string $key,
        string $languageCode,
        ?string $text,
        ?string $mediaUrl = null,
        ?array $mediaMeta = null,
        ?bool $needsReview = null,
    ): TranslationValueRecord {
        $existing = $this->translationRepository->findValue($key, $languageCode, activeOnly: false);
        $resolvedNeedsReview = $needsReview ?? ($existing->needsReview ?? false);

        return $this->translationRepository->upsertValue(new TranslationValueRecord(
            key: $key,
            languageCode: $languageCode,
            text: $text,
            needsReview: $resolvedNeedsReview,
            mediaUrl: $mediaUrl,
            mediaMeta: $mediaMeta,
        ));
    }

    public function deleteKey(string $key): bool
    {
        return $this->translationRepository->deleteKey($key);
    }

    public function deleteValue(string $key, string $languageCode): bool
    {
        return $this->translationRepository->deleteValue($key, $languageCode);
    }

    /**
     * @return RepositoryPageResult<TranslationKeyRecord>
     */
    public function listKeys(?string $search = null, int $perPage = 50, int $page = 1): RepositoryPageResult
    {
        return $this->translationRepository->paginate(new TranslationQueryCriteria(
            search: $search ?? '',
            activeOnly: false,
            page: $page,
            perPage: $perPage,
        ));
    }

    public function ensureLanguageExists(string $code): void
    {
        if ($this->languageRepository->findByCode($code) !== null) {
            return;
        }

        $hasFallback = $this->languageRepository->findFallback() !== null;
        $label = strtoupper(trim($code));
        $this->upsertLanguage($code, $label, $label, true, ! $hasFallback);
    }
}
