<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

/**
 * Pure indent-aware stub template renderer shared across USIM scaffolders.
 *
 * Standalone placeholder lines (`    {{ block }}`) preserve leading indentation across every line
 * of a multiline replacement and are cleanly omitted when the replacement value is empty.
 */
final class StubTemplateRenderer
{
    /**
     * @param  array<string, string>  $replacements
     */
    public static function render(string $template, array $replacements): string
    {
        $lines = self::splitLines($template);
        $renderedLines = [];

        foreach ($lines as $line) {
            $standalone = self::matchStandalonePlaceholder($line, $replacements);
            if ($standalone !== null) {
                array_push($renderedLines, ...$standalone);

                continue;
            }

            $renderedLines[] = $line;
        }

        $content = implode("\n", $renderedLines);

        foreach ($replacements as $key => $val) {
            $content = str_replace(["{{ {$key} }}", "{{{$key}}}"], $val, $content);
        }

        return $content;
    }

    /**
     * @param  array<string, string>  $replacements
     * @return list<string>|null
     */
    private static function matchStandalonePlaceholder(string $line, array $replacements): ?array
    {
        if (preg_match('/^([ \t]*)\{\{\s*([a-zA-Z0-9_]+)\s*\}\}[ \t]*$/', $line, $matches) !== 1) {
            return null;
        }

        $indent = $matches[1];
        $key = $matches[2];

        if (! array_key_exists($key, $replacements)) {
            return null;
        }

        $val = $replacements[$key];
        if ($val === '') {
            return [];
        }

        $indented = [];
        foreach (self::splitLines($val) as $subLine) {
            $indented[] = $subLine === '' ? '' : $indent.$subLine;
        }

        return $indented;
    }

    /**
     * @return list<string>
     */
    private static function splitLines(string $text): array
    {
        $lines = preg_split("/\r\n|\n|\r/", $text);

        return $lines === false ? [$text] : $lines;
    }
}
