<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Illuminate\Filesystem\Filesystem;

/**
 * Surgically inserts or removes declarative widget entries in a sibling `.layout.yaml`
 * while preserving YAML comments, formatting, and `--after` / `--before` ordering.
 */
final class LayoutYamlFieldPatcher
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly CrudWidgetRegistry $widgets,
    ) {}

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    public function add(
        FieldTargetContext $context,
        array $fields,
        FieldInsertionPosition $position,
    ): ?FieldPatchOutcome {
        if ($context->layoutYamlPath === null || ! $this->filesystem->exists($context->layoutYamlPath)) {
            return null;
        }

        $source = $this->filesystem->get($context->layoutYamlPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $lines = explode($newline, $source);

        $blocksToInsert = [];
        $addedNames = [];
        foreach ($fields as $field) {
            $compName = $field->isImage() ? $field->uploaderComponentName() : $field->componentName;
            if ($this->hasComponentEntry($lines, $compName)) {
                continue;
            }
            $widget = $this->widgets->get($field->widget);
            $rawBlock = trim($widget->buildYamlBlock($field, forceReadOnly: false));
            if ($rawBlock !== '') {
                $blocksToInsert[] = $rawBlock;
                $addedNames[] = $compName;
            }
        }

        if ($blocksToInsert === []) {
            return new FieldPatchOutcome(
                label: 'Layout YAML',
                path: $context->layoutYamlPath,
                status: 'skipped',
                summary: 'All target component(s) already exist in layout YAML.',
            );
        }

        $insertion = $this->locateInsertionPoint($lines, $position);
        if ($insertion === null) {
            $snippet = implode($newline, $blocksToInsert);

            return new FieldPatchOutcome(
                label: 'Layout YAML',
                path: $context->layoutYamlPath,
                status: 'manual_required',
                summary: 'Could not locate target children block in layout YAML.',
                manualSnippet: $snippet,
            );
        }

        [$insertIndex, $indent] = $insertion;
        $indentedLines = [];
        foreach ($blocksToInsert as $block) {
            foreach (explode("\n", str_replace("\r\n", "\n", $block)) as $blockLine) {
                $indentedLines[] = $blockLine === '' ? '' : $indent.$blockLine;
            }
        }

        array_splice($lines, $insertIndex, 0, $indentedLines);

        return new FieldPatchOutcome(
            label: 'Layout YAML',
            path: $context->layoutYamlPath,
            status: 'patched',
            summary: 'Added '.implode(', ', $addedNames),
            newContent: implode($newline, $lines),
        );
    }

    /**
     * @param  list<string>  $fieldNames
     */
    public function remove(FieldTargetContext $context, array $fieldNames): ?FieldPatchOutcome
    {
        if ($context->layoutYamlPath === null || ! $this->filesystem->exists($context->layoutYamlPath)) {
            return null;
        }

        $source = $this->filesystem->get($context->layoutYamlPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $lines = explode($newline, $source);
        $removed = [];

        foreach ($fieldNames as $rawName) {
            $matcher = new FieldInsertionPosition(after: $rawName);
            $range = $this->findEntryLineRange($lines, $matcher);
            if ($range === null) {
                continue;
            }
            [$start, $length, $matchedComp] = $range;
            array_splice($lines, $start, $length);
            $removed[] = $matchedComp;
        }

        if ($removed === []) {
            return new FieldPatchOutcome(
                label: 'Layout YAML',
                path: $context->layoutYamlPath,
                status: 'skipped',
                summary: 'No matching component entry found in layout YAML.',
            );
        }

        return new FieldPatchOutcome(
            label: 'Layout YAML',
            path: $context->layoutYamlPath,
            status: 'patched',
            summary: 'Removed '.implode(', ', $removed),
            newContent: implode($newline, $lines),
        );
    }

    /**
     * @param  list<string>  $lines
     */
    private function hasComponentEntry(array $lines, string $componentName): bool
    {
        $pattern = '/^\s*-\s+'.preg_quote($componentName, '/').'\s*:/';
        foreach ($lines as $line) {
            if (preg_match($pattern, $line) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Locate `[lineIndex, indentString]` for inserting new field entries.
     *
     * @param  list<string>  $lines
     * @return array{0: int, 1: string}|null
     */
    private function locateInsertionPoint(array $lines, FieldInsertionPosition $position): ?array
    {
        // 1. Honor explicit --after or --before anchor if found
        if ($position->isTargeted()) {
            $range = $this->findEntryLineRange($lines, $position);
            if ($range !== null) {
                [$start, $length] = $range;
                $indent = $this->leadingSpaces($lines[$start]);

                return [$position->isBefore() ? $start : ($start + $length), $indent];
            }
        }

        // 2. Prefer inserting inside `cnt_detail_form` before `cnt_form_actions` (or end of its children)
        $formChildrenRange = $this->findContainerChildrenRange($lines, 'cnt_detail_form');
        if ($formChildrenRange !== null) {
            return $this->resolveDefaultInsertionInChildren($lines, $formChildrenRange[0], $formChildrenRange[1], $formChildrenRange[2]);
        }

        // 3. Fall back to root `grid.children` for simple declarative screens
        $rootChildrenRange = $this->findRootChildrenRange($lines);
        if ($rootChildrenRange !== null) {
            return $this->resolveDefaultInsertionInChildren($lines, $rootChildrenRange[0], $rootChildrenRange[1], $rootChildrenRange[2]);
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     * @return array{0: int, 1: string}
     */
    private function resolveDefaultInsertionInChildren(array $lines, int $start, int $end, string $indent): array
    {
        $anchorNames = ['cnt_form_actions', 'cnt_job_controls', 'btn_save', 'btn_submit'];
        for ($i = $start; $i < $end; $i++) {
            if (preg_match('/^'.preg_quote($indent, '/').'-\s+([A-Za-z0-9_]+)\s*:/', $lines[$i], $m) === 1) {
                if (in_array($m[1], $anchorNames, true)) {
                    return [$i, $indent];
                }
            }
        }

        return [$end, $indent];
    }

    /**
     * Find `[startIndex, lineCount, componentName]` for a YAML list item matching `$matcher`.
     *
     * @param  list<string>  $lines
     * @return array{0: int, 1: int, 2: string}|null
     */
    private function findEntryLineRange(array $lines, FieldInsertionPosition $matcher): ?array
    {
        $total = count($lines);
        for ($i = 0; $i < $total; $i++) {
            if (preg_match('/^(\s*)-\s+([A-Za-z0-9_]+)\s*:/', $lines[$i], $m) !== 1) {
                continue;
            }
            $entryIndent = strlen($m[1]);
            $entryName = $m[2];
            if (! $matcher->matchesCandidate($entryName)) {
                continue;
            }

            $end = $i + 1;
            while ($end < $total) {
                $next = $lines[$end];
                if (trim($next) === '') {
                    break;
                }
                if (strlen($this->leadingSpaces($next)) <= $entryIndent) {
                    break;
                }
                $end++;
            }

            return [$i, $end - $i, $entryName];
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     * @return array{0: int, 1: int, 2: string}|null
     */
    private function findContainerChildrenRange(array $lines, string $containerName): ?array
    {
        $total = count($lines);
        $containerIdx = null;
        $containerIndent = 0;

        for ($i = 0; $i < $total; $i++) {
            if (preg_match('/^(\s*)-\s+'.preg_quote($containerName, '/').'\s*:/', $lines[$i], $m) === 1) {
                $containerIdx = $i;
                $containerIndent = strlen($m[1]);
                break;
            }
        }

        if ($containerIdx === null) {
            return null;
        }

        $childrenIdx = null;
        $childrenIndent = 0;
        for ($i = $containerIdx + 1; $i < $total; $i++) {
            if (trim($lines[$i]) === '') {
                continue;
            }
            $indent = strlen($this->leadingSpaces($lines[$i]));
            if ($indent <= $containerIndent) {
                break;
            }
            if (preg_match('/^(\s*)children\s*:/', $lines[$i], $m) === 1) {
                $childrenIdx = $i;
                $childrenIndent = strlen($m[1]);
                break;
            }
        }

        if ($childrenIdx === null) {
            return null;
        }

        return $this->measureChildrenBlock($lines, $childrenIdx, $childrenIndent);
    }

    /**
     * @param  list<string>  $lines
     * @return array{0: int, 1: int, 2: string}|null
     */
    private function findRootChildrenRange(array $lines): ?array
    {
        $total = count($lines);
        for ($i = 0; $i < $total; $i++) {
            if (preg_match('/^(\s*)children\s*:/', $lines[$i], $m) === 1) {
                return $this->measureChildrenBlock($lines, $i, strlen($m[1]));
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     * @return array{0: int, 1: int, 2: string}
     */
    private function measureChildrenBlock(array $lines, int $childrenIdx, int $childrenIndent): array
    {
        $total = count($lines);
        $itemIndent = str_repeat(' ', $childrenIndent + 2);
        $end = $childrenIdx + 1;

        for ($i = $childrenIdx + 1; $i < $total; $i++) {
            if (trim($lines[$i]) === '') {
                continue;
            }
            $indent = strlen($this->leadingSpaces($lines[$i]));
            if ($indent <= $childrenIndent) {
                break;
            }
            if (preg_match('/^(\s*)-\s+/', $lines[$i], $m) === 1 && $indent === $childrenIndent + 2) {
                $itemIndent = $m[1];
            }
            $end = $i + 1;
        }

        return [$childrenIdx + 1, $end, $itemIndent];
    }

    private function leadingSpaces(string $line): string
    {
        if (preg_match('/^(\s*)/', $line, $m) === 1) {
            return $m[1];
        }

        return '';
    }
}
