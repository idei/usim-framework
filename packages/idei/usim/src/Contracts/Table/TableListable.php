<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Table;

use Idei\Usim\DTOs\TablePageResult;
use Idei\Usim\DTOs\TableQuery;

/**
 * Contract for domain services that supply tabular column metadata and
 * paginated, searchable, sortable rows for a USIM `Table` component.
 */
interface TableListable
{
    /**
     * Column definitions keyed by column identifier.
     *
     * Example:
     * ```php
     * [
     *     'sku' => ['label' => 'SKU', 'sort_by' => 'sku', 'width' => 140],
     *     'name' => ['label' => 'Name', 'sort_by' => 'name'],
     * ]
     * ```
     *
     * @return array<string, array<string, mixed>>
     */
    public function tableColumns(): array;

    /**
     * Execute a read-only tabular query and return the requested page of rows.
     */
    public function queryTable(TableQuery $query): TablePageResult;
}
