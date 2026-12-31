<?php

namespace Idei\Usim\Console\Commands\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class InstallEnvironmentManager
{
    public function __construct(private readonly Filesystem $files) {}

    public function assertNotProductionEnvironment(): void
    {
        $envPath = $this->resolveEnvPath(false, static function (): void {});
        $resolvedAppEnv = $this->readEnvValue('APP_ENV', $envPath);

        if ($resolvedAppEnv === null) {
            $configured = config('app.env');
            $resolvedAppEnv = is_string($configured) ? $configured : null;
        }

        if (is_string($resolvedAppEnv) && strtolower(trim($resolvedAppEnv)) === 'production') {
            throw new \RuntimeException('USIM install cannot run with APP_ENV=production. Use a non-production environment.');
        }

        if (app()->environment('production')) {
            throw new \RuntimeException('USIM install cannot run in the production runtime environment.');
        }
    }

    public function resolveEnvPath(bool $allowCreateFromExample, callable $line): ?string
    {
        $envPath = base_path('.env');
        if ($this->files->exists($envPath)) {
            return $envPath;
        }

        $examplePath = base_path('.env.example');
        if (! $allowCreateFromExample || ! $this->files->exists($examplePath)) {
            return null;
        }

        $this->files->copy($examplePath, $envPath);
        $line('  <fg=yellow>!</> .env was missing and has been created from .env.example');

        return $envPath;
    }

    public function appendUsimEnvVariables(string $envStubPath, callable $info, callable $line): string
    {
        $envPath = $this->resolveEnvPath(true, $line);
        if ($envPath === null) {
            throw new \RuntimeException('.env and .env.example were not found.');
        }

        $envContent = $this->files->get($envPath);
        $stubContent = $this->files->get($envStubPath);
        $variables = explode("\n", $stubContent);

        $appendContent = '';
        foreach ($variables as $stubLine) {
            $stubLine = trim($stubLine);
            if ($stubLine === '' || str_starts_with($stubLine, '#')) {
                continue;
            }

            $parts = explode('=', $stubLine, 2);
            $key = trim($parts[0]);
            if ($key && ! preg_match('/(^|\\n)\\s*'.preg_quote($key, '/').'\\s*=/m', $envContent)) {
                $appendContent .= $stubLine."\n";
            }
        }

        if ($appendContent !== '') {
            $info('  Appending missing environment variables...');
            $this->files->append($envPath, "\n# --- USIM Framework ---\n".trim($appendContent)."\n");
            $line('  <fg=green>✓</> .env updated');
        } else {
            $line('  <fg=blue>→</> USIM environment variables already present');
        }

        return $envPath;
    }

    /**
     * Configure local development mail delivery in `.env` (`mailpit` vs `log`).
     */
    public function applyLocalMailDriver(string $envPath, string $mode, callable $line): void
    {
        $normalized = strtolower(trim($mode));

        if ($normalized === 'log') {
            $this->upsertEnvEntries($envPath, [
                'MAIL_MAILER' => 'log',
            ]);
            config(['mail.default' => 'log']);
            $line('  ✓ Local mail configured: MAIL_MAILER=log (OTP codes & emails written to storage/logs/laravel.log)');

            return;
        }

        if ($normalized === 'mailpit') {
            $this->upsertEnvEntries($envPath, [
                'MAIL_MAILER' => 'smtp',
                'MAIL_HOST' => '127.0.0.1',
                'MAIL_PORT' => '1025',
            ]);
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => '127.0.0.1',
                'mail.mailers.smtp.port' => 1025,
            ]);
            $line('  ✓ Local mail configured: Mailpit (SMTP 127.0.0.1:1025, UI http://localhost:8025)');
        }
    }

    /**
     * Read current local mail configuration from `.env` (falling back to Laravel config).
     *
     * @return array{mailer: string, host: string, port: int, mode: 'mailpit'|'log'}
     */
    public function readLocalMailConfig(?string $envPath = null): array
    {
        $resolvedEnvPath = $envPath ?? $this->resolveEnvPath(false, static function (): void {});
        $rawMailer = $this->readEnvValue('MAIL_MAILER', $resolvedEnvPath);
        $rawHost = $this->readEnvValue('MAIL_HOST', $resolvedEnvPath);
        $rawPort = $this->readEnvValue('MAIL_PORT', $resolvedEnvPath);

        $defaultMailer = config('mail.default', 'smtp');
        $mailer = ($rawMailer !== null && trim($rawMailer) !== '')
            ? strtolower(trim($rawMailer))
            : (is_string($defaultMailer) && trim($defaultMailer) !== '' ? strtolower(trim($defaultMailer)) : 'smtp');

        $defaultHost = config('mail.mailers.smtp.host', '127.0.0.1');
        $host = ($rawHost !== null && trim($rawHost) !== '')
            ? trim($rawHost)
            : (is_string($defaultHost) && trim($defaultHost) !== '' ? trim($defaultHost) : '127.0.0.1');

        $defaultPort = config('mail.mailers.smtp.port', 1025);
        $port = ($rawPort !== null && is_numeric(trim($rawPort)))
            ? (int) trim($rawPort)
            : (is_numeric($defaultPort) ? (int) $defaultPort : 1025);

        return [
            'mailer' => $mailer,
            'host' => $host,
            'port' => $port > 0 ? $port : 1025,
            'mode' => $mailer === 'log' ? 'log' : 'mailpit',
        ];
    }

    /**
     * Read current/default root user values from `.env` (falling back to config/defaults)
     * without ever exposing the plaintext password.
     *
     * @return array{first_name: string, last_name: string, username: string, email: string, has_password: bool}
     */
    public function readRootUserDefaults(?string $envPath = null): array
    {
        $resolvedEnvPath = $envPath ?? $this->resolveEnvPath(false, static function (): void {});

        $configFirst = config('usim.users.root.first_name', 'Root');
        $configLast = config('usim.users.root.last_name', 'User');
        $configUsername = config('usim.users.root.username', 'root');
        $configEmail = config('usim.users.root.email', 'root@example.com');

        $firstName = $this->readEnvValue('ROOT_FIRST_NAME', $resolvedEnvPath);
        $lastName = $this->readEnvValue('ROOT_LAST_NAME', $resolvedEnvPath);
        $username = $this->readEnvValue('ROOT_USERNAME', $resolvedEnvPath);
        $email = $this->readEnvValue('ROOT_EMAIL', $resolvedEnvPath);
        $password = $this->readEnvValue('ROOT_PASSWORD', $resolvedEnvPath) ?? '';

        $normalizedFirst = ($firstName !== null && trim($firstName) !== '' && strtoupper(trim($firstName)) !== 'CHANGE_ME')
            ? trim($firstName)
            : (is_string($configFirst) && trim($configFirst) !== '' ? trim($configFirst) : 'Root');

        $normalizedLast = ($lastName !== null && trim($lastName) !== '' && strtoupper(trim($lastName)) !== 'CHANGE_ME')
            ? trim($lastName)
            : (is_string($configLast) && trim($configLast) !== '' ? trim($configLast) : 'User');

        $normalizedUsername = ($username !== null && trim($username) !== '' && strtoupper(trim($username)) !== 'CHANGE_ME')
            ? trim($username)
            : (is_string($configUsername) && trim($configUsername) !== '' ? trim($configUsername) : 'root');

        $normalizedEmail = ($email !== null && filter_var(trim($email), FILTER_VALIDATE_EMAIL))
            ? trim($email)
            : (is_string($configEmail) && filter_var(trim($configEmail), FILTER_VALIDATE_EMAIL) ? trim($configEmail) : 'root@example.com');

        $hasPassword = trim($password) !== '' && strtoupper(trim($password)) !== 'CHANGE_ME';

        return [
            'first_name' => $normalizedFirst,
            'last_name' => $normalizedLast,
            'username' => $normalizedUsername,
            'email' => $normalizedEmail,
            'has_password' => $hasPassword,
        ];
    }

    /**
     * @param  array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string}  $overrides
     * @return array<string, string>
     */
    public function promptAndPersistRootUserEnv(
        string $envPath,
        bool $interactive,
        callable $ask,
        callable $secret,
        callable $error,
        callable $line,
        array $overrides = [],
    ): array {
        try {
            $rootFirstName = config('usim.users.root.first_name', 'Root');
            $rootLastName = config('usim.users.root.last_name', 'User');
            $rootUsername = config('usim.users.root.username', 'root');
            $rootEmail = config('usim.users.root.email', 'root@example.com');

            $defaults = [
                'ROOT_FIRST_NAME' => $this->readEnvValue('ROOT_FIRST_NAME', $envPath) ?? (is_string($rootFirstName) ? $rootFirstName : 'Root'),
                'ROOT_LAST_NAME' => $this->readEnvValue('ROOT_LAST_NAME', $envPath) ?? (is_string($rootLastName) ? $rootLastName : 'User'),
                'ROOT_USERNAME' => $this->readEnvValue('ROOT_USERNAME', $envPath) ?? (is_string($rootUsername) ? $rootUsername : 'root'),
                'ROOT_EMAIL' => $this->readEnvValue('ROOT_EMAIL', $envPath) ?? (is_string($rootEmail) ? $rootEmail : 'root@example.com'),
                'ROOT_PASSWORD' => $this->readEnvValue('ROOT_PASSWORD', $envPath) ?? '',
            ];

            $overrideFirst = isset($overrides['first_name']) ? trim($overrides['first_name']) : '';
            $overrideLast = isset($overrides['last_name']) ? trim($overrides['last_name']) : '';
            $overrideUsername = isset($overrides['username']) ? trim($overrides['username']) : '';
            $overrideEmail = isset($overrides['email']) ? trim($overrides['email']) : '';
            $overridePassword = isset($overrides['password']) ? trim($overrides['password']) : '';

            $firstName = $overrideFirst !== ''
                ? $overrideFirst
                : $this->askRootValue('Root first name', $defaults['ROOT_FIRST_NAME'], $interactive, $ask);
            $lastName = $overrideLast !== ''
                ? $overrideLast
                : $this->askRootValue('Root last name', $defaults['ROOT_LAST_NAME'], $interactive, $ask);
            $username = $overrideUsername !== ''
                ? $this->normalizeRootUsername($overrideUsername)
                : $this->normalizeRootUsername($this->askRootValue('Root username', $defaults['ROOT_USERNAME'], $interactive, $ask));

            if ($overrideEmail !== '') {
                if (! filter_var($overrideEmail, FILTER_VALIDATE_EMAIL)) {
                    throw new \RuntimeException('Please provide a valid root email address.');
                }
                $email = $overrideEmail;
            } else {
                $email = $this->askRootEmail($defaults['ROOT_EMAIL'], $interactive, $ask, $error);
            }

            if ($overridePassword !== '') {
                if (strtoupper($overridePassword) === 'CHANGE_ME') {
                    throw new \RuntimeException('Root password is required and cannot be CHANGE_ME.');
                }
                if (mb_strlen($overridePassword) < 8) {
                    throw new \RuntimeException('Root password must be at least 8 characters.');
                }
                $password = $overridePassword;
            } else {
                $password = $this->askRootPassword($defaults['ROOT_PASSWORD'], $interactive, $secret, (PHP_OS_FAMILY === 'Windows') ? null : $ask, $line, $error);
            }

            $this->upsertEnvEntries($envPath, [
                'ROOT_FIRST_NAME' => $firstName,
                'ROOT_LAST_NAME' => $lastName,
                'ROOT_USERNAME' => $username,
                'ROOT_EMAIL' => $email,
                'ROOT_PASSWORD' => $password,
            ]);

            $line("  <fg=green>✓</> Root credentials saved in .env ({$firstName} {$lastName} / @{$username} / {$email})");

            return [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'username' => $username,
                'email' => $email,
                'password' => $password,
            ];
        } catch (\RuntimeException $e) {
            $error($e->getMessage());

            return [];
        }
    }

    private function readEnvValue(string $key, ?string $envPath = null): ?string
    {
        $path = $envPath ?? $this->resolveEnvPath(false, static function (): void {});
        if ($path === null || ! $this->files->exists($path)) {
            return null;
        }

        $content = $this->files->get($path);
        if (! preg_match('/^\s*'.preg_quote($key, '/').'\s*=\s*(.*)$/m', $content, $matches)) {
            return null;
        }

        $value = trim((string) $matches[1]);
        if ($value === '') {
            return '';
        }

        if (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === '\'' && str_ends_with($value, '\''))) {
            $value = substr($value, 1, -1);
        }

        return $value;
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function upsertEnvEntries(string $envPath, array $entries): void
    {
        $content = $this->files->exists($envPath) ? $this->files->get($envPath) : '';

        foreach ($entries as $key => $value) {
            $entryLine = $key.'='.$this->normalizeEnvValue($value);
            $pattern = '/^\s*'.preg_quote($key, '/').'\s*=.*$/m';

            if (preg_match($pattern, $content) === 1) {
                $content = (string) preg_replace($pattern, $entryLine, $content);

                continue;
            }

            $content = rtrim($content)."\n".$entryLine."\n";
        }

        $this->files->put($envPath, $content);
    }

    private function normalizeEnvValue(string $value): string
    {
        if ($value === '') {
            return '""';
        }

        if (preg_match('/[\s#"\']/', $value) === 1) {
            $escaped = str_replace('"', '\\"', $value);

            return '"'.$escaped.'"';
        }

        return $value;
    }

    private function askRootValue(string $label, string $default, bool $interactive, callable $ask): string
    {
        $fallback = $default !== '' && strtoupper($default) !== 'CHANGE_ME'
            ? $default
            : match ($label) {
                'Root first name' => 'Root',
                'Root username' => 'root',
                default => 'User',
            };

        if (! $interactive) {
            $value = trim($default);
            if ($value === '' || strtoupper($value) === 'CHANGE_ME') {
                return $fallback;
            }

            return $value;
        }

        $attempts = 0;
        do {
            $attempts++;
            if ($attempts > 20) {
                throw new \RuntimeException("Too many failed attempts while setting {$label}. Installation aborted.");
            }
            $value = trim((string) $ask($label, $default));
        } while ($value === '');

        return $value;
    }

    private function normalizeRootUsername(string $raw): string
    {
        $clean = strtolower(trim(ltrim(trim($raw), '@')));
        $clean = (string) preg_replace('/[^a-z0-9_]/', '_', $clean);
        $clean = trim($clean, '_');

        return $clean !== '' ? $clean : 'root';
    }

    private function askRootEmail(string $default, bool $interactive, callable $ask, callable $error): string
    {
        $fallback = filter_var($default, FILTER_VALIDATE_EMAIL) ? $default : 'root@example.com';

        if (! $interactive) {
            $value = trim($default);
            if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return $fallback;
            }

            return $value;
        }

        $attempts = 0;
        while (true) {
            $attempts++;
            if ($attempts > 20) {
                throw new \RuntimeException('Too many failed attempts while setting root email. Installation aborted.');
            }

            $value = trim((string) $ask('Root email', $default));
            if (filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return $value;
            }

            $error('Please provide a valid email address.');
        }
    }

    private function askRootPassword(
        string $default,
        bool $interactive,
        callable $secret,
        ?callable $ask,
        callable $line,
        callable $error
    ): string {
        $hasExistingPassword = $default !== '' && strtoupper($default) !== 'CHANGE_ME';

        if (! $interactive) {
            if ($hasExistingPassword) {
                return trim($default);
            }

            $generated = Str::random(16);
            $line("  <fg=yellow>!</> Non-interactive environment detected. Generated root password: <fg=green>{$generated}</>");

            return $generated;
        }

        $attempts = 0;
        $fallbackAttempted = false;

        while (true) {
            $attempts++;
            if ($attempts > 20 || (defined('STDIN') && @feof(STDIN))) {
                if ($hasExistingPassword) {
                    return trim($default);
                }

                $generated = Str::random(16);
                $line("  <fg=yellow>!</> Generated root password: <fg=green>{$generated}</>");

                return $generated;
            }

            $promptLabel = $hasExistingPassword
                ? 'Root password [Press enter to keep current password]'
                : 'Root password [leave blank to generate random]';

            $value = (string) $secret($promptLabel);
            $value = trim($value);

            // If secret input returned empty (e.g. on terminals where hidden input fails immediately),
            // attempt standard input via $ask if available.
            if ($value === '' && $ask !== null && ! $fallbackAttempted) {
                $fallbackAttempted = true;
                $fallbackValue = trim((string) $ask($promptLabel, ''));
                if ($fallbackValue !== '') {
                    $value = $fallbackValue;
                }
            }

            // User pressed enter or input was empty
            if ($value === '') {
                if ($hasExistingPassword) {
                    return trim($default);
                }

                $generated = Str::random(16);
                $line("  <fg=yellow>!</> Generated root password: <fg=green>{$generated}</>");

                return $generated;
            }

            if (strtoupper($value) === 'CHANGE_ME') {
                $line('Root password is required and cannot be CHANGE_ME.');

                continue;
            }

            if (mb_strlen($value) < 8) {
                $line('Root password must be at least 8 characters.');

                continue;
            }

            return $value;
        }
    }
}
