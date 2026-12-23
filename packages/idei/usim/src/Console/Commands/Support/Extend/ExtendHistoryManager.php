<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Extend;

use Idei\Usim\Console\Commands\Support\ScaffoldHistoryManager;
use Illuminate\Filesystem\Filesystem;

/**
 * Dedicated LIFO history stack for `php artisan usim:extend` generations.
 */
final class ExtendHistoryManager extends ScaffoldHistoryManager
{
    public function __construct(
        Filesystem $filesystem = new Filesystem,
        ?string $historyFilePath = null,
    ) {
        parent::__construct(
            filesystem: $filesystem,
            defaultFileName: '.usim-extend-history.json',
            entryIdPrefix: 'extend_',
            historyFilePath: $historyFilePath,
        );
    }
}
