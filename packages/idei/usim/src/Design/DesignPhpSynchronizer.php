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
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/**
 * Surgically synchronizes layout components into:
 * 1. The Screen PHP class (`use` imports, `protected` typed properties, safe orphan cleanup/warnings, and button `onXxx()` handler stubs).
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
     * @param  array<string, mixed>|null  $previousAst
     * @return array{
     *     missing_properties: list<array{name: string, class: class-string<UIElement>, basename: string}>,
     *     removable_properties: list<array{name: string, class: string, basename: string, nullable: bool, was_in_previous_yaml: bool}>,
     *     referenced_orphan_properties: list<array{name: string, class: string, basename: string, methods: list<string>, nullable: bool}>,
     *     missing_handlers: list<array{action: string, method: string, button: string}>,
     *     missing_request_fields: list<array{component: string, field_key: string, rule: string, label: string}>
     * }
     */
    public function analyze(
        array $ast,
        string $screenPhpPath,
        ?string $requestPhpPath = null,
        ?array $previousAst = null,
    ): array {
        $normalizer = new LayoutAstNormalizer($this->slotResolver);
        $nodes = $normalizer->flattenNodes($ast);

        $screenInfo = $this->parsePhpClass($screenPhpPath);
        $existingProps = $screenInfo['properties'];
        $existingMethods = array_map('strtolower', $screenInfo['methods']);

        $currentAstNames = [];
        $hasExternalIncludes = false;
        foreach ($nodes as $node) {
            $currentAstNames[] = $node['name'];
            if (! $hasExternalIncludes && $this->nodeHasExternalInclude($node['props'])) {
                $hasExternalIncludes = true;
            }
        }
        $currentAstNames = array_values(array_unique($currentAstNames));

        $previousAstNames = [];
        if ($previousAst !== null) {
            foreach ($normalizer->flattenNodes($previousAst) as $prevNode) {
                $previousAstNames[] = $prevNode['name'];
            }
            $previousAstNames = array_values(array_unique($previousAstNames));
        }

        $missingProps = [];
        $removableProps = [];
        $referencedOrphans = [];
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

        foreach ($screenInfo['property_details'] as $detail) {
            if (! $detail['is_ui_element'] || $detail['is_static']) {
                continue;
            }

            $propName = $detail['name'];
            $snakeName = Str::snake($propName);
            if (in_array($propName, $currentAstNames, true) || in_array($snakeName, $currentAstNames, true)) {
                continue;
            }

            $wasInPreviousYaml = $previousAst !== null
                && (in_array($propName, $previousAstNames, true) || in_array($snakeName, $previousAstNames, true));

            $references = $screenInfo['property_references'][$propName] ?? [];
            $isAssignedInPhp = isset($screenInfo['assigned_properties'][$propName]);
            if ($isAssignedInPhp && ! $wasInPreviousYaml) {
                continue;
            }

            $isCandidate = $wasInPreviousYaml || (! $detail['nullable'] && ! $hasExternalIncludes);
            if (! $isCandidate) {
                continue;
            }

            $classFqcn = $detail['class'] ?? '';
            $basename = $detail['basename'] ?? class_basename($classFqcn);

            if ($references === [] && $detail['single_declaration']) {
                $removableProps[] = [
                    'name' => $propName,
                    'class' => $classFqcn,
                    'basename' => $basename,
                    'nullable' => $detail['nullable'],
                    'was_in_previous_yaml' => $wasInPreviousYaml,
                ];
            } elseif ($references !== []) {
                $referencedOrphans[] = [
                    'name' => $propName,
                    'class' => $classFqcn,
                    'basename' => $basename,
                    'methods' => $references,
                    'nullable' => $detail['nullable'],
                ];
            }
        }

        return [
            'missing_properties' => $missingProps,
            'removable_properties' => $removableProps,
            'referenced_orphan_properties' => $referencedOrphans,
            'missing_handlers' => $missingHandlers,
            'missing_request_fields' => $missingRequestFields,
        ];
    }

    /**
     * Build patched Screen PHP source (or `null` if no changes needed).
     *
     * @param  array<string, mixed>  $ast
     * @param  array<string, mixed>|null  $previousAst
     */
    public function buildPatchedScreenPhp(
        array $ast,
        string $screenPhpPath,
        bool $syncProperties = true,
        bool $syncHandlers = true,
        ?array $previousAst = null,
        bool $removeOrphanedProperties = true,
    ): ?string {
        if (! $this->filesystem->exists($screenPhpPath)) {
            return null;
        }

        $plan = $this->analyze($ast, $screenPhpPath, null, $previousAst);
        $propsToAdd = $syncProperties ? $plan['missing_properties'] : [];
        $propsToRemove = $removeOrphanedProperties ? $plan['removable_properties'] : [];
        $handlersToAdd = $syncHandlers ? $plan['missing_handlers'] : [];

        if ($propsToAdd === [] && $propsToRemove === [] && $handlersToAdd === []) {
            return null;
        }

        $source = $this->filesystem->get($screenPhpPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $screenInfo = $this->parsePhpClass($screenPhpPath);
        $patched = $source;

        $removedClasses = [];
        if ($propsToRemove !== []) {
            $detailsByName = [];
            foreach ($screenInfo['property_details'] as $detail) {
                $detailsByName[$detail['name']] = $detail;
            }

            $ranges = [];
            foreach ($propsToRemove as $prop) {
                $detail = $detailsByName[$prop['name']] ?? null;
                if ($detail === null || ! $detail['single_declaration']) {
                    continue;
                }
                $ranges[] = [
                    'start_line' => $detail['start_line'],
                    'end_line' => $detail['end_line'],
                ];
                if ($prop['class'] !== '') {
                    $removedClasses[] = $prop['class'];
                }
            }

            if ($ranges !== []) {
                $patched = $this->removeLineRanges($patched, $ranges, $newline);
            }
        }

        $addedClasses = [];
        if ($propsToAdd !== []) {
            $neededImports = [];
            $propLines = [];
            foreach ($propsToAdd as $prop) {
                $addedClasses[] = $prop['class'];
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

        if ($removedClasses !== []) {
            $classesToCheck = array_values(array_diff(array_unique($removedClasses), array_unique($addedClasses)));
            if ($classesToCheck !== []) {
                $patched = $this->removeUnusedImports($patched, $classesToCheck, $newline);
            }
        }

        if ($handlersToAdd !== []) {
            $methodBlocks = [];
            foreach ($handlersToAdd as $handler) {
                $methodBlocks[] = $this->buildHandlerStub(
                    method: $handler['method'],
                    action: $handler['action'],
                    button: $handler['button'],
                    newline: $newline,
                );
            }
            $patched = $this->insertBeforeClassClose($patched, $methodBlocks, $newline);
        }

        return $patched !== $source ? $patched : null;
    }

    /**
     * Ensure a single button action handler stub (`on<StudlyAction>()`) exists in the Screen PHP class.
     * Returns the patched PHP source if the method was created, or `null` if it already exists / file missing.
     */
    public function ensureHandler(string $screenPhpPath, string $action, string $buttonName): ?string
    {
        $trimmedAction = trim($action);
        if ($trimmedAction === '' || ! $this->filesystem->exists($screenPhpPath)) {
            return null;
        }

        $method = 'on'.Str::studly($trimmedAction);
        $screenInfo = $this->parsePhpClass($screenPhpPath);
        $existingMethods = array_map('strtolower', $screenInfo['methods']);
        if (in_array(strtolower($method), $existingMethods, true)) {
            return null;
        }

        $source = $this->filesystem->get($screenPhpPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $stub = $this->buildHandlerStub($method, $trimmedAction, $buttonName, $newline);
        $patched = $this->insertBeforeClassClose($source, [$stub], $newline);

        return $patched !== $source ? $patched : null;
    }

    /**
     * @param  non-empty-string  $newline
     */
    private function buildHandlerStub(string $method, string $action, string $button, string $newline): string
    {
        return implode($newline, [
            '    /**',
            '     * @param  array<string, mixed>  $params',
            '     */',
            "    public function {$method}(array \$params = []): void",
            '    {',
            "        // TODO: Handle '{$action}' action triggered by \${$button}",
            '    }',
        ]);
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
     * @param  array<string, mixed>  $props
     */
    private function nodeHasExternalInclude(array $props): bool
    {
        foreach (['include', 'layout_file', 'file'] as $key) {
            $value = $props[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{
     *     imports: list<string>,
     *     properties: list<string>,
     *     methods: list<string>,
     *     property_details: list<array{
     *         name: string,
     *         class: ?string,
     *         basename: ?string,
     *         nullable: bool,
     *         is_static: bool,
     *         is_ui_element: bool,
     *         single_declaration: bool,
     *         start_line: int,
     *         end_line: int
     *     }>,
     *     property_references: array<string, list<string>>,
     *     assigned_properties: array<string, true>
     * }
     */
    private function parsePhpClass(string $phpPath): array
    {
        $empty = [
            'imports' => [],
            'properties' => [],
            'methods' => [],
            'property_details' => [],
            'property_references' => [],
            'assigned_properties' => [],
        ];

        if (! $this->filesystem->exists($phpPath)) {
            return $empty;
        }

        try {
            $parser = (new ParserFactory)->createForNewestSupportedVersion();
            $stmts = $parser->parse($this->filesystem->get($phpPath));
        } catch (\Throwable) {
            return $empty;
        }

        if ($stmts === null) {
            return $empty;
        }

        $imports = [];
        $importMap = [];
        $properties = [];
        $methods = [];
        $propertyDetails = [];
        /** @var array<string, list<string>> $propertyReferences */
        $propertyReferences = [];
        /** @var array<string, true> $assignedProperties */
        $assignedProperties = [];
        $nodeFinder = new NodeFinder;

        foreach ($stmts as $stmt) {
            $currentNamespace = $stmt instanceof Namespace_ && $stmt->name !== null ? $stmt->name->toString() : null;
            $nodes = $stmt instanceof Namespace_ ? $stmt->stmts : [$stmt];
            foreach ($nodes as $node) {
                if ($node instanceof Use_) {
                    foreach ($node->uses as $use) {
                        $fqcn = $use->name->toString();
                        $imports[] = $fqcn;
                        $importMap[$use->getAlias()->toString()] = $fqcn;
                    }
                } elseif ($node instanceof Class_) {
                    if ($node->extends !== null) {
                        $parentRaw = $node->extends->toString();
                        $parentFqcn = $node->extends->isFullyQualified()
                            ? ltrim($parentRaw, '\\')
                            : ($importMap[$parentRaw] ?? (($currentNamespace !== null && $currentNamespace !== '') ? $currentNamespace.'\\'.$parentRaw : $parentRaw));
                        if (class_exists($parentFqcn)) {
                            $reflection = new \ReflectionClass($parentFqcn);
                            foreach ($reflection->getProperties() as $refProp) {
                                $propName = $refProp->getName();
                                if (! in_array($propName, $properties, true)) {
                                    $properties[] = $propName;
                                }
                            }
                            foreach ($reflection->getMethods() as $refMethod) {
                                $methodName = $refMethod->getName();
                                if (! in_array($methodName, $methods, true)) {
                                    $methods[] = $methodName;
                                }
                            }
                        }
                    }

                    foreach ($node->stmts as $member) {
                        if ($member instanceof TraitUse) {
                            foreach ($member->traits as $trait) {
                                $traitRaw = $trait->toString();
                                $traitFqcn = $trait->isFullyQualified()
                                    ? ltrim($traitRaw, '\\')
                                    : ($importMap[$traitRaw] ?? (($currentNamespace !== null && $currentNamespace !== '') ? $currentNamespace.'\\'.$traitRaw : $traitRaw));
                                if (trait_exists($traitFqcn)) {
                                    $traitRef = new \ReflectionClass($traitFqcn);
                                    foreach ($traitRef->getProperties() as $refProp) {
                                        $propName = $refProp->getName();
                                        if (! in_array($propName, $properties, true)) {
                                            $properties[] = $propName;
                                        }
                                    }
                                    foreach ($traitRef->getMethods() as $refMethod) {
                                        $methodName = $refMethod->getName();
                                        if (! in_array($methodName, $methods, true)) {
                                            $methods[] = $methodName;
                                        }
                                    }
                                }
                            }
                        } elseif ($member instanceof Property) {
                            $resolvedType = $this->resolvePropertyType($member->type, $importMap, $currentNamespace);
                            $isSingle = count($member->props) === 1;
                            $docComment = $member->getDocComment();
                            $startLine = $docComment !== null ? $docComment->getStartLine() : $member->getStartLine();
                            $endLine = $member->getEndLine();

                            foreach ($member->props as $prop) {
                                $propName = $prop->name->toString();
                                $properties[] = $propName;
                                $propertyDetails[] = [
                                    'name' => $propName,
                                    'class' => $resolvedType['fqcn'],
                                    'basename' => $resolvedType['basename'],
                                    'nullable' => $resolvedType['nullable'],
                                    'is_static' => $member->isStatic(),
                                    'is_ui_element' => $this->isUiElementClass($resolvedType['fqcn']),
                                    'single_declaration' => $isSingle,
                                    'start_line' => $startLine,
                                    'end_line' => $endLine,
                                ];
                            }
                        } elseif ($member instanceof ClassMethod) {
                            $methodName = $member->name->toString();
                            $methods[] = $methodName;

                            if ($member->stmts === null) {
                                continue;
                            }

                            $fetches = $nodeFinder->find($member->stmts, static function ($n): bool {
                                if (! ($n instanceof PropertyFetch || $n instanceof NullsafePropertyFetch)) {
                                    return false;
                                }

                                return $n->var instanceof Variable
                                    && $n->var->name === 'this'
                                    && $n->name instanceof Identifier;
                            });
                            foreach ($fetches as $fetch) {
                                if ($fetch instanceof PropertyFetch || $fetch instanceof NullsafePropertyFetch) {
                                    if ($fetch->name instanceof Identifier) {
                                        $refName = $fetch->name->toString();
                                        if (! isset($propertyReferences[$refName])) {
                                            $propertyReferences[$refName] = [];
                                        }
                                        if (! in_array($methodName, $propertyReferences[$refName], true)) {
                                            $propertyReferences[$refName][] = $methodName;
                                        }
                                    }
                                }
                            }

                            $assigns = $nodeFinder->findInstanceOf($member->stmts, Assign::class);
                            foreach ($assigns as $assign) {
                                if ($assign->var instanceof PropertyFetch
                                    && $assign->var->var instanceof Variable
                                    && $assign->var->var->name === 'this'
                                    && $assign->var->name instanceof Identifier) {
                                    $assignedProperties[$assign->var->name->toString()] = true;
                                }
                            }
                        }
                    }
                }
            }
        }

        return [
            'imports' => $imports,
            'properties' => $properties,
            'methods' => $methods,
            'property_details' => $propertyDetails,
            'property_references' => $propertyReferences,
            'assigned_properties' => $assignedProperties,
        ];
    }

    /**
     * @param  array<string, string>  $importMap
     * @return array{fqcn: ?string, basename: ?string, nullable: bool}
     */
    private function resolvePropertyType(mixed $typeNode, array $importMap, ?string $currentNamespace): array
    {
        $nullable = false;
        if ($typeNode instanceof NullableType) {
            $nullable = true;
            $typeNode = $typeNode->type;
        }

        if (! $typeNode instanceof Name) {
            return ['fqcn' => null, 'basename' => null, 'nullable' => $nullable];
        }

        if ($typeNode->isFullyQualified()) {
            $fqcn = ltrim($typeNode->toString(), '\\');
        } else {
            $parts = $typeNode->getParts();
            $first = $parts[0] ?? '';
            if ($first !== '' && isset($importMap[$first])) {
                $rest = array_slice($parts, 1);
                $fqcn = $rest === [] ? $importMap[$first] : $importMap[$first].'\\'.implode('\\', $rest);
            } elseif ($currentNamespace !== null && $currentNamespace !== '') {
                $fqcn = $currentNamespace.'\\'.$typeNode->toString();
            } else {
                $fqcn = $typeNode->toString();
            }
        }

        return [
            'fqcn' => $fqcn,
            'basename' => class_basename($fqcn),
            'nullable' => $nullable,
        ];
    }

    private function isUiElementClass(?string $fqcn): bool
    {
        if ($fqcn === null || $fqcn === '') {
            return false;
        }

        if (str_starts_with($fqcn, 'Idei\\Usim\\Components\\') || $fqcn === UIElement::class) {
            return true;
        }

        return class_exists($fqcn) && is_subclass_of($fqcn, UIElement::class);
    }

    /**
     * @param  list<array{start_line: int, end_line: int}>  $ranges
     * @param  non-empty-string  $newline
     */
    private function removeLineRanges(string $source, array $ranges, string $newline): string
    {
        $lines = explode($newline, $source);
        usort($ranges, static fn (array $a, array $b): int => $b['start_line'] <=> $a['start_line']);

        foreach ($ranges as $range) {
            $startIdx = max(0, $range['start_line'] - 1);
            $endIdx = min(count($lines) - 1, $range['end_line'] - 1);
            if ($startIdx > $endIdx) {
                continue;
            }

            array_splice($lines, $startIdx, $endIdx - $startIdx + 1);

            // Collapse newly created consecutive blank lines around the splice point
            while ($startIdx > 0 && $startIdx < count($lines)
                && trim($lines[$startIdx - 1]) === ''
                && trim($lines[$startIdx]) === '') {
                array_splice($lines, $startIdx, 1);
            }
        }

        return implode($newline, $lines);
    }

    private function isClassDeclarationLine(string $trimmedLine): bool
    {
        return preg_match('/^(?:(?:abstract|final|readonly)\s+)*(?:class|interface|trait|enum)\s+[A-Za-z_]/', $trimmedLine) === 1;
    }

    /**
     * @param  list<string>  $classes
     * @param  non-empty-string  $newline
     */
    private function removeUnusedImports(string $source, array $classes, string $newline): string
    {
        $lines = explode($newline, $source);
        $inClassBody = false;
        $bodyLines = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (! $inClassBody && $this->isClassDeclarationLine($trimmed)) {
                $inClassBody = true;
            }
            if (! $inClassBody && preg_match('/^use\s+[^;]+;/', $trimmed) === 1) {
                continue;
            }
            $bodyLines[] = $line;
        }
        $bodyWithoutUses = implode($newline, $bodyLines);

        $toRemove = [];
        foreach ($classes as $fqcn) {
            $shortName = class_basename($fqcn);
            if ($shortName === '') {
                continue;
            }
            if (preg_match('/\b'.preg_quote($shortName, '/').'\b/', $bodyWithoutUses) !== 1) {
                $toRemove[] = "use {$fqcn};";
            }
        }

        if ($toRemove === []) {
            return $source;
        }

        $inClassBody = false;
        $filtered = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (! $inClassBody && $this->isClassDeclarationLine($trimmed)) {
                $inClassBody = true;
            }
            if (! $inClassBody && in_array($trimmed, $toRemove, true)) {
                continue;
            }
            $filtered[] = $line;
        }

        return implode($newline, $filtered);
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
            $trimmed = trim($line);
            if ($this->isClassDeclarationLine($trimmed)) {
                break;
            }
            if (preg_match('/^use\s+[^;]+;/', $trimmed) === 1) {
                $lastUseIdx = $idx;
            } elseif (preg_match('/^namespace\s+[^;]+;/', $trimmed) === 1) {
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
