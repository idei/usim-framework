<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

use Illuminate\Console\Command;

/**
 * Shared CLI workflow runner for `--undo` / `--dry-run` / `--force` across USIM scaffold commands.
 *
 * @phpstan-import-type HistoryEntry from ScaffoldHistoryManager
 * @phpstan-import-type RevertResult from ScaffoldHistoryManager
 */
final class ScaffoldUndoRunner
{
    public function execute(
        Command $command,
        ScaffoldHistoryManager $history,
        string $commandName,
        bool $dryRun,
        bool $force,
    ): int {
        $entry = $history->peek();
        if ($entry === null) {
            $command->warn("No {$commandName} history found to undo.");

            return Command::FAILURE;
        }

        $modified = $history->detectModifiedFiles($entry);

        if ($dryRun) {
            $preview = $history->revertEntry($entry, dryRun: true);

            return $this->renderDryRun($command, $entry, $preview, $modified);
        }

        if ($modified !== [] && ! $force) {
            return $this->renderAbortModified($command, $commandName, $entry, $modified);
        }

        $result = $history->revertEntry($entry, dryRun: false);
        $history->pop();

        $this->renderAppliedResult($command, $commandName, $entry, $result);

        if ($entry['discovered']) {
            $command->call('usim:discover');
        }

        return Command::SUCCESS;
    }

    /**
     * @param  HistoryEntry  $entry
     * @param  RevertResult  $preview
     * @param  list<string>  $modified
     */
    private function renderDryRun(Command $command, array $entry, array $preview, array $modified): int
    {
        $command->info("Dry-run undo for '{$entry['screen']}' ({$entry['created_at']}):");
        $this->writeLines($command, '  - [delete] ', $preview['deleted']);
        $this->writeLines($command, '  ↺ [restore] ', $preview['restored']);
        $this->writeLines($command, '  • [already missing] ', $preview['missing']);

        if ($modified !== []) {
            $command->warn('Modified files detected (would require --force to undo):');
            $this->writeLines($command, '  ! ', $modified);
        }

        return Command::SUCCESS;
    }

    /**
     * @param  HistoryEntry  $entry
     * @param  list<string>  $modified
     */
    private function renderAbortModified(Command $command, string $commandName, array $entry, array $modified): int
    {
        $command->error("Undo aborted for '{$entry['screen']}': the following generated files were modified manually:");
        $this->writeLines($command, '  ! ', $modified);
        $command->line("Re-run with `php artisan {$commandName} --undo --force` to discard manual edits.");

        return Command::FAILURE;
    }

    /**
     * @param  HistoryEntry  $entry
     * @param  RevertResult  $result
     */
    private function renderAppliedResult(Command $command, string $commandName, array $entry, array $result): void
    {
        $command->info("Undid {$commandName} generation for '{$entry['screen']}':");
        $this->writeLines($command, '  - Deleted: ', $result['deleted']);
        $this->writeLines($command, '  ↺ Restored: ', $result['restored']);
        $this->writeLines($command, '  ✓ Removed empty directory: ', $result['pruned_dirs']);
    }

    /**
     * @param  list<string>  $paths
     */
    private function writeLines(Command $command, string $prefix, array $paths): void
    {
        foreach ($paths as $path) {
            $command->line($prefix.$path);
        }
    }
}
