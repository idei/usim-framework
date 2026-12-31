<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Install;

use Symfony\Component\Process\Process;

/**
 * Executes `php artisan usim:install` and `php artisan usim:sync` in a real CLI
 * subprocess so `$app->runningInConsole()` is true (enabling `vendor:publish` for
 * assets, icons, and Spatie `permission.php`), class/config state is fresh, and
 * stdout/stderr can stream in real time to the terminal.
 */
class InstallWebCommandRunner
{
    /**
     * @param  array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string}  $rootUser
     * @param  (callable(string): void)|null  $onOutput
     * @return array{exit_code: int, output: string, command: string}
     */
    public function runInstall(
        InstallPlan $plan,
        array $rootUser = [],
        bool $force = false,
        ?callable $onOutput = null,
    ): array {
        $cliArgs = $plan->toCliArguments(force: $force);
        $displayCommand = 'php artisan usim:install '.implode(' ', $cliArgs);

        $processArgs = [
            PHP_BINARY,
            base_path('artisan'),
            'usim:install',
            ...$cliArgs,
            '--ansi',
        ];

        $env = $this->buildRootEnvOverrides($rootUser);

        $process = new Process($processArgs, base_path(), null, null, 300);

        $rawOutput = '';
        $exitCode = $process->run(
            static function (string $type, string $buffer) use (&$rawOutput, $onOutput): void {
                $rawOutput .= $buffer;
                if ($onOutput !== null) {
                    $onOutput($buffer);
                }
            },
            $env,
        );

        return [
            'exit_code' => $exitCode,
            'output' => InstallWebStream::stripAnsi($rawOutput),
            'command' => $displayCommand,
        ];
    }

    /**
     * @param  (callable(string): void)|null  $onOutput
     * @return array{exit_code: int, output: string}
     */
    public function runSync(string $target = 'all', ?callable $onOutput = null): array
    {
        $processArgs = [
            PHP_BINARY,
            base_path('artisan'),
            'usim:sync',
            $target,
            '--no-interaction',
            '--ansi',
        ];

        $process = new Process($processArgs, base_path(), null, null, 120);

        $rawOutput = '';
        $exitCode = $process->run(
            static function (string $type, string $buffer) use (&$rawOutput, $onOutput): void {
                $rawOutput .= $buffer;
                if ($onOutput !== null) {
                    $onOutput($buffer);
                }
            },
        );

        return [
            'exit_code' => $exitCode,
            'output' => InstallWebStream::stripAnsi($rawOutput),
        ];
    }

    /**
     * @param  array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string}  $rootUser
     * @return array<string, string>
     */
    private function buildRootEnvOverrides(array $rootUser): array
    {
        $map = [
            'first_name' => 'USIM_INSTALL_ROOT_FIRST_NAME',
            'last_name' => 'USIM_INSTALL_ROOT_LAST_NAME',
            'username' => 'USIM_INSTALL_ROOT_USERNAME',
            'email' => 'USIM_INSTALL_ROOT_EMAIL',
            'password' => 'USIM_INSTALL_ROOT_PASSWORD',
        ];

        $env = [];
        foreach ($map as $key => $envVar) {
            $value = $rootUser[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $env[$envVar] = trim($value);
            }
        }

        return $env;
    }
}
