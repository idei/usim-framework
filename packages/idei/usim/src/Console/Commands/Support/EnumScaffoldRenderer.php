<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Parses and renders PHP BackedEnum cases for `usim:enum` and the Architecture Map scaffolder.
 */
final class EnumScaffoldRenderer
{
    /**
     * Normalize and validate the backing scalar type (`string` or `int`).
     */
    public static function normalizeBackingType(mixed $rawType): string
    {
        $type = is_string($rawType) && trim($rawType) !== '' ? strtolower(trim($rawType)) : 'string';
        if (! in_array($type, ['string', 'int'], true)) {
            throw new InvalidArgumentException(
                "Invalid enum backing type '{$type}'. Supported types: string, int."
            );
        }

        return $type;
    }

    /**
     * Parse either a structured list of case definitions or a comma-separated spec string.
     *
     * Accepted string entry formats:
     * - `DRAFT=draft:Borrador`
     * - `DRAFT:Borrador`
     * - `DRAFT=draft`
     * - `DRAFT`
     *
     * @return list<array{name: string, value: string|int, label: string}>
     */
    public static function parseCases(mixed $rawCases, string $backingType): array
    {
        if (is_array($rawCases)) {
            return self::parseStructuredCases($rawCases, $backingType);
        }

        if (! is_string($rawCases) || trim($rawCases) === '') {
            return self::defaultCases($backingType);
        }

        $segments = array_values(array_filter(
            array_map('trim', explode(',', $rawCases)),
            static fn (string $s): bool => $s !== '',
        ));

        if ($segments === []) {
            return self::defaultCases($backingType);
        }

        $entries = [];
        foreach ($segments as $segment) {
            $labelPart = null;
            $left = $segment;
            $colonPos = strpos($segment, ':');
            if ($colonPos !== false) {
                $left = trim(substr($segment, 0, $colonPos));
                $labelPart = trim(substr($segment, $colonPos + 1));
            }

            $valuePart = null;
            $namePart = $left;
            $eqPos = strpos($left, '=');
            if ($eqPos !== false) {
                $namePart = trim(substr($left, 0, $eqPos));
                $valuePart = trim(substr($left, $eqPos + 1));
            }

            $entries[] = [
                'name' => $namePart,
                'value' => $valuePart,
                'label' => $labelPart,
            ];
        }

        return self::parseStructuredCases($entries, $backingType);
    }

    /**
     * @return list<array{name: string, value: string|int, label: string}>
     */
    public static function defaultCases(string $backingType): array
    {
        if ($backingType === 'int') {
            return [
                ['name' => 'LOW', 'value' => 1, 'label' => 'Low'],
                ['name' => 'MEDIUM', 'value' => 2, 'label' => 'Medium'],
                ['name' => 'HIGH', 'value' => 3, 'label' => 'High'],
            ];
        }

        return [
            ['name' => 'DRAFT', 'value' => 'draft', 'label' => 'Draft'],
            ['name' => 'ACTIVE', 'value' => 'active', 'label' => 'Active'],
            ['name' => 'ARCHIVED', 'value' => 'archived', 'label' => 'Archived'],
        ];
    }

    /**
     * Build stub replacement tokens for `scaffolding/enum.php.stub`.
     *
     * @param  list<array{name: string, value: string|int, label: string}>  $cases
     * @return array<string, string>
     */
    public static function buildStubReplacements(
        string $namespace,
        string $enumName,
        string $backingType,
        array $cases,
    ): array {
        $caseLines = [];
        $labelLines = [];

        foreach ($cases as $entry) {
            $exportedValue = is_int($entry['value'])
                ? (string) $entry['value']
                : var_export($entry['value'], true);
            $exportedLabel = var_export($entry['label'], true);

            $caseLines[] = "case {$entry['name']} = {$exportedValue};";
            $labelLines[] = "self::{$entry['name']} => {$exportedLabel},";
        }

        return [
            'namespace' => $namespace,
            'name' => $enumName,
            'backingType' => $backingType,
            'valuePhpDocType' => $backingType,
            'cases' => implode("\n", $caseLines),
            'labelArms' => implode("\n", $labelLines),
        ];
    }

    /**
     * Serialize structured cases into the `--cases` CLI option format.
     *
     * @param  list<array{name: string, value: string|int, label: string}>  $cases
     */
    public static function formatCasesOption(array $cases): string
    {
        return implode(',', array_map(
            static fn (array $entry): string => "{$entry['name']}={$entry['value']}:{$entry['label']}",
            $cases,
        ));
    }

    /**
     * @param  array<mixed, mixed>  $rawEntries
     * @return list<array{name: string, value: string|int, label: string}>
     */
    private static function parseStructuredCases(array $rawEntries, string $backingType): array
    {
        $parsed = [];
        $seenNames = [];
        $seenValues = [];
        $nextIntValue = 1;

        foreach ($rawEntries as $idx => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $rawName = is_string($entry['name'] ?? null) ? trim($entry['name']) : '';
            $rawLabel = is_string($entry['label'] ?? null) ? trim($entry['label']) : '';
            $rawValue = $entry['value'] ?? null;

            if ($rawName === '' && $rawLabel === '' && ($rawValue === null || $rawValue === '')) {
                continue;
            }

            if ($rawName === '') {
                $seed = $rawLabel !== '' ? $rawLabel : (is_scalar($rawValue) ? (string) $rawValue : 'CASE_'.($idx + 1));
                $rawName = $seed;
            }

            $caseName = self::normalizeCaseIdentifier($rawName);
            if (isset($seenNames[$caseName])) {
                throw new InvalidArgumentException("Duplicate enum case '{$caseName}'.");
            }
            $seenNames[$caseName] = true;

            if ($backingType === 'int') {
                if ($rawValue === null || $rawValue === '') {
                    $value = $nextIntValue;
                } elseif (is_int($rawValue)) {
                    $value = $rawValue;
                } elseif (is_string($rawValue) && preg_match('/^-?\d+$/', trim($rawValue)) === 1) {
                    $value = (int) trim($rawValue);
                } else {
                    throw new InvalidArgumentException(
                        "Invalid integer value for enum case '{$caseName}'."
                    );
                }
                $nextIntValue = max($nextIntValue, $value + 1);
            } else {
                $rawStringValue = is_scalar($rawValue) ? trim((string) $rawValue) : '';
                $value = $rawStringValue !== '' ? $rawStringValue : strtolower($caseName);
            }

            $valueKey = (string) $value;
            if (isset($seenValues[$valueKey])) {
                throw new InvalidArgumentException(
                    "Duplicate enum backing value '{$valueKey}' on case '{$caseName}'."
                );
            }
            $seenValues[$valueKey] = true;

            $label = $rawLabel !== '' ? $rawLabel : Str::headline(strtolower($caseName));

            $parsed[] = [
                'name' => $caseName,
                'value' => $value,
                'label' => $label,
            ];
        }

        if ($parsed === []) {
            return self::defaultCases($backingType);
        }

        return $parsed;
    }

    private static function normalizeCaseIdentifier(string $raw): string
    {
        $ascii = Str::ascii(trim($raw));
        $snake = preg_replace('/[^A-Za-z0-9]+/', '_', $ascii) ?? '';
        $snake = trim($snake, '_');
        if ($snake === '') {
            throw new InvalidArgumentException("Invalid enum case name '{$raw}'.");
        }

        $upper = strtoupper($snake);
        if (preg_match('/^[A-Z_][A-Z0-9_]*$/', $upper) !== 1) {
            throw new InvalidArgumentException(
                "Invalid enum case name '{$raw}'. Case names must start with a letter or underscore."
            );
        }

        return $upper;
    }
}
