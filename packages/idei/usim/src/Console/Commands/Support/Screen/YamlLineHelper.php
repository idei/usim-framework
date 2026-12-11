<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

/**
 * Pure formatting helpers shared by screen layout/translation renderers.
 */
final class YamlLineHelper
{
    /**
     * Format an inline YAML child node (`- name: { prop: val, ... }`).
     *
     * @param  list<string>  $props
     */
    public static function child(
        string $name,
        array $props,
        ?string $literalText,
        string $textProp,
        int $indent = 2,
    ): string {
        if ($literalText !== null) {
            $escaped = str_replace('"', '\\"', $literalText);
            array_unshift($props, "{$textProp}: \"{$escaped}\"");
        }

        $prefix = str_repeat(' ', $indent);

        return "{$prefix}- {$name}: { ".implode(', ', $props).' }';
    }

    /**
     * Export a nested associative array to clean 4-space-indented short PHP array syntax.
     *
     * @param  array<string, mixed>  $data
     */
    public static function exportPhpArray(array $data, int $depth = 0): string
    {
        $indent = str_repeat('    ', $depth);
        $childIndent = str_repeat('    ', $depth + 1);
        $lines = ['['];

        foreach ($data as $key => $value) {
            $exportedKey = var_export($key, true);
            $exportedValue = self::exportPhpValue($value, $depth + 1);
            $lines[] = "{$childIndent}{$exportedKey} => {$exportedValue},";
        }

        $lines[] = "{$indent}]";

        return implode("\n", $lines);
    }

    private static function exportPhpValue(mixed $value, int $depth): string
    {
        if (\is_array($value)) {
            /** @var array<string, mixed> $value */
            return self::exportPhpArray($value, $depth);
        }

        return var_export($value, true);
    }
}
