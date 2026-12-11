<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

use Idei\Usim\Console\Commands\Support\ScaffoldHistoryManager;
use Illuminate\Filesystem\Filesystem;

/**
 * Dedicated LIFO history stack for `php artisan usim:screen` generations.
 */
final class ScreenHistoryManager extends ScaffoldHistoryManager
{
    public function __construct(
        Filesystem $filesystem = new Filesystem,
        ?string $historyFilePath = null,
    ) {
        parent::__construct(
            filesystem: $filesystem,
            defaultFileName: '.usim-screen-history.json',
            entryIdPrefix: 'screen_',
            historyFilePath: $historyFilePath,
        );
    }
}
