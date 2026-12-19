<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Jobs;

use Idei\Usim\Contracts\Repositories\JobRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\JobRecord;
use Idei\Usim\Enums\JobStatus;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Events\UsimTopicChanged;
use Idei\Usim\Notifications\TrackedJobFinishedNotification;
use Idei\Usim\UIChangesCollector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use ReflectionClass;
use RuntimeException;
use Throwable;

/**
 * Coordinates the full lifecycle of tracked async jobs (`usim_jobs`):
 * enqueueing, progressive updates, cooperative cancellation, retries,
 * opt-in email notifications, and Signal-then-Sync topic broadcasts.
 */
class UsimJobTracker
{
    public function __construct(
        private readonly JobRepositoryInterface $jobs,
        private readonly UserRepositoryInterface $users,
    ) {}

    public static function topicForSubject(?string $subjectType): string
    {
        $slug = $subjectType !== null ? trim($subjectType) : '';

        return 'jobs.'.($slug !== '' ? $slug : 'default');
    }

    /**
     * Persist a `QUEUED` `JobRecord` before dispatching `$queueJob` so even `QUEUE_CONNECTION=sync`
     * workers immediately see the persisted record during `handle()`.
     *
     * @param  array<string, mixed>  $options
     */
    public function enqueue(object $queueJob, array $options = []): JobRecord
    {
        $id = (string) Str::uuid();
        $subjectType = $this->nullableString($options['subject_type'] ?? null);
        $subjectId = $this->nullableScalarString($options['subject_id'] ?? null);
        $correlationId = $this->nullableString($options['correlation_id'] ?? null);
        $topic = $this->nullableString($options['topic'] ?? null) ?? self::topicForSubject($subjectType);
        $stageLabel = $this->nullableString($options['stage_label'] ?? null);
        $queue = $this->nullableString($options['queue'] ?? $this->readQueueProperty($queueJob));
        $actorId = $this->nullableScalarString($options['actor_id'] ?? Auth::id());
        $notifyEmail = (bool) ($options['notify_email'] ?? false);
        $notifyEmailAddress = $notifyEmail
            ? $this->resolveNotifyEmailAddress($options['notify_email_address'] ?? null, $actorId)
            : null;

        /** @var array<string, mixed> $jobPayload */
        $jobPayload = method_exists($queueJob, 'trackedJobPayload') && is_array($extracted = $queueJob->trackedJobPayload())
            ? $extracted
            : [];
        /** @var array<string, mixed> $extraPayload */
        $extraPayload = is_array($options['payload'] ?? null) ? $options['payload'] : [];
        $mergedPayload = array_merge($jobPayload, $extraPayload);

        $record = new JobRecord(
            id: $id,
            jobClass: $queueJob::class,
            topic: $topic,
            status: JobStatus::QUEUED,
            progress: 0,
            stageLabel: $stageLabel,
            subjectType: $subjectType,
            subjectId: $subjectId,
            correlationId: $correlationId,
            actorId: $actorId,
            notifyEmail: $notifyEmail,
            notifyEmailAddress: $notifyEmailAddress,
            queue: $queue,
            payload: $mergedPayload,
        );

        $persisted = $this->jobs->upsert($record);

        if (method_exists($queueJob, 'setTrackedJobId')) {
            $queueJob->setTrackedJobId($persisted->id);
        } elseif (property_exists($queueJob, 'trackedJobId')) {
            $queueJob->trackedJobId = $persisted->id;
        }

        $this->emitTopicSignal($persisted);

        try {
            Bus::dispatch($queueJob);
        } catch (Throwable $exception) {
            $this->markFailed($persisted->id, $exception);
            throw $exception;
        }

        return $this->jobs->find($persisted->id) ?? $persisted;
    }

    public function markRunning(string $id, ?string $stageLabel = null, int $progress = 5): ?JobRecord
    {
        $existing = $this->jobs->find($id);
        if ($existing === null || $existing->status === JobStatus::CANCELLED) {
            return $existing;
        }

        if ($existing->isTerminal()) {
            return $existing;
        }

        $updated = $this->jobs->upsert($existing->with(
            status: JobStatus::RUNNING,
            progress: max(0, min(99, max($existing->progress, $progress))),
            stageLabel: $stageLabel,
            startedAt: $existing->startedAt ?? now()->toIso8601String(),
        ));

        $this->emitTopicSignal($updated);

        return $updated;
    }

    /**
     * @param  array<string, mixed>  $partialResult
     */
    public function reportProgress(string $id, int $progress, ?string $stageLabel = null, array $partialResult = []): ?JobRecord
    {
        $existing = $this->jobs->find($id);
        if ($existing === null || $existing->status === JobStatus::CANCELLED || $existing->isTerminal()) {
            return $existing;
        }

        $mergedResult = $partialResult !== []
            ? array_merge($existing->result, $partialResult)
            : $existing->result;

        $updated = $this->jobs->upsert($existing->with(
            status: JobStatus::RUNNING,
            progress: max(0, min(99, $progress)),
            stageLabel: $stageLabel,
            result: $mergedResult,
            startedAt: $existing->startedAt ?? now()->toIso8601String(),
        ));

        $this->emitTopicSignal($updated);

        return $updated;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public function markCompleted(string $id, array $result = [], ?string $stageLabel = null): ?JobRecord
    {
        $existing = $this->jobs->find($id);
        if ($existing === null || $existing->status === JobStatus::CANCELLED) {
            return $existing;
        }

        $now = now()->toIso8601String();
        $mergedResult = $result !== [] ? array_merge($existing->result, $result) : $existing->result;

        $updated = $this->jobs->upsert($existing->with(
            status: JobStatus::COMPLETED,
            progress: 100,
            stageLabel: $stageLabel,
            result: $mergedResult,
            clearErrorMessage: true,
            startedAt: $existing->startedAt ?? $now,
            finishedAt: $now,
        ));

        $this->emitTopicSignal($updated);

        return $this->deliverOptInNotificationIfNeeded($updated);
    }

    public function markFailed(string $id, Throwable|string $error): ?JobRecord
    {
        $existing = $this->jobs->find($id);
        if ($existing === null || $existing->status === JobStatus::CANCELLED) {
            return $existing;
        }

        $message = $error instanceof Throwable ? $error->getMessage() : $error;
        $trimmedMessage = trim($message) !== '' ? trim($message) : 'Background job failed.';
        $now = now()->toIso8601String();

        $updated = $this->jobs->upsert($existing->with(
            status: JobStatus::FAILED,
            errorMessage: $trimmedMessage,
            startedAt: $existing->startedAt ?? $now,
            finishedAt: $now,
        ));

        $this->emitTopicSignal($updated);

        return $this->deliverOptInNotificationIfNeeded($updated);
    }

    public function cancel(string $id): ?JobRecord
    {
        $existing = $this->jobs->find($id);
        if ($existing === null || ! $existing->isActive()) {
            return $existing;
        }

        $updated = $this->jobs->upsert($existing->with(
            status: JobStatus::CANCELLED,
            finishedAt: now()->toIso8601String(),
        ));

        $this->emitTopicSignal($updated);

        return $updated;
    }

    public function retry(string $id, ?object $replacementJob = null): ?JobRecord
    {
        $existing = $this->jobs->find($id);
        if ($existing === null || ! in_array($existing->status, [JobStatus::FAILED, JobStatus::CANCELLED], true)) {
            return null;
        }

        $jobInstance = $replacementJob ?? $this->instantiateJobFromRecord($existing);

        return $this->enqueue($jobInstance, [
            'subject_type' => $existing->subjectType,
            'subject_id' => $existing->subjectId,
            'correlation_id' => $existing->correlationId,
            'actor_id' => $existing->actorId,
            'notify_email' => $existing->notifyEmail,
            'notify_email_address' => $existing->notifyEmailAddress,
            'topic' => $existing->topic,
            'payload' => $existing->payload,
            'queue' => $existing->queue,
        ]);
    }

    public function find(string $id): ?JobRecord
    {
        return $this->jobs->find($id);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<JobRecord>
     */
    public function all(array $filters = [], int $limit = 100): array
    {
        return $this->jobs->all($filters, $limit);
    }

    public function latestForSubject(string $subjectType, int|string $subjectId, ?string $correlationId = null): ?JobRecord
    {
        return $this->jobs->latestForSubject($subjectType, $subjectId, $correlationId);
    }

    /**
     * @param  list<int|string>  $subjectIds
     * @return array<string, JobRecord>
     */
    public function latestBySubjects(string $subjectType, array $subjectIds): array
    {
        return $this->jobs->latestBySubjects($subjectType, $subjectIds);
    }

    /**
     * @param  list<string>  $correlationIds
     * @return array<string, JobRecord>
     */
    public function latestByCorrelations(string $subjectType, int|string $subjectId, array $correlationIds): array
    {
        return $this->jobs->latestByCorrelations($subjectType, $subjectId, $correlationIds);
    }

    public function hasActiveJobs(
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        int|string|null $actorId = null,
        ?string $topic = null,
    ): bool {
        return $this->jobs->hasActiveJobs($subjectType, $subjectId, $actorId, $topic);
    }

    private function deliverOptInNotificationIfNeeded(JobRecord $record): JobRecord
    {
        if (! $record->notifyEmail || $record->notifiedAt !== null || ! $record->isTerminal()) {
            return $record;
        }

        if ($record->status === JobStatus::CANCELLED) {
            return $record;
        }

        $notified = $this->jobs->upsert($record->with(notifiedAt: now()->toIso8601String()));
        $notification = new TrackedJobFinishedNotification($notified);

        if ($notified->actorId !== null && $notified->actorId !== '') {
            $authenticatable = $this->users->findAuthenticatable($notified->actorId);
            if ($authenticatable !== null && method_exists($authenticatable, 'notify')) {
                $authenticatable->notify($notification);

                return $notified;
            }
        }

        $email = $notified->notifyEmailAddress;
        if (($email === null || $email === '') && $notified->actorId !== null && $notified->actorId !== '') {
            $email = $this->users->find($notified->actorId)?->email;
        }

        if (is_string($email) && trim($email) !== '') {
            Notification::route('mail', trim($email))->notify($notification);
        }

        return $notified;
    }

    private function emitTopicSignal(JobRecord $record): void
    {
        $version = $record->id.':'.$record->status->value.':'.$record->progress;

        event(new UsimEvent('topic_changed', [
            'topic' => $record->topic,
            'version' => $version,
        ]));

        if (app()->bound(UIChangesCollector::class)) {
            app(UIChangesCollector::class)->addBroadcastTopic($record->topic);
        }

        if ((bool) config('usim.broadcasting.enabled', false)) {
            try {
                broadcast(new UsimTopicChanged($record->topic, $version))->toOthers();
            } catch (Throwable $exception) {
                Log::warning('USIM tracked job broadcast failed; degrading gracefully to local/focus/polling refresh.', [
                    'topic' => $record->topic,
                    'job_id' => $record->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    private function instantiateJobFromRecord(JobRecord $record): object
    {
        $jobClass = $record->jobClass;
        if ($jobClass === '' || ! class_exists($jobClass)) {
            throw new RuntimeException("Cannot retry tracked job [{$record->id}]: class [{$jobClass}] not found.");
        }

        $reflection = new ReflectionClass($jobClass);
        $constructor = $reflection->getConstructor();
        if ($constructor === null || $constructor->getNumberOfParameters() === 0) {
            return $reflection->newInstance();
        }

        $arguments = [];
        foreach ($constructor->getParameters() as $parameter) {
            $name = $parameter->getName();
            if (array_key_exists($name, $record->payload)) {
                $arguments[] = $record->payload[$name];
            } elseif ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
            } elseif ($parameter->allowsNull()) {
                $arguments[] = null;
            } else {
                throw new RuntimeException(
                    "Cannot retry tracked job [{$record->id}]: missing payload parameter [\${$name}] for [{$jobClass}]."
                );
            }
        }

        return $reflection->newInstanceArgs($arguments);
    }

    private function resolveNotifyEmailAddress(mixed $explicit, ?string $actorId): ?string
    {
        $email = $this->nullableString($explicit);
        if ($email !== null) {
            return $email;
        }

        $user = Auth::user();
        if ($user !== null && isset($user->email) && is_string($user->email) && trim($user->email) !== '') {
            return trim($user->email);
        }

        if ($actorId !== null && $actorId !== '') {
            $record = $this->users->find($actorId);
            if ($record !== null && trim($record->email) !== '') {
                return trim($record->email);
            }
        }

        return null;
    }

    private function readQueueProperty(object $queueJob): ?string
    {
        if (property_exists($queueJob, 'queue') && is_string($queueJob->queue) && trim($queueJob->queue) !== '') {
            return trim($queueJob->queue);
        }

        return null;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function nullableScalarString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
