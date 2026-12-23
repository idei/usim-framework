<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\ScaffoldUndoRunner;
use Idei\Usim\Design\DesignHistoryManager;
use Idei\Usim\Design\DesignScreenCatalog;
use Idei\Usim\Design\DesignSessionManager;
use Illuminate\Console\Command;

/**
 * Local-only CLI entrypoint for USIM Layout Studio (`php artisan usim:design`).
 */
class UsimDesignCommand extends Command
{
    protected $signature = 'usim:design
                            {screen? : Screen name, slug, or FQCN to open directly}
                            {--list : List all declarative .layout.yaml screens}
                            {--vendor : Include built-in package screens in --list (read-only)}
                            {--url= : Base URL override (defaults to APP_URL)}
                            {--port= : Localhost port override}
                            {--no-open : Print the signed Studio URL without opening the browser}
                            {--undo : Roll back the most recent layout design save (LIFO)}
                            {--dry-run : Preview --undo without modifying files}
                            {--force : Force --undo even if files were edited externally}';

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

        $this->info('USIM Layout Studio session ready (local-only, valid for 4 hours).');
        if ($resolvedScreenId !== '') {
            $this->line("Target screen: {$resolvedScreenId}");
        }
        $this->line("Studio URL:    {$url}");
        $this->line('Make sure your local Laravel server is running (e.g. `php artisan serve` or Octane).');

        if (! (bool) $this->option('no-open') && ! app()->environment('testing')) {
            $this->tryOpenBrowser($url);
        }

        return self::SUCCESS;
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
