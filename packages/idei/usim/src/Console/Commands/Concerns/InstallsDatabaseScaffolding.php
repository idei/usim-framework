<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Concerns;

use Idei\Usim\Persistence\Support\PackageMigrationPathResolver;

trait InstallsDatabaseScaffolding
{
    protected function installMigrations(): void
    {
        $repositories = config('usim.repositories', []);
        $drivers = is_array($repositories) ? $repositories : [];

        if (! PackageMigrationPathResolver::hasAnyEloquentDriver($drivers)) {
            $this->line('  <fg=blue>→</> Non-Eloquent persistence configured; skipping SQL migrations.');

            return;
        }

        $this->call('migrate', ['--force' => true]);
        $this->line('  <fg=green>✓</> Package & application migrations executed');
    }
}
