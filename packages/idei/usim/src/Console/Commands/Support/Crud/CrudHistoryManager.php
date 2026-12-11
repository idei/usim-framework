<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud;

use Idei\Usim\Console\Commands\Support\ScaffoldHistoryManager;
use Illuminate\Filesystem\Filesystem;

/**
 * Dedicated LIFO history stack for `php artisan usim:crud` generations.
 */
final class CrudHistoryManager extends ScaffoldHistoryManager
{
    public function __construct(
        Filesystem $filesystem = new Filesystem,
        ?string $historyFilePath = null,
    ) {
        parent::__construct(
            filesystem: $filesystem,
            defaultFileName: '.usim-crud-history.json',
            entryIdPrefix: 'crud_',
            historyFilePath: $historyFilePath,
        );
    }
}
