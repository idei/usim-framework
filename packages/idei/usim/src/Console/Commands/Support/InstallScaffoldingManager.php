<?php

namespace Idei\Usim\Console\Commands\Support;

use Illuminate\Filesystem\Filesystem;
use Spatie\Permission\PermissionRegistrar;

class InstallScaffoldingManager
{
    public function __construct(private readonly Filesystem $files) {}

    public function publishConfig(bool $force, callable $info, callable $line, callable $callSilently): void
    {
        $info('Publishing USIM configuration...');

        $callSilently('vendor:publish', [
            '--tag' => 'usim-config',
            '--force' => $force,
        ]);

        $line('  <fg=green>✓</> Config published');

        $this->ensureSpatiePermissionConfig($line, $callSilently);
    }

    /**
     * Ensures Spatie Permission configuration is published and configured for USIM units
     * (`teams => true`, `team_foreign_key => 'usim_unit_id'`) before migrations and seeding run.
     */
    public function ensureSpatiePermissionConfig(
        callable $line,
        callable $callSilently,
        ?string $permissionConfigPath = null,
    ): void {
        $configPath = $permissionConfigPath ?? config_path('permission.php');
        $publishedNow = false;

        if (! $this->files->exists($configPath)) {
            if (! $this->publishSpatiePermissionConfig($configPath, $line, $callSilently)) {
                return;
            }

            $publishedNow = true;
            $line('  <fg=green>✓</> config/permission.php published');
        }

        $contents = $this->files->get($configPath);
        [$updated, $teamsUpdated, $foreignKeyUpdated] = $this->applyUsimSpatieDefaults($contents);

        if ($updated !== $contents) {
            $this->files->put($configPath, $updated);
            $this->syncRuntimePermissionConfig($teamsUpdated, $foreignKeyUpdated);
            $line('  <fg=green>✓</> config/permission.php configured for USIM units (teams=true, team_foreign_key=usim_unit_id)');

            return;
        }

        if ($publishedNow) {
            $this->syncRuntimePermissionConfig(true, true);
        }

        $line('  <fg=blue>→</> config/permission.php already configured');
    }

    private function publishSpatiePermissionConfig(
        string $configPath,
        callable $line,
        callable $callSilently,
    ): bool {
        if (! class_exists('Spatie\\Permission\\PermissionServiceProvider')) {
            $line('  <fg=yellow>!</> Spatie Permission package not installed; skipping config/permission.php');

            return false;
        }

        $callSilently('vendor:publish', [
            '--provider' => 'Spatie\\Permission\\PermissionServiceProvider',
            '--tag' => 'permission-config',
        ]);

        if (! $this->files->exists($configPath)) {
            $line('  <fg=yellow>!</> Could not publish config/permission.php; skipping Spatie teams configuration');

            return false;
        }

        return true;
    }

    /**
     * @return array{0: string, 1: bool, 2: bool}
     */
    private function applyUsimSpatieDefaults(string $contents): array
    {
        $teamsCount = 0;
        $updated = preg_replace(
            "/('teams'\s*=>\s*)false\b/",
            '${1}true',
            $contents,
            1,
            $teamsCount
        ) ?? $contents;

        $foreignKeyCount = 0;
        $updated = preg_replace(
            "/('team_foreign_key'\s*=>\s*)(['\"])team_id\\2/",
            "\${1}'usim_unit_id'",
            $updated,
            1,
            $foreignKeyCount
        ) ?? $updated;

        return [$updated, $teamsCount > 0, $foreignKeyCount > 0];
    }

    private function syncRuntimePermissionConfig(bool $syncTeams, bool $syncForeignKey): void
    {
        $overrides = [];

        if ($syncTeams) {
            $overrides['permission.teams'] = true;
        }

        if ($syncForeignKey) {
            $overrides['permission.column_names.team_foreign_key'] = 'usim_unit_id';
        }

        if ($overrides === []) {
            return;
        }

        config($overrides);

        if (class_exists(PermissionRegistrar::class) && app()->resolved(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->initializeCache();
        }
    }

    public function publishAssets(callable $info, callable $line, callable $callSilently): void
    {
        $info('Publishing USIM assets...');

        $callSilently('vendor:publish', [
            '--tag' => 'usim-assets',
            '--force' => true,
        ]);

        $line('  <fg=green>✓</> Assets published');
    }

    public function installViews(callable $newLine, callable $info, callable $line, callable $stubsPath, callable $publishStub): void
    {
        $newLine();
        $info('Publishing email and page views...');

        $views = [
            'emails/verify-email.blade.php' => resource_path('views/emails/verify-email.blade.php'),
            'emails/reset-password.blade.php' => resource_path('views/emails/reset-password.blade.php'),
            'terms.blade.php' => resource_path('views/terms.blade.php'),
            'landing.blade.php' => resource_path('views/landing.blade.php'),
        ];

        foreach ($views as $stub => $target) {
            $stubPath = $stubsPath("views/{$stub}");
            $publishStub($stubPath, $target, false, []);
            $relativePath = $this->toRelativePath($target);
            $line("  <fg=green>✓</> {$relativePath}");
        }
    }

    /**
     * Copy every package resource stub into the consuming application while
     * preserving the directory structure under stubs/resources.
     */
    public function installResources(callable $newLine, callable $info, callable $line, callable $stubsPath): void
    {
        $newLine();
        $info('Publishing package resources...');

        $sourceRoot = $stubsPath('resources');
        $targetRoot = resource_path();

        if (! $this->files->isDirectory($sourceRoot)) {
            $line('  <fg=yellow>!</> stubs/resources not found, skipping');

            return;
        }

        $created = 0;
        $skipped = 0;

        foreach ($this->files->allFiles($sourceRoot) as $sourceFile) {
            $relativePath = $sourceFile->getRelativePathname();
            $targetPath = $targetRoot.DIRECTORY_SEPARATOR.$relativePath;

            if ($this->files->exists($targetPath)) {
                $skipped++;

                continue;
            }

            $targetDirectory = dirname($targetPath);
            if (! $this->files->isDirectory($targetDirectory)) {
                $this->files->makeDirectory($targetDirectory, 0755, true);
            }

            $this->files->copy($sourceFile->getPathname(), $targetPath);
            $created++;
            $relativeTarget = $this->toRelativePath($targetPath);
            $line("  <fg=green>✓</> {$relativeTarget}");
        }

        if ($created === 0) {
            $line('  <fg=blue>→</> Package resources already present, no files copied');

            return;
        }

        $line("  <fg=blue>→</> Package resources copied: {$created} (skipped: {$skipped})");
    }

    public function installUsersConfigNotice(callable $line): void
    {
        $line('  <fg=blue>→</> Users config now lives in config/usim.php (usim.users.*)');
    }

    public function installWebRoutes(callable $newLine, callable $info, callable $line, callable $stubsPath): void
    {
        $newLine();
        $info('Installing web routes...');

        $webRoutesPath = base_path('routes/web.php');
        $contents = $this->files->exists($webRoutesPath) ? $this->files->get($webRoutesPath) : '';

        [$contents, $disabledDefaultWelcomeRoute] = $this->disableDefaultWelcomeRoute($contents);
        if ($disabledDefaultWelcomeRoute) {
            $this->files->put($webRoutesPath, $contents);
            $line('  <fg=green>✓</> Default welcome route disabled in routes/web.php');
        }

        if (str_contains($contents, 'ui.catchall')) {
            $line('  <fg=blue>→</> Catch-all route already exists in routes/web.php');

            return;
        }

        $stubContent = $this->files->get($stubsPath('routes/web.php.stub'));

        $this->files->append($webRoutesPath, "\n".$stubContent);
        $line('  <fg=green>✓</> Catch-all route added to routes/web.php');
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function disableDefaultWelcomeRoute(string $contents): array
    {
        $patterns = [
            '/Route::get\(\s*["\']\/["\']\s*,\s*function\s*\(\)\s*\{\s*return\s+view\(\s*["\']welcome["\']\s*\)\s*;\s*\}\s*\)\s*;\s*/s',
            '/Route::view\(\s*["\']\/["\']\s*,\s*["\']welcome["\']\s*\)\s*;\s*/s',
        ];

        $disabled = false;

        foreach ($patterns as $pattern) {
            $contents = preg_replace_callback(
                $pattern,
                static function (array $matches) use (&$disabled): string {
                    $disabled = true;

                    $lines = preg_split('/\R/', trim($matches[0])) ?: [];
                    $commentedRoute = implode("\n", array_map(
                        static fn (string $line): string => '// '.$line,
                        $lines
                    ));

                    return "// Disabled by usim:install to allow USIM catch-all route.\n{$commentedRoute}\n\n";
                },
                $contents,
                1
            ) ?? $contents;
        }

        return [$contents, $disabled];
    }

    private function toRelativePath(string $path): string
    {
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';
        $normalized = str_replace('\\', '/', $path);

        return str_starts_with($normalized, $base)
            ? substr($normalized, strlen($base))
            : $path;
    }
}
