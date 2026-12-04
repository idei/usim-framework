<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

/**
 * ORM-agnostic paginated result envelope for USIM repositories.
 *
 * @template-covariant TItem of object
 */
final readonly class RepositoryPageResult
{
    /**
     * @param  list<TItem>  $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}

    public function totalPages(): int
    {
        if ($this->perPage <= 0) {
            return 1;
        }

        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function hasNextPage(): bool
    {
        return $this->page < $this->totalPages();
    }

    public function hasPreviousPage(): bool
    {
        return $this->page > 1;
    }
}
