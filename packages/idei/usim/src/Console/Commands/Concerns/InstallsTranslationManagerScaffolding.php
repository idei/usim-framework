<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Concerns;

trait InstallsTranslationManagerScaffolding
{
    protected function installTranslationManagerScaffolding(): void
    {
        $this->newLine();
        $this->info('Languages & Translation Manager screens are served natively from idei/usim (zero app scaffolding required).');
    }
}
