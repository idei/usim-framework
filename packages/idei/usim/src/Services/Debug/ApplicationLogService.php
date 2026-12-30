<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Debug;

/**
 * Safe application log inspection, filtering, colorized rendering, and truncation service.
 *
 * Designed for Octane/long-running workers with bounded tail reads and strict
 * path-traversal prevention. Clears logs in-place via flock + ftruncate so
 * background daemons (queue workers, Reverb, etc.) keep their open file descriptors.
 */
class ApplicationLogService
{
    /** @var list<string> */
    public const ALLOWED_LEVELS = ['all', 'error', 'warning', 'notice', 'info', 'debug'];

    /** @var list<int> */
    public const ALLOWED_LINE_LIMITS = [50, 100, 200, 500, 1000];

    /** @var list<int> */
    public const ALLOWED_REFRESH_INTERVALS = [2, 5, 10, 30, 60];

    private const MAX_TAIL_BYTES = 2 * 1024 * 1024; // 2 MB

    private const MONOLOG_PATTERN = '/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?)\]\s+([A-Za-z0-9_.-]+)\.(EMERGENCY|ALERT|CRITICAL|ERROR|WARNING|NOTICE|INFO|DEBUG):\s*(.*)$/i';

    private const TIMESTAMP_PREFIX_PATTERN = '/^\[\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}/';

    public function __construct(
        private readonly ?string $logsDirectory = null,
    ) {}

    public function logsDirectory(): string
    {
        return $this->logsDirectory ?? storage_path('logs');
    }

    /**
     * Resolve a log filename safely inside the configured logs directory.
     * Returns null on traversal attempts, non-.log extensions, or missing files.
     */
    public function resolveSafeLogPath(string $filename): ?string
    {
        if (
            $filename === ''
            || str_contains($filename, "\0")
            || str_contains($filename, '/')
            || str_contains($filename, '\\')
            || str_contains($filename, '..')
            || basename($filename) !== $filename
        ) {
            return null;
        }

        if (! str_ends_with(strtolower($filename), '.log')) {
            return null;
        }

        $baseDir = realpath($this->logsDirectory());
        if ($baseDir === false || ! is_dir($baseDir)) {
            return null;
        }

        $candidate = $baseDir.DIRECTORY_SEPARATOR.$filename;
        $fullPath = realpath($candidate);

        if ($fullPath === false || ! is_file($fullPath)) {
            return null;
        }

        $prefix = rtrim($baseDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if (! str_starts_with($fullPath, $prefix)) {
            return null;
        }

        return $fullPath;
    }

    /**
     * List available .log files sorted with laravel.log first, then by newest modification time.
     *
     * @return list<array{name: string, label: string, size_bytes: int, size_formatted: string, modified_at: string, modified_timestamp: int}>
     */
    public function listLogFiles(): array
    {
        $baseDir = realpath($this->logsDirectory());
        if ($baseDir === false || ! is_dir($baseDir)) {
            return [];
        }

        $entries = @scandir($baseDir);
        if (! is_array($entries)) {
            return [];
        }

        $files = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $safePath = $this->resolveSafeLogPath($entry);
            if ($safePath === null) {
                continue;
            }

            $sizeBytes = @filesize($safePath);
            $mtime = @filemtime($safePath);
            $safeSize = is_int($sizeBytes) ? $sizeBytes : 0;
            $safeMtime = is_int($mtime) ? $mtime : 0;
            $sizeFormatted = $this->formatBytes($safeSize);

            $files[] = [
                'name' => $entry,
                'label' => "{$entry} ({$sizeFormatted})",
                'size_bytes' => $safeSize,
                'size_formatted' => $sizeFormatted,
                'modified_at' => $safeMtime > 0 ? date('Y-m-d H:i:s', $safeMtime) : '',
                'modified_timestamp' => $safeMtime,
            ];
        }

        usort($files, static function (array $a, array $b): int {
            if ($a['name'] === 'laravel.log' && $b['name'] !== 'laravel.log') {
                return -1;
            }
            if ($b['name'] === 'laravel.log' && $a['name'] !== 'laravel.log') {
                return 1;
            }

            $mtimeCompare = $b['modified_timestamp'] <=> $a['modified_timestamp'];
            if ($mtimeCompare !== 0) {
                return $mtimeCompare;
            }

            return strcmp($a['name'], $b['name']);
        });

        return $files;
    }

    /**
     * Read, classify, count, and filter lines from the tail of a log file.
     *
     * @return array{
     *     exists: bool,
     *     filename: string,
     *     size_bytes: int,
     *     size_formatted: string,
     *     modified_at: string,
     *     truncated_by_size: bool,
     *     total_lines_read: int,
     *     matched_lines: int,
     *     counts: array{error: int, warning: int, notice: int, info: int, debug: int, other: int},
     *     lines: list<array{
     *         raw: string,
     *         level: string,
     *         raw_level: ?string,
     *         timestamp: ?string,
     *         channel: ?string,
     *         message: string,
     *         is_continuation: bool
     *     }>
     * }
     */
    public function readLog(string $filename, int $maxLines = 200, string $level = 'all'): array
    {
        $maxLines = max(1, min(5000, $maxLines));
        $normalizedLevel = strtolower(trim($level));
        if (! in_array($normalizedLevel, self::ALLOWED_LEVELS, true)) {
            $normalizedLevel = 'all';
        }

        $counts = [
            'error' => 0,
            'warning' => 0,
            'notice' => 0,
            'info' => 0,
            'debug' => 0,
            'other' => 0,
        ];

        $path = $this->resolveSafeLogPath($filename);
        if ($path === null) {
            return [
                'exists' => false,
                'filename' => $filename,
                'size_bytes' => 0,
                'size_formatted' => '0 B',
                'modified_at' => '',
                'truncated_by_size' => false,
                'total_lines_read' => 0,
                'matched_lines' => 0,
                'counts' => $counts,
                'lines' => [],
            ];
        }

        $sizeBytes = @filesize($path);
        $mtime = @filemtime($path);
        $safeSize = is_int($sizeBytes) ? $sizeBytes : 0;
        $safeMtime = is_int($mtime) ? $mtime : 0;

        $readResult = $this->readTailContent($path, $safeSize);
        $content = $readResult['content'];
        $truncatedBySize = $readResult['truncated'];

        $rawLines = [];
        if ($content !== '') {
            $normalized = str_replace(["\r\n", "\r"], "\n", $content);
            $rawLines = explode("\n", $normalized);
            // Strip trailing empty line caused by EOF newline.
            if ($rawLines !== [] && end($rawLines) === '') {
                array_pop($rawLines);
            }
        }

        $parsedLines = [];
        $currentEntryLevel = null;

        foreach ($rawLines as $rawLine) {
            $parsed = $this->parseLine($rawLine, $currentEntryLevel);
            $parsedLines[] = $parsed;

            if (! $parsed['is_continuation']) {
                $levelKey = $parsed['level'];
                if (isset($counts[$levelKey])) {
                    $counts[$levelKey]++;
                } else {
                    $counts['other']++;
                }
            }
        }

        $filteredLines = $normalizedLevel === 'all'
            ? $parsedLines
            : array_values(array_filter(
                $parsedLines,
                static fn (array $entry): bool => $entry['level'] === $normalizedLevel,
            ));

        $matchedCount = count($filteredLines);
        $slicedLines = $matchedCount > $maxLines
            ? array_slice($filteredLines, -$maxLines)
            : $filteredLines;

        return [
            'exists' => true,
            'filename' => $filename,
            'size_bytes' => $safeSize,
            'size_formatted' => $this->formatBytes($safeSize),
            'modified_at' => $safeMtime > 0 ? date('Y-m-d H:i:s', $safeMtime) : '',
            'truncated_by_size' => $truncatedBySize,
            'total_lines_read' => count($parsedLines),
            'matched_lines' => $matchedCount,
            'counts' => $counts,
            'lines' => $slicedLines,
        ];
    }

    /**
     * Truncate a log file in-place without unlinking it.
     */
    public function clearLog(string $filename): bool
    {
        $path = $this->resolveSafeLogPath($filename);
        if ($path === null || ! is_writable($path)) {
            return false;
        }

        $handle = @fopen($path, 'c+b');
        if ($handle === false) {
            return false;
        }

        try {
            if (! @flock($handle, LOCK_EX)) {
                return false;
            }

            $truncated = @ftruncate($handle, 0);
            @fflush($handle);
            @flock($handle, LOCK_UN);

            return $truncated;
        } finally {
            @fclose($handle);
        }
    }

    /**
     * Render XSS-safe, color-coded HTML for the log viewer viewport.
     *
     * @param  array{
     *     lines: list<array{
     *         raw: string,
     *         level: string,
     *         raw_level: ?string,
     *         timestamp: ?string,
     *         channel: ?string,
     *         message: string,
     *         is_continuation: bool
     *     }>
     * }  $logData
     */
    public function renderColoredHtml(array $logData, string $emptyMessage): string
    {
        $lines = $logData['lines'];
        if ($lines === []) {
            return '<div class="usim-log-viewer-empty">'.$this->escapeHtml($emptyMessage).'</div>';
        }

        $html = ['<div class="usim-log-viewer-console">'];

        foreach ($lines as $entry) {
            $level = in_array($entry['level'], ['error', 'warning', 'notice', 'info', 'debug', 'other'], true)
                ? $entry['level']
                : 'other';
            $contClass = $entry['is_continuation'] ? ' usim-log-continuation' : '';

            $parts = ['<div class="usim-log-line usim-log-level-'.$level.$contClass.'">'];

            if ($entry['timestamp'] !== null && $entry['raw_level'] !== null) {
                $ts = $this->escapeHtml($entry['timestamp']);
                $rawLevel = $this->escapeHtml(strtoupper($entry['raw_level']));
                $channel = $entry['channel'] !== null && $entry['channel'] !== ''
                    ? '<span class="usim-log-channel">'.$this->escapeHtml($entry['channel']).'</span> '
                    : '';
                $msg = $this->escapeHtml($entry['message']);

                $parts[] = '<span class="usim-log-ts">['.$ts.']</span> ';
                $parts[] = '<span class="usim-log-badge usim-log-badge-'.$level.'">'.$rawLevel.'</span> ';
                $parts[] = $channel.'<span class="usim-log-msg">'.$msg.'</span>';
            } elseif (! $entry['is_continuation'] && $level !== 'other' && $entry['raw_level'] !== null) {
                $badge = $this->escapeHtml(strtoupper($entry['raw_level']));
                $raw = $this->escapeHtml($entry['raw']);
                $parts[] = '<span class="usim-log-badge usim-log-badge-'.$level.'">'.$badge.'</span> ';
                $parts[] = '<span class="usim-log-msg">'.$raw.'</span>';
            } else {
                $parts[] = '<span class="usim-log-msg">'.$this->escapeHtml($entry['raw']).'</span>';
            }

            $parts[] = '</div>';
            $html[] = implode('', $parts);
        }

        $html[] = '</div>';

        return implode("\n", $html);
    }

    /**
     * Render compact color-coded level summary chips showing legend + counts.
     *
     * @param  array<string, int>  $counts
     * @param  array<string, string>  $labels
     */
    public function renderLevelSummaryHtml(array $counts, array $labels = []): string
    {
        $levels = ['error', 'warning', 'notice', 'info', 'debug'];
        $chips = ['<div class="usim-log-summary">'];

        foreach ($levels as $level) {
            $count = max(0, (int) ($counts[$level] ?? 0));
            $label = $labels[$level] ?? strtoupper($level);
            $chips[] = sprintf(
                '<span class="usim-log-chip usim-log-chip-%s"><span class="usim-log-chip-dot"></span>%s: <strong>%d</strong></span>',
                $level,
                $this->escapeHtml($label),
                $count,
            );
        }

        $chips[] = '</div>';

        return implode('', $chips);
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;
        $value = (float) $bytes;

        while ($value >= 1024.0 && $index < count($units) - 1) {
            $value /= 1024.0;
            $index++;
        }

        return round($value, 2).' '.$units[$index];
    }

    /**
     * Read at most MAX_TAIL_BYTES from the end of a file.
     *
     * @return array{content: string, truncated: bool}
     */
    private function readTailContent(string $path, int $fileSize): array
    {
        if ($fileSize <= 0) {
            return ['content' => '', 'truncated' => false];
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return ['content' => '', 'truncated' => false];
        }

        try {
            $truncated = false;
            if ($fileSize > self::MAX_TAIL_BYTES) {
                $truncated = true;
                @fseek($handle, $fileSize - self::MAX_TAIL_BYTES, SEEK_SET);
                // Discard the first partial line so parsing starts on a full line boundary.
                @fgets($handle);
            }

            $content = @stream_get_contents($handle);

            return [
                'content' => is_string($content) ? $content : '',
                'truncated' => $truncated,
            ];
        } finally {
            @fclose($handle);
        }
    }

    /**
     * Classify a single line, tracking Monolog multi-line stack traces.
     *
     * @return array{
     *     raw: string,
     *     level: string,
     *     raw_level: ?string,
     *     timestamp: ?string,
     *     channel: ?string,
     *     message: string,
     *     is_continuation: bool
     * }
     */
    private function parseLine(string $line, ?string &$currentEntryLevel): array
    {
        if (preg_match(self::MONOLOG_PATTERN, $line, $matches) === 1) {
            $rawLevel = strtoupper($matches[3]);
            $level = $this->mapMonologLevel($rawLevel);
            $currentEntryLevel = $level;

            return [
                'raw' => $line,
                'level' => $level,
                'raw_level' => $rawLevel,
                'timestamp' => $matches[1],
                'channel' => $matches[2],
                'message' => $matches[4],
                'is_continuation' => false,
            ];
        }

        if ($currentEntryLevel !== null && $this->isContinuationLine($line)) {
            return [
                'raw' => $line,
                'level' => $currentEntryLevel,
                'raw_level' => null,
                'timestamp' => null,
                'channel' => null,
                'message' => $line,
                'is_continuation' => true,
            ];
        }

        $currentEntryLevel = null;
        $heuristic = $this->classifyPlainLine($line);

        return [
            'raw' => $line,
            'level' => $heuristic['level'],
            'raw_level' => $heuristic['raw_level'],
            'timestamp' => null,
            'channel' => null,
            'message' => $line,
            'is_continuation' => false,
        ];
    }

    private function isContinuationLine(string $line): bool
    {
        if (preg_match(self::TIMESTAMP_PREFIX_PATTERN, $line) === 1) {
            return false;
        }

        $trimmed = ltrim($line);
        if ($trimmed === '') {
            return false;
        }

        return str_starts_with($line, ' ')
            || str_starts_with($line, "\t")
            || str_starts_with($trimmed, '#')
            || str_starts_with($trimmed, '[stacktrace]')
            || str_starts_with($trimmed, 'Stack trace:')
            || str_starts_with($trimmed, '"}')
            || str_starts_with($trimmed, '}')
            || str_starts_with($trimmed, 'at ');
    }

    private function mapMonologLevel(string $rawLevel): string
    {
        return match ($rawLevel) {
            'EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR' => 'error',
            'WARNING' => 'warning',
            'NOTICE' => 'notice',
            'INFO' => 'info',
            'DEBUG' => 'debug',
            default => 'other',
        };
    }

    /**
     * Heuristically classify unstructured log lines (queue-worker, reverb, deprecations, etc.).
     *
     * @return array{level: string, raw_level: ?string}
     */
    private function classifyPlainLine(string $line): array
    {
        if (preg_match('/\b(EMERGENCY|ALERT|CRITICAL|FATAL|ERROR|EXCEPTION|FAILED)\b/i', $line, $m) === 1) {
            return ['level' => 'error', 'raw_level' => strtoupper($m[1])];
        }

        if (preg_match('/\b(WARN|WARNING|DEPRECATED)\b/i', $line, $m) === 1) {
            return ['level' => 'warning', 'raw_level' => strtoupper($m[1])];
        }

        if (preg_match('/\b(NOTICE)\b/i', $line, $m) === 1) {
            return ['level' => 'notice', 'raw_level' => strtoupper($m[1])];
        }

        if (preg_match('/\b(DEBUG)\b/i', $line, $m) === 1) {
            return ['level' => 'debug', 'raw_level' => strtoupper($m[1])];
        }

        if (preg_match('/\b(INFO|DONE|PROCESSED|RUNNING|STARTED|READY)\b/i', $line, $m) === 1) {
            return ['level' => 'info', 'raw_level' => strtoupper($m[1])];
        }

        return ['level' => 'other', 'raw_level' => null];
    }

    private function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
