<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use DateTimeInterface;
use Idei\Usim\Contracts\Repositories\JobRepositoryInterface;
use Idei\Usim\DTOs\Persistence\JobRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Idei\Usim\Persistence\Support\JobCollectionEvaluator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Filesystem-backed JobRepositoryInterface storing tracked jobs in `usim_jobs.json`.
 */
class PhpFileJobRepository implements JobRepositoryInterface
{
    private const MANIFEST_FILENAME = 'usim_jobs.json';

    private readonly string $storagePath;

    public function __construct(?string $storagePath = null)
    {
        $this->storagePath = AccessControlCollectionEvaluator::resolveStorageDirectory($storagePath);
    }

    public function find(string $id): ?JobRecord
    {
        $key = trim($id);
        if ($key === '') {
            return null;
        }

        return $this->readAllMap()[$key] ?? null;
    }

    public function all(array $filters = [], int $limit = 100): array
    {
        return JobCollectionEvaluator::filterAndSort($this->readAllMap(), $filters, $limit);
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

        $items = JobCollectionEvaluator::filterAndSort($this->readAllMap(), $filters, limit: 0);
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
        return JobCollectionEvaluator::latestBySubjects($this->readAllMap(), $subjectType, $subjectIds);
    }

    public function latestByCorrelations(string $subjectType, int|string $subjectId, array $correlationIds): array
    {
        return JobCollectionEvaluator::latestByCorrelations($this->readAllMap(), $subjectType, $subjectId, $correlationIds);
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

        return JobCollectionEvaluator::filterAndSort($this->readAllMap(), $filters, limit: 1) !== [];
    }

    public function upsert(JobRecord $job): JobRecord
    {
        $map = $this->readAllMap();
        $id = trim($job->id) !== '' ? trim($job->id) : (string) Str::uuid();
        $existing = $map[$id] ?? null;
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
            updatedAt: $now,
        );

        $map[$id] = $stored;
        $this->writeManifest($map);

        return $stored;
    }

    public function delete(string $id): bool
    {
        $key = trim($id);
        if ($key === '') {
            return false;
        }

        $map = $this->readAllMap();
        if (! isset($map[$key])) {
            return false;
        }

        unset($map[$key]);
        $this->writeManifest($map);

        return true;
    }

    public function pruneTerminalOlderThan(DateTimeInterface $cutoff): int
    {
        $map = $this->readAllMap();
        $pruned = 0;

        foreach ($map as $id => $record) {
            if (JobCollectionEvaluator::isTerminalOlderThan($record, $cutoff)) {
                unset($map[$id]);
                $pruned++;
            }
        }

        if ($pruned > 0) {
            $this->writeManifest($map);
        }

        return $pruned;
    }

    private function manifestPath(): string
    {
        return rtrim($this->storagePath, '/\\').'/'.self::MANIFEST_FILENAME;
    }

    /**
     * @return array<string, JobRecord>
     */
    private function readAllMap(): array
    {
        $path = $this->manifestPath();
        if (! File::exists($path)) {
            return [];
        }

        $raw = File::get($path);
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        /** @var array<string, JobRecord> $map */
        $map = [];
        foreach ($decoded as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            /** @var array<string, mixed> $entry */
            $record = JobRecord::fromArray($entry);
            if ($record->id !== '') {
                $map[$record->id] = $record;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, JobRecord>  $map
     */
    private function writeManifest(array $map): void
    {
        $path = $this->manifestPath();
        $dir = dirname($path);
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $payload = array_values(array_map(
            static fn (JobRecord $record): array => $record->toArray(),
            $map,
        ));

        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        File::put($path, is_string($encoded) ? $encoded."\n" : "[]\n");
    }
}
