<?php

namespace Idei\Usim\Console\Commands\Concerns;

use Idei\Usim\Console\Commands\Support\InstallEnvironmentManager;

/**
 * @property InstallEnvironmentManager $installEnvironmentManager
 * @property mixed $rootUserEnvValues
 *
 * Requiere que la clase consumidora extienda \Illuminate\Console\Command.
 */
trait ConfiguresRootEnvironment
{
    protected function configureRootStep(string &$envPath, callable $error): void
    {
        if ($envPath === '') {
            $envPath = $this->installEnvironmentManager->resolveEnvPath(
                true,
                $this->line(...)
            ) ?? '';
        }

        if ($envPath === '') {
            throw new \RuntimeException(
                'Unable to locate or create a .env file for root configuration.'
            );
        }

        $isInteractive = $this->input->isInteractive() && defined('STDIN') && @stream_isatty(STDIN);
        $overrides = $this->readRootUserOverridesFromEnv();

        $this->rootUserEnvValues = $this->installEnvironmentManager->promptAndPersistRootUserEnv(
            envPath: $envPath,
            interactive: $isInteractive,
            ask: function (string $question, string $default): string {
                $answer = $this->ask($question, $default);

                return is_string($answer) ? $answer : $default;
            },
            secret: function (string $prompt): string {
                if (PHP_OS_FAMILY === 'Windows') {
                    $answer = $this->ask($prompt);

                    return is_string($answer) ? $answer : '';
                }

                try {
                    $secret = $this->secret($prompt);

                    return is_string($secret) ? $secret : '';
                } catch (\Throwable) {
                    $answer = $this->ask($prompt);

                    return is_string($answer) ? $answer : '';
                }
            },
            error: $error,
            line: $this->line(...),
            overrides: $overrides,
        );
    }

    /**
     * Read optional root user overrides passed via subprocess environment variables
     * (e.g. from the Web Installer `/_usim/install`).
     *
     * @return array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string}
     */
    protected function readRootUserOverridesFromEnv(): array
    {
        $map = [
            'first_name' => 'USIM_INSTALL_ROOT_FIRST_NAME',
            'last_name' => 'USIM_INSTALL_ROOT_LAST_NAME',
            'username' => 'USIM_INSTALL_ROOT_USERNAME',
            'email' => 'USIM_INSTALL_ROOT_EMAIL',
            'password' => 'USIM_INSTALL_ROOT_PASSWORD',
        ];

        /** @var array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string} $overrides */
        $overrides = [];

        foreach ($map as $key => $envVar) {
            $raw = $_SERVER[$envVar] ?? $_ENV[$envVar] ?? getenv($envVar);
            if (is_string($raw) && trim($raw) !== '') {
                $overrides[$key] = trim($raw);
            }
        }

        return $overrides;
    }
}
