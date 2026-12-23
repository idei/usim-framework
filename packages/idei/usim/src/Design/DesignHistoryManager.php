<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Idei\Usim\Console\Commands\Support\ScaffoldHistoryManager;
use Illuminate\Filesystem\Filesystem;

/**
 * Dedicated LIFO history stack for `php artisan usim:design` layout saves.
 */
final class DesignHistoryManager extends ScaffoldHistoryManager
{
    public function __construct(
        Filesystem $filesystem = new Filesystem,
        ?string $historyFilePath = null,
    ) {
        parent::__construct(
            filesystem: $filesystem,
            defaultFileName: '.usim-design-history.json',
            entryIdPrefix: 'design_',
            historyFilePath: $historyFilePath,
        );
    }
}
