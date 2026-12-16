<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

/**
 * Immutable query specification for filtering, sorting, and paginating translation keys.
 */
final readonly class TranslationQueryCriteria
{
    public function __construct(
        public string $search = '',
        public ?string $group = null,
        public ?string $missingInLocale = null,
        public ?bool $needsReview = null,
        public bool $activeOnly = true,
        public string $sortBy = 'key',
        public string $sortDirection = 'asc',
        public int $page = 1,
        public int $perPage = 50,
    ) {}

    public function normalizedSearch(): string
    {
        return trim($this->search);
    }

    public function normalizedGroup(): ?string
    {
        if ($this->group === null) {
            return null;
        }

        $trimmed = trim($this->group);

        return ($trimmed === '' || strtolower($trimmed) === 'all') ? null : $trimmed;
    }

    public function normalizedSortBy(): string
    {
        return in_array($this->sortBy, ['key', 'group'], true) ? $this->sortBy : 'key';
    }

    /**
     * @return 'asc'|'desc'
     */
    public function normalizedDirection(): string
    {
        return strtolower($this->sortDirection) === 'desc' ? 'desc' : 'asc';
    }

    public function normalizedPage(): int
    {
        return max(1, $this->page);
    }

    public function normalizedPerPage(): int
    {
        return max(1, min($this->perPage, 200));
    }
}
