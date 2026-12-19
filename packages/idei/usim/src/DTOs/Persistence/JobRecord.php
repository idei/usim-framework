<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

use Idei\Usim\Enums\JobStatus;

/**
 * Immutable ORM-agnostic representation of a tracked asynchronous job run (`usim_jobs`).
 */
final readonly class JobRecord
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $result
     */
    public function __construct(
        public string $id,
        public string $jobClass,
        public string $topic,
        public JobStatus $status = JobStatus::QUEUED,
        public int $progress = 0,
        public ?string $stageLabel = null,
        public ?string $subjectType = null,
        public ?string $subjectId = null,
        public ?string $correlationId = null,
        public ?string $actorId = null,
        public bool $notifyEmail = false,
        public ?string $notifyEmailAddress = null,
        public ?string $notifiedAt = null,
        public ?string $queue = null,
        public array $payload = [],
        public array $result = [],
        public ?string $errorMessage = null,
        public ?string $startedAt = null,
        public ?string $finishedAt = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
    ) {}

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }

    /**
     * Create a new immutable instance overriding only the supplied fields.
     *
     * @param  array<string, mixed>|null  $payload
     * @param  array<string, mixed>|null  $result
     */
    public function with(
        ?string $jobClass = null,
        ?string $topic = null,
        ?JobStatus $status = null,
        ?int $progress = null,
        ?string $stageLabel = null,
        bool $clearStageLabel = false,
        ?string $subjectType = null,
        ?string $subjectId = null,
        ?string $correlationId = null,
        ?string $actorId = null,
        ?bool $notifyEmail = null,
        ?string $notifyEmailAddress = null,
        ?string $notifiedAt = null,
        ?string $queue = null,
        ?array $payload = null,
        ?array $result = null,
        ?string $errorMessage = null,
        bool $clearErrorMessage = false,
        ?string $startedAt = null,
        ?string $finishedAt = null,
        ?string $createdAt = null,
        ?string $updatedAt = null,
    ): self {
        return new self(
            id: $this->id,
            jobClass: $jobClass ?? $this->jobClass,
            topic: $topic ?? $this->topic,
            status: $status ?? $this->status,
            progress: $progress !== null ? max(0, min(100, $progress)) : $this->progress,
            stageLabel: $clearStageLabel ? null : ($stageLabel ?? $this->stageLabel),
            subjectType: $subjectType ?? $this->subjectType,
            subjectId: $subjectId ?? $this->subjectId,
            correlationId: $correlationId ?? $this->correlationId,
            actorId: $actorId ?? $this->actorId,
            notifyEmail: $notifyEmail ?? $this->notifyEmail,
            notifyEmailAddress: $notifyEmailAddress ?? $this->notifyEmailAddress,
            notifiedAt: $notifiedAt ?? $this->notifiedAt,
            queue: $queue ?? $this->queue,
            payload: $payload ?? $this->payload,
            result: $result ?? $this->result,
            errorMessage: $clearErrorMessage ? null : ($errorMessage ?? $this->errorMessage),
            startedAt: $startedAt ?? $this->startedAt,
            finishedAt: $finishedAt ?? $this->finishedAt,
            createdAt: $createdAt ?? $this->createdAt,
            updatedAt: $updatedAt ?? $this->updatedAt,
        );
    }

    /**
     * Concise inline status badge text for Mode B tables, card grids, item lists, and chat bubbles.
     */
    public function inlineBadgeText(?string $locale = null): string
    {
        $stage = $this->stageLabel !== null ? trim($this->stageLabel) : '';

        return match ($this->status) {
            JobStatus::QUEUED => '⏳ '.($stage !== '' ? $stage : $this->status->label($locale)),
            JobStatus::RUNNING => '⚙️ '.max(0, min(100, $this->progress)).'%'.($stage !== '' ? ' · '.$stage : ''),
            JobStatus::COMPLETED => '✅ '.($stage !== '' ? $stage : $this->status->label($locale)),
            JobStatus::FAILED => '❌ '.$this->status->label($locale),
            JobStatus::CANCELLED => '⏹ '.$this->status->label($locale),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'job_class' => $this->jobClass,
            'topic' => $this->topic,
            'status' => $this->status->value,
            'progress' => max(0, min(100, $this->progress)),
            'stage_label' => $this->stageLabel,
            'subject_type' => $this->subjectType,
            'subject_id' => $this->subjectId,
            'correlation_id' => $this->correlationId,
            'actor_id' => $this->actorId,
            'notify_email' => $this->notifyEmail,
            'notify_email_address' => $this->notifyEmailAddress,
            'notified_at' => $this->notifiedAt,
            'queue' => $this->queue,
            'payload' => $this->payload,
            'result' => $this->result,
            'error_message' => $this->errorMessage,
            'started_at' => $this->startedAt,
            'finished_at' => $this->finishedAt,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $rawStatus = $data['status'] ?? JobStatus::QUEUED->value;
        $status = $rawStatus instanceof JobStatus
            ? $rawStatus
            : (is_string($rawStatus) ? (JobStatus::tryFrom($rawStatus) ?? JobStatus::QUEUED) : JobStatus::QUEUED);

        $rawProgress = $data['progress'] ?? 0;
        $progress = is_numeric($rawProgress) ? max(0, min(100, (int) $rawProgress)) : 0;

        /** @var array<string, mixed> $payload */
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
        /** @var array<string, mixed> $result */
        $result = is_array($data['result'] ?? null) ? $data['result'] : [];

        return new self(
            id: self::stringValue($data['id'] ?? null) ?? '',
            jobClass: self::stringValue($data['job_class'] ?? $data['jobClass'] ?? null) ?? '',
            topic: self::stringValue($data['topic'] ?? null) ?? 'jobs.default',
            status: $status,
            progress: $progress,
            stageLabel: self::nullableString($data['stage_label'] ?? $data['stageLabel'] ?? null),
            subjectType: self::nullableString($data['subject_type'] ?? $data['subjectType'] ?? null),
            subjectId: self::nullableString($data['subject_id'] ?? $data['subjectId'] ?? null),
            correlationId: self::nullableString($data['correlation_id'] ?? $data['correlationId'] ?? null),
            actorId: self::nullableString($data['actor_id'] ?? $data['actorId'] ?? null),
            notifyEmail: (bool) ($data['notify_email'] ?? $data['notifyEmail'] ?? false),
            notifyEmailAddress: self::nullableString($data['notify_email_address'] ?? $data['notifyEmailAddress'] ?? null),
            notifiedAt: self::nullableString($data['notified_at'] ?? $data['notifiedAt'] ?? null),
            queue: self::nullableString($data['queue'] ?? null),
            payload: $payload,
            result: $result,
            errorMessage: self::nullableString($data['error_message'] ?? $data['errorMessage'] ?? null),
            startedAt: self::nullableString($data['started_at'] ?? $data['startedAt'] ?? null),
            finishedAt: self::nullableString($data['finished_at'] ?? $data['finishedAt'] ?? null),
            createdAt: self::nullableString($data['created_at'] ?? $data['createdAt'] ?? null),
            updatedAt: self::nullableString($data['updated_at'] ?? $data['updatedAt'] ?? null),
        );
    }

    private static function stringValue(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    private static function nullableString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
