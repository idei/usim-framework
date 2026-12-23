<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

/**
 * Immutable result of applying a single file patcher during `php artisan usim:field`.
 */
final readonly class FieldPatchOutcome
{
    /**
     * @param  'patched'|'created'|'skipped'|'manual_required'  $status
     */
    public function __construct(
        public string $label,
        public string $path,
        public string $status,
        public string $summary,
        public ?string $newContent = null,
        public ?string $manualSnippet = null,
    ) {}

    public function hasWrite(): bool
    {
        return ($this->status === 'patched' || $this->status === 'created') && $this->newContent !== null;
    }
}
