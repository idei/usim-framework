<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Illuminate\Filesystem\Filesystem;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Use_;
use PhpParser\ParserFactory;

/**
 * Surgically adds or removes field component properties, imports, hydration, reset, and
 * validation-clear statements in a USIM Screen PHP class using `nikic/php-parser`.
 */
final class ScreenPhpFieldPatcher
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
    ): FieldPatchOutcome {
        $source = $this->filesystem->get($context->screenPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";

        $astInfo = $this->parseClassInfo($source);
        if ($astInfo === null) {
            return new FieldPatchOutcome(
                label: 'Screen PHP',
                path: $context->screenPath,
                status: 'manual_required',
                summary: 'Unable to parse Screen PHP file.',
            );
        }

        $fieldsToAdd = [];
        foreach ($fields as $field) {
            $propName = $field->isImage() ? $field->uploaderComponentName() : $field->componentName;
            if (! in_array($propName, $astInfo['properties'], true)) {
                $fieldsToAdd[] = $field;
            }
        }

        if ($fieldsToAdd === []) {
            return new FieldPatchOutcome(
                label: 'Screen PHP',
                path: $context->screenPath,
                status: 'skipped',
                summary: 'All component properties already exist on Screen.',
            );
        }

        $patched = $source;

        // 1. Add missing component `use` imports
        $neededImports = [];
        foreach ($fieldsToAdd as $field) {
            $componentClass = $field->isImage()
                ? \Idei\Usim\Components\Uploader::class
                : $field->componentClass;
            if (! in_array($componentClass, $astInfo['imports'], true)) {
                $neededImports[] = $componentClass;
            }
        }
        $neededImports = array_values(array_unique($neededImports));
        if ($neededImports !== []) {
            $patched = $this->insertImports($patched, $neededImports, $newline);
        }

        // 2. Insert protected component properties (honoring --after / --before when possible)
        $propLines = [];
        foreach ($fieldsToAdd as $field) {
            $componentClass = $field->isImage()
                ? \Idei\Usim\Components\Uploader::class
                : $field->componentClass;
            $propName = $field->isImage() ? $field->uploaderComponentName() : $field->componentName;
            $propLines[] = '    protected '.class_basename($componentClass).' $'.$propName.';';
        }
        $patched = $this->insertProperties($patched, $propLines, $position, $newline);

        // 3. Patch Master-Detail lifecycle methods if present
        $hydrateStatements = [];
        $resetStatements = [];
        $clearErrorStatements = [];

        foreach ($fieldsToAdd as $field) {
            $widget = $this->widgets->get($field->widget);
            $hydrate = trim($widget->buildHydrateStatement($field, forceReadOnly: false));
            $reset = trim($widget->buildResetStatement($field));
            $clear = trim($widget->buildClearErrorStatement($field));

            if ($hydrate !== '') {
                $hydrateStatements[] = $this->indentBlock($hydrate, '        ', $newline);
            }
            if ($reset !== '') {
                $resetStatements[] = $this->indentBlock($reset, '        ', $newline);
            }
            if ($clear !== '') {
                $clearErrorStatements[] = $this->indentBlock($clear, '        ', $newline);
            }
        }

        $patched = $this->appendToMethodBody($patched, 'hydrateDetailFields', $hydrateStatements, $newline);
        $patched = $this->appendToMethodBody($patched, 'resetDetailFields', $resetStatements, $newline);
        $patched = $this->appendToMethodBody($patched, 'clearDetailValidationErrors', $clearErrorStatements, $newline);

        $addedNames = array_map(
            static fn (CrudFieldDescriptor $f): string => '$'.($f->isImage() ? $f->uploaderComponentName() : $f->componentName),
            $fieldsToAdd,
        );

        return new FieldPatchOutcome(
            label: 'Screen PHP',
            path: $context->screenPath,
            status: 'patched',
            summary: 'Added '.implode(', ', $addedNames),
            newContent: $patched,
        );
    }

    /**
     * @param  list<string>  $fieldNames
     */
    public function remove(FieldTargetContext $context, array $fieldNames): FieldPatchOutcome
    {
        $source = $this->filesystem->get($context->screenPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";

        $astInfo = $this->parseClassInfo($source);
        if ($astInfo === null) {
            return new FieldPatchOutcome(
                label: 'Screen PHP',
                path: $context->screenPath,
                status: 'skipped',
                summary: 'Unable to parse Screen PHP file.',
            );
        }

        $matchedProps = [];
        foreach ($astInfo['properties'] as $propName) {
            foreach ($fieldNames as $rawName) {
                $matcher = new FieldInsertionPosition(after: $rawName);
                if ($matcher->matchesCandidate($propName)) {
                    $matchedProps[] = $propName;
                    break;
                }
            }
        }
        $matchedProps = array_values(array_unique($matchedProps));

        if ($matchedProps === []) {
            return new FieldPatchOutcome(
                label: 'Screen PHP',
                path: $context->screenPath,
                status: 'skipped',
                summary: 'No matching component property found on Screen.',
            );
        }

        $lines = explode($newline, $source);
        $filtered = [];
        $skipMultiLine = false;

        foreach ($lines as $line) {
            if ($skipMultiLine) {
                if (str_contains($line, ';')) {
                    $skipMultiLine = false;
                }
                continue;
            }

            $shouldRemove = false;
            foreach ($matchedProps as $propName) {
                if (preg_match('/^\s*protected\s+[?A-Za-z0-9_\\\\]+\s+\$'.preg_quote($propName, '/').'\s*;/', $line) === 1) {
                    $shouldRemove = true;
                    break;
                }
                if (preg_match('/^\s*\$this->'.preg_quote($propName, '/').'\b/', $line) === 1) {
                    $shouldRemove = true;
                    if (! str_contains($line, ';')) {
                        $skipMultiLine = true;
                    }
                    break;
                }
            }

            if (! $shouldRemove) {
                $filtered[] = $line;
            }
        }

        $cleaned = preg_replace('/(\r?\n){3,}/', $newline.$newline, implode($newline, $filtered)) ?? implode($newline, $filtered);

        return new FieldPatchOutcome(
            label: 'Screen PHP',
            path: $context->screenPath,
            status: 'patched',
            summary: 'Removed '.implode(', ', array_map(static fn (string $p): string => '$'.$p, $matchedProps)),
            newContent: $cleaned,
        );
    }

    /**
     * @return array{imports: list<string>, properties: list<string>, methods: list<string>}|null
     */
    private function parseClassInfo(string $source): ?array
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
        $properties = [];
        $methods = [];

        foreach ($body as $stmt) {
            if ($stmt instanceof Use_) {
                foreach ($stmt->uses as $use) {
                    $imports[] = $use->name->toString();
                }
            } elseif ($stmt instanceof Class_) {
                foreach ($stmt->stmts as $member) {
                    if ($member instanceof Property) {
                        foreach ($member->props as $prop) {
                            $properties[] = $prop->name->toString();
                        }
                    } elseif ($member instanceof ClassMethod) {
                        $methods[] = $member->name->toString();
                    }
                }
            }
        }

        return [
            'imports' => $imports,
            'properties' => $properties,
            'methods' => $methods,
        ];
    }

    /**
     * @param  list<string>  $fqcns
     * @param  non-empty-string  $newline
     */
    private function insertImports(string $source, array $fqcns, string $newline): string
    {
        $lines = explode($newline, $source);
        $lastUseIndex = null;
        $namespaceIndex = null;

        foreach ($lines as $idx => $line) {
            if (preg_match('/^namespace\s+[^;]+;/', $line) === 1) {
                $namespaceIndex = $idx;
            }
            if (preg_match('/^use\s+[^;]+;/', $line) === 1) {
                $lastUseIndex = $idx;
            }
        }

        $useLines = array_map(static fn (string $fqcn): string => "use {$fqcn};", $fqcns);
        if ($lastUseIndex !== null) {
            array_splice($lines, $lastUseIndex + 1, 0, $useLines);
        } elseif ($namespaceIndex !== null) {
            array_splice($lines, $namespaceIndex + 1, 0, array_merge([''], $useLines));
        }

        return implode($newline, $lines);
    }

    /**
     * @param  list<string>  $propLines
     * @param  non-empty-string  $newline
     */
    private function insertProperties(
        string $source,
        array $propLines,
        FieldInsertionPosition $position,
        string $newline,
    ): string {
        $lines = explode($newline, $source);
        $insertAt = null;

        if ($position->isTargeted()) {
            foreach ($lines as $idx => $line) {
                if (preg_match('/^\s*protected\s+[?A-Za-z0-9_\\\\]+\s+\$([A-Za-z0-9_]+)\s*;/', $line, $m) === 1) {
                    if ($position->matchesCandidate($m[1])) {
                        $insertAt = $position->isBefore() ? $idx : $idx + 1;
                        break;
                    }
                }
            }
        }

        if ($insertAt === null) {
            $lastPropIdx = null;
            $classOpenIdx = null;
            foreach ($lines as $idx => $line) {
                if (preg_match('/^\s*class\s+\w+/', $line) === 1) {
                    $classOpenIdx = $idx;
                }
                if (preg_match('/^\s*protected\s+[?A-Za-z0-9_\\\\]+\s+\$[A-Za-z0-9_]+\s*;/', $line) === 1) {
                    $lastPropIdx = $idx;
                }
                if (preg_match('/^\s*(public|protected|private)\s+function\s+/', $line) === 1) {
                    break;
                }
            }

            if ($lastPropIdx !== null) {
                $insertAt = $lastPropIdx + 1;
            } elseif ($classOpenIdx !== null) {
                for ($i = $classOpenIdx; $i < count($lines); $i++) {
                    if (trim($lines[$i]) === '{') {
                        $insertAt = $i + 1;
                        break;
                    }
                }
            }
        }

        if ($insertAt === null) {
            return $source;
        }

        $withBlank = [];
        foreach ($propLines as $propLine) {
            $withBlank[] = '';
            $withBlank[] = $propLine;
        }

        array_splice($lines, $insertAt, 0, $withBlank);

        return implode($newline, $lines);
    }

    /**
     * @param  list<string>  $statements
     * @param  non-empty-string  $newline
     */
    private function appendToMethodBody(
        string $source,
        string $methodName,
        array $statements,
        string $newline,
    ): string {
        if ($statements === []) {
            return $source;
        }

        try {
            $parser = (new ParserFactory)->createForNewestSupportedVersion();
            $stmts = $parser->parse($source);
        } catch (\Throwable) {
            return $source;
        }

        if ($stmts === null) {
            return $source;
        }

        $methodNode = $this->findMethodNode($stmts, $methodName);
        if ($methodNode === null) {
            return $source;
        }

        $endLine = $methodNode->getEndLine();
        if ($endLine <= 0) {
            return $source;
        }

        $lines = explode($newline, $source);
        $closingIdx = $endLine - 1;
        if (! isset($lines[$closingIdx])) {
            return $source;
        }

        $insertLines = [];
        foreach ($statements as $stmt) {
            foreach (explode($newline, $stmt) as $stmtLine) {
                $insertLines[] = $stmtLine;
            }
        }

        array_splice($lines, $closingIdx, 0, $insertLines);

        return implode($newline, $lines);
    }

    /**
     * @param  array<int, Node>  $stmts
     */
    private function findMethodNode(array $stmts, string $methodName): ?ClassMethod
    {
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Namespace_) {
                return $this->findMethodNode($stmt->stmts, $methodName);
            }
            if ($stmt instanceof Class_) {
                foreach ($stmt->stmts as $member) {
                    if ($member instanceof ClassMethod && $member->name->toString() === $methodName) {
                        return $member;
                    }
                }
            }
        }

        return null;
    }

    private function indentBlock(string $block, string $indent, string $newline): string
    {
        $rawLines = explode("\n", str_replace("\r\n", "\n", $block));
        $indented = array_map(
            static fn (string $line): string => $line === '' ? '' : $indent.$line,
            $rawLines,
        );

        return implode($newline, $indented);
    }
}
