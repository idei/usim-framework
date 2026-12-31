<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

use Idei\Usim\Console\Commands\Support\Install\InstallPlanStateReader;
use Idei\Usim\Console\Commands\Support\Install\InstallWebStream;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Shared helper for launching local-only USIM web studios (`usim:install --web`,
 * `usim:design`) with optional auto-start of a temporary localhost `artisan serve`.
 */
final class LocalWebSessionLauncher
{
    public static function resolveBaseUrl(mixed $urlOption, mixed $portOption): string
    {
        if (is_string($urlOption) && trim($urlOption) !== '') {
            return rtrim(trim($urlOption), '/');
        }

        $rawAppUrl = config('app.url', 'http://localhost:8000');
        $appUrl = is_string($rawAppUrl) && trim($rawAppUrl) !== '' ? rtrim(trim($rawAppUrl), '/') : 'http://localhost:8000';

        if (is_scalar($portOption) && trim((string) $portOption) !== '') {
            $port = (int) $portOption;
            $parsed = parse_url($appUrl);
            $scheme = is_array($parsed) && isset($parsed['scheme']) ? $parsed['scheme'] : 'http';
            $host = is_array($parsed) && isset($parsed['host']) ? $parsed['host'] : '127.0.0.1';

            return "{$scheme}://{$host}:{$port}";
        }

        return $appUrl;
    }

    /**
     * @return array{host: string, bind_host: string, port: int}|null
     */
    public static function parseLocalServerTarget(string $baseUrl): ?array
    {
        $parsed = parse_url($baseUrl);
        if (! is_array($parsed)) {
            return null;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? 'http'));
        if ($scheme !== 'http') {
            return null;
        }

        $host = strtolower((string) ($parsed['host'] ?? ''));
        if (! in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return null;
        }

        $port = isset($parsed['port']) ? (int) $parsed['port'] : 80;
        if ($port < 1 || $port > 65535) {
            return null;
        }

        $probeHost = $host === '0.0.0.0' ? '127.0.0.1' : $host;
        $bindHost = in_array($host, ['localhost', '127.0.0.1'], true) ? '127.0.0.1' : $host;

        return [
            'host' => $probeHost,
            'bind_host' => $bindHost,
            'port' => $port,
        ];
    }

    public static function isServerListening(string $host, int $port): bool
    {
        $errno = 0;
        $errstr = '';
        $connection = @fsockopen($host, $port, $errno, $errstr, 0.25);
        if (is_resource($connection)) {
            fclose($connection);

            return true;
        }

        return false;
    }

    /**
     * Probe whether the HTTP server listening on `$host:$port` actually serves THIS
     * application's USIM Web Installer by presenting the freshly generated session token.
     */
    public static function probeUsimInstallerServer(string $host, int $port, string $token): bool
    {
        $targetHost = str_contains($host, ':') ? "[{$host}]" : $host;
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($targetHost, $port, $errno, $errstr, 0.75);
        if (! is_resource($socket)) {
            return false;
        }

        try {
            stream_set_timeout($socket, 1, 500_000);
            $request = "GET /_usim/install/api/state HTTP/1.1\r\n"
                ."Host: {$targetHost}:{$port}\r\n"
                ."Accept: application/json\r\n"
                ."X-USIM-Design-Token: {$token}\r\n"
                ."Connection: close\r\n\r\n";

            if (@fwrite($socket, $request) === false) {
                return false;
            }

            $statusLine = @fgets($socket, 1024);

            return is_string($statusLine) && preg_match('/^HTTP\/\d\.\d\s+200\b/', $statusLine) === 1;
        } finally {
            fclose($socket);
        }
    }

    public static function findAvailableLocalPort(string $host, int $startPort, int $maxAttempts = 20): ?int
    {
        $port = max(1024, $startPort);
        $limit = min(65535, $port + max(1, $maxAttempts) - 1);

        for ($candidate = $port; $candidate <= $limit; $candidate++) {
            if (! self::isServerListening($host, $candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    public static function tryOpenBrowser(string $url): void
    {
        $cmd = match (PHP_OS_FAMILY) {
            'Darwin' => ['open', $url],
            'Windows' => ['cmd', '/c', 'start', '', $url],
            default => ['xdg-open', $url],
        };

        try {
            $process = new Process($cmd);
            $process->setTimeout(5);
            $process->run();
        } catch (\Throwable) {
            // Non-fatal in headless environments
        }
    }

    public static function serveUntilInterrupted(
        Command $command,
        string $bindHost,
        string $probeHost,
        int $port,
        string $url,
        string $title = 'USIM Web Studio',
        ?InstallWebStream $stream = null,
    ): int {
        $command->line("Starting temporary local server at http://{$bindHost}:{$port}...");

        // Launch PHP's built-in server directly with Laravel's router script so there is
        // only a single child process (preventing orphaned `php -S` grandchildren on Windows Ctrl+C).
        $laravelServerScript = base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
        if (is_file($laravelServerScript) && is_dir(public_path())) {
            $process = new Process([
                PHP_BINARY,
                '-S',
                "{$bindHost}:{$port}",
                $laravelServerScript,
            ], public_path());
        } else {
            $process = new Process([
                PHP_BINARY,
                base_path('artisan'),
                'serve',
                "--host={$bindHost}",
                "--port={$port}",
                '--no-reload',
            ], base_path());
        }
        $process->setTimeout(null);
        $process->start();

        register_shutdown_function(static function () use ($process): void {
            if ($process->isRunning()) {
                $process->stop(2);
            }
        });

        try {
            $deadline = microtime(true) + 10.0;
            $ready = false;
            while (microtime(true) < $deadline) {
                if (! $process->isRunning()) {
                    break;
                }
                if (self::isServerListening($probeHost, $port)) {
                    $ready = true;
                    break;
                }
                usleep(100_000);
            }

            if (! $ready) {
                $errorOutput = trim($process->getErrorOutput() ?: $process->getOutput());
                $command->error("Failed to start local server at http://{$bindHost}:{$port}.");
                if ($errorOutput !== '') {
                    $command->line($errorOutput);
                }

                return Command::FAILURE;
            }

            $command->info("{$title} ready: {$url}");
            $command->line('  <fg=gray>Local-only session token expires in 4 hours.</>');
            if ($stream !== null) {
                $command->line('  <fg=gray>Live installer actions and output will stream below. Press Ctrl+C to stop.</>');
            } else {
                $command->line('Press Ctrl+C to stop the temporary server.');
            }
            $command->newLine();

            if (! (bool) $command->option('no-open') && ! app()->environment('testing')) {
                self::tryOpenBrowser($url);
            }

            $interrupted = false;
            $shutdownRequested = false;
            self::registerInterruptHandler($interrupted);
            $offset = $stream !== null ? $stream->currentSize() : 0;

            while (! $interrupted && $process->isRunning()) {
                if (function_exists('pcntl_signal_dispatch')) {
                    pcntl_signal_dispatch();
                }

                if ($stream !== null) {
                    $chunk = $stream->readFromOffset($offset);
                    if ($chunk !== '') {
                        $command->getOutput()->write($chunk);
                    }

                    if ($stream->isShutdownRequested()) {
                        $shutdownRequested = true;
                        // Give the HTTP server a moment to flush the JSON response to the browser
                        usleep(250_000);
                        break;
                    }
                }

                usleep(100_000);
            }

            if ($stream !== null) {
                $remaining = $stream->readFromOffset($offset);
                if ($remaining !== '') {
                    $command->getOutput()->write($remaining);
                }
            }

            if ($interrupted || $shutdownRequested) {
                $command->newLine();
                $command->info('Stopping temporary installer server...');

                if ($process->isRunning()) {
                    $process->stop(3);
                }

                if ($stream !== null) {
                    $stream->clearSession();
                }

                self::printPostWebSessionNextSteps($command);

                return Command::SUCCESS;
            }

            $errorOutput = trim($process->getErrorOutput() ?: $process->getOutput());
            $command->error('Temporary local server stopped unexpectedly.');
            if ($errorOutput !== '') {
                $command->line($errorOutput);
            }

            return Command::FAILURE;
        } finally {
            if ($process->isRunning()) {
                $process->stop(3);
            }
            if ($stream !== null) {
                $stream->clearSession();
            }
        }
    }

    public static function watchStreamUntilInterrupted(
        Command $command,
        InstallWebStream $stream,
        string $url,
        string $title = 'USIM Web Studio',
    ): int {
        $command->info($title);
        $command->line("  URL: <fg=cyan>{$url}</>");
        $command->line('  <fg=gray>Detected active local server. Local-only session token expires in 4 hours.</>');
        $command->line('  <fg=gray>Live installer actions and output will stream below. Press Ctrl+C to exit.</>');
        $command->newLine();

        if (! (bool) $command->option('no-open') && ! app()->environment('testing')) {
            self::tryOpenBrowser($url);
        }

        $interrupted = false;
        self::registerInterruptHandler($interrupted);
        $offset = $stream->currentSize();

        try {
            while (! $interrupted) {
                if (function_exists('pcntl_signal_dispatch')) {
                    pcntl_signal_dispatch();
                }

                $chunk = $stream->readFromOffset($offset);
                if ($chunk !== '') {
                    $command->getOutput()->write($chunk);
                }

                if ($stream->isShutdownRequested()) {
                    usleep(150_000);
                    break;
                }

                usleep(100_000);
            }

            $remaining = $stream->readFromOffset($offset);
            if ($remaining !== '') {
                $command->getOutput()->write($remaining);
            }
        } finally {
            $stream->clearSession();
        }

        $command->newLine();
        $command->info('Detached from installer activity stream.');
        self::printPostWebSessionNextSteps($command);

        return Command::SUCCESS;
    }

    public static function printPostWebSessionNextSteps(Command $command): void
    {
        try {
            /** @var InstallPlanStateReader $reader */
            $reader = app(InstallPlanStateReader::class);
            $preflight = $reader->preflight();
            if (! $preflight['installed']) {
                return;
            }

            $runtime = $reader->runtimeStatus();
            $root = $reader->rootUserDefaults();
        } catch (\Throwable) {
            return;
        }

        $command->newLine();
        $command->info('Next steps to run your USIM application:');
        $command->line("  1. Start your dev server: <fg=yellow>{$runtime['start_command']}</>");

        if (($runtime['has_usim_ps1'] || $runtime['has_usim_sh']) && $runtime['has_rr_cli'] && ! $runtime['has_rr_binary']) {
            $command->line("     <fg=gray>Note: First run will automatically download the RoadRunner binary ({$runtime['rr_binary_name']}).</>");
        }

        if ($runtime['mail_mode'] === 'log') {
            $command->line('  2. Local emails / OTP: <fg=green>MAIL_MAILER=log</> (saved to <fg=cyan>storage/logs/laravel.log</> & viewable in the in-app Log Viewer).');
        } elseif ($runtime['mailpit_running']) {
            $command->line('  2. Local emails / OTP: <fg=green>Mailpit detected</> (UI: <fg=cyan>http://localhost:8025</>).');
        } else {
            $command->line("  2. Local emails / OTP: <fg=yellow>Mailpit not running on {$runtime['mail_host']}:{$runtime['mail_port']}</>.");
            $command->line('     <fg=gray>Start Mailpit (e.g. `mailpit`) before testing OTP/password-reset emails, or set `MAIL_MAILER=log` in `.env`.</>');
        }

        $command->line("  3. Sign in with root: <fg=cyan>{$root['email']}</> (handle: <fg=cyan>@{$root['username']}</>)");
        $command->newLine();
    }

    private static function registerInterruptHandler(bool &$interrupted): void
    {
        if (PHP_OS_FAMILY === 'Windows' && function_exists('sapi_windows_set_ctrl_handler')) {
            $ctrlC = defined('PHP_WINDOWS_EVENT_CTRL_C') ? PHP_WINDOWS_EVENT_CTRL_C : 0;
            $ctrlBreak = defined('PHP_WINDOWS_EVENT_CTRL_BREAK') ? PHP_WINDOWS_EVENT_CTRL_BREAK : 1;

            @sapi_windows_set_ctrl_handler(static function (int $event) use (&$interrupted, $ctrlC, $ctrlBreak): void {
                if ($event === $ctrlC || $event === $ctrlBreak) {
                    $interrupted = true;
                }
            }, true);

            return;
        }

        if (! function_exists('pcntl_signal')) {
            return;
        }

        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
        }

        $handler = static function () use (&$interrupted): void {
            $interrupted = true;
        };

        if (defined('SIGINT')) {
            pcntl_signal(SIGINT, $handler);
        }

        if (defined('SIGTERM')) {
            pcntl_signal(SIGTERM, $handler);
        }
    }
}
