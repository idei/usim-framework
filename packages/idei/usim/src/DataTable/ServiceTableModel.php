<?php

declare(strict_types=1);

namespace Idei\Usim\DataTable;

use Idei\Usim\Components\Table;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\Table\TableListable;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\TablePageResult;
use Idei\Usim\DTOs\TableQuery;
use InvalidArgumentException;

/**
 * Vendor-first `AbstractTableModel` adapter backed by any `TableListable` service
 * (with automatic fallback to `Listable` services), eliminating per-CRUD `*TableModel` boilerplate.
 */
final class ServiceTableModel extends AbstractTableModel
{
    private ?string $cachedSignature = null;

    private ?TablePageResult $cachedResult = null;

    public function __construct(
        Table $tableBuilder,
        private readonly object $service,
    ) {
        if (! ($service instanceof TableListable) && ! ($service instanceof Listable)) {
            throw new InvalidArgumentException(
                sprintf(
                    'Table service [%s] must implement %s or %s.',
                    $service::class,
                    TableListable::class,
                    Listable::class,
                )
            );
        }

        parent::__construct($tableBuilder);
    }

    public function getService(): object
    {
        return $this->service;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getColumns(): array
    {
        if ($this->service instanceof TableListable) {
            return $this->service->tableColumns();
        }

        return [
            'label' => ['label' => 'Item', 'sort_by' => 'label'],
            'subtitle' => ['label' => 'Details', 'sort_by' => 'subtitle'],
            'badge' => ['label' => 'Status', 'sort_by' => 'badge', 'width' => 140],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getFormattedPageData(int $currentPage, int $perPage): array
    {
        return $this->resolvePageResult($currentPage, $perPage)->rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getPageData(): array
    {
        $pagination = $this->getPaginationData();

        return $this->getFormattedPageData($pagination['current_page'], $pagination['per_page']);
    }

    protected function countTotal(): int
    {
        $pagination = $this->getPaginationData();

        return $this->resolvePageResult($pagination['current_page'], $pagination['per_page'])->total;
    }

    public function invalidateCache(): void
    {
        $this->cachedSignature = null;
        $this->cachedResult = null;
    }

    private function resolvePageResult(int $currentPage, int $perPage): TablePageResult
    {
        $query = new TableQuery(
            page: $currentPage,
            perPage: $perPage,
            search: $this->tableBuilder->getSearchTerm(),
            sortBy: $this->tableBuilder->getSortColumn(),
            sortDirection: $this->tableBuilder->getSortDirection() ?? 'asc',
        );

        $signature = implode('|', [
            (string) $query->page,
            (string) $query->perPage,
            $query->search ?? '',
            $query->sortBy ?? '',
            $query->sortDirection,
        ]);

        if ($this->cachedSignature === $signature && $this->cachedResult !== null) {
            return $this->cachedResult;
        }

        $result = $this->executeQuery($query);
        $this->cachedSignature = $signature;
        $this->cachedResult = $result;

        return $result;
    }

    private function executeQuery(TableQuery $query): TablePageResult
    {
        if ($this->service instanceof TableListable) {
            return $this->service->queryTable($query);
        }

        /** @var Listable $listable */
        $listable = $this->service;
        $rows = [];
        foreach ($listable->list($query->search ?? '') as $item) {
            if ($item instanceof ListItemDTO) {
                $rows[] = [
                    '_model_id' => $item->id,
                    'label' => $item->label,
                    'subtitle' => $item->subtitle ?? '—',
                    'badge' => $item->badge ?? '—',
                ];
            }
        }

        return TablePageResult::fromRows($rows, new TableQuery(
            page: $query->page,
            perPage: $query->perPage,
            search: null,
            sortBy: $query->sortBy,
            sortDirection: $query->sortDirection,
        ));
    }
}
