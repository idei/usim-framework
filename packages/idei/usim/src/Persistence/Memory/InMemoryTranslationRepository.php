<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\Contracts\Repositories\TranslationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\RepositoryPageResult;
use Idei\Usim\DTOs\Persistence\TranslationKeyRecord;
use Idei\Usim\DTOs\Persistence\TranslationQueryCriteria;
use Idei\Usim\DTOs\Persistence\TranslationValueRecord;
use Idei\Usim\Persistence\Support\TranslationCollectionEvaluator;

/**
 * In-memory implementation of TranslationRepositoryInterface for fast isolated testing and non-persistent runtimes.
 */
class InMemoryTranslationRepository implements TranslationRepositoryInterface
{
    /** @var array<string, TranslationKeyRecord> */
    private array $keys = [];

    private int $nextId = 1;

    /**
     * @param  list<TranslationKeyRecord>  $seed
     */
    public function __construct(
        private readonly ?LanguageRepositoryInterface $languageRepository = null,
        array $seed = [],
    ) {
        foreach ($seed as $record) {
            $this->keys[$record->key] = new TranslationKeyRecord(
                key: $record->key,
                group: $record->group ?? TranslationKeyRecord::inferGroup($record->key),
                isActive: $record->isActive,
                values: $record->values,
                id: $record->id ?? $this->nextId++,
            );
        }
    }

    public function paginate(TranslationQueryCriteria $criteria): RepositoryPageResult
    {
        return TranslationCollectionEvaluator::paginateKeys($this->keys, $criteria);
    }

    public function listGroups(bool $activeOnly = true): array
    {
        return TranslationCollectionEvaluator::listGroups($this->keys, $activeOnly);
    }

    public function findByPrefix(string $prefix, array $languageCodes = [], bool $activeOnly = true): array
    {
        $allowedCodes = $this->filterActiveLanguageCodes($languageCodes, $activeOnly);

        return TranslationCollectionEvaluator::filterByPrefix($this->keys, $prefix, $allowedCodes, $activeOnly);
    }

    public function findKey(string $key): ?TranslationKeyRecord
    {
        $normalized = trim($key);

        return $normalized !== '' ? ($this->keys[$normalized] ?? null) : null;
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

        $existing = $this->keys[$normalizedKey] ?? null;
        $resolvedGroup = $group !== null
            ? (trim($group) !== '' ? trim($group) : null)
            : ($existing->group ?? TranslationKeyRecord::inferGroup($normalizedKey));

        $stored = new TranslationKeyRecord(
            key: $normalizedKey,
            group: $resolvedGroup,
            isActive: $isActive ?? ($existing->isActive ?? true),
            values: $existing->values ?? [],
            id: $existing->id ?? $this->nextId++,
        );

        $this->keys[$normalizedKey] = $stored;

        return $stored;
    }

    public function upsertValue(TranslationValueRecord $value, ?string $group = null): TranslationValueRecord
    {
        $keyRecord = $this->upsertKey($value->key, $group);
        $code = trim($value->languageCode);

        $storedValue = new TranslationValueRecord(
            key: $keyRecord->key,
            languageCode: $code,
            text: $value->text,
            needsReview: $value->needsReview,
            mediaUrl: $value->mediaUrl,
            mediaMeta: $value->mediaMeta,
        );

        $values = $keyRecord->values;
        $values[$code] = $storedValue;

        $this->keys[$keyRecord->key] = new TranslationKeyRecord(
            key: $keyRecord->key,
            group: $keyRecord->group,
            isActive: $keyRecord->isActive,
            values: $values,
            id: $keyRecord->id,
        );

        return $storedValue;
    }

    public function deleteKey(string $key): bool
    {
        $normalized = trim($key);
        if (! isset($this->keys[$normalized])) {
            return false;
        }

        unset($this->keys[$normalized]);

        return true;
    }

    public function deleteValue(string $key, string $languageCode): bool
    {
        $normalizedKey = trim($key);
        $code = trim($languageCode);
        $existing = $this->keys[$normalizedKey] ?? null;

        if ($existing === null || ! isset($existing->values[$code])) {
            return false;
        }

        $values = $existing->values;
        unset($values[$code]);

        $this->keys[$normalizedKey] = new TranslationKeyRecord(
            key: $existing->key,
            group: $existing->group,
            isActive: $existing->isActive,
            values: $values,
            id: $existing->id,
        );

        return true;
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
}
