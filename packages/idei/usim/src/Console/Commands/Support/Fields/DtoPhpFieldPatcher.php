<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Illuminate\Filesystem\Filesystem;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\ParserFactory;

/**
 * Surgically adds or removes immutable constructor properties, `fromArray()`, `withId()`,
 * and `toArray()` mappings inside a USIM `readonly` DTO class.
 */
final class DtoPhpFieldPatcher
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
        if ($context->dtoPath === null || ! $this->filesystem->exists($context->dtoPath)) {
            return null;
        }

        $source = $this->filesystem->get($context->dtoPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";

        $meta = $this->inspectDto($source);
        if ($meta === null) {
            return new FieldPatchOutcome(
                label: 'DTO',
                path: $context->dtoPath,
                status: 'manual_required',
                summary: 'Unable to parse DTO file.',
            );
        }

        $toAdd = array_values(array_filter(
            $fields,
            static fn (CrudFieldDescriptor $f): bool => ! in_array($f->property, $meta['params'], true),
        ));

        if ($toAdd === []) {
            return new FieldPatchOutcome(
                label: 'DTO',
                path: $context->dtoPath,
                status: 'skipped',
                summary: 'All properties already exist on DTO.',
            );
        }

        $patched = $source;

        // 1. Add missing enum / attribute imports
        $imports = [];
        foreach ($toAdd as $field) {
            $attrMeta = $this->widgets->get($field->widget)->buildDtoAttributeMeta($field);
            foreach ($attrMeta['imports'] as $fqcn) {
                if (! in_array($fqcn, $meta['imports'], true)) {
                    $imports[] = $fqcn;
                }
            }
        }
        $imports = array_values(array_unique($imports));
        if ($imports !== []) {
            $patched = $this->insertImports($patched, $imports, $newline);
        }

        // 2. Patch constructor promoted params (always defaulting new properties cleanly so existing call sites stay valid)
        $ctorLines = array_map(fn (CrudFieldDescriptor $f): string => $this->renderConstructorParam($f), $toAdd);
        $patched = $this->insertConstructorParams($patched, $ctorLines, $position, $newline);

        // 3. Patch fromArray(), withId(), toArray()
        $fromArrayLines = array_map(fn (CrudFieldDescriptor $f): string => $this->renderFromArrayLine($f), $toAdd);
        $withIdLines = array_map(static fn (CrudFieldDescriptor $f): string => "            {$f->property}: \$this->{$f->property},", $toAdd);
        $toArrayLines = array_map(fn (CrudFieldDescriptor $f): string => $this->renderToArrayLine($f), $toAdd);

        $patched = $this->insertIntoNamedArgCall($patched, 'fromArray', $fromArrayLines, $newline);
        $patched = $this->insertIntoNamedArgCall($patched, 'withId', $withIdLines, $newline);
        $patched = $this->insertIntoToArray($patched, $toArrayLines, $newline);

        $addedNames = array_map(static fn (CrudFieldDescriptor $f): string => '$'.$f->property, $toAdd);

        return new FieldPatchOutcome(
            label: 'DTO',
            path: $context->dtoPath,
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
        if ($context->dtoPath === null || ! $this->filesystem->exists($context->dtoPath)) {
            return null;
        }

        $source = $this->filesystem->get($context->dtoPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";

        $meta = $this->inspectDto($source);
        if ($meta === null) {
            return null;
        }

        $matchedProps = [];
        foreach ($meta['params'] as $param) {
            if ($param === 'id') {
                continue;
            }
            foreach ($fieldNames as $rawName) {
                $matcher = new FieldInsertionPosition(after: $rawName);
                if ($matcher->matchesCandidate($param)) {
                    $matchedProps[] = $param;
                    break;
                }
            }
        }
        $matchedProps = array_values(array_unique($matchedProps));

        if ($matchedProps === []) {
            return new FieldPatchOutcome(
                label: 'DTO',
                path: $context->dtoPath,
                status: 'skipped',
                summary: 'No matching property found on DTO.',
            );
        }

        $lines = explode($newline, $source);
        $filtered = [];
        foreach ($lines as $line) {
            $drop = false;
            foreach ($matchedProps as $prop) {
                $snake = \Illuminate\Support\Str::snake($prop);
                if (preg_match('/^\s*public\s+.*\$'.preg_quote($prop, '/').'\b/', $line) === 1) {
                    $drop = true;
                    break;
                }
                if (preg_match('/^\s*'.preg_quote($prop, '/').'\s*:/', $line) === 1) {
                    $drop = true;
                    break;
                }
                if (preg_match('/^\s*[\'"](?:'.preg_quote($prop, '/').'|'.preg_quote($snake, '/').')[\'"]\s*=>\s*\$this->'.preg_quote($prop, '/').'\b/', $line) === 1) {
                    $drop = true;
                    break;
                }
            }
            if (! $drop) {
                $filtered[] = $line;
            }
        }

        return new FieldPatchOutcome(
            label: 'DTO',
            path: $context->dtoPath,
            status: 'patched',
            summary: 'Removed '.implode(', ', array_map(static fn (string $p): string => '$'.$p, $matchedProps)),
            newContent: implode($newline, $filtered),
        );
    }

    /**
     * @return array{imports: list<string>, params: list<string>}|null
     */
    private function inspectDto(string $source): ?array
    {
        try {
            $parser = (new ParserFactory)->createForNewestSupportedVersion();
            $stmts = $parser->parse($source);
        } catch (\Throwable) {
            return null;
        }

        if ($stmts === null) {
            return null;
        }

        $body = $stmts;
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Namespace_) {
                $body = $stmt->stmts;
                break;
            }
        }

        $imports = [];
        $params = [];

        foreach ($body as $stmt) {
            if ($stmt instanceof Use_) {
                foreach ($stmt->uses as $use) {
                    $imports[] = $use->name->toString();
                }
            } elseif ($stmt instanceof Class_) {
                foreach ($stmt->stmts as $member) {
                    if ($member instanceof ClassMethod && $member->name->toString() === '__construct') {
                        foreach ($member->params as $param) {
                            if ($param->var instanceof Variable && is_string($param->var->name)) {
                                $params[] = $param->var->name;
                            }
                        }
                    }
                }
            }
        }

        return ['imports' => $imports, 'params' => $params];
    }

    private function renderConstructorParam(CrudFieldDescriptor $field): string
    {
        $attrMeta = $this->widgets->get($field->widget)->buildDtoAttributeMeta($field);
        $prefix = '';
        foreach ($attrMeta['attributes'] as $attr) {
            $prefix .= "        {$attr}\n";
        }

        $type = $this->resolvePhpTypeHint($field);
        $default = $this->resolveDefaultExpression($field);

        return "{$prefix}        public {$type} \${$field->property} = {$default},";
    }

    private function resolvePhpTypeHint(CrudFieldDescriptor $field): string
    {
        if ($field->isEnum() && $field->enumFqcn !== null) {
            $base = class_basename($field->enumFqcn);

            return $field->nullable ? "?{$base}" : $base;
        }

        return $field->nullable ? "?{$field->phpType}" : $field->phpType;
    }

    private function resolveDefaultExpression(CrudFieldDescriptor $field): string
    {
        if ($field->nullable) {
            return 'null';
        }

        if ($field->isEnum() && $field->enumFqcn !== null && enum_exists($field->enumFqcn)) {
            $cases = $field->enumFqcn::cases();
            if ($cases !== []) {
                return class_basename($field->enumFqcn).'::'.$cases[0]->name;
            }
        }

        return match ($field->phpType) {
            'int' => '0',
            'float' => '0.0',
            'bool' => 'false',
            'array' => '[]',
            default => "''",
        };
    }

    private function renderFromArrayLine(CrudFieldDescriptor $field): string
    {
        $p = $field->property;
        $s = $field->snakeName;
        $lookup = $p === $s ? "(\$data['{$p}'] ?? null)" : "(\$data['{$p}'] ?? \$data['{$s}'] ?? null)";

        if ($field->isEnum() && $field->enumFqcn !== null) {
            $base = class_basename($field->enumFqcn);
            if ($field->nullable) {
                return "            {$p}: {$lookup} instanceof {$base} ? {$lookup} : (is_string({$lookup}) || is_int({$lookup}) ? {$base}::tryFrom({$lookup}) : null),";
            }

            return "            {$p}: {$lookup} instanceof {$base} ? {$lookup} : ((is_string({$lookup}) || is_int({$lookup}) ? {$base}::tryFrom({$lookup}) : null) ?? {$this->resolveDefaultExpression($field)}),";
        }

        return match ($field->phpType) {
            'int' => $field->nullable
                ? "            {$p}: is_numeric({$lookup}) ? (int) {$lookup} : null,"
                : "            {$p}: is_numeric({$lookup}) ? (int) {$lookup} : 0,",
            'float' => $field->nullable
                ? "            {$p}: is_numeric({$lookup}) ? (float) {$lookup} : null,"
                : "            {$p}: is_numeric({$lookup}) ? (float) {$lookup} : 0.0,",
            'bool' => "            {$p}: (bool) ({$lookup} ?? false),",
            'array' => "            {$p}: is_array({$lookup}) ? array_values({$lookup}) : [],",
            default => $field->nullable
                ? "            {$p}: is_scalar({$lookup}) && (string) {$lookup} !== '' ? (string) {$lookup} : null,"
                : "            {$p}: is_scalar({$lookup}) ? (string) {$lookup} : '',",
        };
    }

    private function renderToArrayLine(CrudFieldDescriptor $field): string
    {
        if ($field->isEnum()) {
            $expr = $field->nullable ? "\$this->{$field->property}?->value" : "\$this->{$field->property}->value";

            return "            '{$field->snakeName}' => {$expr},";
        }

        return "            '{$field->snakeName}' => \$this->{$field->property},";
    }

    /**
     * @param  list<string>  $fqcns
     * @param  non-empty-string  $newline
     */
    private function insertImports(string $source, array $fqcns, string $newline): string
    {
        $lines = explode($newline, $source);
        $lastUseIdx = null;
        foreach ($lines as $idx => $line) {
            if (preg_match('/^use\s+[^;]+;/', $line) === 1) {
                $lastUseIdx = $idx;
            }
        }
        $useLines = array_map(static fn (string $fqcn): string => "use {$fqcn};", $fqcns);
        if ($lastUseIdx !== null) {
            array_splice($lines, $lastUseIdx + 1, 0, $useLines);
        }

        return implode($newline, $lines);
    }

    /**
     * @param  list<string>  $paramLines
     * @param  non-empty-string  $newline
     */
    private function insertConstructorParams(
        string $source,
        array $paramLines,
        FieldInsertionPosition $position,
        string $newline,
    ): string {
        $lines = explode($newline, $source);
        $ctorStart = null;
        $ctorClose = null;

        foreach ($lines as $idx => $line) {
            if (preg_match('/public\s+function\s+__construct\s*\(/', $line) === 1) {
                $ctorStart = $idx;
                continue;
            }
            if ($ctorStart !== null && preg_match('/^\s*\)\s*\{\s*\}/', $line) === 1) {
                $ctorClose = $idx;
                break;
            }
        }

        if ($ctorStart === null || $ctorClose === null) {
            return $source;
        }

        $insertAt = null;
        // Note: in PHP, optional params with defaults must follow required params without defaults.
        // We place before trailing `$id = null` (or at anchor if all subsequent params also have defaults).
        if ($position->isTargeted()) {
            for ($i = $ctorStart + 1; $i < $ctorClose; $i++) {
                if (preg_match('/\$(\w+)/', $lines[$i], $m) === 1 && $position->matchesCandidate($m[1])) {
                    $candidateIdx = $position->isBefore() ? $i : $i + 1;
                    if ($this->allSubsequentParamsHaveDefaults($lines, $candidateIdx, $ctorClose)) {
                        $insertAt = $candidateIdx;
                    }
                    break;
                }
            }
        }

        if ($insertAt === null) {
            $insertAt = $ctorClose;
            for ($i = $ctorClose - 1; $i > $ctorStart; $i--) {
                if (preg_match('/\$id\b/', $lines[$i]) === 1) {
                    $insertAt = $i;
                    break;
                }
            }
        }

        // Ensure line immediately before insertion has a trailing comma
        if ($insertAt > $ctorStart + 1) {
            $prevIdx = $insertAt - 1;
            $trimmedPrev = rtrim($lines[$prevIdx]);
            if ($trimmedPrev !== '' && ! str_ends_with($trimmedPrev, ',') && ! str_ends_with($trimmedPrev, '(')) {
                $lines[$prevIdx] = $trimmedPrev.',';
            }
        }

        $expanded = [];
        foreach ($paramLines as $pl) {
            foreach (explode("\n", $pl) as $subLine) {
                $expanded[] = $subLine;
            }
        }

        array_splice($lines, $insertAt, 0, $expanded);

        return implode($newline, $lines);
    }

    /**
     * @param  list<string>  $lines
     */
    private function allSubsequentParamsHaveDefaults(array $lines, int $fromIdx, int $ctorClose): bool
    {
        for ($i = $fromIdx; $i < $ctorClose; $i++) {
            if (preg_match('/public\s+.*\$\w+/', $lines[$i]) === 1 && ! str_contains($lines[$i], '=')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $argLines
     * @param  non-empty-string  $newline
     */
    private function insertIntoNamedArgCall(string $source, string $methodName, array $argLines, string $newline): string
    {
        $lines = explode($newline, $source);
        $inMethod = false;
        $insertAt = null;

        foreach ($lines as $idx => $line) {
            if (preg_match('/function\s+'.preg_quote($methodName, '/').'\s*\(/', $line) === 1) {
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

    /**
     * @param  list<string>  $entryLines
     * @param  non-empty-string  $newline
     */
    private function insertIntoToArray(string $source, array $entryLines, string $newline): string
    {
        $lines = explode($newline, $source);
        $inMethod = false;
        $insertAt = null;

        foreach ($lines as $idx => $line) {
            if (preg_match('/function\s+toArray\s*\(/', $line) === 1) {
                $inMethod = true;
                continue;
            }
            if ($inMethod && preg_match('/^\s*\];\s*$/', $line) === 1) {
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

        array_splice($lines, $insertAt, 0, $entryLines);

        return implode($newline, $lines);
    }
}
