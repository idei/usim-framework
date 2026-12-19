<?php

declare(strict_types=1);

namespace Idei\Usim\Jobs\Concerns;

use Idei\Usim\Services\Jobs\UsimJobTracker;
use ReflectionClass;
use ReflectionProperty;
use Throwable;

/**
 * Adds USIM lifecycle progress tracking, cooperative cancellation, retry payload capture,
 * and automatic failure reporting to any Laravel `ShouldQueue` Job class.
 *
 * Intentionally does NOT compose `Queueable` so consuming Job classes never hit trait collisions.
 */
trait TracksUsimJob
{
    public ?string $trackedJobId = null;

    public function setTrackedJobId(string $id): static
    {
        $this->trackedJobId = $id;

        return $this;
    }

    public function getTrackedJobId(): ?string
    {
        return $this->trackedJobId;
    }

    /**
     * Capture public scalar/array constructor properties for safe `retry()` reconstruction.
     *
     * @return array<string, mixed>
     */
    public function trackedJobPayload(): array
    {
        $ignored = [
            'trackedJobId',
            'job',
            'connection',
            'queue',
            'chainConnection',
            'chainQueue',
            'chainCatchCallbacks',
            'delay',
            'afterCommit',
            'middleware',
            'chained',
            'batchId',
            'deleteWhenMissingModels',
            'tries',
            'maxExceptions',
            'timeout',
            'failOnTimeout',
            'backoff',
            'uniqueId',
            'uniqueFor',
        ];

        $payload = [];
        $reflection = new ReflectionClass($this);

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || ! $property->isInitialized($this)) {
                continue;
            }

            $name = $property->getName();
            if (in_array($name, $ignored, true)) {
                continue;
            }

            $value = $property->getValue($this);
            if ($value === null || is_scalar($value) || is_array($value)) {
                $payload[$name] = $value;
            }
        }

        return $payload;
    }

    protected function startTrackedJob(?string $stageLabel = null, int $progress = 5): void
    {
        if ($this->trackedJobId === null || $this->trackedJobId === '') {
            return;
        }

        app(UsimJobTracker::class)->markRunning($this->trackedJobId, $stageLabel, $progress);
    }

    /**
     * @param  array<string, mixed>  $partialResult
     */
    protected function reportProgress(int $progress, ?string $stageLabel = null, array $partialResult = []): void
    {
        if ($this->trackedJobId === null || $this->trackedJobId === '') {
            return;
        }

        app(UsimJobTracker::class)->reportProgress($this->trackedJobId, $progress, $stageLabel, $partialResult);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    protected function completeTrackedJob(array $result = [], ?string $stageLabel = null): void
    {
        if ($this->trackedJobId === null || $this->trackedJobId === '') {
            return;
        }

        app(UsimJobTracker::class)->markCompleted($this->trackedJobId, $result, $stageLabel);
    }

    protected function failTrackedJob(Throwable|string $error): void
    {
        if ($this->trackedJobId === null || $this->trackedJobId === '') {
            return;
        }

        app(UsimJobTracker::class)->markFailed($this->trackedJobId, $error);
    }

    protected function isTrackedJobCancelled(): bool
    {
        if ($this->trackedJobId === null || $this->trackedJobId === '') {
            return false;
        }

        $record = app(UsimJobTracker::class)->find($this->trackedJobId);

        return $record !== null && $record->status === \Idei\Usim\Enums\JobStatus::CANCELLED;
    }

    public function failed(?Throwable $exception = null): void
    {
        $this->failTrackedJob($exception ?? 'Job failed.');
    }
}
