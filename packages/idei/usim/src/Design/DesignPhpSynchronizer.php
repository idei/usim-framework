<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Console\Commands\Support\Fields\FieldInsertionPosition;
use Idei\Usim\Contracts\UIElement;
use Idei\Usim\Support\LayoutLoader\ComponentSlotResolver;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Use_;
use PhpParser\ParserFactory;

/**
 * Surgically synchronizes newly added layout components into:
 * 1. The Screen PHP class (`use` imports, `protected` typed properties, and button `onXxx()` handler stubs).
 * 2. The linked `UIRequest` class (if present: `$map`, `rules()`, and `attributes()` for new form input fields).
 */
final class DesignPhpSynchronizer
{
    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly ComponentSlotResolver $slotResolver = new ComponentSlotResolver,
        private readonly DesignComponentPalette $palette = new DesignComponentPalette,
    ) {}

    /**
     * Compute pending Screen PHP and UIRequest sync operations without writing to disk.
     *
     * @param  array<string, mixed>  $ast
     * @return array{
     *     missing_properties: list<array{name: string, class: class-string<UIElement>, basename: string}>,
     *     missing_handlers: list<array{action: string, method: string, button: string}>,
     *     missing_request_fields: list<array{component: string, field_key: string, rule: string, label: string}>
     * }
     */
    public function analyze(
        array $ast,
        string $screenPhpPath,
        ?string $requestPhpPath = null,
    ): array {
        $normalizer = new LayoutAstNormalizer($this->slotResolver);
        $nodes = $normalizer->flattenNodes($ast);

        $screenInfo = $this->parsePhpClass($screenPhpPath);
        $existingProps = $screenInfo['properties'];
        $existingMethods = array_map('strtolower', $screenInfo['methods']);

        $missingProps = [];
        $missingHandlers = [];
        $missingRequestFields = [];

        $requestSource = ($requestPhpPath !== null && $this->filesystem->exists($requestPhpPath))
            ? $this->filesystem->get($requestPhpPath)
            : null;

        $seenPropNames = [];
        $seenHandlerMethods = [];

        foreach ($nodes as $node) {
            $name = $node['name'];
            if (! $this->isValidPhpIdentifier($name)) {
                continue;
            }

            $componentClass = $this->resolveComponentClass($node);

            // Containers only need a property if explicitly referenced or named; leaf widgets always benefit from typed properties
            if (! $node['is_container'] && ! in_array($name, $existingProps, true) && ! isset($seenPropNames[$name])) {
                $seenPropNames[$name] = true;
                $missingProps[] = [
                    'name' => $name,
                    'class' => $componentClass,
                    'basename' => class_basename($componentClass),
                ];
            }

            // Button action handler stub detection
            if ($componentClass === Button::class) {
                $action = $node['props']['action'] ?? null;
                if (is_string($action) && trim($action) !== '') {
                    $method = 'on'.Str::studly(trim($action));
                    $lowerMethod = strtolower($method);
                    if (! in_array($lowerMethod, $existingMethods, true) && ! isset($seenHandlerMethods[$lowerMethod])) {
                        $seenHandlerMethods[$lowerMethod] = true;
                        $missingHandlers[] = [
                            'action' => trim($action),
                            'method' => $method,
                            'button' => $name,
                        ];
                    }
                }
            }

            // UIRequest validation rule detection for new editable form inputs
            if ($requestSource !== null && $this->isEditableInputNode($node)) {
                $fieldKey = $this->resolveRequestFieldKey($name);
                if (! $this->requestAlreadyMentionsField($requestSource, $fieldKey, $name)) {
                    $missingRequestFields[] = [
                        'component' => $name,
                        'field_key' => $fieldKey,
                        'rule' => $this->inferValidationRule($node),
                        'label' => $this->resolveHumanLabel($node, $fieldKey),
                    ];
                }
            }
        }

        return [
            'missing_properties' => $missingProps,
            'missing_handlers' => $missingHandlers,
            'missing_request_fields' => $missingRequestFields,
        ];
    }

    /**
     * Build patched Screen PHP source (or `null` if no changes needed).
     *
     * @param  array<string, mixed>  $ast
     */
    public function buildPatchedScreenPhp(
        array $ast,
        string $screenPhpPath,
        bool $syncProperties = true,
        bool $syncHandlers = true,
    ): ?string {
        if (! $this->filesystem->exists($screenPhpPath)) {
            return null;
        }

        $plan = $this->analyze($ast, $screenPhpPath, null);
        $propsToAdd = $syncProperties ? $plan['missing_properties'] : [];
        $handlersToAdd = $syncHandlers ? $plan['missing_handlers'] : [];

        if ($propsToAdd === [] && $handlersToAdd === []) {
            return null;
        }

        $source = $this->filesystem->get($screenPhpPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $screenInfo = $this->parsePhpClass($screenPhpPath);
        $patched = $source;

        if ($propsToAdd !== []) {
            $neededImports = [];
            $propLines = [];
            foreach ($propsToAdd as $prop) {
                if (! in_array($prop['class'], $screenInfo['imports'], true)) {
                    $neededImports[] = $prop['class'];
                }
                $propLines[] = "    protected {$prop['basename']} \${$prop['name']};";
            }

            $neededImports = array_values(array_unique($neededImports));
            if ($neededImports !== []) {
                $patched = $this->insertImports($patched, $neededImports, $newline);
            }

            $patched = $this->insertProperties($patched, $propLines, $newline);
        }

        if ($handlersToAdd !== []) {
            $methodBlocks = [];
            foreach ($handlersToAdd as $handler) {
                $methodBlocks[] = implode($newline, [
                    '    /**',
                    '     * @param  array<string, mixed>  $params',
                    '     */',
                    "    public function {$handler['method']}(array \$params = []): void",
                    '    {',
                    "        // TODO: Handle '{$handler['action']}' action triggered by \${$handler['button']}",
                    '    }',
                ]);
            }
            $patched = $this->insertBeforeClassClose($patched, $methodBlocks, $newline);
        }

        return $patched !== $source ? $patched : null;
    }

    /**
     * Build patched UIRequest PHP source (or `null` if no changes needed).
     *
     * @param  array<string, mixed>  $ast
     */
    public function buildPatchedRequestPhp(
        array $ast,
        string $screenPhpPath,
        ?string $requestPhpPath,
    ): ?string {
        if ($requestPhpPath === null || ! $this->filesystem->exists($requestPhpPath)) {
            return null;
        }

        $plan = $this->analyze($ast, $screenPhpPath, $requestPhpPath);
        $fieldsToAdd = $plan['missing_request_fields'];
        if ($fieldsToAdd === []) {
            return null;
        }

        $source = $this->filesystem->get($requestPhpPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";

        $mapLines = [];
        $ruleLines = [];
        $attrLines = [];

        foreach ($fieldsToAdd as $field) {
            $escapedLabel = str_replace("'", "\\'", $field['label']);
            $mapLines[] = "        '{$field['field_key']}' => '{$field['component']}',";
            $ruleLines[] = "            '{$field['field_key']}' => {$field['rule']},";
            $attrLines[] = "            '{$field['field_key']}' => '{$escapedLabel}',";
        }

        $patched = $source;
        $patched = $this->insertBeforeArrayClose($patched, 'protected array $map', $mapLines, $newline);
        $patched = $this->insertBeforeArrayClose($patched, 'function rules()', $ruleLines, $newline);
        $patched = $this->insertBeforeArrayClose($patched, 'function attributes()', $attrLines, $newline);

        return $patched !== $source ? $patched : null;
    }

    /**
     * @param  array{name: string, type: string, is_container: bool, props: array<string, mixed>, slot: string}  $node
     * @return class-string<UIElement>
     */
    private function resolveComponentClass(array $node): string
    {
        if ($node['is_container']) {
            return Container::class;
        }

        $fromPalette = $this->palette->componentClassForType($node['type']);
        if ($fromPalette !== null) {
            return $fromPalette;
        }

        return $this->slotResolver->resolveComponentClassForSlot($node['name'], $node['props']) ?? Input::class;
    }

    /**
     * @param  array{name: string, type: string, is_container: bool, props: array<string, mixed>, slot: string}  $node
     */
    private function isEditableInputNode(array $node): bool
    {
        if ($node['is_container']) {
            return false;
        }
        if (($node['props']['readonly'] ?? false) === true) {
            return false;
        }

        return $this->palette->isInputType($node['type']);
    }

    private function resolveRequestFieldKey(string $componentName): string
    {
        $stripped = FieldInsertionPosition::stripComponentPrefix($componentName);

        return Str::snake($stripped);
    }

    private function requestAlreadyMentionsField(string $source, string $fieldKey, string $componentName): bool
    {
        $camel = Str::camel($fieldKey);
        foreach ([$fieldKey, $camel, $componentName] as $candidate) {
            if (preg_match('/[\'"]'.preg_quote($candidate, '/').'[\'"]\s*=>/', $source) === 1) {
                return true;
            }
            if (preg_match('/=>\s*[\'"]'.preg_quote($candidate, '/').'[\'"]/', $source) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{name: string, type: string, is_container: bool, props: array<string, mixed>, slot: string}  $node
     */
    private function inferValidationRule(array $node): string
    {
        $required = ($node['props']['required'] ?? false) === true;
        $rules = [$required ? 'required' : 'nullable'];

        if ($node['type'] === 'checkbox') {
            return $required ? "['accepted']" : "['boolean']";
        }

        if ($node['type'] === 'input') {
            $inputType = is_string($node['props']['type'] ?? null) ? strtolower($node['props']['type']) : 'text';
            $rules[] = match ($inputType) {
                'email' => 'email',
                'number' => 'numeric',
                'date' => 'date',
                'url' => 'url',
                default => 'string',
            };
        } else {
            $rules[] = 'string';
        }

        $formatted = implode(', ', array_map(static fn (string $r): string => "'{$r}'", $rules));

        return "[{$formatted}]";
    }

    /**
     * @param  array{name: string, type: string, is_container: bool, props: array<string, mixed>, slot: string}  $node
     */
    private function resolveHumanLabel(array $node, string $fieldKey): string
    {
        $rawLabel = $node['props']['label'] ?? null;
        if (is_string($rawLabel) && trim($rawLabel) !== '' && ! str_starts_with(trim($rawLabel), '.') && ! str_starts_with(trim($rawLabel), 't:')) {
            return trim($rawLabel);
        }

        return Str::headline($fieldKey);
    }

    private function isValidPhpIdentifier(string $name): bool
    {
        return preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name) === 1;
    }

    /**
     * @return array{imports: list<string>, properties: list<string>, methods: list<string>}
     */
    private function parsePhpClass(string $phpPath): array
    {
        if (! $this->filesystem->exists($phpPath)) {
            return ['imports' => [], 'properties' => [], 'methods' => []];
        }

        try {
            $parser = (new ParserFactory)->createForNewestSupportedVersion();
            $stmts = $parser->parse($this->filesystem->get($phpPath));
        } catch (\Throwable) {
            return ['imports' => [], 'properties' => [], 'methods' => []];
        }

        if ($stmts === null) {
            return ['imports' => [], 'properties' => [], 'methods' => []];
        }

        $imports = [];
        $properties = [];
        $methods = [];

        foreach ($stmts as $stmt) {
            $nodes = $stmt instanceof Namespace_ ? $stmt->stmts : [$stmt];
            foreach ($nodes as $node) {
                if ($node instanceof Use_) {
                    foreach ($node->uses as $use) {
                        $imports[] = $use->name->toString();
                    }
                } elseif ($node instanceof Class_) {
                    foreach ($node->stmts as $member) {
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
        }

        return [
            'imports' => $imports,
            'properties' => $properties,
            'methods' => $methods,
        ];
    }

    /**
     * @param  list<string>  $imports
     * @param  non-empty-string  $newline
     */
    private function insertImports(string $source, array $imports, string $newline): string
    {
        $lines = explode($newline, $source);
        $lastUseIdx = null;
        $namespaceIdx = null;

        foreach ($lines as $idx => $line) {
            if (preg_match('/^use\s+[^;]+;/', trim($line)) === 1) {
                $lastUseIdx = $idx;
            } elseif (preg_match('/^namespace\s+[^;]+;/', trim($line)) === 1) {
                $namespaceIdx = $idx;
            }
        }

        $insertLines = array_map(static fn (string $imp): string => "use {$imp};", $imports);
        if ($lastUseIdx !== null) {
            array_splice($lines, $lastUseIdx + 1, 0, $insertLines);
        } elseif ($namespaceIdx !== null) {
            array_splice($lines, $namespaceIdx + 1, 0, array_merge([''], $insertLines));
        }

        return implode($newline, $lines);
    }

    /**
     * @param  list<string>  $propLines
     * @param  non-empty-string  $newline
     */
    private function insertProperties(string $source, array $propLines, string $newline): string
    {
        $lines = explode($newline, $source);
        $lastPropIdx = null;
        $classOpenIdx = null;

        foreach ($lines as $idx => $line) {
            if ($classOpenIdx === null && preg_match('/^class\s+[A-Za-z0-9_]+/', trim($line)) === 1) {
                for ($j = $idx; $j < count($lines); $j++) {
                    if (str_contains($lines[$j], '{')) {
                        $classOpenIdx = $j;
                        break;
                    }
                }
            }

            if ($classOpenIdx !== null && $idx > $classOpenIdx) {
                if (preg_match('/^\s*(?:public|protected|private)\s+function\s+/', $line) === 1) {
                    break;
                }
                if (preg_match('/^\s*protected\s+[A-Za-z0-9_?\\\\]+\s+\$[A-Za-z0-9_]+/', $line) === 1) {
                    $lastPropIdx = $idx;
                }
            }
        }

        $formatted = [];
        foreach ($propLines as $pLine) {
            $formatted[] = '';
            $formatted[] = $pLine;
        }

        if ($lastPropIdx !== null) {
            array_splice($lines, $lastPropIdx + 1, 0, $formatted);
        } elseif ($classOpenIdx !== null) {
            array_splice($lines, $classOpenIdx + 1, 0, $formatted);
        }

        return implode($newline, $lines);
    }

    /**
     * @param  list<string>  $methodBlocks
     */
    private function insertBeforeClassClose(string $source, array $methodBlocks, string $newline): string
    {
        $lastBrace = strrpos($source, '}');
        if ($lastBrace === false) {
            return $source;
        }

        $prefix = rtrim(substr($source, 0, $lastBrace));
        $suffix = substr($source, $lastBrace);
        $joined = implode($newline.$newline, $methodBlocks);

        return $prefix.$newline.$newline.$joined.$newline.$suffix;
    }

    /**
     * @param  list<string>  $entries
     */
    private function insertBeforeArrayClose(string $source, string $anchor, array $entries, string $newline): string
    {
        $anchorPos = strpos($source, $anchor);
        if ($anchorPos === false || $entries === []) {
            return $source;
        }

        $openBracket = strpos($source, '[', $anchorPos);
        if ($openBracket === false) {
            return $source;
        }

        $depth = 0;
        $len = strlen($source);
        $closeBracket = null;
        for ($i = $openBracket; $i < $len; $i++) {
            $ch = $source[$i];
            if ($ch === '[') {
                $depth++;
            } elseif ($ch === ']') {
                $depth--;
                if ($depth === 0) {
                    $closeBracket = $i;
                    break;
                }
            }
        }

        if ($closeBracket === null) {
            return $source;
        }

        $lineStart = strrpos(substr($source, 0, $closeBracket), "\n");
        $insertPos = $lineStart === false ? $closeBracket : $lineStart + 1;
        $insertion = implode($newline, $entries).$newline;

        return substr($source, 0, $insertPos).$insertion.substr($source, $insertPos);
    }
}
