<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Support;

use Illuminate\Support\Facades\File;

/**
 * Deterministic reader and short-array exporter for Laravel PHP translation files.
 */
final class PhpArrayFileExporter
{
    /**
     * @return array<string, mixed>
     */
    public static function load(string $path, bool $fresh = false): array
    {
        if (! is_file($path)) {
            return [];
        }

        if ($fresh) {
            clearstatcache(true, $path);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($path, true);
            }
        }

        $loaded = require $path;
        if (! is_array($loaded)) {
            return [];
        }

        /** @var array<string, mixed> $loaded */
        return $loaded;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function write(string $path, array $payload): void
    {
        $directory = dirname($path);
        if (! File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $content = "<?php\n\nreturn ".self::export($payload).";\n";
        File::put($path, $content);
        clearstatcache(true, $path);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }

    /**
     * @param  array<mixed>  $payload
     */
    public static function export(array $payload, int $indentLevel = 0): string
    {
        if ($payload === []) {
            return '[]';
        }

        $indent = str_repeat('    ', $indentLevel);
        $itemIndent = str_repeat('    ', $indentLevel + 1);
        $lines = ['['];

        foreach ($payload as $key => $value) {
            $serializedKey = is_int($key) ? (string) $key : var_export((string) $key, true);
            $serializedValue = is_array($value)
                ? self::export($value, $indentLevel + 1)
                : var_export($value, true);

            $lines[] = $itemIndent.$serializedKey.' => '.$serializedValue.',';
        }

        $lines[] = $indent.']';

        return implode("\n", $lines);
    }

    /**
     * Flatten nested string values from a translation array into dot-notated keys.
     *
     * @param  array<mixed>  $payload
     * @return array<string, string>
     */
    public static function flattenStrings(array $payload, string $prefix = ''): array
    {
        $flattened = [];

        foreach ($payload as $rawKey => $value) {
            $segment = trim((string) $rawKey);
            if ($segment === '') {
                continue;
            }

            $fullKey = $prefix !== '' ? "{$prefix}.{$segment}" : $segment;
            if (is_array($value)) {
                $flattened = array_replace($flattened, self::flattenStrings($value, $fullKey));
            } elseif (is_scalar($value)) {
                $flattened[$fullKey] = (string) $value;
            }
        }

        return $flattened;
    }
}
