<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use DateTimeInterface;
use Idei\Usim\DTOs\Persistence\JobRecord;

/**
 * ORM-agnostic repository port for persisting and querying tracked asynchronous job runs (`usim_jobs`).
 */
interface JobRepositoryInterface
{
    public function find(string $id): ?JobRecord;

    /**
     * Query job runs matching optional filters (`subject_type`, `subject_id`, `correlation_id`,
     * `actor_id`, `topic`, `status`, `active_only`), ordered newest first.
     *
     * @param  array<string, mixed>  $filters
     * @return list<JobRecord>
     */
    public function all(array $filters = [], int $limit = 100): array;

    public function latestForSubject(string $subjectType, int|string $subjectId, ?string $correlationId = null): ?JobRecord;

    /**
     * Batch-resolve the most relevant job per subject ID (preferring active jobs over terminal ones,
     * then newest by timestamp), keyed by `(string) $subjectId`.
     *
     * @param  list<int|string>  $subjectIds
     * @return array<string, JobRecord>
     */
    public function latestBySubjects(string $subjectType, array $subjectIds): array;

    /**
     * Batch-resolve the most relevant job per correlation ID (e.g. AI Chatbot turn IDs),
     * keyed by `$correlationId`.
     *
     * @param  list<string>  $correlationIds
     * @return array<string, JobRecord>
     */
    public function latestByCorrelations(string $subjectType, int|string $subjectId, array $correlationIds): array;

    public function hasActiveJobs(
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        int|string|null $actorId = null,
        ?string $topic = null,
    ): bool;

    public function upsert(JobRecord $job): JobRecord;

    public function delete(string $id): bool;

    public function pruneTerminalOlderThan(DateTimeInterface $cutoff): int;
}
