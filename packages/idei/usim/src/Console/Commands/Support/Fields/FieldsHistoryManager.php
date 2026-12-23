<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

use Idei\Usim\Console\Commands\Support\ScaffoldHistoryManager;
use Illuminate\Filesystem\Filesystem;

/**
 * Dedicated LIFO history stack for `php artisan usim:field` mutations.
 */
final class FieldsHistoryManager extends ScaffoldHistoryManager
{
    public function __construct(
        Filesystem $filesystem = new Filesystem,
        ?string $historyFilePath = null,
    ) {
        parent::__construct(
            filesystem: $filesystem,
            defaultFileName: '.usim-field-history.json',
            entryIdPrefix: 'field_',
            historyFilePath: $historyFilePath,
        );
    }
}
