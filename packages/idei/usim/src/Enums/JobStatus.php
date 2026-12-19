<?php

declare(strict_types=1);

namespace Idei\Usim\Enums;

/**
 * Canonical lifecycle status for vendor-first tracked asynchronous jobs (`usim_jobs`).
 */
enum JobStatus: string
{
    case QUEUED = 'queued';
    case RUNNING = 'running';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';

    public function isActive(): bool
    {
        return $this === self::QUEUED || $this === self::RUNNING;
    }

    public function isTerminal(): bool
    {
        return ! $this->isActive();
    }

    public function style(): Style
    {
        return match ($this) {
            self::QUEUED => Style::INFO,
            self::RUNNING => Style::PRIMARY,
            self::COMPLETED => Style::SUCCESS,
            self::FAILED => Style::DANGER,
            self::CANCELLED => Style::SECONDARY,
        };
    }

    public function label(?string $locale = null): string
    {
        $key = 'usim::jobs.status.'.$this->value;
        $translated = __($key, [], $locale);

        if (is_string($translated) && $translated !== '' && $translated !== $key) {
            return $translated;
        }

        return match ($this) {
            self::QUEUED => 'Queued',
            self::RUNNING => 'Running',
            self::COMPLETED => 'Completed',
            self::FAILED => 'Failed',
            self::CANCELLED => 'Cancelled',
        };
    }
}
