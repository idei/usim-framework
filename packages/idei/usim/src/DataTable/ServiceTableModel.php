<?php

declare(strict_types=1);

namespace Idei\Usim\DataTable;

use Idei\Usim\Components\Table;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\Table\TableListable;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\TablePageResult;
use Idei\Usim\DTOs\TableQuery;
use Idei\Usim\Services\Jobs\UsimJobTracker;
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
        $columns = $this->service instanceof TableListable
            ? $this->service->tableColumns()
            : [
                'label' => ['label' => 'Item', 'sort_by' => 'label'],
                'subtitle' => ['label' => 'Details', 'sort_by' => 'subtitle'],
                'badge' => ['label' => 'Status', 'sort_by' => 'badge', 'width' => 140],
            ];

        if ($this->tableBuilder->getJobSubject() !== null && ! array_key_exists('job_status', $columns)) {
            $label = __('usim::jobs.columns.status');
            $columns['job_status'] = [
                'label' => is_string($label) && $label !== 'usim::jobs.columns.status' ? $label : 'Job Status',
                'width' => 180,
            ];
        }

        return $columns;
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
            return $this->enrichRowsWithJobStatus($this->service->queryTable($query));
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

        return $this->enrichRowsWithJobStatus(TablePageResult::fromRows($rows, new TableQuery(
            page: $query->page,
            perPage: $query->perPage,
            search: null,
            sortBy: $query->sortBy,
            sortDirection: $query->sortDirection,
        )));
    }

    private function enrichRowsWithJobStatus(TablePageResult $result): TablePageResult
    {
        $subject = $this->tableBuilder->getJobSubject();
        if ($subject === null || $result->rows === []) {
            return $result;
        }

        $ids = [];
        foreach ($result->rows as $row) {
            $rawId = $row['_model_id'] ?? $row['id'] ?? null;
            if (is_int($rawId) || (is_string($rawId) && trim($rawId) !== '')) {
                $ids[] = $rawId;
            }
        }

        $latestJobs = $ids !== [] ? app(UsimJobTracker::class)->latestBySubjects($subject, $ids) : [];
        $enriched = [];

        foreach ($result->rows as $row) {
            $rawId = $row['_model_id'] ?? $row['id'] ?? null;
            $key = (is_int($rawId) || is_string($rawId)) ? (string) $rawId : '';
            $job = $key !== '' ? ($latestJobs[$key] ?? null) : null;
            $row['job_status'] = $job !== null ? $job->inlineBadgeText() : '—';
            $enriched[] = $row;
        }

        return new TablePageResult(
            rows: $enriched,
            total: $result->total,
            page: $result->page,
            perPage: $result->perPage,
        );
    }
}
