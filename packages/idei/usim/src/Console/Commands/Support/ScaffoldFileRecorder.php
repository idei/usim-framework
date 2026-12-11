<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

use Illuminate\Filesystem\Filesystem;

/**
 * Per-invocation recorder that snapshots target files before writing and commits a single
 * atomic LIFO history entry upon completion (Octane-safe: no shared mutable state).
 *
 * @phpstan-import-type FileRecord from ScaffoldHistoryManager
 */
final class ScaffoldFileRecorder
{
    /**
     * @var list<FileRecord>
     */
    private array $records = [];

    public function __construct(
        private readonly ScaffoldHistoryManager $history,
        private readonly Filesystem $filesystem,
    ) {}

    /**
     * @return array{existed: bool, content: ?string}
     */
    public function snapshot(string $path): array
    {
        return $this->history->captureSnapshot($path);
    }

    /**
     * @param  array{existed: bool, content: ?string}  $before
     */
    public function recordWritten(string $label, string $path, array $before): void
    {
        if (! $this->filesystem->exists($path)) {
            return;
        }

        $this->records[] = $this->history->buildFileRecord(
            label: $label,
            path: $path,
            writtenContent: $this->filesystem->get($path),
            existedBefore: $before['existed'],
            previousContent: $before['content'],
        );
    }

    /**
     * Capture pre-write snapshots for multiple labeled paths (e.g. delegated sub-commands).
     *
     * @param  list<array{label: string, path: string}>  $targets
     * @return list<array{label: string, path: string, existed: bool, content: ?string}>
     */
    public function snapshotMany(array $targets): array
    {
        $snapshots = [];

        foreach ($targets as $target) {
            $snap = $this->snapshot($target['path']);
            $snapshots[] = [
                'label' => $target['label'],
                'path' => $target['path'],
                'existed' => $snap['existed'],
                'content' => $snap['content'],
            ];
        }

        return $snapshots;
    }

    /**
     * Record every snapshotted file that was created or modified since `snapshotMany()`.
     *
     * @param  list<array{label: string, path: string, existed: bool, content: ?string}>  $snapshots
     */
    public function recordChangedSnapshots(array $snapshots): void
    {
        foreach ($snapshots as $snap) {
            if (! $this->filesystem->exists($snap['path'])) {
                continue;
            }

            $after = $this->filesystem->get($snap['path']);
            if ($snap['existed'] && $snap['content'] === $after) {
                continue;
            }

            $this->records[] = $this->history->buildFileRecord(
                label: $snap['label'],
                path: $snap['path'],
                writtenContent: $after,
                existedBefore: $snap['existed'],
                previousContent: $snap['content'],
            );
        }
    }

    public function commit(string $entryName, bool $discovered): void
    {
        $this->history->record($entryName, $this->records, $discovered);
    }
}
