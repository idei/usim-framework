<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Concerns;

trait InstallsActorsManagerScaffolding
{
    protected function installActorsManagerScaffolding(): void
    {
        $this->newLine();
        $this->info('Users, Devices, Roles, Units & Kiosk Screens are served natively from idei/usim (zero scaffolding required).');
    }
}
