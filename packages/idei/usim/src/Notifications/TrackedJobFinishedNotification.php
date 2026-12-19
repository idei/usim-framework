<?php

declare(strict_types=1);

namespace Idei\Usim\Notifications;

use Idei\Usim\DTOs\Persistence\JobRecord;
use Idei\Usim\Enums\JobStatus;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Opt-in email notification sent when a tracked background job reaches a terminal state
 * (`completed` or `failed`). Intentionally does NOT implement `ShouldQueue` because it is
 * already delivered from the background worker executing the tracked job.
 */
class TrackedJobFinishedNotification extends Notification
{
    public function __construct(
        public readonly JobRecord $job,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $jobName = class_basename($this->job->jobClass);
        if ($jobName === '') {
            $jobName = 'Background Job';
        }

        $isFailed = $this->job->status === JobStatus::FAILED;
        $subjectKey = $isFailed ? 'usim::jobs.mail.failed_subject' : 'usim::jobs.mail.completed_subject';
        $bodyKey = $isFailed ? 'usim::jobs.mail.failed_body' : 'usim::jobs.mail.completed_body';

        $message = (new MailMessage)
            ->subject((string) __($subjectKey, ['job' => $jobName]))
            ->greeting((string) __('usim::jobs.mail.greeting'))
            ->line((string) __($bodyKey, ['job' => $jobName]));

        if ($this->job->stageLabel !== null && trim($this->job->stageLabel) !== '') {
            $message->line((string) __('usim::jobs.mail.stage_detail', ['stage' => $this->job->stageLabel]));
        }

        if ($isFailed && $this->job->errorMessage !== null && trim($this->job->errorMessage) !== '') {
            $message->line((string) __('usim::jobs.mail.error_detail', ['error' => $this->job->errorMessage]));
        }

        $screenUrl = $this->job->payload['screen_url'] ?? null;
        if (is_string($screenUrl) && trim($screenUrl) !== '') {
            $message->action((string) __('usim::jobs.mail.action_open'), trim($screenUrl));
        }

        return $message;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->job->toArray();
    }
}
