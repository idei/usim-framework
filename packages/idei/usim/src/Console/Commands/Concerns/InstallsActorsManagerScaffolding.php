<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Concerns;

trait InstallsActorsManagerScaffolding
{
    protected function installActorsManagerScaffolding(): void
    {
        $this->newLine();
        $this->info('Users, Devices, Roles & Units Managers are served natively from idei/usim (zero admin scaffolding required).');

        $this->installScreen('Device/DevicePairingScreen.php.stub', 'DevicePairingScreen.php', 'Device');
        $this->installScreen('Device/KioskScreen.php.stub', 'KioskScreen.php', 'Device');
    }
}
