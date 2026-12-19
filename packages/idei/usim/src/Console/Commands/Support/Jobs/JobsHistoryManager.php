<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Jobs;

use Idei\Usim\Console\Commands\Support\ScaffoldHistoryManager;
use Illuminate\Filesystem\Filesystem;

/**
 * LIFO history stack manager dedicated to `php artisan usim:jobs`.
 */
final class JobsHistoryManager extends ScaffoldHistoryManager
{
    public const HISTORY_FILE = '.usim-jobs-history.json';

    public function __construct(
        Filesystem $filesystem = new Filesystem,
        ?string $historyFilePath = null,
    ) {
        parent::__construct(
            filesystem: $filesystem,
            defaultFileName: self::HISTORY_FILE,
            entryIdPrefix: 'jobs_',
            historyFilePath: $historyFilePath,
        );
    }
}
