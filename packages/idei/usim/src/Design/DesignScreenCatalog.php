<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Idei\Usim\Console\Commands\Support\Fields\FieldTargetContext;
use Idei\Usim\Console\Commands\Support\Fields\FieldTargetContextResolver;
use Idei\Usim\Screen;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Property;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

/**
 * Discovers editable declarative `.layout.yaml` screens and extracts their PHP/UIRequest metadata.
 */
final class DesignScreenCatalog
{
    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly ?FieldTargetContextResolver $contextResolver = null,
    ) {}

    /**
     * List all declarative `.layout.yaml` screens in `app/UI/Screens` (and optionally vendor screens read-only).
     *
     * @return list<array{
     *     id: string,
     *     slug: string,
     *     label: string,
     *     screen_class: string,
     *     screen_path: string,
     *     layout_path: string,
     *     request_class: ?string,
     *     request_path: ?string,
     *     editable: bool,
     *     source: 'app'|'vendor'
     * }>
     */
    public function listScreens(bool $includeVendor = false): array
    {
        $items = [];
        $appDir = app_path('UI/Screens');
        if (is_dir($appDir)) {
            $items = array_merge($items, $this->scanDirectory($appDir, 'App\\UI\\Screens', 'app', editable: true));
        }

        if ($includeVendor) {
            $vendorDir = dirname(__DIR__).'/Screens';
            if (is_dir($vendorDir)) {
                $items = array_merge($items, $this->scanDirectory($vendorDir, 'Idei\\Usim\\Screens', 'vendor', editable: false));
            }
        }

        usort($items, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));

        return $items;
    }

    /**
     * Resolve a single target screen by slug, short name, FQCN, or path.
     *
     * @return array{
     *     id: string,
     *     slug: string,
     *     label: string,
     *     screen_class: string,
     *     screen_path: string,
     *     layout_path: string,
     *     request_class: ?string,
     *     request_path: ?string,
     *     editable: bool,
     *     source: 'app'|'vendor',
     *     php_properties: list<string>,
     *     php_methods: list<string>
     * }|null
     */
    public function resolveScreen(string $identifier, bool $includeVendor = true): ?array
    {
        $normalized = trim(str_replace('\\', '/', $identifier), '/');
        $candidates = $this->listScreens(includeVendor: $includeVendor);

        foreach ($candidates as $item) {
            $shortName = class_basename($item['screen_class']);
            if (
                strcasecmp($item['id'], $normalized) === 0
                || strcasecmp($item['slug'], $normalized) === 0
                || strcasecmp($item['screen_class'], $identifier) === 0
                || strcasecmp($shortName, $normalized) === 0
            ) {
                return $this->enrichWithPhpMetadata($item);
            }
        }

        $resolver = $this->contextResolver ?? new FieldTargetContextResolver($this->filesystem, app(UsimConfig::class));
        try {
            $ctx = $resolver->resolve($identifier);
            if ($ctx->layoutYamlPath !== null && $this->filesystem->exists($ctx->layoutYamlPath)) {
                return $this->enrichWithPhpMetadata($this->fromContext($ctx));
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Extract a normalized relative path from `$targetPath` under `$baseDir`.
     *
     * Handles mixed `/` and `\` separators, trailing slashes, prefix boundaries,
     * and optional case-insensitive drive/folder matching (defaults to Windows).
     */
    public static function extractRelativePath(string $baseDir, string $targetPath, ?bool $caseInsensitive = null): ?string
    {
        $normalizedBase = rtrim(str_replace('\\', '/', $baseDir), '/');
        if ($normalizedBase === '') {
            return null;
        }
        $normalizedBase .= '/';

        $normalizedTarget = str_replace('\\', '/', $targetPath);
        $baseLength = strlen($normalizedBase);

        if (str_starts_with($normalizedTarget, $normalizedBase)) {
            $relative = ltrim(substr($normalizedTarget, $baseLength), '/');

            return $relative !== '' ? $relative : null;
        }

        $matchCaseInsensitive = $caseInsensitive ?? (PHP_OS_FAMILY === 'Windows');
        if ($matchCaseInsensitive && strncasecmp($normalizedTarget, $normalizedBase, $baseLength) === 0) {
            $relative = ltrim(substr($normalizedTarget, $baseLength), '/');

            return $relative !== '' ? $relative : null;
        }

        return null;
    }

    /**
     * @param  'app'|'vendor'  $source
     * @return list<array{
     *     id: string,
     *     slug: string,
     *     label: string,
     *     screen_class: string,
     *     screen_path: string,
     *     layout_path: string,
     *     request_class: ?string,
     *     request_path: ?string,
     *     editable: bool,
     *     source: 'app'|'vendor'
     * }>
     */
    private function scanDirectory(string $baseDir, string $baseNamespace, string $source, bool $editable): array
    {
        $resolvedBaseDir = realpath($baseDir);
        $canonicalBaseDir = $resolvedBaseDir !== false ? $resolvedBaseDir : $baseDir;

        $finder = (new Finder)->files()->in($baseDir)->name('*.layout.yaml')->sortByName();
        $results = [];

        foreach ($finder as $yamlFile) {
            $yamlPath = $yamlFile->getRealPath();
            if (! is_string($yamlPath)) {
                continue;
            }

            $phpPath = $this->findSiblingScreenPhp($yamlPath);
            if ($phpPath === null) {
                continue;
            }

            $relativePhp = self::extractRelativePath($canonicalBaseDir, $phpPath)
                ?? ($canonicalBaseDir !== $baseDir ? self::extractRelativePath($baseDir, $phpPath) : null);
            if ($relativePhp === null) {
                continue;
            }

            $classSuffix = str_replace(['/', '.php'], ['\\', ''], $relativePhp);
            $fqcn = $baseNamespace.'\\'.$classSuffix;

            if (! class_exists($fqcn) || ! is_subclass_of($fqcn, Screen::class)) {
                continue;
            }

            $id = str_replace('.php', '', $relativePhp);
            $slug = $this->resolveScreenSlug($fqcn, $id);
            $requestInfo = $this->resolveLinkedRequest($fqcn);

            $results[] = [
                'id' => $source === 'vendor' ? 'vendor/'.$id : $id,
                'slug' => $slug,
                'label' => $id,
                'screen_class' => $fqcn,
                'screen_path' => $phpPath,
                'layout_path' => $yamlPath,
                'request_class' => $requestInfo['class'],
                'request_path' => $requestInfo['path'],
                'editable' => $editable,
                'source' => $source,
            ];
        }

        return $results;
    }

    private function findSiblingScreenPhp(string $yamlPath): ?string
    {
        $dir = dirname($yamlPath);
        $base = basename($yamlPath, '.layout.yaml');
        $studly = Str::studly(str_replace('-', '_', $base));
        $directCandidate = $dir.DIRECTORY_SEPARATOR.$studly.'.php';
        if ($this->filesystem->exists($directCandidate)) {
            return $directCandidate;
        }

        foreach (glob($dir.DIRECTORY_SEPARATOR.'*.php') ?: [] as $candidate) {
            $candidateBase = pathinfo($candidate, PATHINFO_FILENAME);
            if (Str::kebab($candidateBase) === $base || strtolower($candidateBase) === strtolower($studly)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  class-string<Screen>  $fqcn
     */
    private function resolveScreenSlug(string $fqcn, string $fallbackId): string
    {
        try {
            return $fqcn::getRoutePath();
        } catch (\Throwable) {
            return Str::kebab(str_replace('/', '-', $fallbackId));
        }
    }

    /**
     * @return array{class: ?string, path: ?string}
     */
    private function resolveLinkedRequest(string $fqcn): array
    {
        $resolver = $this->contextResolver ?? new FieldTargetContextResolver($this->filesystem, app(UsimConfig::class));
        try {
            $ctx = $resolver->resolve($fqcn);

            return [
                'class' => $ctx->requestClass,
                'path' => $ctx->requestPath,
            ];
        } catch (\Throwable) {
            return ['class' => null, 'path' => null];
        }
    }

    /**
     * @return array{
     *     id: string,
     *     slug: string,
     *     label: string,
     *     screen_class: string,
     *     screen_path: string,
     *     layout_path: string,
     *     request_class: ?string,
     *     request_path: ?string,
     *     editable: bool,
     *     source: 'app'|'vendor'
     * }
     */
    private function fromContext(FieldTargetContext $ctx): array
    {
        $isApp = str_starts_with($ctx->screenClass, 'App\\');
        $id = str_replace(['App\\UI\\Screens\\', 'Idei\\Usim\\Screens\\', '\\'], ['', '', '/'], $ctx->screenClass);

        $slug = is_subclass_of($ctx->screenClass, Screen::class)
            ? $this->resolveScreenSlug($ctx->screenClass, $id)
            : Str::kebab(str_replace('/', '-', $id));

        return [
            'id' => $isApp ? $id : 'vendor/'.$id,
            'slug' => $slug,
            'label' => $id,
            'screen_class' => $ctx->screenClass,
            'screen_path' => $ctx->screenPath,
            'layout_path' => (string) $ctx->layoutYamlPath,
            'request_class' => $ctx->requestClass,
            'request_path' => $ctx->requestPath,
            'editable' => $isApp,
            'source' => $isApp ? 'app' : 'vendor',
        ];
    }

    /**
     * @param  array{
     *     id: string,
     *     slug: string,
     *     label: string,
     *     screen_class: string,
     *     screen_path: string,
     *     layout_path: string,
     *     request_class: ?string,
     *     request_path: ?string,
     *     editable: bool,
     *     source: 'app'|'vendor'
     * }  $item
     * @return array{
     *     id: string,
     *     slug: string,
     *     label: string,
     *     screen_class: string,
     *     screen_path: string,
     *     layout_path: string,
     *     request_class: ?string,
     *     request_path: ?string,
     *     editable: bool,
     *     source: 'app'|'vendor',
     *     php_properties: list<string>,
     *     php_methods: list<string>
     * }
     */
    private function enrichWithPhpMetadata(array $item): array
    {
        $meta = $this->parsePhpScreenMembers($item['screen_path']);

        return array_merge($item, [
            'php_properties' => $meta['properties'],
            'php_methods' => $meta['methods'],
        ]);
    }

    /**
     * @return array{properties: list<string>, methods: list<string>}
     */
    private function parsePhpScreenMembers(string $phpPath): array
    {
        if (! $this->filesystem->exists($phpPath)) {
            return ['properties' => [], 'methods' => []];
        }

        try {
            $parser = (new ParserFactory)->createForNewestSupportedVersion();
            $stmts = $parser->parse($this->filesystem->get($phpPath));
        } catch (\Throwable) {
            return ['properties' => [], 'methods' => []];
        }

        if ($stmts === null) {
            return ['properties' => [], 'methods' => []];
        }

        $properties = [];
        $methods = [];

        foreach ($stmts as $stmt) {
            $nodes = $stmt instanceof Namespace_ ? $stmt->stmts : [$stmt];
            foreach ($nodes as $node) {
                if (! ($node instanceof Class_)) {
                    continue;
                }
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

        return [
            'properties' => $properties,
            'methods' => $methods,
        ];
    }
}
