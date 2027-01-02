<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

use Illuminate\Filesystem\Filesystem;

/**
 * Reusable LIFO history stack manager for USIM scaffolding commands (`usim:screen`, `usim:crud`).
 *
 * Features:
 * - Stored in `storage/framework/cache/` (git-ignored)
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
 *     registered_domain?: ?string,
 *     files: list<FileRecord>
 * }
 * @phpstan-type RevertResult array{
 *     deleted: list<string>,
 *     restored: list<string>,
 *     missing: list<string>,
 *     pruned_dirs: list<string>
 * }
 */
class ScaffoldHistoryManager
{
    private const MAX_ENTRIES = 10;

    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly string $defaultFileName = '.usim-scaffold-history.json',
        private readonly string $entryIdPrefix = 'scaffold_',
        private readonly ?string $historyFilePath = null,
    ) {}

    public function historyPath(): string
    {
        return $this->historyFilePath ?? storage_path('framework/cache/'.$this->defaultFileName);
    }

    /**
     * Capture whether a target file currently exists and its raw content prior to writing.
     *
     * @return array{existed: bool, content: ?string}
     */
    public function captureSnapshot(string $path): array
    {
        if (! $this->filesystem->exists($path)) {
            return ['existed' => false, 'content' => null];
        }

        return ['existed' => true, 'content' => $this->filesystem->get($path)];
    }

    /**
     * Push a new generation entry onto the LIFO history stack.
     *
     * @param  list<FileRecord>  $files
     */
    public function record(string $screen, array $files, bool $discovered, ?string $registeredDomain = null): void
    {
        if ($files === []) {
            return;
        }

        $stack = $this->readStack();
        $entry = [
            'id' => uniqid($this->entryIdPrefix, true),
            'screen' => $screen,
            'created_at' => date(DATE_ATOM),
            'discovered' => $discovered,
            'files' => array_values($files),
        ];
        if ($registeredDomain !== null && trim($registeredDomain) !== '') {
            $entry['registered_domain'] = trim($registeredDomain);
        }
        $stack[] = $entry;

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

        return $stack === [] ? null : $stack[array_key_last($stack)];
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
            if ($this->isFileModified($file['path'], $file['sha256'])) {
                $modified[] = $file['path'];
            }
        }

        return $modified;
    }

    /**
     * Revert a history entry (or simulate it when `$dryRun` is true).
     *
     * @param  HistoryEntry  $entry
     * @return RevertResult
     */
    public function revertEntry(array $entry, bool $dryRun = false): array
    {
        $deleted = [];
        $restored = [];
        $missing = [];
        $candidateDirs = [];

        foreach (array_reverse($entry['files']) as $file) {
            if ($this->tryRestoreOverwrittenFile($file, $dryRun)) {
                $restored[] = $file['path'];

                continue;
            }

            if (! $this->filesystem->exists($file['path'])) {
                $missing[] = $file['path'];

                continue;
            }

            if (! $dryRun) {
                $this->filesystem->delete($file['path']);
            }
            $deleted[] = $file['path'];
            $candidateDirs[] = dirname($file['path']);
        }

        return [
            'deleted' => $deleted,
            'restored' => $restored,
            'missing' => $missing,
            'pruned_dirs' => $dryRun ? [] : $this->pruneEmptyDirectories($candidateDirs),
        ];
    }

    private function isFileModified(string $path, string $expectedSha256): bool
    {
        if (! $this->filesystem->exists($path)) {
            return false;
        }

        return ! hash_equals($expectedSha256, hash('sha256', $this->filesystem->get($path)));
    }

    /**
     * @param  FileRecord  $file
     */
    private function tryRestoreOverwrittenFile(array $file, bool $dryRun): bool
    {
        if ($file['action'] !== 'overwritten' || $file['previous_content'] === null) {
            return false;
        }

        $decoded = base64_decode($file['previous_content'], true);
        if ($decoded === false) {
            return false;
        }

        if (! $dryRun) {
            $this->writeRawFile($file['path'], $decoded);
        }

        return true;
    }

    private function writeRawFile(string $path, string $content): void
    {
        $dir = dirname($path);
        if (! $this->filesystem->isDirectory($dir)) {
            $this->filesystem->makeDirectory($dir, 0755, true);
        }

        $this->filesystem->put($path, $content);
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
            foreach ($this->pruneDirectoryChain($dir, $stopRoots) as $removedDir) {
                $pruned[] = $removedDir;
            }
        }

        return array_values(array_unique($pruned));
    }

    /**
     * @param  list<string>  $stopRoots
     * @return list<string>
     */
    private function pruneDirectoryChain(string $dir, array $stopRoots): array
    {
        $removed = [];
        $current = $this->normalizePath($dir);

        while ($this->canRemoveDirectory($current, $stopRoots)) {
            if (! @rmdir($current)) {
                break;
            }

            $removed[] = $current;
            $parent = $this->normalizePath(dirname($current));
            if ($parent === $current) {
                break;
            }
            $current = $parent;
        }

        return $removed;
    }

    /**
     * @param  list<string>  $stopRoots
     */
    private function canRemoveDirectory(string $dir, array $stopRoots): bool
    {
        if ($dir === '' || in_array($dir, $stopRoots, true) || ! $this->filesystem->isDirectory($dir)) {
            return false;
        }

        $entries = scandir($dir);

        return $entries !== false && array_diff($entries, ['.', '..']) === [];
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
            app_path('Models'),
            app_path('Contracts'),
            app_path('Contracts/Repositories'),
            app_path('Repositories'),
            app_path('Services'),
            database_path(),
            database_path('migrations'),
            database_path('seeders'),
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
        return rtrim(str_replace('\\', '/', $path), '/');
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
            $entry = $this->parseHistoryEntry($item);
            if ($entry !== null) {
                $stack[] = $entry;
            }
        }

        return $stack;
    }

    /**
     * @return HistoryEntry|null
     */
    private function parseHistoryEntry(mixed $item): ?array
    {
        if (! is_array($item) || ! is_string($item['screen'] ?? null) || ! is_array($item['files'] ?? null)) {
            return null;
        }

        $files = [];
        foreach ($item['files'] as $rawFile) {
            $record = $this->parseFileRecord($rawFile);
            if ($record !== null) {
                $files[] = $record;
            }
        }

        $entry = [
            'id' => is_string($item['id'] ?? null) ? $item['id'] : uniqid($this->entryIdPrefix, true),
            'screen' => $item['screen'],
            'created_at' => is_string($item['created_at'] ?? null) ? $item['created_at'] : '',
            'discovered' => (bool) ($item['discovered'] ?? false),
            'files' => $files,
        ];

        if (is_string($item['registered_domain'] ?? null) && trim($item['registered_domain']) !== '') {
            $entry['registered_domain'] = trim($item['registered_domain']);
        }

        return $entry;
    }

    /**
     * @return FileRecord|null
     */
    private function parseFileRecord(mixed $rawFile): ?array
    {
        if (
            ! is_array($rawFile)
            || ! is_string($rawFile['path'] ?? null)
            || ! is_string($rawFile['sha256'] ?? null)
        ) {
            return null;
        }

        return [
            'label' => is_string($rawFile['label'] ?? null) ? $rawFile['label'] : 'File',
            'path' => $rawFile['path'],
            'action' => ($rawFile['action'] ?? 'created') === 'overwritten' ? 'overwritten' : 'created',
            'sha256' => $rawFile['sha256'],
            'previous_content' => is_string($rawFile['previous_content'] ?? null)
                ? $rawFile['previous_content']
                : null,
        ];
    }

    /**
     * @param  list<HistoryEntry>  $stack
     */
    private function writeStack(array $stack): void
    {
        $path = $this->historyPath();
        if ($stack === []) {
            $this->clear();

            return;
        }

        $json = json_encode($stack, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (is_string($json)) {
            $this->writeRawFile($path, $json);
        }
    }
}
