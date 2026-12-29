<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Surgically adds or removes field validation rules, `$map` entries, attributes,
 * and `toDetailDto()` bindings in a USIM `UIRequest` class.
 */
final class RequestPhpFieldPatcher
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly CrudWidgetRegistry $widgets,
    ) {}

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    public function add(FieldTargetContext $context, array $fields): ?FieldPatchOutcome
    {
        if ($context->requestPath === null || ! $this->filesystem->exists($context->requestPath)) {
            return null;
        }

        $source = $this->filesystem->get($context->requestPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";

        $toAdd = array_values(array_filter(
            $fields,
            static fn (CrudFieldDescriptor $f): bool => $f->mutable
                && ! $f->readonly
                && preg_match('/[\'"]'.preg_quote($f->property, '/').'[\'"]\s*=>/', $source) !== 1,
        ));

        if ($toAdd === []) {
            return new FieldPatchOutcome(
                label: 'UIRequest',
                path: $context->requestPath,
                status: 'skipped',
                summary: 'No new mutable fields to add to UIRequest.',
            );
        }

        $patched = $source;
        $extraImports = [];
        $mapLines = [];
        $ruleLines = [];
        $attrLines = [];
        $dtoArgLines = [];

        foreach ($toAdd as $field) {
            $widget = $this->widgets->get($field->widget);
            $ruleExpr = $widget->buildRequestRuleExpression($field);
            foreach ($ruleExpr['imports'] as $imp) {
                if (! str_contains($patched, "use {$imp};")) {
                    $extraImports[] = $imp;
                }
            }

            $compName = $field->isImage() ? $field->uploaderComponentName() : $field->componentName;
            $ruleValue = $ruleExpr['rule'];
            if (
                $field->unique
                && $context->modelTable !== null
                && preg_match("/^'([^']+)'$/", $ruleValue, $rm) === 1
                && ! str_contains($rm[1], 'unique:')
            ) {
                $ruleValue = "'{$rm[1]}|unique:{$context->modelTable},{$field->snakeName}'";
            }

            $mapLines[] = "        '{$field->property}' => '{$compName}',";
            $ruleLines[] = "            '{$field->property}' => {$ruleValue},";
            $attrLines[] = "            '{$field->property}' => '{$field->humanLabel()}',";
            $dtoArgLines[] = $this->renderToDetailDtoArg($field);
        }

        $extraImports = array_values(array_unique($extraImports));
        if ($extraImports !== []) {
            $patched = $this->insertImports($patched, $extraImports, $newline);
        }

        $patched = $this->insertBeforeArrayClose($patched, 'protected array $map', $mapLines, $newline);
        $patched = $this->insertBeforeArrayClose($patched, 'function rules()', $ruleLines, $newline);
        $patched = $this->insertBeforeArrayClose($patched, 'function attributes()', $attrLines, $newline);
        $patched = $this->insertIntoToDetailDto($patched, $dtoArgLines, $newline);

        $addedNames = array_map(static fn (CrudFieldDescriptor $f): string => $f->property, $toAdd);

        return new FieldPatchOutcome(
            label: 'UIRequest',
            path: $context->requestPath,
            status: 'patched',
            summary: 'Added '.implode(', ', $addedNames),
            newContent: $patched,
        );
    }

    /**
     * @param  list<string>  $fieldNames
     */
    public function remove(FieldTargetContext $context, array $fieldNames): ?FieldPatchOutcome
    {
        if ($context->requestPath === null || ! $this->filesystem->exists($context->requestPath)) {
            return null;
        }

        $source = $this->filesystem->get($context->requestPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $lines = explode($newline, $source);

        $camelTargets = array_values(array_unique(array_map(
            static fn (string $n): string => Str::camel(FieldInsertionPosition::stripComponentPrefix($n)),
            $fieldNames,
        )));

        $removed = [];
        $filtered = [];

        foreach ($lines as $line) {
            $drop = false;
            foreach ($camelTargets as $prop) {
                $snake = Str::snake($prop);
                $matched = preg_match('/^\s*[\'"](?:'.preg_quote($prop, '/').'|'.preg_quote($snake, '/').')[\'"]\s*=>/', $line) === 1
                    || preg_match('/^\s*'.preg_quote($prop, '/').'\s*:/', $line) === 1
                    || preg_match('/^\s*public\s+.*\$'.preg_quote($prop, '/').'\b/', $line) === 1
                    || preg_match('/^\s*\*\s+@property\s+.*\$'.preg_quote($prop, '/').'\b/', $line) === 1;
                if ($matched) {
                    $drop = true;
                    $removed[$prop] = true;
                    break;
                }
            }

            if (! $drop) {
                $filtered[] = $line;
            }
        }

        if ($removed === []) {
            return new FieldPatchOutcome(
                label: 'UIRequest',
                path: $context->requestPath,
                status: 'skipped',
                summary: 'No matching field references found in UIRequest.',
            );
        }

        return new FieldPatchOutcome(
            label: 'UIRequest',
            path: $context->requestPath,
            status: 'patched',
            summary: 'Removed '.implode(', ', array_keys($removed)),
            newContent: implode($newline, $filtered),
        );
    }

    private function renderToDetailDtoArg(CrudFieldDescriptor $field): string
    {
        $p = $field->property;
        if ($field->isEnum() && $field->enumFqcn !== null) {
            $base = class_basename($field->enumFqcn);
            if ($field->nullable) {
                return "            {$p}: is_string(\$this->input('{$p}')) || is_int(\$this->input('{$p}')) ? {$base}::tryFrom(\$this->input('{$p}')) : null,";
            }

            return "            {$p}: {$base}::from((string) \$this->input('{$p}')),";
        }

        return match ($field->phpType) {
            'int' => $field->nullable
                ? "            {$p}: \$this->filled('{$p}') ? (int) \$this->input('{$p}') : null,"
                : "            {$p}: (int) \$this->input('{$p}', 0),",
            'float' => $field->nullable
                ? "            {$p}: \$this->filled('{$p}') ? (float) \$this->input('{$p}') : null,"
                : "            {$p}: (float) \$this->input('{$p}', 0.0),",
            'bool' => "            {$p}: (bool) \$this->boolean('{$p}'),",
            'array' => "            {$p}: is_array(\$this->input('{$p}')) ? array_values(\$this->input('{$p}')) : [],",
            default => $field->nullable
                ? "            {$p}: \$this->filled('{$p}') ? (string) \$this->input('{$p}') : null,"
                : "            {$p}: (string) \$this->input('{$p}', ''),",
        };
    }

    /**
     * @param  list<string>  $fqcns
     * @param  non-empty-string  $newline
     */
    private function insertImports(string $source, array $fqcns, string $newline): string
    {
        $lines = explode($newline, $source);
        $lastUse = null;
        foreach ($lines as $idx => $line) {
            if (preg_match('/^use\s+[^;]+;/', $line) === 1) {
                $lastUse = $idx;
            }
        }
        $useLines = array_map(static fn (string $fqcn): string => "use {$fqcn};", $fqcns);
        if ($lastUse !== null) {
            array_splice($lines, $lastUse + 1, 0, $useLines);
        }

        return implode($newline, $lines);
    }

    /**
     * @param  list<string>  $entries
     * @param  non-empty-string  $newline
     */
    private function insertBeforeArrayClose(string $source, string $anchorNeedle, array $entries, string $newline): string
    {
        $lines = explode($newline, $source);
        $found = false;
        $insertAt = null;

        foreach ($lines as $idx => $line) {
            if (str_contains($line, $anchorNeedle)) {
                $found = true;
                continue;
            }
            if ($found && preg_match('/^\s*\];\s*$/', $line) === 1) {
                $insertAt = $idx;
                break;
            }
        }

        if ($insertAt === null) {
            return $source;
        }

        if ($insertAt > 0) {
            $prev = rtrim($lines[$insertAt - 1]);
            if ($prev !== '' && ! str_ends_with($prev, ',') && ! str_ends_with($prev, '[')) {
                $lines[$insertAt - 1] = $prev.',';
            }
        }

        array_splice($lines, $insertAt, 0, $entries);

        return implode($newline, $lines);
    }

    /**
     * @param  list<string>  $argLines
     * @param  non-empty-string  $newline
     */
    private function insertIntoToDetailDto(string $source, array $argLines, string $newline): string
    {
        $lines = explode($newline, $source);
        $inMethod = false;
        $insertAt = null;

        foreach ($lines as $idx => $line) {
            if (str_contains($line, 'function toDetailDto(')) {
                $inMethod = true;
                continue;
            }
            if ($inMethod && preg_match('/^\s*\);\s*$/', $line) === 1) {
                $insertAt = $idx;
                break;
            }
        }

        if ($insertAt === null) {
            return $source;
        }

        if ($insertAt > 0) {
            $prev = rtrim($lines[$insertAt - 1]);
            if ($prev !== '' && ! str_ends_with($prev, ',') && ! str_ends_with($prev, '(')) {
                $lines[$insertAt - 1] = $prev.',';
            }
        }

        array_splice($lines, $insertAt, 0, $argLines);

        return implode($newline, $lines);
    }
}
