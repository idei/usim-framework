<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpParser\Node;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Use_;
use PhpParser\ParserFactory;

/**
 * Resolves all files belonging to a Screen or Master-Detail CRUD stack purely from
 * source inspection (AST + naming conventions), working even on freshly scaffolded files.
 */
final class FieldTargetContextResolver
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly UsimConfig $config,
    ) {}

    /**
     * @param  list<string>  $activeLocales
     */
    public function resolve(string $rawScreenTarget, array $activeLocales = ['en', 'es']): FieldTargetContext
    {
        $normalized = str_replace('\\', '/', trim($rawScreenTarget));
        $screensNamespace = trim($this->config->screensNamespace, '\\');

        if (str_starts_with(ltrim($rawScreenTarget, '\\'), $screensNamespace.'\\')) {
            $normalized = str_replace('\\', '/', substr(ltrim($rawScreenTarget, '\\'), strlen($screensNamespace) + 1));
        }

        $parts = array_values(array_filter(explode('/', $normalized)));
        if ($parts === []) {
            throw new InvalidArgumentException('Screen target cannot be empty.');
        }

        $pascalParts = array_map(
            static fn (string $part): string => str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $part))),
            $parts,
        );

        $screenName = implode('/', $pascalParts);
        $screenClass = $screensNamespace.'\\'.implode('\\', $pascalParts);
        $screenPath = rtrim($this->config->screensPath, '/\\').'/'.$screenName.'.php';

        if (! $this->filesystem->exists($screenPath)) {
            throw new InvalidArgumentException("Screen file not found at [{$screenPath}].");
        }

        $classBasename = $pascalParts[count($pascalParts) - 1];
        $kebabBase = Str::kebab($classBasename);
        $yamlCandidate = dirname($screenPath).'/'.$kebabBase.'.layout.yaml';
        $layoutYamlPath = $this->filesystem->exists($yamlCandidate) ? $yamlCandidate : null;

        $screenSource = $this->filesystem->get($screenPath);
        $screenAst = $this->inspectPhpFile($screenSource);

        $dtoClass = $this->detectDtoClass($screenAst);
        $dtoPath = $dtoClass !== null ? $this->fqcnToPath($dtoClass) : null;

        $requestClass = $this->detectRequestClass($screenAst, $screenClass);
        $requestPath = $requestClass !== null ? $this->fqcnToPath($requestClass) : null;

        $serviceClass = $this->detectServiceClass($screenAst);
        $servicePath = $serviceClass !== null ? $this->fqcnToPath($serviceClass) : null;

        $repositoryClass = $this->detectEloquentRepositoryClass($servicePath, $dtoClass);
        $repositoryPath = $repositoryClass !== null ? $this->fqcnToPath($repositoryClass) : null;

        $modelClass = $this->detectModelClass($repositoryPath);
        $modelPath = $modelClass !== null ? $this->fqcnToPath($modelClass) : null;
        $modelTable = $this->detectModelTable($modelPath, $modelClass);

        $screenLangPaths = $this->resolveScreenLangPaths($pascalParts, $activeLocales);
        $requestLangPaths = $requestClass !== null
            ? $this->resolveRequestLangPaths($requestClass, $activeLocales)
            : [];

        return new FieldTargetContext(
            screenName: $screenName,
            screenClass: $screenClass,
            screenPath: $screenPath,
            layoutYamlPath: $layoutYamlPath,
            screenLangPaths: $screenLangPaths,
            requestLangPaths: $requestLangPaths,
            dtoClass: $dtoClass,
            dtoPath: $dtoPath,
            requestClass: $requestClass,
            requestPath: $requestPath,
            serviceClass: $serviceClass,
            servicePath: $servicePath,
            repositoryClass: $repositoryClass,
            repositoryPath: $repositoryPath,
            modelClass: $modelClass,
            modelPath: $modelPath,
            modelTable: $modelTable,
        );
    }

    /**
     * Inspect currently declared fields across DTO, Screen, and Layout YAML for `usim:field list`.
     *
     * @return list<array{field: string, component: string, phpType: string, sources: list<string>}>
     */
    public function inspectCurrentFields(FieldTargetContext $context): array
    {
        /** @var array<string, array{field: string, component: string, phpType: string, sources: list<string>}> $fields */
        $fields = [];

        if ($context->dtoPath !== null && $this->filesystem->exists($context->dtoPath)) {
            $dtoAst = $this->inspectPhpFile($this->filesystem->get($context->dtoPath));
            foreach ($dtoAst['ctor_params'] as $paramName => $paramType) {
                if ($paramName === 'id') {
                    continue;
                }
                $key = Str::snake($paramName);
                $fields[$key] = [
                    'field' => $paramName,
                    'component' => '-',
                    'phpType' => $paramType,
                    'sources' => ['DTO'],
                ];
            }
        }

        $screenAst = $this->inspectPhpFile($this->filesystem->get($context->screenPath));
        $ignoredComponents = [
            'cnt_empty_state', 'cnt_detail_form', 'cnt_form_actions', 'cnt_master_header',
            'lbl_empty_title', 'lbl_empty_description', 'lbl_detail_heading', 'lbl_master_title',
            'lbl_status_summary', 'lbl_job_status', 'btn_new', 'btn_refresh', 'btn_empty_create',
            'btn_cancel', 'btn_save', 'btn_delete', 'btn_back', 'btn_run_job', 'chk_notify_job_email',
            'lst_items', 'grd_items', 'tbl_items', 'tmr_auto_refresh', 'service',
        ];

        foreach ($screenAst['properties'] as $propName => $propType) {
            if (in_array($propName, $ignoredComponents, true) || str_starts_with($propName, 'state_') || str_starts_with($propName, 'store_')) {
                continue;
            }
            $stripped = FieldInsertionPosition::stripComponentPrefix($propName);
            if ($stripped === $propName) {
                continue;
            }
            $key = Str::snake($stripped);
            if (! isset($fields[$key])) {
                $fields[$key] = [
                    'field' => Str::camel($stripped),
                    'component' => $propName,
                    'phpType' => $propType,
                    'sources' => ['Screen'],
                ];
            } else {
                $fields[$key]['component'] = $propName;
                if (! in_array('Screen', $fields[$key]['sources'], true)) {
                    $fields[$key]['sources'][] = 'Screen';
                }
            }
        }

        if ($context->layoutYamlPath !== null && $this->filesystem->exists($context->layoutYamlPath)) {
            $yamlContent = $this->filesystem->get($context->layoutYamlPath);
            foreach ($fields as $key => $meta) {
                $comp = $meta['component'];
                if ($comp !== '-' && preg_match('/^\s*-\s+'.preg_quote($comp, '/').'\s*:/m', $yamlContent) === 1) {
                    $fields[$key]['sources'][] = 'YAML';
                }
            }
        }

        return array_values($fields);
    }

    /**
     * @return array{
     *     namespace: string,
     *     imports: array<string, string>,
     *     properties: array<string, string>,
     *     ctor_params: array<string, string>,
     *     instanceof_classes: list<string>,
     *     method_param_types: array<string, list<string>>
     * }
     */
    private function inspectPhpFile(string $source): array
    {
        $result = [
            'namespace' => '',
            'imports' => [],
            'properties' => [],
            'ctor_params' => [],
            'instanceof_classes' => [],
            'method_param_types' => [],
        ];

        try {
            $parser = (new ParserFactory)->createForNewestSupportedVersion();
            $stmts = $parser->parse($source);
        } catch (\Throwable) {
            return $result;
        }

        if ($stmts === null) {
            return $result;
        }

        $bodyStmts = $stmts;
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Namespace_) {
                $result['namespace'] = $stmt->name?->toString() ?? '';
                $bodyStmts = $stmt->stmts;
                break;
            }
        }

        foreach ($bodyStmts as $stmt) {
            if ($stmt instanceof Use_) {
                foreach ($stmt->uses as $use) {
                    $fqcn = $use->name->toString();
                    $alias = $use->alias?->toString() ?? class_basename($fqcn);
                    $result['imports'][$alias] = $fqcn;
                }
            } elseif ($stmt instanceof Class_) {
                $this->extractClassMetadata($stmt, $result);
            }
        }

        return $result;
    }

    /**
     * @param  array{
     *     namespace: string,
     *     imports: array<string, string>,
     *     properties: array<string, string>,
     *     ctor_params: array<string, string>,
     *     instanceof_classes: list<string>,
     *     method_param_types: array<string, list<string>>
     * }  $result
     */
    private function extractClassMetadata(Class_ $class, array &$result): void
    {
        foreach ($class->stmts as $member) {
            if ($member instanceof Property) {
                $type = $this->typeNodeToString($member->type, $result['imports'], $result['namespace']);
                foreach ($member->props as $prop) {
                    $result['properties'][$prop->name->toString()] = $type;
                }
            } elseif ($member instanceof ClassMethod) {
                $methodName = $member->name->toString();
                $paramTypes = [];
                foreach ($member->params as $param) {
                    $type = $this->typeNodeToString($param->type, $result['imports'], $result['namespace']);
                    $paramTypes[] = $type;
                    if ($methodName === '__construct' && $param->var instanceof Node\Expr\Variable && is_string($param->var->name)) {
                        $result['ctor_params'][$param->var->name] = $type;
                    }
                }
                $result['method_param_types'][$methodName] = $paramTypes;
                $this->collectInstanceOfs($member->stmts ?? [], $result['imports'], $result['namespace'], $result['instanceof_classes']);
            }
        }
    }

    /**
     * @param  array<int, Node>  $nodes
     * @param  array<string, string>  $imports
     * @param  list<string>  $found
     */
    private function collectInstanceOfs(array $nodes, array $imports, string $namespace, array &$found): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof Instanceof_ && $node->class instanceof Name) {
                $found[] = $this->resolveName($node->class->toString(), $imports, $namespace);
            }

            foreach ($node->getSubNodeNames() as $subName) {
                $sub = $node->{$subName};
                if ($sub instanceof Node) {
                    $this->collectInstanceOfs([$sub], $imports, $namespace, $found);
                } elseif (is_array($sub)) {
                    $childNodes = array_values(array_filter($sub, static fn (mixed $v): bool => $v instanceof Node));
                    if ($childNodes !== []) {
                        $this->collectInstanceOfs($childNodes, $imports, $namespace, $found);
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $imports
     */
    private function typeNodeToString(?Node $type, array $imports, string $namespace): string
    {
        if ($type === null) {
            return 'mixed';
        }
        if ($type instanceof Identifier) {
            return $type->toString();
        }
        if ($type instanceof Name) {
            return $this->resolveName($type->toString(), $imports, $namespace);
        }
        if ($type instanceof Node\NullableType) {
            return '?'.$this->typeNodeToString($type->type, $imports, $namespace);
        }
        if ($type instanceof Node\UnionType) {
            return implode('|', array_map(
                fn (Node $inner): string => $this->typeNodeToString($inner, $imports, $namespace),
                $type->types,
            ));
        }

        return 'mixed';
    }

    /**
     * @param  array<string, string>  $imports
     */
    private function resolveName(string $raw, array $imports, string $namespace): string
    {
        if (str_starts_with($raw, '\\')) {
            return ltrim($raw, '\\');
        }
        if (isset($imports[$raw])) {
            return $imports[$raw];
        }
        if (in_array($raw, ['int', 'string', 'float', 'bool', 'array', 'mixed', 'object', 'null', 'self', 'static'], true)) {
            return $raw;
        }

        return $namespace !== '' ? $namespace.'\\'.$raw : $raw;
    }

    /**
     * @param  array{imports: array<string, string>, instanceof_classes: list<string>}  $ast
     */
    private function detectDtoClass(array $ast): ?string
    {
        foreach ($ast['instanceof_classes'] as $candidate) {
            if (str_ends_with($candidate, 'DTO')) {
                return $candidate;
            }
        }

        foreach ($ast['imports'] as $fqcn) {
            if (str_ends_with($fqcn, 'DTO') && str_starts_with($fqcn, 'App\\')) {
                return $fqcn;
            }
        }

        return null;
    }

    /**
     * @param  array{imports: array<string, string>, method_param_types: array<string, list<string>>}  $ast
     */
    private function detectRequestClass(array $ast, ?string $screenClass = null): ?string
    {
        foreach (['onSaveDetail', 'onSavePersonalData'] as $handlerName) {
            foreach ($ast['method_param_types'][$handlerName] ?? [] as $paramType) {
                $clean = ltrim($paramType, '?');
                if (str_ends_with($clean, 'Request') && str_starts_with($clean, 'App\\')) {
                    return $clean;
                }
            }
        }

        foreach ($ast['imports'] as $fqcn) {
            if (str_ends_with($fqcn, 'Request') && str_starts_with($fqcn, 'App\\UI\\Requests\\')) {
                return $fqcn;
            }
        }

        if ($screenClass !== null && $screenClass !== '') {
            $screensNs = trim($this->config->screensNamespace, '\\');
            $requestsNs = 'App\\UI\\Requests';
            $rawRequestsNs = config('usim.requests_namespace');
            if (is_string($rawRequestsNs) && trim($rawRequestsNs, '\\') !== '') {
                $requestsNs = trim($rawRequestsNs, '\\');
            }

            if (str_starts_with($screenClass, $screensNs.'\\')) {
                $rel = substr($screenClass, strlen($screensNs) + 1);
                $parts = explode('\\', $rel);
                $base = array_pop($parts);
                $subNs = $parts !== [] ? '\\'.implode('\\', $parts) : '';
                foreach (["{$base}Request", "Update{$base}Request"] as $candidateName) {
                    $candidateFqcn = $requestsNs.$subNs.'\\'.$candidateName;
                    if ($this->fqcnToPath($candidateFqcn) !== null) {
                        return $candidateFqcn;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  array{ctor_params: array<string, string>, imports: array<string, string>}  $ast
     */
    private function detectServiceClass(array $ast): ?string
    {
        foreach ($ast['ctor_params'] as $paramType) {
            $clean = ltrim($paramType, '?');
            if (str_ends_with($clean, 'Service') && str_starts_with($clean, 'App\\')) {
                return $clean;
            }
        }

        return null;
    }

    private function detectEloquentRepositoryClass(?string $servicePath, ?string $dtoClass): ?string
    {
        if ($servicePath !== null && $this->filesystem->exists($servicePath)) {
            $serviceAst = $this->inspectPhpFile($this->filesystem->get($servicePath));
            foreach ($serviceAst['imports'] as $fqcn) {
                if (str_ends_with($fqcn, 'RepositoryInterface') && str_starts_with($fqcn, 'App\\')) {
                    $entityBase = substr(class_basename($fqcn), 0, -strlen('RepositoryInterface'));
                    $repoNs = str_replace('\\Contracts\\', '\\Repositories\\', substr($fqcn, 0, (int) strrpos($fqcn, '\\')));
                    $eloquentCandidate = $repoNs.'\\Eloquent'.$entityBase.'Repository';
                    if ($this->fqcnToPath($eloquentCandidate) !== null) {
                        return $eloquentCandidate;
                    }
                    $sameNsCandidate = substr($fqcn, 0, (int) strrpos($fqcn, '\\')).'\\Eloquent'.$entityBase.'Repository';
                    if ($this->fqcnToPath($sameNsCandidate) !== null) {
                        return $sameNsCandidate;
                    }
                }
                if (str_starts_with(class_basename($fqcn), 'Eloquent') && str_ends_with($fqcn, 'Repository')) {
                    return $fqcn;
                }
            }
        }

        if ($dtoClass !== null && str_ends_with($dtoClass, 'DTO')) {
            $base = substr(class_basename($dtoClass), 0, -3);
            $candidate = 'App\\Repositories\\Eloquent'.$base.'Repository';
            if ($this->fqcnToPath($candidate) !== null) {
                return $candidate;
            }
        }

        return null;
    }

    private function detectModelClass(?string $repositoryPath): ?string
    {
        if ($repositoryPath === null || ! $this->filesystem->exists($repositoryPath)) {
            return null;
        }

        $repoAst = $this->inspectPhpFile($this->filesystem->get($repositoryPath));
        foreach ($repoAst['imports'] as $fqcn) {
            if (str_starts_with($fqcn, 'App\\Models\\')) {
                return $fqcn;
            }
        }

        return null;
    }

    private function detectModelTable(?string $modelPath, ?string $modelClass): ?string
    {
        if ($modelPath !== null && $this->filesystem->exists($modelPath)) {
            $source = $this->filesystem->get($modelPath);
            if (preg_match('/protected\s+\$table\s*=\s*[\'"]([^\'"]+)[\'"]/', $source, $m) === 1) {
                return $m[1];
            }
        }

        if ($modelClass !== null) {
            return Str::snake(Str::pluralStudly(class_basename($modelClass)));
        }

        return null;
    }

    private function fqcnToPath(string $fqcn): ?string
    {
        $clean = ltrim($fqcn, '\\');
        if (! str_starts_with($clean, 'App\\')) {
            return null;
        }

        $relative = str_replace('\\', '/', substr($clean, 4)).'.php';
        $path = app_path($relative);

        return $this->filesystem->exists($path) ? $path : null;
    }

    /**
     * @param  list<string>  $pascalParts
     * @param  list<string>  $locales
     * @return array<string, string>
     */
    private function resolveScreenLangPaths(array $pascalParts, array $locales): array
    {
        $snakePath = implode('/', array_map(static fn (string $p): string => Str::snake($p), $pascalParts));
        $paths = [];

        foreach ($locales as $locale) {
            $paths[$locale] = lang_path("{$locale}/screens/{$snakePath}.php");
        }

        return $paths;
    }

    /**
     * @param  list<string>  $locales
     * @return array<string, string>
     */
    private function resolveRequestLangPaths(string $requestClass, array $locales): array
    {
        $reqNs = trim($this->config->requestsNamespace, '\\').'\\';
        $relative = str_starts_with($requestClass, $reqNs)
            ? substr($requestClass, strlen($reqNs))
            : class_basename($requestClass);
        $parts = explode('\\', $relative);
        $snakePath = implode('/', array_map(static fn (string $p): string => Str::snake($p), $parts));

        $paths = [];
        foreach ($locales as $locale) {
            $candidate = lang_path("{$locale}/requests/{$snakePath}.php");
            if ($this->filesystem->exists($candidate)) {
                $paths[$locale] = $candidate;
            }
        }

        return $paths;
    }
}
