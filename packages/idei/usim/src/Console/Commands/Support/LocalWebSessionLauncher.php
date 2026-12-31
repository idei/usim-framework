<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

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

        $process = new Process([
            PHP_BINARY,
            base_path('artisan'),
            'serve',
            "--host={$bindHost}",
            "--port={$port}",
            '--no-reload',
        ], base_path());
        $process->setTimeout(null);
        $process->start();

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
                }

                usleep(100_000);
            }

            if ($stream !== null) {
                $remaining = $stream->readFromOffset($offset);
                if ($remaining !== '') {
                    $command->getOutput()->write($remaining);
                }
            }

            if ($interrupted) {
                $command->newLine();
                $command->info('Stopping temporary server...');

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

        while (! $interrupted) {
            if (function_exists('pcntl_signal_dispatch')) {
                pcntl_signal_dispatch();
            }

            $chunk = $stream->readFromOffset($offset);
            if ($chunk !== '') {
                $command->getOutput()->write($chunk);
            }

            usleep(100_000);
        }

        $remaining = $stream->readFromOffset($offset);
        if ($remaining !== '') {
            $command->getOutput()->write($remaining);
        }

        $command->newLine();
        $command->info('Detached from installer activity stream.');

        return Command::SUCCESS;
    }

    private static function registerInterruptHandler(bool &$interrupted): void
    {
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
