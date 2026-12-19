<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use DateTimeInterface;
use Idei\Usim\Contracts\Repositories\JobRepositoryInterface;
use Idei\Usim\DTOs\Persistence\JobRecord;
use Idei\Usim\Persistence\Support\JobCollectionEvaluator;
use Illuminate\Support\Str;

/**
 * Ephemeral in-memory JobRepositoryInterface implementation for fast, Octane-safe Pest tests.
 */
class InMemoryJobRepository implements JobRepositoryInterface
{
    /** @var array<string, JobRecord> */
    private array $jobs = [];

    /**
     * @param  list<JobRecord>  $seed
     */
    public function __construct(array $seed = [])
    {
        foreach ($seed as $record) {
            $this->upsert($record);
        }
    }

    public function find(string $id): ?JobRecord
    {
        $key = trim($id);

        return $key !== '' ? ($this->jobs[$key] ?? null) : null;
    }

    public function all(array $filters = [], int $limit = 100): array
    {
        return JobCollectionEvaluator::filterAndSort($this->jobs, $filters, $limit);
    }

    public function latestForSubject(string $subjectType, int|string $subjectId, ?string $correlationId = null): ?JobRecord
    {
        $filters = [
            'subject_type' => $subjectType,
            'subject_id' => (string) $subjectId,
        ];
        if ($correlationId !== null && trim($correlationId) !== '') {
            $filters['correlation_id'] = trim($correlationId);
        }

        $items = JobCollectionEvaluator::filterAndSort($this->jobs, $filters, limit: 0);
        if ($items === []) {
            return null;
        }

        $best = $items[0];
        foreach (array_slice($items, 1) as $candidate) {
            if (JobCollectionEvaluator::isMoreRelevant($candidate, $best)) {
                $best = $candidate;
            }
        }

        return $best;
    }

    public function latestBySubjects(string $subjectType, array $subjectIds): array
    {
        return JobCollectionEvaluator::latestBySubjects($this->jobs, $subjectType, $subjectIds);
    }

    public function latestByCorrelations(string $subjectType, int|string $subjectId, array $correlationIds): array
    {
        return JobCollectionEvaluator::latestByCorrelations($this->jobs, $subjectType, $subjectId, $correlationIds);
    }

    public function hasActiveJobs(
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        int|string|null $actorId = null,
        ?string $topic = null,
    ): bool {
        $filters = ['active_only' => true];
        if ($subjectType !== null && $subjectType !== '') {
            $filters['subject_type'] = $subjectType;
        }
        if ($subjectId !== null && (string) $subjectId !== '') {
            $filters['subject_id'] = (string) $subjectId;
        }
        if ($actorId !== null && (string) $actorId !== '') {
            $filters['actor_id'] = (string) $actorId;
        }
        if ($topic !== null && $topic !== '') {
            $filters['topic'] = $topic;
        }

        return JobCollectionEvaluator::filterAndSort($this->jobs, $filters, limit: 1) !== [];
    }

    public function upsert(JobRecord $job): JobRecord
    {
        $id = trim($job->id) !== '' ? trim($job->id) : (string) Str::uuid();
        $existing = $this->jobs[$id] ?? null;
        $now = now()->toIso8601String();

        $stored = new JobRecord(
            id: $id,
            jobClass: $job->jobClass,
            topic: $job->topic,
            status: $job->status,
            progress: max(0, min(100, $job->progress)),
            stageLabel: $job->stageLabel,
            subjectType: $job->subjectType,
            subjectId: $job->subjectId,
            correlationId: $job->correlationId,
            actorId: $job->actorId,
            notifyEmail: $job->notifyEmail,
            notifyEmailAddress: $job->notifyEmailAddress,
            notifiedAt: $job->notifiedAt,
            queue: $job->queue,
            payload: $job->payload,
            result: $job->result,
            errorMessage: $job->errorMessage,
            startedAt: $job->startedAt,
            finishedAt: $job->finishedAt,
            createdAt: $job->createdAt ?? ($existing !== null ? $existing->createdAt : null) ?? $now,
            updatedAt: $job->updatedAt ?? $now,
        );

        $this->jobs[$id] = $stored;

        return $stored;
    }

    public function delete(string $id): bool
    {
        $key = trim($id);
        if ($key === '' || ! isset($this->jobs[$key])) {
            return false;
        }

        unset($this->jobs[$key]);

        return true;
    }

    public function pruneTerminalOlderThan(DateTimeInterface $cutoff): int
    {
        $pruned = 0;

        foreach ($this->jobs as $id => $record) {
            if (JobCollectionEvaluator::isTerminalOlderThan($record, $cutoff)) {
                unset($this->jobs[$id]);
                $pruned++;
            }
        }

        return $pruned;
    }
}
