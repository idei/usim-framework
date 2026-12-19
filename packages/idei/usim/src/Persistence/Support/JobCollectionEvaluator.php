<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Support;

use DateTimeInterface;
use Idei\Usim\DTOs\Persistence\JobRecord;
use Idei\Usim\Enums\JobStatus;

/**
 * Pure filtering, sorting, and batch-selection helpers shared by non-Eloquent JobRepository implementations.
 */
final class JobCollectionEvaluator
{
    /**
     * @param  array<string, JobRecord>  $map
     * @param  array<string, mixed>  $filters
     * @return list<JobRecord>
     */
    public static function filterAndSort(array $map, array $filters = [], int $limit = 100): array
    {
        $items = array_values(array_filter(
            $map,
            static fn (JobRecord $record): bool => self::matchesFilters($record, $filters),
        ));

        usort($items, static fn (JobRecord $a, JobRecord $b): int => self::compareNewestFirst($a, $b));

        return $limit > 0 ? array_slice($items, 0, $limit) : $items;
    }

    /**
     * @param  array<string, JobRecord>  $map
     * @param  list<int|string>  $subjectIds
     * @return array<string, JobRecord>
     */
    public static function latestBySubjects(array $map, string $subjectType, array $subjectIds): array
    {
        $wanted = self::normalizeStringSet($subjectIds);
        if ($wanted === []) {
            return [];
        }

        /** @var array<string, JobRecord> $selected */
        $selected = [];

        foreach ($map as $record) {
            if ($record->subjectType !== $subjectType || $record->subjectId === null) {
                continue;
            }
            if (! isset($wanted[$record->subjectId])) {
                continue;
            }

            $key = $record->subjectId;
            if (! isset($selected[$key]) || self::isMoreRelevant($record, $selected[$key])) {
                $selected[$key] = $record;
            }
        }

        return $selected;
    }

    /**
     * @param  array<string, JobRecord>  $map
     * @param  list<string>  $correlationIds
     * @return array<string, JobRecord>
     */
    public static function latestByCorrelations(
        array $map,
        string $subjectType,
        int|string $subjectId,
        array $correlationIds,
    ): array {
        $wanted = self::normalizeStringSet($correlationIds);
        $subjectIdStr = (string) $subjectId;
        if ($wanted === []) {
            return [];
        }

        /** @var array<string, JobRecord> $selected */
        $selected = [];

        foreach ($map as $record) {
            if (
                $record->subjectType !== $subjectType
                || $record->subjectId !== $subjectIdStr
                || $record->correlationId === null
            ) {
                continue;
            }
            if (! isset($wanted[$record->correlationId])) {
                continue;
            }

            $key = $record->correlationId;
            if (! isset($selected[$key]) || self::isMoreRelevant($record, $selected[$key])) {
                $selected[$key] = $record;
            }
        }

        return $selected;
    }

    /**
     * Determine whether candidate `$a` should rank ahead of `$b` in inline status displays
     * (active jobs take precedence over terminal jobs, then newer timestamps win).
     */
    public static function isMoreRelevant(JobRecord $a, JobRecord $b): bool
    {
        $aActive = $a->isActive() ? 1 : 0;
        $bActive = $b->isActive() ? 1 : 0;
        if ($aActive !== $bActive) {
            return $aActive > $bActive;
        }

        return self::compareNewestFirst($a, $b) < 0;
    }

    public static function isTerminalOlderThan(JobRecord $record, DateTimeInterface $cutoff): bool
    {
        if (! $record->isTerminal()) {
            return false;
        }

        $ref = $record->finishedAt ?? $record->updatedAt ?? $record->createdAt;
        if ($ref === null || trim($ref) === '') {
            return false;
        }

        $ts = strtotime($ref);

        return $ts !== false && $ts < $cutoff->getTimestamp();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private static function matchesFilters(JobRecord $record, array $filters): bool
    {
        if (isset($filters['subject_type']) && is_string($filters['subject_type']) && $filters['subject_type'] !== '') {
            if ($record->subjectType !== $filters['subject_type']) {
                return false;
            }
        }

        if (isset($filters['subject_id']) && is_scalar($filters['subject_id']) && (string) $filters['subject_id'] !== '') {
            if ($record->subjectId !== (string) $filters['subject_id']) {
                return false;
            }
        }

        if (isset($filters['correlation_id']) && is_string($filters['correlation_id']) && $filters['correlation_id'] !== '') {
            if ($record->correlationId !== $filters['correlation_id']) {
                return false;
            }
        }

        if (isset($filters['actor_id']) && is_scalar($filters['actor_id']) && (string) $filters['actor_id'] !== '') {
            if ($record->actorId !== (string) $filters['actor_id']) {
                return false;
            }
        }

        if (isset($filters['topic']) && is_string($filters['topic']) && $filters['topic'] !== '') {
            if ($record->topic !== $filters['topic']) {
                return false;
            }
        }

        if (($filters['active_only'] ?? false) === true && ! $record->isActive()) {
            return false;
        }

        if (isset($filters['status'])) {
            $expected = $filters['status'] instanceof JobStatus
                ? $filters['status']->value
                : (is_string($filters['status']) ? $filters['status'] : null);
            if ($expected !== null && $expected !== '' && $record->status->value !== $expected) {
                return false;
            }
        }

        return true;
    }

    private static function compareNewestFirst(JobRecord $a, JobRecord $b): int
    {
        $aTime = self::timestampOf($a);
        $bTime = self::timestampOf($b);
        if ($aTime !== $bTime) {
            return $bTime <=> $aTime;
        }

        return strcmp($b->id, $a->id);
    }

    private static function timestampOf(JobRecord $record): string
    {
        return $record->updatedAt ?? $record->createdAt ?? '';
    }

    /**
     * @param  list<int|string>  $values
     * @return array<string, true>
     */
    private static function normalizeStringSet(array $values): array
    {
        $set = [];
        foreach ($values as $value) {
            $key = trim((string) $value);
            if ($key !== '') {
                $set[$key] = true;
            }
        }

        return $set;
    }
}
