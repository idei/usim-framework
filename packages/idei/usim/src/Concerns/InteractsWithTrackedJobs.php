<?php

declare(strict_types=1);

namespace Idei\Usim\Concerns;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\CardGrid;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Table;
use Idei\Usim\Components\Timer;
use Idei\Usim\DTOs\Persistence\JobRecord;
use Idei\Usim\Enums\Style;
use Idei\Usim\Screen;
use Idei\Usim\Services\Jobs\UsimJobTracker;
use Illuminate\Support\Str;
use ReflectionProperty;

/**
 * Reusable Octane-safe async job monitoring mixin for USIM Screens (Mode B inline status).
 *
 * Designed to compose cleanly alongside `InteractsWithMasterDetail` or standalone Screens
 * (such as AI Chatbots) with ZERO trait method collisions:
 * - Does NOT declare `postLoadUI()`, `updateUI()`, `subscribedTopics()`, or `onRefresh()`.
 * - Auto-discovered via `Screen::getDeclaredTopics()` (`trackedJobTopics()`) and
 *   `ScreenLifecycleOrchestrator::finalizeEventContext()` (`synchronizeTrackedJobsLifecycle()`).
 *
 * @mixin Screen
 */
trait InteractsWithTrackedJobs
{
    protected bool $state_notify_job_email = false;

    protected ?string $state_last_tracked_job_id = null;

    protected bool $state_adaptive_timer_active = false;

    protected function jobTracker(): UsimJobTracker
    {
        return app(UsimJobTracker::class);
    }

    /**
     * Canonical polymorphic `subject_type` used to scope tracked jobs for this Screen.
     * Reuses `crudMutationTopic()` automatically when composed with `InteractsWithMasterDetail`.
     */
    protected function trackedJobSubjectType(): string
    {
        if (method_exists($this, 'crudMutationTopic')) {
            $topic = $this->crudMutationTopic();
            if (is_string($topic) && trim($topic) !== '') {
                return trim($topic);
            }
        }

        $normalized = ltrim(static::class, '\\');
        if (str_starts_with($normalized, 'App\\UI\\Screens\\')) {
            $normalized = substr($normalized, strlen('App\\UI\\Screens\\'));
        } elseif (str_starts_with($normalized, 'Idei\\Usim\\Screens\\')) {
            $normalized = substr($normalized, strlen('Idei\\Usim\\Screens\\'));
        }

        $segments = array_values(array_filter(
            array_map(static fn (string $seg): string => Str::snake(trim($seg)), explode('\\', $normalized)),
            static fn (string $seg): bool => $seg !== '',
        ));

        return $segments !== [] ? implode('.', $segments) : 'screen';
    }

    /**
     * Resolve the currently focused subject ID on this Screen (selected record ID in Master-Detail
     * screens, or `'screen'` for free-form/conversational screens).
     */
    protected function resolveActiveTrackedSubjectId(): int|string|null
    {
        if (property_exists($this, 'state_selected_id')) {
            $reflection = new ReflectionProperty($this, 'state_selected_id');
            if ($reflection->isInitialized($this)) {
                $selectedId = $reflection->getValue($this);
                if (is_int($selectedId) || (is_string($selectedId) && trim($selectedId) !== '')) {
                    return $selectedId;
                }
            }

            return null;
        }

        return 'screen';
    }

    /**
     * Domain topics automatically merged into `Screen::getDeclaredTopics()`.
     *
     * @return list<string>
     */
    public function trackedJobTopics(): array
    {
        return [UsimJobTracker::topicForSubject($this->trackedJobSubjectType())];
    }

    protected function trackedJobAdaptivePollIntervalMs(): int
    {
        return 2000;
    }

    protected function shouldNotifyTrackedJobByEmail(?bool $explicit = null): bool
    {
        if ($explicit !== null) {
            return $explicit;
        }

        $checkbox = $this->resolveTrackedJobComponent('chk_notify_job_email');
        if ($checkbox instanceof Checkbox) {
            return (bool) $checkbox->get('checked', $this->state_notify_job_email);
        }

        return $this->state_notify_job_email;
    }

    /**
     * Enqueue a tracked background job scoped to this Screen's subject and current opt-in email choice.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function dispatchTrackedJob(
        object $queueJob,
        int|string|null $subjectId = null,
        ?bool $notifyEmail = null,
        ?string $correlationId = null,
        array $payload = [],
        ?string $stageLabel = null,
    ): JobRecord {
        $resolvedSubjectId = $subjectId ?? $this->resolveActiveTrackedSubjectId();
        $resolvedNotifyEmail = $this->shouldNotifyTrackedJobByEmail($notifyEmail);

        $record = $this->jobTracker()->enqueue($queueJob, [
            'subject_type' => $this->trackedJobSubjectType(),
            'subject_id' => $resolvedSubjectId,
            'correlation_id' => $correlationId,
            'notify_email' => $resolvedNotifyEmail,
            'topic' => UsimJobTracker::topicForSubject($this->trackedJobSubjectType()),
            'stage_label' => $stageLabel,
            'payload' => $payload,
        ]);

        $this->state_last_tracked_job_id = $record->id;
        $this->synchronizeTrackedJobsLifecycle(reload: false);

        return $record;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onToggleJobEmailOptIn(array $params = []): void
    {
        $raw = $params['checked'] ?? $params['chk_notify_job_email'] ?? $params['value'] ?? false;
        $checked = is_bool($raw) ? $raw : filter_var($raw, FILTER_VALIDATE_BOOLEAN);

        $this->state_notify_job_email = $checked;

        $checkbox = $this->resolveTrackedJobComponent('chk_notify_job_email');
        if ($checkbox instanceof Checkbox) {
            $checkbox->checked($checked);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onCancelTrackedJob(array $params = []): void
    {
        $jobId = $this->resolveActionJobId($params);
        if ($jobId === null) {
            return;
        }

        $cancelled = $this->jobTracker()->cancel($jobId);
        if ($cancelled !== null) {
            $this->toast($this->translateTrackedJobMessage('usim::jobs.messages.cancelled', 'Background task cancelled.'), 'info');
        }

        $this->synchronizeTrackedJobsLifecycle(reload: false);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRetryTrackedJob(array $params = []): void
    {
        $jobId = $this->resolveActionJobId($params);
        if ($jobId === null) {
            return;
        }

        $retried = $this->jobTracker()->retry($jobId);
        if ($retried !== null) {
            $this->state_last_tracked_job_id = $retried->id;
            $this->toast($this->translateTrackedJobMessage('usim::jobs.messages.retried', 'Background task re-queued.'), 'info');
        }

        $this->synchronizeTrackedJobsLifecycle(reload: false);
    }

    protected function latestTrackedJob(int|string|null $subjectId = null, ?string $correlationId = null): ?JobRecord
    {
        $resolvedSubjectId = $subjectId ?? $this->resolveActiveTrackedSubjectId();
        if ($resolvedSubjectId === null) {
            return null;
        }

        return $this->jobTracker()->latestForSubject(
            $this->trackedJobSubjectType(),
            $resolvedSubjectId,
            $correlationId,
        );
    }

    /**
     * @param  list<int|string>  $subjectIds
     * @return array<string, JobRecord>
     */
    protected function trackedJobsForSubjects(array $subjectIds): array
    {
        return $this->jobTracker()->latestBySubjects($this->trackedJobSubjectType(), $subjectIds);
    }

    /**
     * Batch-resolve latest job records per correlation ID (ideal for AI Chatbot message turns).
     *
     * @param  list<string>  $correlationIds
     * @return array<string, JobRecord>
     */
    protected function trackedJobsForCorrelationIds(int|string $subjectId, array $correlationIds): array
    {
        return $this->jobTracker()->latestByCorrelations(
            $this->trackedJobSubjectType(),
            $subjectId,
            $correlationIds,
        );
    }

    protected function hasActiveTrackedJobs(int|string|null $subjectId = null): bool
    {
        return $this->jobTracker()->hasActiveJobs(
            subjectType: $this->trackedJobSubjectType(),
            subjectId: $subjectId,
        );
    }

    /**
     * Automatically invoked by `ScreenLifecycleOrchestrator::finalizeEventContext()`.
     * Keeps collection `job_subject` bindings, vendor-first fallback labels, inline status
     * label, run-button enabled state, and adaptive polling Timer synchronized.
     */
    public function synchronizeTrackedJobsLifecycle(bool $reload = false): void
    {
        $subjectType = $this->trackedJobSubjectType();
        $newlyBound = false;

        $table = $this->resolveTrackedJobComponent('tbl_items');
        if ($table instanceof Table && $table->getJobSubject() === null) {
            $table->jobSubject($subjectType);
            $newlyBound = true;
        }

        $grid = $this->resolveTrackedJobComponent('grd_items');
        if ($grid instanceof CardGrid && $grid->getJobSubject() === null) {
            $grid->jobSubject($subjectType);
            $newlyBound = true;
        }

        $list = $this->resolveTrackedJobComponent('lst_items');
        if ($list instanceof ItemList && $list->getJobSubject() === null) {
            $list->jobSubject($subjectType);
            $newlyBound = true;
        }

        if ($reload && $newlyBound) {
            if ($table instanceof Table) {
                $table->refresh();
            }
            if ($grid instanceof CardGrid) {
                $grid->reload();
            }
            if ($list instanceof ItemList) {
                $list->refreshFromService();
            }
        }

        $checkbox = $this->resolveTrackedJobComponent('chk_notify_job_email');
        if ($checkbox instanceof Checkbox) {
            $currentLabel = $checkbox->get('label');
            if (! is_string($currentLabel) || trim($currentLabel) === '') {
                $checkbox->label($this->translateTrackedJobMessage(
                    'usim::jobs.actions.notify_email',
                    'Notify me by email when finished',
                ));
            }
            $checkbox->checked($this->state_notify_job_email);
        }

        $activeSubjectId = $this->resolveActiveTrackedSubjectId();
        $activeJob = $activeSubjectId !== null ? $this->latestTrackedJob($activeSubjectId) : null;

        $statusLabel = $this->resolveTrackedJobComponent('lbl_job_status');
        if ($statusLabel instanceof NewLabel) {
            if ($activeJob !== null) {
                $statusLabel->text($activeJob->inlineBadgeText())->style($activeJob->status->style());
            } else {
                $statusLabel
                    ->text($this->translateTrackedJobMessage('usim::jobs.labels.idle', 'Idle'))
                    ->style(Style::SECONDARY);
            }
        }

        $runButton = $this->resolveTrackedJobComponent('btn_run_job');
        if ($runButton instanceof Button) {
            $currentLabel = $runButton->get('label');
            if (! is_string($currentLabel) || trim($currentLabel) === '') {
                $runButton->label($this->translateTrackedJobMessage(
                    'usim::jobs.actions.run',
                    'Run async task',
                ));
            }

            $shouldEnable = $activeSubjectId !== null && ($activeJob === null || ! $activeJob->isActive());
            $runButton->enabled($shouldEnable);
        }

        $timer = $this->resolveTrackedJobComponent('tmr_auto_refresh');
        if ($timer instanceof Timer) {
            $hasActive = $this->jobTracker()->hasActiveJobs(subjectType: $subjectType);
            $rawInterval = $timer->get('interval', 0);
            $currentInterval = is_numeric($rawInterval) ? (int) $rawInterval : 0;

            if ($hasActive && $currentInterval === 0) {
                $timer->every($this->trackedJobAdaptivePollIntervalMs())->enabled(true);
                $this->state_adaptive_timer_active = true;
            } elseif (! $hasActive && $this->state_adaptive_timer_active) {
                $timer->interval(0)->repeat(false);
                $this->state_adaptive_timer_active = false;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function resolveActionJobId(array $params): ?string
    {
        $rawId = $params['job_id'] ?? $params['id'] ?? $this->state_last_tracked_job_id;
        if (is_string($rawId) && trim($rawId) !== '') {
            return trim($rawId);
        }

        return null;
    }

    private function resolveTrackedJobComponent(string $propertyName): mixed
    {
        if (! property_exists($this, $propertyName)) {
            return null;
        }

        $reflection = new ReflectionProperty($this, $propertyName);
        if (! $reflection->isInitialized($this)) {
            return null;
        }

        return $reflection->getValue($this);
    }

    private function translateTrackedJobMessage(string $key, string $fallback): string
    {
        $translated = __($key);

        return is_string($translated) && $translated !== '' && $translated !== $key
            ? $translated
            : $fallback;
    }
}
