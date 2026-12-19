<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use DateTimeInterface;
use Idei\Usim\Contracts\Repositories\JobRepositoryInterface;
use Idei\Usim\DTOs\Persistence\JobRecord;
use Idei\Usim\Enums\JobStatus;
use Idei\Usim\Models\UsimJob;
use Idei\Usim\Persistence\Support\JobCollectionEvaluator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Eloquent-backed JobRepositoryInterface persisting tracked jobs in the `usim_jobs` table.
 */
class EloquentJobRepository implements JobRepositoryInterface
{
    public function find(string $id): ?JobRecord
    {
        $trimmed = trim($id);
        if ($trimmed === '') {
            return null;
        }

        $model = UsimJob::query()->find($trimmed);

        return $model instanceof UsimJob ? $this->toRecord($model) : null;
    }

    public function all(array $filters = [], int $limit = 100): array
    {
        $query = UsimJob::query();

        if (isset($filters['subject_type']) && is_string($filters['subject_type']) && $filters['subject_type'] !== '') {
            $query->where('subject_type', $filters['subject_type']);
        }

        if (isset($filters['subject_id']) && is_scalar($filters['subject_id']) && (string) $filters['subject_id'] !== '') {
            $query->where('subject_id', (string) $filters['subject_id']);
        }

        if (isset($filters['correlation_id']) && is_string($filters['correlation_id']) && $filters['correlation_id'] !== '') {
            $query->where('correlation_id', $filters['correlation_id']);
        }

        if (isset($filters['actor_id']) && is_scalar($filters['actor_id']) && (string) $filters['actor_id'] !== '') {
            $query->where('actor_id', (string) $filters['actor_id']);
        }

        if (isset($filters['topic']) && is_string($filters['topic']) && $filters['topic'] !== '') {
            $query->where('topic', $filters['topic']);
        }

        if (($filters['active_only'] ?? false) === true) {
            $query->whereIn('status', [JobStatus::QUEUED->value, JobStatus::RUNNING->value]);
        }

        if (isset($filters['status'])) {
            $expected = $filters['status'] instanceof JobStatus
                ? $filters['status']->value
                : (is_string($filters['status']) ? $filters['status'] : null);
            if ($expected !== null && $expected !== '') {
                $query->where('status', $expected);
            }
        }

        $query->orderByDesc('updated_at')->orderByDesc('created_at')->orderByDesc('id');

        if ($limit > 0) {
            $query->limit($limit);
        }

        return array_values(array_map(
            fn (UsimJob $model): JobRecord => $this->toRecord($model),
            $query->get()->all(),
        ));
    }

    public function latestForSubject(string $subjectType, int|string $subjectId, ?string $correlationId = null): ?JobRecord
    {
        $query = UsimJob::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', (string) $subjectId);

        if ($correlationId !== null && trim($correlationId) !== '') {
            $query->where('correlation_id', trim($correlationId));
        }

        $query->orderByRaw('CASE WHEN status IN (?, ?) THEN 0 ELSE 1 END', [
            JobStatus::QUEUED->value,
            JobStatus::RUNNING->value,
        ])->orderByDesc('updated_at')->orderByDesc('created_at')->orderByDesc('id');

        $model = $query->first();

        return $model instanceof UsimJob ? $this->toRecord($model) : null;
    }

    public function latestBySubjects(string $subjectType, array $subjectIds): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (int|string $id): string => trim((string) $id), $subjectIds),
            static fn (string $id): bool => $id !== '',
        )));

        if ($normalized === []) {
            return [];
        }

        $models = UsimJob::query()
            ->where('subject_type', $subjectType)
            ->whereIn('subject_id', $normalized)
            ->orderByRaw('CASE WHEN status IN (?, ?) THEN 0 ELSE 1 END', [
                JobStatus::QUEUED->value,
                JobStatus::RUNNING->value,
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        /** @var array<string, JobRecord> $selected */
        $selected = [];

        foreach ($models as $model) {
            $record = $this->toRecord($model);
            if ($record->subjectId === null) {
                continue;
            }
            if (! isset($selected[$record->subjectId]) || JobCollectionEvaluator::isMoreRelevant($record, $selected[$record->subjectId])) {
                $selected[$record->subjectId] = $record;
            }
        }

        return $selected;
    }

    public function latestByCorrelations(string $subjectType, int|string $subjectId, array $correlationIds): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (string $id): string => trim($id), $correlationIds),
            static fn (string $id): bool => $id !== '',
        )));

        if ($normalized === []) {
            return [];
        }

        $models = UsimJob::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', (string) $subjectId)
            ->whereIn('correlation_id', $normalized)
            ->orderByRaw('CASE WHEN status IN (?, ?) THEN 0 ELSE 1 END', [
                JobStatus::QUEUED->value,
                JobStatus::RUNNING->value,
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        /** @var array<string, JobRecord> $selected */
        $selected = [];

        foreach ($models as $model) {
            $record = $this->toRecord($model);
            if ($record->correlationId === null) {
                continue;
            }
            if (! isset($selected[$record->correlationId]) || JobCollectionEvaluator::isMoreRelevant($record, $selected[$record->correlationId])) {
                $selected[$record->correlationId] = $record;
            }
        }

        return $selected;
    }

    public function hasActiveJobs(
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        int|string|null $actorId = null,
        ?string $topic = null,
    ): bool {
        $query = UsimJob::query()->whereIn('status', [
            JobStatus::QUEUED->value,
            JobStatus::RUNNING->value,
        ]);

        if ($subjectType !== null && $subjectType !== '') {
            $query->where('subject_type', $subjectType);
        }

        if ($subjectId !== null && (string) $subjectId !== '') {
            $query->where('subject_id', (string) $subjectId);
        }

        if ($actorId !== null && (string) $actorId !== '') {
            $query->where('actor_id', (string) $actorId);
        }

        if ($topic !== null && $topic !== '') {
            $query->where('topic', $topic);
        }

        return $query->exists();
    }

    public function upsert(JobRecord $job): JobRecord
    {
        $id = trim($job->id) !== '' ? trim($job->id) : (string) Str::uuid();

        $model = UsimJob::query()->find($id) ?? new UsimJob;
        $model->fill([
            'id' => $id,
            'job_class' => $job->jobClass,
            'queue' => $job->queue,
            'topic' => $job->topic,
            'status' => $job->status->value,
            'progress' => max(0, min(100, $job->progress)),
            'stage_label' => $job->stageLabel,
            'subject_type' => $job->subjectType,
            'subject_id' => $job->subjectId,
            'correlation_id' => $job->correlationId,
            'actor_id' => $job->actorId,
            'notify_email' => $job->notifyEmail,
            'notify_email_address' => $job->notifyEmailAddress,
            'notified_at' => $this->parseDate($job->notifiedAt),
            'payload' => $job->payload,
            'result' => $job->result,
            'error_message' => $job->errorMessage,
            'started_at' => $this->parseDate($job->startedAt),
            'finished_at' => $this->parseDate($job->finishedAt),
        ]);
        $model->save();

        return $this->toRecord($model);
    }

    public function delete(string $id): bool
    {
        $trimmed = trim($id);
        if ($trimmed === '') {
            return false;
        }

        return UsimJob::query()->where('id', $trimmed)->delete() > 0;
    }

    public function pruneTerminalOlderThan(DateTimeInterface $cutoff): int
    {
        $deleted = UsimJob::query()
            ->whereIn('status', [
                JobStatus::COMPLETED->value,
                JobStatus::FAILED->value,
                JobStatus::CANCELLED->value,
            ])
            ->where(static function ($query) use ($cutoff): void {
                $query->where('finished_at', '<', $cutoff)
                    ->orWhere(static function ($inner) use ($cutoff): void {
                        $inner->whereNull('finished_at')
                            ->where('updated_at', '<', $cutoff);
                    });
            })
            ->delete();

        return is_numeric($deleted) ? (int) $deleted : 0;
    }

    private function toRecord(UsimJob $model): JobRecord
    {
        $status = JobStatus::tryFrom($model->status) ?? JobStatus::QUEUED;
        /** @var array<string, mixed> $payload */
        $payload = is_array($model->payload) ? $model->payload : [];
        /** @var array<string, mixed> $result */
        $result = is_array($model->result) ? $model->result : [];

        return new JobRecord(
            id: $model->id,
            jobClass: $model->job_class,
            topic: $model->topic,
            status: $status,
            progress: max(0, min(100, $model->progress)),
            stageLabel: $model->stage_label,
            subjectType: $model->subject_type,
            subjectId: $model->subject_id,
            correlationId: $model->correlation_id,
            actorId: $model->actor_id,
            notifyEmail: $model->notify_email,
            notifyEmailAddress: $model->notify_email_address,
            notifiedAt: $model->notified_at?->toIso8601String(),
            queue: $model->queue,
            payload: $payload,
            result: $result,
            errorMessage: $model->error_message,
            startedAt: $model->started_at?->toIso8601String(),
            finishedAt: $model->finished_at?->toIso8601String(),
            createdAt: $model->created_at?->toIso8601String(),
            updatedAt: $model->updated_at?->toIso8601String(),
        );
    }

    private function parseDate(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value);
    }
}
