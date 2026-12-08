<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs;

/**
 * Immutable query parameters dispatched to a `TableListable` service.
 */
final readonly class TableQuery
{
    public int $page;

    public int $perPage;

    public ?string $search;

    public ?string $sortBy;

    public string $sortDirection;

    public function __construct(
        int $page = 1,
        int $perPage = 10,
        ?string $search = null,
        ?string $sortBy = null,
        string $sortDirection = 'asc',
    ) {
        $this->page = max(1, $page);
        $this->perPage = max(1, min(200, $perPage));
        $trimmedSearch = $search !== null ? trim($search) : '';
        $this->search = $trimmedSearch !== '' ? $trimmedSearch : null;
        $trimmedSort = $sortBy !== null ? trim($sortBy) : '';
        $this->sortBy = $trimmedSort !== '' ? $trimmedSort : null;
        $this->sortDirection = strtolower(trim($sortDirection)) === 'desc' ? 'desc' : 'asc';
    }
}
