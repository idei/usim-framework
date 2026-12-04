<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Support;

use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\DTOs\Persistence\RepositoryPageResult;
use Idei\Usim\DTOs\Persistence\TranslationKeyRecord;
use Idei\Usim\DTOs\Persistence\TranslationQueryCriteria;
use Idei\Usim\DTOs\Persistence\TranslationValueRecord;

/**
 * Shared pure-PHP filtering, sorting, and pagination logic for non-SQL i18n drivers.
 */
final class TranslationCollectionEvaluator
{
    /**
     * @param  iterable<LanguageRecord>  $languages
     * @return list<LanguageRecord>
     */
    public static function sortLanguages(iterable $languages, bool $activeOnly = false): array
    {
        $filtered = [];
        foreach ($languages as $language) {
            if (! $activeOnly || $language->isActive) {
                $filtered[] = $language;
            }
        }

        usort($filtered, static function (LanguageRecord $a, LanguageRecord $b): int {
            if ($a->isFallback !== $b->isFallback) {
                return $b->isFallback <=> $a->isFallback;
            }

            return strcasecmp($a->name, $b->name);
        });

        return $filtered;
    }

    /**
     * @param  iterable<TranslationKeyRecord>  $keys
     * @return RepositoryPageResult<TranslationKeyRecord>
     */
    public static function paginateKeys(iterable $keys, TranslationQueryCriteria $criteria): RepositoryPageResult
    {
        $matched = [];
        foreach ($keys as $record) {
            if (self::matchesCriteria($record, $criteria)) {
                $matched[] = $record;
            }
        }

        $sortBy = $criteria->normalizedSortBy();
        $descending = $criteria->normalizedDirection() === 'desc';

        usort($matched, static function (TranslationKeyRecord $a, TranslationKeyRecord $b) use ($sortBy, $descending): int {
            $left = $sortBy === 'group' ? ($a->group ?? '') : $a->key;
            $right = $sortBy === 'group' ? ($b->group ?? '') : $b->key;
            $cmp = strcmp($left, $right) ?: strcmp($a->key, $b->key);

            return $descending ? -$cmp : $cmp;
        });

        $page = $criteria->normalizedPage();
        $perPage = $criteria->normalizedPerPage();
        $offset = ($page - 1) * $perPage;

        return new RepositoryPageResult(
            items: array_slice($matched, $offset, $perPage),
            total: count($matched),
            page: $page,
            perPage: $perPage,
        );
    }

    /**
     * @param  iterable<TranslationKeyRecord>  $keys
     * @return list<string>
     */
    public static function listGroups(iterable $keys, bool $activeOnly = true): array
    {
        $groups = [];
        foreach ($keys as $record) {
            if (($activeOnly && ! $record->isActive) || $record->group === null || trim($record->group) === '') {
                continue;
            }

            $groups[$record->group] = true;
        }

        $result = array_keys($groups);
        sort($result);

        return $result;
    }

    /**
     * @param  iterable<TranslationKeyRecord>  $keys
     * @param  list<string>  $languageCodes
     * @return list<TranslationKeyRecord>
     */
    public static function filterByPrefix(
        iterable $keys,
        string $prefix,
        array $languageCodes = [],
        bool $activeOnly = true,
    ): array {
        $normalizedPrefix = rtrim(trim($prefix), '.');
        if ($normalizedPrefix === '') {
            return [];
        }

        $needle = $normalizedPrefix.'.';
        $result = [];

        foreach ($keys as $record) {
            if (($activeOnly && ! $record->isActive) || ! str_starts_with($record->key, $needle)) {
                continue;
            }

            $result[] = $languageCodes === []
                ? $record
                : self::restrictRecordLocales($record, $languageCodes);
        }

        return $result;
    }

    public static function matchesCriteria(TranslationKeyRecord $record, TranslationQueryCriteria $criteria): bool
    {
        if ($criteria->activeOnly && ! $record->isActive) {
            return false;
        }

        $group = $criteria->normalizedGroup();
        if ($group !== null && $record->group !== $group) {
            return false;
        }

        if (! self::matchesSearch($record, $criteria->normalizedSearch())) {
            return false;
        }

        if (! self::matchesMissingLocale($record, $criteria->missingInLocale)) {
            return false;
        }

        return self::matchesNeedsReview($record, $criteria->needsReview);
    }

    private static function matchesSearch(TranslationKeyRecord $record, string $search): bool
    {
        if ($search === '') {
            return true;
        }

        $needle = mb_strtolower($search);
        $haystack = mb_strtolower($record->key.' '.($record->group ?? ''));

        return str_contains($haystack, $needle);
    }

    private static function matchesMissingLocale(TranslationKeyRecord $record, ?string $missingInLocale): bool
    {
        if ($missingInLocale === null || trim($missingInLocale) === '') {
            return true;
        }

        $entry = $record->valueFor(trim($missingInLocale));

        return $entry === null || ! $entry->hasText();
    }

    private static function matchesNeedsReview(TranslationKeyRecord $record, ?bool $needsReview): bool
    {
        if ($needsReview === null) {
            return true;
        }

        foreach ($record->values as $value) {
            if ($value->needsReview) {
                return $needsReview;
            }
        }

        return ! $needsReview;
    }

    /**
     * @param  list<string>  $languageCodes
     */
    private static function restrictRecordLocales(TranslationKeyRecord $record, array $languageCodes): TranslationKeyRecord
    {
        /** @var array<string, TranslationValueRecord> $filteredValues */
        $filteredValues = [];
        foreach ($languageCodes as $code) {
            if (isset($record->values[$code])) {
                $filteredValues[$code] = $record->values[$code];
            }
        }

        return new TranslationKeyRecord(
            key: $record->key,
            group: $record->group,
            isActive: $record->isActive,
            values: $filteredValues,
            id: $record->id,
        );
    }
}
