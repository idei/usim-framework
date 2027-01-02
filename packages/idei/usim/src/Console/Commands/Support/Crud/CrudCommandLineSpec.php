<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud;

/**
 * Immutable snapshot of `usim:crud` CLI options used to reconstruct the equivalent command line.
 */
readonly class CrudCommandLineSpec
{
    public function __construct(
        public string $name,
        public ?string $domainOption = null,
        public ?string $modelOption = null,
        public ?string $serviceOption = null,
        public ?string $stackDriver = null,
        public ?string $fieldsOption = null,
        public ?string $listFieldsOption = null,
        public ?string $exceptOption = null,
        public string $listMode = 'panel',
        public string $layoutOption = 'workbench',
        public string $visibility = 'authenticated',
        public bool $i18n = true,
        public bool $withTest = true,
        public bool $packageStubs = false,
        public bool $runDiscover = false,
        public bool $force = false,
        public ?int $pollSeconds = null,
        public bool $withRefreshButton = true,
        public ?string $topicsOption = null,
        public bool $withJobs = false,
    ) {}
}
