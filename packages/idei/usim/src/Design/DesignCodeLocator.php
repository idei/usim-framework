<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Idei\Usim\Console\Commands\Support\Fields\FieldInsertionPosition;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/**
 * Locates exact 1-based `{file, line, column}` positions for Screen PHP properties,
 * handler methods, class declarations, linked `UIRequest` rules, and YAML nodes.
 */
final class DesignCodeLocator
{
    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
    ) {}

    /**
     * @return array{file: string, line: int, column: int}|null
     */
    public function locateProperty(string $phpPath, string $name): ?array
    {
        $parsed = $this->parseFile($phpPath);
        if ($parsed === null) {
            return null;
        }

        foreach ($parsed['class']->stmts as $member) {
            if (! $member instanceof Property) {
                continue;
            }
            foreach ($member->props as $prop) {
                if ($prop->name->toString() === $name) {
                    $line = $member->getStartLine();

                    return $this->makeLocation($phpPath, $parsed['lines'], $line);
                }
            }
        }

        return null;
    }

    /**
     * @return array{file: string, line: int, column: int}|null
     */
    public function locateMethod(string $phpPath, string $method): ?array
    {
        $parsed = $this->parseFile($phpPath);
        if ($parsed === null) {
            return null;
        }

        $targetLower = strtolower($method);
        foreach ($parsed['class']->stmts as $member) {
            if (! $member instanceof ClassMethod) {
                continue;
            }
            if (strtolower($member->name->toString()) !== $targetLower) {
                continue;
            }

            if ($member->stmts !== null && $member->stmts !== []) {
                $line = $member->stmts[0]->getStartLine();
            } else {
                $startLine = $member->getStartLine();
                $endLine = $member->getEndLine();
                $line = ($endLine - 1 > $startLine) ? $endLine - 1 : $startLine;
            }

            return $this->makeLocation($phpPath, $parsed['lines'], $line);
        }

        return null;
    }

    /**
     * @return array{file: string, line: int, column: int}|null
     */
    public function locateClass(string $phpPath): ?array
    {
        $parsed = $this->parseFile($phpPath);
        if ($parsed === null) {
            return null;
        }

        return $this->makeLocation($phpPath, $parsed['lines'], $parsed['class']->getStartLine());
    }

    /**
     * @return array{file: string, line: int, column: int}|null
     */
    public function locateYamlNode(string $yamlPath, string $name): ?array
    {
        if (! $this->filesystem->exists($yamlPath) || trim($name) === '') {
            return null;
        }

        $lines = preg_split('/\r\n|\n|\r/', $this->filesystem->get($yamlPath));
        if (! is_array($lines)) {
            return null;
        }

        $pattern = '/^\s*(?:-\s+)?('.preg_quote($name, '/').')\s*:/';
        foreach ($lines as $idx => $lineText) {
            if (preg_match($pattern, $lineText, $matches, PREG_OFFSET_CAPTURE) === 1) {
                $column = $matches[1][1] + 1;

                return [
                    'file' => $yamlPath,
                    'line' => $idx + 1,
                    'column' => $column,
                ];
            }
        }

        return null;
    }

    /**
     * @return array{file: string, line: int, column: int}|null
     */
    public function locateRequestField(string $requestPath, string $componentName): ?array
    {
        $parsed = $this->parseFile($requestPath);
        if ($parsed === null) {
            return null;
        }

        $fieldKey = Str::snake(FieldInsertionPosition::stripComponentPrefix($componentName));
        $nodeFinder = new NodeFinder;

        // Primary: `rules()` array item matching `$fieldKey`
        foreach ($parsed['class']->stmts as $member) {
            if (! $member instanceof ClassMethod || strtolower($member->name->toString()) !== 'rules' || $member->stmts === null) {
                continue;
            }
            $items = $nodeFinder->findInstanceOf($member->stmts, ArrayItem::class);
            foreach ($items as $item) {
                if ($item->key instanceof String_ && $item->key->value === $fieldKey) {
                    return $this->makeLocation($requestPath, $parsed['lines'], $item->getStartLine());
                }
            }
        }

        // Fallback 1: `$map` property array item whose value matches `$componentName`
        foreach ($parsed['class']->stmts as $member) {
            if (! $member instanceof Property) {
                continue;
            }
            foreach ($member->props as $prop) {
                if ($prop->name->toString() !== 'map' || ! $prop->default instanceof Array_) {
                    continue;
                }
                foreach ($prop->default->items as $item) {
                    if ($item instanceof ArrayItem && $item->value instanceof String_ && $item->value->value === $componentName) {
                        return $this->makeLocation($requestPath, $parsed['lines'], $item->getStartLine());
                    }
                }
            }
        }

        // Fallback 2: first line containing '$fieldKey' or "$fieldKey"
        $singleQuoted = "'{$fieldKey}'";
        $doubleQuoted = "\"{$fieldKey}\"";
        foreach ($parsed['lines'] as $idx => $lineText) {
            if (str_contains($lineText, $singleQuoted) || str_contains($lineText, $doubleQuoted)) {
                return $this->makeLocation($requestPath, $parsed['lines'], $idx + 1);
            }
        }

        return null;
    }

    /**
     * @return array{class: Class_|Enum_, lines: list<string>}|null
     */
    private function parseFile(string $phpPath): ?array
    {
        if (! $this->filesystem->exists($phpPath)) {
            return null;
        }

        $source = $this->filesystem->get($phpPath);
        try {
            $parser = (new ParserFactory)->createForNewestSupportedVersion();
            $stmts = $parser->parse($source);
        } catch (\Throwable) {
            return null;
        }

        if ($stmts === null) {
            return null;
        }

        $classNode = null;
        foreach ($stmts as $stmt) {
            $nodes = $stmt instanceof Namespace_ ? $stmt->stmts : [$stmt];
            foreach ($nodes as $node) {
                if ($node instanceof Class_ || $node instanceof Enum_) {
                    $classNode = $node;
                    break 2;
                }
            }
        }

        if ($classNode === null) {
            return null;
        }

        $lines = preg_split('/\r\n|\n|\r/', $source);
        if (! is_array($lines)) {
            $lines = [$source];
        }

        return [
            'class' => $classNode,
            'lines' => $lines,
        ];
    }

    /**
     * @param  list<string>  $lines
     * @return array{file: string, line: int, column: int}
     */
    private function makeLocation(string $file, array $lines, int $line): array
    {
        $safeLine = max(1, $line);
        $lineText = $lines[$safeLine - 1] ?? '';
        $indentLen = strlen($lineText) - strlen(ltrim($lineText));

        return [
            'file' => $file,
            'line' => $safeLine,
            'column' => $indentLen + 1,
        ];
    }
}
