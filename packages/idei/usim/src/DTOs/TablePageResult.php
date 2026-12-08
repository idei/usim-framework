<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs;

/**
 * Immutable paginated result returned by a `TableListable` service.
 */
final readonly class TablePageResult
{
    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(
        public array $rows,
        public int $total,
        public int $page = 1,
        public int $perPage = 10,
    ) {}

    /**
     * Filter, sort, and slice an in-memory row collection according to `$query`.
     *
     * @param  list<array<string, mixed>>  $allRows
     */
    public static function fromRows(array $allRows, TableQuery $query): self
    {
        $filtered = self::filterRows($allRows, $query->search);
        $sorted = self::sortRows($filtered, $query->sortBy, $query->sortDirection);

        $total = count($sorted);
        $totalPages = $total > 0 ? (int) ceil($total / $query->perPage) : 1;
        $safePage = min($query->page, $totalPages);
        $offset = ($safePage - 1) * $query->perPage;

        return new self(
            rows: array_values(array_slice($sorted, $offset, $query->perPage)),
            total: $total,
            page: $safePage,
            perPage: $query->perPage,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function filterRows(array $rows, ?string $search): array
    {
        if ($search === null || $search === '') {
            return $rows;
        }

        $needle = mb_strtolower($search);

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => self::rowMatchesSearch($row, $needle)
        ));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function rowMatchesSearch(array $row, string $needle): bool
    {
        foreach ($row as $key => $value) {
            if (str_starts_with((string) $key, '_')) {
                continue;
            }
            if (is_scalar($value) && str_contains(mb_strtolower((string) $value), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function sortRows(array $rows, ?string $sortBy, string $direction): array
    {
        if ($sortBy === null || $sortBy === '' || count($rows) < 2) {
            return $rows;
        }

        $multiplier = $direction === 'desc' ? -1 : 1;
        usort($rows, static function (array $a, array $b) use ($sortBy, $multiplier): int {
            $va = $a[$sortBy] ?? '';
            $vb = $b[$sortBy] ?? '';

            if (is_numeric($va) && is_numeric($vb)) {
                return ((float) $va <=> (float) $vb) * $multiplier;
            }

            $sa = is_scalar($va) ? mb_strtolower((string) $va) : '';
            $sb = is_scalar($vb) ? mb_strtolower((string) $vb) : '';

            return strcmp($sa, $sb) * $multiplier;
        });

        return $rows;
    }
}
