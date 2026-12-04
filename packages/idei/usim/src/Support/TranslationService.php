<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\Contracts\Repositories\TranslationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\DTOs\Persistence\RepositoryPageResult;
use Idei\Usim\DTOs\Persistence\TranslationKeyRecord;
use Idei\Usim\DTOs\Persistence\TranslationQueryCriteria;
use Idei\Usim\DTOs\Persistence\TranslationValueRecord;
use Idei\Usim\Support\Translation\TranslationDatasetQuery;
use Idei\Usim\Support\Translation\TranslationKeyManager;
use Idei\Usim\Support\Translation\TranslationValueResolver;
use Throwable;

class TranslationService
{
    public function __construct(
        private readonly TranslationKeyManager $keyManager,
        private readonly TranslationDatasetQuery $datasetQuery,
        private readonly TranslationValueResolver $valueResolver,
        private readonly ?LanguageRepositoryInterface $languageRepository = null,
        private readonly ?TranslationRepositoryInterface $translationRepository = null,
    ) {}

    public function upsertLanguage(
        string $code,
        string $name,
        ?string $nativeName = null,
        bool $isActive = true,
    ): LanguageRecord {
        $isFallback = config('usim.i18n.fallback_locale') === $code;

        return $this->keyManager->upsertLanguage($code, $name, $nativeName, $isActive, $isFallback);
    }

    /**
     * @return list<LanguageRecord>
     */
    public function listLanguages(bool $activeOnly = false): array
    {
        $repo = $this->languageRepository ?? app(LanguageRepositoryInterface::class);

        return $repo->all($activeOnly);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createOrUpdateKey(string $key, array $attributes = []): TranslationKeyRecord
    {
        return $this->keyManager->createOrUpdateKey($key, $attributes);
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
        $this->keyManager->ensureLanguageExists($languageCode);

        return $this->keyManager->upsertValue($key, $languageCode, $text, $mediaUrl, $mediaMeta, $needsReview);
    }

    /**
     * @param  array<string, mixed>|null  $mediaMeta
     */
    public function upsertFallbackValue(
        string $key,
        ?string $text,
        ?string $mediaUrl = null,
        ?array $mediaMeta = null,
        ?bool $needsReview = null,
    ): TranslationValueRecord {
        $fallbackLocale = config('usim.i18n.fallback_locale', 'en');
        $fallbackLanguageCode = is_string($fallbackLocale) && $fallbackLocale !== '' ? $fallbackLocale : 'en';
        $group = TranslationKeyRecord::inferGroup($key);

        $this->keyManager->ensureLanguageExists($fallbackLanguageCode);
        $this->createOrUpdateKey($key, ['group' => $group]);

        return $this->upsertValue($key, $fallbackLanguageCode, $text, $mediaUrl, $mediaMeta, $needsReview);
    }

    public function deleteKey(string $key): bool
    {
        return $this->keyManager->deleteKey($key);
    }

    public function deleteValue(string $key, string $languageCode): bool
    {
        return $this->keyManager->deleteValue($key, $languageCode);
    }

    /**
     * @return RepositoryPageResult<TranslationKeyRecord>
     */
    public function paginateKeys(TranslationQueryCriteria $criteria): RepositoryPageResult
    {
        $repo = $this->translationRepository ?? app(TranslationRepositoryInterface::class);

        return $repo->paginate($criteria);
    }

    /**
     * @return RepositoryPageResult<TranslationKeyRecord>
     */
    public function listKeys(?string $search = null, int $perPage = 50, int $page = 1): RepositoryPageResult
    {
        return $this->keyManager->listKeys($search, $perPage, $page);
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function listLanguagesDataset(bool $includeInactive = false): array
    {
        /** @var array{items: list<array<string, mixed>>} $dataset */
        $dataset = $this->datasetQuery->listLanguagesDataset($includeInactive);

        return $dataset;
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function listKeyGroupsDataset(): array
    {
        /** @var array{items: list<array<string, mixed>>} $dataset */
        $dataset = $this->datasetQuery->listKeyGroupsDataset();

        return $dataset;
    }

    /**
     * @return array{items: list<array<string, mixed>>, meta?: array<string, mixed>}
     */
    public function listKeysByLanguageDataset(
        string $languageCode,
        ?string $group = null,
        ?string $filter = null,
        string $sortBy = 'key',
        string $sortDirection = 'asc',
        int $perPage = 50,
        int $page = 1,
    ): array {
        /** @var array{items: list<array<string, mixed>>, meta?: array<string, mixed>} $dataset */
        $dataset = $this->datasetQuery->listKeysByLanguageDataset(
            $languageCode,
            $group,
            $filter,
            $sortBy,
            $sortDirection,
            $perPage,
            $page
        );

        return $dataset;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function getValue(string $key, array $params = [], ?string $languageCode = null): string
    {
        return $this->valueResolver->getValue($key, $params, $languageCode);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getEntry(string $key, ?string $languageCode = null): ?array
    {
        return $this->valueResolver->getEntry($key, $languageCode);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getDirectEntry(string $key, string $languageCode): ?array
    {
        return $this->valueResolver->getDirectEntry($key, $languageCode);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function safeGetValue(string $key, array $params = [], ?string $languageCode = null): ?string
    {
        try {
            return $this->getValue($key, $params, $languageCode);
        } catch (Throwable) {
            return null;
        }
    }

    public function registerMissingKey(string $key): void
    {
        if (! $this->shouldRegisterMissingKey($key)) {
            return;
        }

        try {
            $this->createOrUpdateKey($key, [
                'group' => TranslationKeyRecord::inferGroup($key),
                'is_active' => true,
            ]);
        } catch (Throwable) {
            // Ignore writes when backing store is read-only or unavailable.
        }
    }

    private function shouldRegisterMissingKey(string $key): bool
    {
        $normalizedKey = trim($key);
        if ($normalizedKey === '' || str_contains($normalizedKey, ' ')) {
            return false;
        }

        return str_contains($normalizedKey, '.');
    }
}
