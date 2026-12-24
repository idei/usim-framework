<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\ScaffoldUndoRunner;
use Idei\Usim\Design\DesignHistoryManager;
use Idei\Usim\Design\DesignScreenCatalog;
use Idei\Usim\Design\DesignSessionManager;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Local-only CLI entrypoint for USIM Layout Studio (`php artisan usim:design`).
 */
class UsimDesignCommand extends Command
{
    protected $signature = 'usim:design
                            {screen? : Screen name, slug, or FQCN to open directly}
                            {--new : Scaffold a new declarative screen via usim:screen and open it immediately}
                            {--type=basic : Template preset for --new (basic, workspace, modal, kiosk)}
                            {--visibility=public : Visibility for --new (public, authenticated, guest)}
                            {--layout= : Page layout override for --new (default, workbench, main, none, or FQCN)}
                            {--slots= : Workbench slots for --new (top_bar,left_panel,right_panel,bottom_panel,status_bar,all,none)}
                            {--request : Also scaffold a matching UIRequest when using --new}
                            {--i18n : Generate EN/ES lang files when using --new}
                            {--list : List all declarative .layout.yaml screens}
                            {--vendor : Include built-in package screens in --list (read-only)}
                            {--url= : Base URL override (defaults to APP_URL)}
                            {--port= : Localhost port override}
                            {--no-open : Print the signed Studio URL without opening the browser}
                            {--no-serve : Do not auto-start a temporary local server if the target port is not listening}
                            {--undo : Roll back the most recent layout design save (LIFO)}
                            {--dry-run : Preview --undo or --new without modifying files}
                            {--force : Force --undo or overwrite existing files with --new}';

    protected $description = 'Open USIM Layout Studio locally to visually edit declarative .layout.yaml screens.';

    public function handle(
        DesignSessionManager $sessions,
        DesignScreenCatalog $catalog,
        DesignHistoryManager $history,
        ScaffoldUndoRunner $undoRunner,
    ): int {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('usim:design is restricted to local development environments (`APP_ENV=local`).');

            return self::FAILURE;
        }

        if ((bool) $this->option('undo')) {
            return $undoRunner->execute(
                command: $this,
                history: $history,
                commandName: 'usim:design',
                dryRun: (bool) $this->option('dry-run'),
                force: (bool) $this->option('force'),
            );
        }

        if ((bool) $this->option('list')) {
            return $this->renderScreenList($catalog, (bool) $this->option('vendor'));
        }

        $screenArg = $this->argument('screen');
        $resolvedScreenId = '';

        if ((bool) $this->option('new')) {
            $newName = is_string($screenArg) ? trim($screenArg) : '';
            if ($newName === '' && $this->input->isInteractive()) {
                $asked = $this->ask('Screen name (e.g. Orders/OrderSummary)');
                $newName = is_string($asked) ? trim($asked) : '';
            }
            if ($newName === '') {
                $this->error('A screen name is required when using --new.');

                return self::FAILURE;
            }

            $typeOpt = $this->option('type');
            $visibilityOpt = $this->option('visibility');
            $layoutOpt = $this->option('layout');
            $slotsOpt = $this->option('slots');

            /** @var array<string, mixed> $scaffoldArgs */
            $scaffoldArgs = [
                'name' => $newName,
                '--yaml' => true,
                '--discover' => true,
                '--type' => is_string($typeOpt) && trim($typeOpt) !== '' ? trim($typeOpt) : 'basic',
                '--visibility' => is_string($visibilityOpt) && trim($visibilityOpt) !== '' ? trim($visibilityOpt) : 'public',
            ];
            if (is_string($layoutOpt) && trim($layoutOpt) !== '') {
                $scaffoldArgs['--layout'] = trim($layoutOpt);
            }
            if (is_string($slotsOpt) && trim($slotsOpt) !== '') {
                $scaffoldArgs['--slots'] = trim($slotsOpt);
            }
            if ((bool) $this->option('request')) {
                $scaffoldArgs['--request'] = true;
            }
            if ((bool) $this->option('i18n')) {
                $scaffoldArgs['--i18n'] = true;
            }
            if ((bool) $this->option('force')) {
                $scaffoldArgs['--force'] = true;
            }
            if ((bool) $this->option('dry-run')) {
                $scaffoldArgs['--dry-run'] = true;
            }

            $exitCode = $this->call('usim:screen', $scaffoldArgs);
            if ($exitCode !== self::SUCCESS) {
                return self::FAILURE;
            }

            if ((bool) $this->option('dry-run')) {
                return self::SUCCESS;
            }

            $screenArg = $newName;
        }

        if (is_string($screenArg) && trim($screenArg) !== '') {
            $resolved = $catalog->resolveScreen(trim($screenArg), includeVendor: true);
            if ($resolved === null) {
                $this->error("Could not find a declarative `.layout.yaml` screen matching '{$screenArg}'.");
                $this->line('Run `php artisan usim:design --list` to see available screens.');

                return self::FAILURE;
            }
            $resolvedScreenId = $resolved['id'];
            if (! $resolved['editable']) {
                $this->warn("Opening package screen '{$resolvedScreenId}' in read-only inspection mode.");
            }
        }

        $token = $sessions->createToken();
        $baseUrl = $this->resolveBaseUrl();
        $query = ['token' => $token];
        if ($resolvedScreenId !== '') {
            $query['screen'] = $resolvedScreenId;
        }

        $url = rtrim($baseUrl, '/').'/_usim/design?'.http_build_query($query);
        $target = self::parseLocalServerTarget($baseUrl);
        $alreadyListening = $target !== null && $this->isServerListening($target['host'], $target['port']);

        if (! $alreadyListening && $target !== null && $this->shouldAutoServe()) {
            return $this->runWithTemporaryServer(
                bindHost: $target['bind_host'],
                probeHost: $target['host'],
                port: $target['port'],
                url: $url,
                resolvedScreenId: $resolvedScreenId,
            );
        }

        $this->printSessionInfo($url, $resolvedScreenId);
        if ($alreadyListening) {
            $this->line("Detected active local server at {$baseUrl}.");
        } else {
            $this->line('Make sure your local Laravel server is running (e.g. `php artisan serve` or Octane).');
        }

        if (! (bool) $this->option('no-open') && ! app()->environment('testing')) {
            $this->tryOpenBrowser($url);
        }

        return self::SUCCESS;
    }

    /**
     * Parse a base URL into a local HTTP server target suitable for auto-starting `artisan serve`.
     *
     * @return array{host: string, bind_host: string, port: int}|null
     */
    public static function parseLocalServerTarget(string $baseUrl): ?array
    {
        $parsed = parse_url($baseUrl);
        if (! is_array($parsed)) {
            return null;
        }

        $scheme = $parsed['scheme'] ?? null;
        $rawHost = $parsed['host'] ?? null;
        $port = $parsed['port'] ?? null;

        if (! is_string($scheme) || strtolower($scheme) !== 'http') {
            return null;
        }

        if (! is_string($rawHost) || trim($rawHost) === '') {
            return null;
        }

        if (! is_int($port) || $port < 1 || $port > 65535) {
            return null;
        }

        $normalizedHost = strtolower(trim($rawHost, '[]'));
        if (! in_array($normalizedHost, ['127.0.0.1', 'localhost', '::1', '0.0.0.0'], true)) {
            return null;
        }

        $bindHost = $normalizedHost === 'localhost' ? '127.0.0.1' : $normalizedHost;

        return [
            'host' => $normalizedHost,
            'bind_host' => $bindHost,
            'port' => $port,
        ];
    }

    protected function shouldAutoServe(): bool
    {
        return ! (bool) $this->option('no-serve') && ! app()->environment('testing');
    }

    protected function isServerListening(string $host, int $port): bool
    {
        $probeHosts = in_array($host, ['localhost', '0.0.0.0'], true)
            ? ['127.0.0.1', '::1']
            : [$host];

        foreach ($probeHosts as $probe) {
            $target = str_contains($probe, ':') ? "[{$probe}]" : $probe;
            $errno = 0;
            $errstr = '';
            $conn = @fsockopen($target, $port, $errno, $errstr, 0.25);
            if (is_resource($conn)) {
                fclose($conn);

                return true;
            }
        }

        return false;
    }

    protected function startTemporaryServerProcess(string $bindHost, int $port): Process
    {
        $process = new Process(
            [PHP_BINARY, base_path('artisan'), 'serve', "--host={$bindHost}", "--port={$port}"],
            base_path(),
        );
        $process->setTimeout(null);
        $process->start();

        return $process;
    }

    protected function waitForServerReady(Process $process, string $host, int $port, int $timeoutMs = 5000): bool
    {
        $elapsedMs = 0;
        while ($elapsedMs < $timeoutMs) {
            if (! $process->isRunning()) {
                return false;
            }

            if ($this->isServerListening($host, $port)) {
                return true;
            }

            usleep(100_000);
            $elapsedMs += 100;
        }

        return false;
    }

    protected function runWithTemporaryServer(
        string $bindHost,
        string $probeHost,
        int $port,
        string $url,
        string $resolvedScreenId,
    ): int {
        $this->line("No local server detected on {$probeHost}:{$port}. Starting temporary Laravel server...");
        $process = $this->startTemporaryServerProcess($bindHost, $port);

        try {
            if (! $this->waitForServerReady($process, $probeHost, $port)) {
                $output = trim($process->getErrorOutput() ?: $process->getOutput());
                $this->error('Failed to start temporary Laravel server.');
                if ($output !== '') {
                    $this->line($output);
                }

                return self::FAILURE;
            }

            $this->printSessionInfo($url, $resolvedScreenId);

            if (! (bool) $this->option('no-open') && ! app()->environment('testing')) {
                $this->tryOpenBrowser($url);
            }

            $this->line("Temporary local server running on http://{$bindHost}:{$port}. Press Ctrl+C to stop.");

            $interrupted = false;
            if (function_exists('pcntl_signal')) {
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

            while (! $interrupted && $process->isRunning()) {
                if (function_exists('pcntl_signal_dispatch')) {
                    pcntl_signal_dispatch();
                }
                usleep(150_000);
            }

            if ($interrupted) {
                $this->newLine();
                $this->info('Stopping temporary Studio server...');

                return self::SUCCESS;
            }

            $output = trim($process->getErrorOutput() ?: $process->getOutput());
            $this->error('Temporary Laravel server stopped unexpectedly.');
            if ($output !== '') {
                $this->line($output);
            }

            return self::FAILURE;
        } finally {
            if ($process->isRunning()) {
                $process->stop(3);
            }
        }
    }

    private function printSessionInfo(string $url, string $resolvedScreenId): void
    {
        $this->info('USIM Layout Studio session ready (local-only, valid for 4 hours).');
        if ($resolvedScreenId !== '') {
            $this->line("Target screen: {$resolvedScreenId}");
        }
        $this->line("Studio URL:    {$url}");
    }

    private function renderScreenList(DesignScreenCatalog $catalog, bool $includeVendor): int
    {
        $screens = $catalog->listScreens(includeVendor: $includeVendor);
        if ($screens === []) {
            $this->warn('No declarative `.layout.yaml` screens found.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($screens as $item) {
            $rows[] = [
                $item['id'],
                $item['slug'],
                $item['editable'] ? 'editable' : 'read-only',
                $item['request_class'] !== null ? class_basename($item['request_class']) : '—',
            ];
        }

        $this->table(['Screen', 'Slug', 'Mode', 'UIRequest'], $rows);

        return self::SUCCESS;
    }

    private function resolveBaseUrl(): string
    {
        $explicitUrl = $this->option('url');
        if (is_string($explicitUrl) && trim($explicitUrl) !== '') {
            return rtrim(trim($explicitUrl), '/');
        }

        $port = $this->option('port');
        if (is_string($port) && trim($port) !== '') {
            return 'http://127.0.0.1:'.trim($port);
        }

        $appUrl = config('app.url');
        if (is_string($appUrl) && trim($appUrl) !== '') {
            return rtrim(trim($appUrl), '/');
        }

        return 'http://localhost:8000';
    }

    private function tryOpenBrowser(string $url): void
    {
        $escaped = escapeshellarg($url);
        $cmd = match (PHP_OS_FAMILY) {
            'Darwin' => "open {$escaped} >/dev/null 2>&1 &",
            'Windows' => "start \"\" {$escaped}",
            default => "xdg-open {$escaped} >/dev/null 2>&1 &",
        };

        if (function_exists('exec')) {
            @exec($cmd);
        }
    }
}
