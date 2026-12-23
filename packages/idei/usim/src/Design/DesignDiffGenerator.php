<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

/**
 * Generates clean, human-readable line-level unified diffs for YAML layout changes.
 */
final class DesignDiffGenerator
{
    /**
     * @return array{
     *     has_changes: bool,
     *     added_lines: int,
     *     removed_lines: int,
     *     lines: list<array{type: 'context'|'add'|'remove', old_line: ?int, new_line: ?int, text: string}>
     * }
     */
    public function diff(string $original, string $updated): array
    {
        $oldLines = $this->splitLines($original);
        $newLines = $this->splitLines($updated);

        if ($oldLines === $newLines) {
            $context = [];
            foreach ($oldLines as $idx => $line) {
                $context[] = [
                    'type' => 'context',
                    'old_line' => $idx + 1,
                    'new_line' => $idx + 1,
                    'text' => $line,
                ];
            }

            return [
                'has_changes' => false,
                'added_lines' => 0,
                'removed_lines' => 0,
                'lines' => $context,
            ];
        }

        $lcs = $this->buildLcsTable($oldLines, $newLines);
        $diffLines = $this->backtrack($oldLines, $newLines, $lcs);

        $added = 0;
        $removed = 0;
        foreach ($diffLines as $entry) {
            if ($entry['type'] === 'add') {
                $added++;
            } elseif ($entry['type'] === 'remove') {
                $removed++;
            }
        }

        return [
            'has_changes' => ($added + $removed) > 0,
            'added_lines' => $added,
            'removed_lines' => $removed,
            'lines' => $diffLines,
        ];
    }

    /**
     * @return list<string>
     */
    private function splitLines(string $content): array
    {
        $normalized = str_replace("\r\n", "\n", $content);
        if ($normalized === '') {
            return [];
        }

        return explode("\n", rtrim($normalized, "\n"));
    }

    /**
     * @param  list<string>  $oldLines
     * @param  list<string>  $newLines
     * @return array<int, array<int, int>>
     */
    private function buildLcsTable(array $oldLines, array $newLines): array
    {
        $m = count($oldLines);
        $n = count($newLines);
        $table = array_fill(0, $m + 1, array_fill(0, $n + 1, 0));

        for ($i = $m - 1; $i >= 0; $i--) {
            for ($j = $n - 1; $j >= 0; $j--) {
                if ($oldLines[$i] === $newLines[$j]) {
                    $table[$i][$j] = $table[$i + 1][$j + 1] + 1;
                } else {
                    $table[$i][$j] = max($table[$i + 1][$j], $table[$i][$j + 1]);
                }
            }
        }

        return $table;
    }

    /**
     * @param  list<string>  $oldLines
     * @param  list<string>  $newLines
     * @param  array<int, array<int, int>>  $table
     * @return list<array{type: 'context'|'add'|'remove', old_line: ?int, new_line: ?int, text: string}>
     */
    private function backtrack(array $oldLines, array $newLines, array $table): array
    {
        $m = count($oldLines);
        $n = count($newLines);
        $i = 0;
        $j = 0;
        $result = [];

        while ($i < $m && $j < $n) {
            if ($oldLines[$i] === $newLines[$j]) {
                $result[] = [
                    'type' => 'context',
                    'old_line' => $i + 1,
                    'new_line' => $j + 1,
                    'text' => $oldLines[$i],
                ];
                $i++;
                $j++;
            } elseif ($table[$i + 1][$j] >= $table[$i][$j + 1]) {
                $result[] = [
                    'type' => 'remove',
                    'old_line' => $i + 1,
                    'new_line' => null,
                    'text' => $oldLines[$i],
                ];
                $i++;
            } else {
                $result[] = [
                    'type' => 'add',
                    'old_line' => null,
                    'new_line' => $j + 1,
                    'text' => $newLines[$j],
                ];
                $j++;
            }
        }

        while ($i < $m) {
            $result[] = [
                'type' => 'remove',
                'old_line' => $i + 1,
                'new_line' => null,
                'text' => $oldLines[$i],
            ];
            $i++;
        }

        while ($j < $n) {
            $result[] = [
                'type' => 'add',
                'old_line' => null,
                'new_line' => $j + 1,
                'text' => $newLines[$j],
            ];
            $j++;
        }

        return $result;
    }
}
