<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud;

use Illuminate\Filesystem\Filesystem;

/**
 * Persists a LIFO history stack of `usim:crud` generations so developers can safely
 * revert the last CRUD (or multiple CRUDs in sequence) via `php artisan usim:crud --undo`.
 *
 * Features:
 * - Stored in `storage/framework/cache/.usim-crud-history.json` (git-ignored)
 * - Records `created` vs `overwritten` files with SHA-256 checksums
 * - Backs up overwritten file contents (base64) so `--undo` restores previous files
 * - Detects manual post-generation edits to prevent accidental data loss unless `--force`
 * - Prunes empty directories safely up to standard application root boundaries
 *
 * @phpstan-type FileRecord array{
 *     label: string,
 *     path: string,
 *     action: 'created'|'overwritten',
 *     sha256: string,
 *     previous_content: ?string
 * }
 * @phpstan-type HistoryEntry array{
 *     id: string,
 *     screen: string,
 *     created_at: string,
 *     discovered: bool,
 *     files: list<FileRecord>
 * }
 */
final class CrudHistoryManager
{
    private const MAX_ENTRIES = 10;

    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly ?string $historyFilePath = null,
    ) {}

    public function historyPath(): string
    {
        return $this->historyFilePath ?? storage_path('framework/cache/.usim-crud-history.json');
    }

    /**
     * Push a new `usim:crud` generation entry onto the LIFO history stack.
     *
     * @param  list<FileRecord>  $files
     */
    public function record(string $screen, array $files, bool $discovered): void
    {
        if ($files === []) {
            return;
        }

        $stack = $this->readStack();
        $stack[] = [
            'id' => uniqid('crud_', true),
            'screen' => $screen,
            'created_at' => date(DATE_ATOM),
            'discovered' => $discovered,
            'files' => array_values($files),
        ];

        if (count($stack) > self::MAX_ENTRIES) {
            $stack = array_slice($stack, -self::MAX_ENTRIES);
        }

        $this->writeStack($stack);
    }

    /**
     * Peek at the most recent history entry without removing it.
     *
     * @return HistoryEntry|null
     */
    public function peek(): ?array
    {
        $stack = $this->readStack();
        if ($stack === []) {
            return null;
        }

        return $stack[array_key_last($stack)];
    }

    /**
     * Pop and return the most recent history entry.
     *
     * @return HistoryEntry|null
     */
    public function pop(): ?array
    {
        $stack = $this->readStack();
        if ($stack === []) {
            return null;
        }

        $entry = array_pop($stack);
        $this->writeStack($stack);

        return $entry;
    }

    /**
     * Clear the entire history stack.
     */
    public function clear(): void
    {
        $path = $this->historyPath();
        if ($this->filesystem->exists($path)) {
            $this->filesystem->delete($path);
        }
    }

    /**
     * Build a FileRecord snapshot before and after writing a generated file.
     *
     * @return FileRecord
     */
    public function buildFileRecord(
        string $label,
        string $path,
        string $writtenContent,
        bool $existedBefore,
        ?string $previousContent,
    ): array {
        return [
            'label' => $label,
            'path' => $path,
            'action' => $existedBefore ? 'overwritten' : 'created',
            'sha256' => hash('sha256', $writtenContent),
            'previous_content' => $existedBefore && $previousContent !== null
                ? base64_encode($previousContent)
                : null,
        ];
    }

    /**
     * Return paths of files in the entry whose current content differs from the recorded SHA-256.
     *
     * @param  HistoryEntry  $entry
     * @return list<string>
     */
    public function detectModifiedFiles(array $entry): array
    {
        $modified = [];

        foreach ($entry['files'] as $file) {
            $path = $file['path'];
            if (! $this->filesystem->exists($path)) {
                continue;
            }

            $currentHash = hash('sha256', $this->filesystem->get($path));
            if (! hash_equals($file['sha256'], $currentHash)) {
                $modified[] = $path;
            }
        }

        return $modified;
    }

    /**
     * Revert a history entry (or simulate it when `$dryRun` is true).
     *
     * @param  HistoryEntry  $entry
     * @return array{
     *     deleted: list<string>,
     *     restored: list<string>,
     *     missing: list<string>,
     *     pruned_dirs: list<string>
     * }
     */
    public function revertEntry(array $entry, bool $dryRun = false): array
    {
        $deleted = [];
        $restored = [];
        $missing = [];
        $candidateDirs = [];

        foreach (array_reverse($entry['files']) as $file) {
            $path = $file['path'];

            if ($file['action'] === 'overwritten' && $file['previous_content'] !== null) {
                $decoded = base64_decode($file['previous_content'], true);
                if ($decoded !== false) {
                    if (! $dryRun) {
                        $dir = dirname($path);
                        if (! $this->filesystem->isDirectory($dir)) {
                            $this->filesystem->makeDirectory($dir, 0755, true);
                        }
                        $this->filesystem->put($path, $decoded);
                    }
                    $restored[] = $path;

                    continue;
                }
            }

            if (! $this->filesystem->exists($path)) {
                $missing[] = $path;

                continue;
            }

            if (! $dryRun) {
                $this->filesystem->delete($path);
            }
            $deleted[] = $path;
            $candidateDirs[] = dirname($path);
        }

        $prunedDirs = $dryRun ? [] : $this->pruneEmptyDirectories($candidateDirs);

        return [
            'deleted' => $deleted,
            'restored' => $restored,
            'missing' => $missing,
            'pruned_dirs' => $prunedDirs,
        ];
    }

    /**
     * @param  list<string>  $directories
     * @return list<string>
     */
    private function pruneEmptyDirectories(array $directories): array
    {
        $stopRoots = $this->protectedRootDirectories();
        $pruned = [];

        $unique = array_values(array_unique($directories));
        usort($unique, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($unique as $dir) {
            $current = $this->normalizePath($dir);

            while ($current !== '' && ! in_array($current, $stopRoots, true)) {
                if (! $this->filesystem->isDirectory($current)) {
                    break;
                }

                $entries = scandir($current);
                if ($entries === false || count(array_diff($entries, ['.', '..'])) > 0) {
                    break;
                }

                if (! @rmdir($current)) {
                    break;
                }

                $pruned[] = $current;
                $parent = $this->normalizePath(dirname($current));
                if ($parent === $current) {
                    break;
                }
                $current = $parent;
            }
        }

        return array_values(array_unique($pruned));
    }

    /**
     * @return list<string>
     */
    private function protectedRootDirectories(): array
    {
        $baseLang = function_exists('lang_path') ? lang_path() : base_path('lang');

        $roots = [
            base_path(),
            app_path(),
            app_path('UI'),
            app_path('UI/Screens'),
            app_path('UI/Requests'),
            app_path('DTOs'),
            app_path('Contracts'),
            app_path('Contracts/Repositories'),
            app_path('Repositories'),
            app_path('Services'),
            $baseLang,
            $baseLang.'/es',
            $baseLang.'/en',
            $baseLang.'/es/screens',
            $baseLang.'/en/screens',
            $baseLang.'/es/requests',
            $baseLang.'/en/requests',
            base_path('tests'),
            base_path('tests/Feature'),
        ];

        return array_values(array_unique(array_map($this->normalizePath(...), $roots)));
    }

    private function normalizePath(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);

        return rtrim($normalized, '/');
    }

    /**
     * @return list<HistoryEntry>
     */
    private function readStack(): array
    {
        $path = $this->historyPath();
        if (! $this->filesystem->exists($path)) {
            return [];
        }

        $decoded = json_decode($this->filesystem->get($path), true);
        if (! is_array($decoded)) {
            return [];
        }

        $stack = [];
        foreach ($decoded as $item) {
            if (! is_array($item) || ! is_string($item['screen'] ?? null) || ! is_array($item['files'] ?? null)) {
                continue;
            }

            $files = [];
            foreach ($item['files'] as $rawFile) {
                if (
                    ! is_array($rawFile)
                    || ! is_string($rawFile['path'] ?? null)
                    || ! is_string($rawFile['sha256'] ?? null)
                ) {
                    continue;
                }

                $action = ($rawFile['action'] ?? 'created') === 'overwritten' ? 'overwritten' : 'created';
                $files[] = [
                    'label' => is_string($rawFile['label'] ?? null) ? $rawFile['label'] : 'File',
                    'path' => $rawFile['path'],
                    'action' => $action,
                    'sha256' => $rawFile['sha256'],
                    'previous_content' => is_string($rawFile['previous_content'] ?? null)
                        ? $rawFile['previous_content']
                        : null,
                ];
            }

            $stack[] = [
                'id' => is_string($item['id'] ?? null) ? $item['id'] : uniqid('crud_', true),
                'screen' => $item['screen'],
                'created_at' => is_string($item['created_at'] ?? null) ? $item['created_at'] : '',
                'discovered' => (bool) ($item['discovered'] ?? false),
                'files' => $files,
            ];
        }

        return $stack;
    }

    /**
     * @param  list<HistoryEntry>  $stack
     */
    private function writeStack(array $stack): void
    {
        $path = $this->historyPath();
        if ($stack === []) {
            if ($this->filesystem->exists($path)) {
                $this->filesystem->delete($path);
            }

            return;
        }

        $dir = dirname($path);
        if (! $this->filesystem->isDirectory($dir)) {
            $this->filesystem->makeDirectory($dir, 0755, true);
        }

        $json = json_encode($stack, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (is_string($json)) {
            $this->filesystem->put($path, $json);
        }
    }
}
