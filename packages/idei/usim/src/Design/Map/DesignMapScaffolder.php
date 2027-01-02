<?php

declare(strict_types=1);

namespace Idei\Usim\Design\Map;

use Idei\Usim\Console\Commands\Support\EnumScaffoldRenderer;
use Idei\Usim\Console\Commands\Support\StubTemplateRenderer;
use Idei\Usim\Console\Commands\UsimExtendScaffoldCommand;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Scaffolds architectural artifacts (Screen, CRUD, DTO, Enum, UIRequest, Service, Repository)
 * triggered from the USIM Architecture Map Palette (`/design`).
 */
final class DesignMapScaffolder
{
    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly ?string $appDir = null,
    ) {}

    /**
     * @return list<array{
     *     id: string,
     *     label: string,
     *     description: string,
     *     default_fields: string,
     *     supports_fields: bool,
     *     supports_admin_crud: bool,
     *     supports_onboarding: bool,
     *     supports_service: bool,
     *     available: bool
     * }>
     */
    public function availableExtendTargets(): array
    {
        return UsimExtendScaffoldCommand::supportedTargets();
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{created: true, kind: string, files: list<string>, message: string}
     */
    public function create(string $kind, array $params): array
    {
        if ($kind === 'extend') {
            return $this->createExtend($params);
        }

        $rawName = $params['name'] ?? null;
        if (! is_string($rawName) || trim($rawName) === '') {
            throw new InvalidArgumentException('A name is required.');
        }

        $name = trim(str_replace('\\', '/', trim($rawName)), '/');
        if (preg_match('/^[A-Za-z][A-Za-z0-9_]*(\/[A-Za-z][A-Za-z0-9_]*)*$/', $name) !== 1) {
            throw new InvalidArgumentException(
                "Invalid name '{$name}'. Use StudlyCase segments separated by '/' (e.g. Orders/OrderService)."
            );
        }

        return match ($kind) {
            'screen' => $this->createScreen($name, $params),
            'crud' => $this->createCrud($name, $params),
            'dto' => $this->createDto($name, $params),
            'enum' => $this->createEnum($name, $params),
            'request' => $this->createRequest($name, $params),
            'service' => $this->createService($name, $params),
            'repository' => $this->createRepository($name, $params),
            default => throw new InvalidArgumentException("Unsupported scaffold kind '{$kind}'."),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{created: true, kind: string, files: list<string>, message: string}
     */
    private function createExtend(array $params): array
    {
        $rawTarget = $params['target'] ?? $params['name'] ?? null;
        if (! is_string($rawTarget) || trim($rawTarget) === '') {
            throw new InvalidArgumentException('An extension target is required (e.g. user, auth:register).');
        }

        $target = trim($rawTarget);
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9_:\/-]*$/', $target) !== 1) {
            throw new InvalidArgumentException(
                "Invalid extend target '{$target}'. Use lowercase letters, digits, colons, slashes, hyphens, or underscores."
            );
        }

        /** @var array<string, mixed> $args */
        $args = [
            'target' => $target,
            '--discover' => true,
        ];

        $fields = is_string($params['fields'] ?? null) ? trim($params['fields']) : '';
        if ($fields !== '') {
            $args['--fields'] = $fields;
        }
        if (! empty($params['admin_crud'])) {
            $args['--admin-crud'] = true;
        }
        if (! empty($params['onboarding'])) {
            $args['--onboarding'] = true;
        }
        if (! empty($params['with_service'])) {
            $args['--with-service'] = true;
        }
        if (($params['i18n'] ?? true) === false) {
            $args['--no-i18n'] = true;
        }
        if (! empty($params['test'])) {
            $args['--test'] = true;
        }

        $this->runArtisan('usim:extend', $args);

        return [
            'created' => true,
            'kind' => 'extend',
            'files' => [],
            'message' => "Feature extension '{$target}' generated.",
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{created: true, kind: string, files: list<string>, message: string}
     */
    private function createScreen(string $name, array $params): array
    {
        $type = is_string($params['type'] ?? null) && trim($params['type']) !== '' ? strtolower(trim($params['type'])) : 'basic';
        $visibility = is_string($params['visibility'] ?? null) && trim($params['visibility']) !== '' ? strtolower(trim($params['visibility'])) : 'public';

        /** @var array<string, mixed> $args */
        $args = [
            'name' => $name,
            '--yaml' => true,
            '--discover' => true,
            '--type' => $type,
            '--visibility' => $visibility,
        ];
        if (! empty($params['request'])) {
            $args['--request'] = true;
        }
        if ($params['i18n'] ?? true) {
            $args['--i18n'] = true;
        }
        if (! empty($params['force'])) {
            $args['--force'] = true;
        }

        $this->runArtisan('usim:screen', $args);

        return [
            'created' => true,
            'kind' => 'screen',
            'files' => [],
            'message' => "Screen '{$name}' created.",
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{created: true, kind: string, files: list<string>, message: string}
     */
    private function createCrud(string $name, array $params): array
    {
        /** @var array<string, mixed> $args */
        $args = [
            'name' => $name,
            '--discover' => true,
            '--no-test' => true,
        ];

        $model = is_string($params['model'] ?? null) ? trim($params['model']) : '';
        $driver = is_string($params['driver'] ?? null) ? strtolower(trim($params['driver'])) : '';
        $domain = is_string($params['domain'] ?? null) ? trim($params['domain']) : '';
        $fields = is_string($params['fields'] ?? null) ? trim($params['fields']) : '';
        $listMode = is_string($params['list'] ?? null) && trim($params['list']) !== '' ? strtolower(trim($params['list'])) : 'panel';

        $args['--list'] = $listMode;

        if ($domain !== '') {
            $args['--domain'] = $domain;
        }

        if ($model !== '') {
            $args['--model'] = $model;
            if ($fields !== '') {
                $args['--fields'] = $fields;
            }
        } else {
            $args['--with-stack'] = in_array($driver, ['eloquent', 'json', 'session', 'memory'], true) ? $driver : 'eloquent';
            $args['--fields'] = $fields !== '' ? $fields : 'name:string,description:text?,active:bool';
        }

        if (! empty($params['force'])) {
            $args['--force'] = true;
        }

        $this->runArtisan('usim:crud', $args);

        return [
            'created' => true,
            'kind' => 'crud',
            'files' => [],
            'message' => "CRUD '{$name}' created.",
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{created: true, kind: string, files: list<string>, message: string}
     */
    private function createDto(string $name, array $params): array
    {
        /** @var array<string, mixed> $args */
        $args = ['name' => $name];
        $fields = is_string($params['fields'] ?? null) ? trim($params['fields']) : '';
        $model = is_string($params['model'] ?? null) ? trim($params['model']) : '';

        if ($model !== '') {
            $args['--model'] = $model;
        }
        $args['--fields'] = $fields !== '' ? $fields : 'id:int,name:string';

        if (! empty($params['force'])) {
            $args['--force'] = true;
        }

        $this->runArtisan('usim:dto', $args);

        return [
            'created' => true,
            'kind' => 'dto',
            'files' => [],
            'message' => "DTO '{$name}' created.",
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{created: true, kind: string, files: list<string>, message: string}
     */
    private function createEnum(string $name, array $params): array
    {
        $backingType = EnumScaffoldRenderer::normalizeBackingType($params['backing_type'] ?? $params['type'] ?? 'string');
        $cases = EnumScaffoldRenderer::parseCases($params['cases'] ?? null, $backingType);

        if ($this->appDir !== null) {
            $segments = explode('/', $name);
            $className = array_pop($segments);
            $baseAppDir = rtrim($this->appDir, '/\\');
            $subDir = $segments !== [] ? implode('/', $segments).'/' : '';
            $namespace = 'App\\Enums'.($segments !== [] ? '\\'.implode('\\', $segments) : '');
            $filePath = "{$baseAppDir}/Enums/{$subDir}{$className}.php";

            if ($this->filesystem->exists($filePath) && empty($params['force'])) {
                throw new InvalidArgumentException("Enum '{$className}' already exists at {$filePath}.");
            }

            $stubPath = dirname(__DIR__, 3).'/stubs/scaffolding/enum.php.stub';
            $replacements = EnumScaffoldRenderer::buildStubReplacements(
                namespace: $namespace,
                enumName: $className,
                backingType: $backingType,
                cases: $cases,
            );
            $code = StubTemplateRenderer::render($this->filesystem->get($stubPath), $replacements);

            $this->filesystem->ensureDirectoryExists(dirname($filePath));
            $this->filesystem->put($filePath, $code);

            return [
                'created' => true,
                'kind' => 'enum',
                'files' => [$filePath],
                'message' => "Enum '{$className}' created.",
            ];
        }

        /** @var array<string, mixed> $args */
        $args = [
            'name' => $name,
            '--type' => $backingType,
            '--cases' => EnumScaffoldRenderer::formatCasesOption($cases),
        ];
        if (! empty($params['force'])) {
            $args['--force'] = true;
        }

        $this->runArtisan('usim:enum', $args);

        return [
            'created' => true,
            'kind' => 'enum',
            'files' => [],
            'message' => "Enum '{$name}' created.",
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{created: true, kind: string, files: list<string>, message: string}
     */
    private function createRequest(string $name, array $params): array
    {
        /** @var array<string, mixed> $args */
        $args = ['name' => $name];
        if (! empty($params['i18n'])) {
            $args['--i18n'] = true;
        }
        if (! empty($params['force'])) {
            $args['--force'] = true;
        }

        $this->runArtisan('usim:request', $args);

        return [
            'created' => true,
            'kind' => 'request',
            'files' => [],
            'message' => "UIRequest '{$name}' created.",
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{created: true, kind: string, files: list<string>, message: string}
     */
    private function createService(string $name, array $params): array
    {
        $segments = explode('/', $name);
        $className = array_pop($segments);
        if (! str_ends_with($className, 'Service')) {
            $className .= 'Service';
        }

        $baseAppDir = rtrim($this->appDir ?? app_path(), '/\\');
        $subDir = $segments !== [] ? implode('/', $segments).'/' : '';
        $namespace = 'App\\Services'.($segments !== [] ? '\\'.implode('\\', $segments) : '');
        $filePath = "{$baseAppDir}/Services/{$subDir}{$className}.php";

        if ($this->filesystem->exists($filePath) && empty($params['force'])) {
            throw new InvalidArgumentException("Service '{$className}' already exists at {$filePath}.");
        }

        $code = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

class {$className}
{
    public function handle(): void
    {
        // TODO: Implement service logic
    }
}

PHP;

        $this->filesystem->ensureDirectoryExists(dirname($filePath));
        $this->filesystem->put($filePath, $code);

        return [
            'created' => true,
            'kind' => 'service',
            'files' => [$filePath],
            'message' => "Service '{$className}' created.",
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{created: true, kind: string, files: list<string>, message: string}
     */
    private function createRepository(string $name, array $params): array
    {
        $segments = explode('/', $name);
        $rawBase = array_pop($segments);
        $baseEntity = Str::replaceLast('Repository', '', $rawBase);
        if ($baseEntity === '') {
            $baseEntity = $rawBase;
        }

        $driver = is_string($params['driver'] ?? null) ? strtolower(trim($params['driver'])) : 'eloquent';
        if (! in_array($driver, ['eloquent', 'file', 'session', 'memory'], true)) {
            $driver = 'eloquent';
        }
        $connection = is_string($params['connection'] ?? null) ? trim($params['connection']) : '';

        $prefix = match ($driver) {
            'eloquent' => 'Eloquent',
            'file' => 'PhpFile',
            'session' => 'Session',
            'memory' => 'InMemory',
        };

        $interfaceName = "{$baseEntity}RepositoryInterface";
        $repoClass = str_ends_with($rawBase, 'Repository') ? $rawBase : "{$prefix}{$baseEntity}Repository";

        $baseAppDir = rtrim($this->appDir ?? app_path(), '/\\');
        $subDir = $segments !== [] ? implode('/', $segments).'/' : '';
        $subNs = $segments !== [] ? '\\'.implode('\\', $segments) : '';

        $interfacePath = "{$baseAppDir}/Contracts/Repositories/{$subDir}{$interfaceName}.php";
        $repoPath = "{$baseAppDir}/Repositories/{$subDir}{$repoClass}.php";

        if (($this->filesystem->exists($interfacePath) || $this->filesystem->exists($repoPath)) && empty($params['force'])) {
            throw new InvalidArgumentException("Repository '{$repoClass}' or its interface already exists.");
        }

        $interfaceCode = <<<PHP
<?php

declare(strict_types=1);

namespace App\Contracts\Repositories{$subNs};

interface {$interfaceName}
{
    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array;
}

PHP;

        $body = $this->buildRepositoryBody($driver, $connection);
        $imports = "use App\\Contracts\\Repositories{$subNs}\\{$interfaceName};";
        if ($driver === 'eloquent') {
            $imports .= "\nuse Illuminate\\Support\\Facades\\DB;";
        }

        $repoCode = <<<PHP
<?php

declare(strict_types=1);

namespace App\Repositories{$subNs};

{$imports}

class {$repoClass} implements {$interfaceName}
{
{$body}
}

PHP;

        $this->filesystem->ensureDirectoryExists(dirname($interfacePath));
        $this->filesystem->ensureDirectoryExists(dirname($repoPath));
        $this->filesystem->put($interfacePath, $interfaceCode);
        $this->filesystem->put($repoPath, $repoCode);

        return [
            'created' => true,
            'kind' => 'repository',
            'files' => [$interfacePath, $repoPath],
            'message' => "Repository '{$repoClass}' ({$driver}) created.",
        ];
    }

    private function buildRepositoryBody(string $driver, string $connection): string
    {
        if ($driver === 'eloquent') {
            $connExpr = $connection !== '' && $connection !== 'default'
                ? "DB::connection('{$connection}')"
                : 'DB::table(\'items\')';
            $todoLine = $connection !== '' && $connection !== 'default'
                ? "        \$rows = {$connExpr}->table('items')->get()->all();"
                : "        \$rows = {$connExpr}->get()->all();";

            return <<<PHP
    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
{$todoLine}

        return array_map(static fn (mixed \$row): array => (array) \$row, \$rows);
    }
PHP;
        }

        if ($driver === 'session') {
            return <<<'PHP'
    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        /** @var list<array<string, mixed>> $items */
        $items = session()->get('usim_items', []);

        return $items;
    }
PHP;
        }

        if ($driver === 'file') {
            return <<<'PHP'
    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $path = storage_path('app/usim_items.json');
        if (! is_file($path)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? array_values($decoded) : [];
    }
PHP;
        }

        return <<<'PHP'
    /** @var list<array<string, mixed>> */
    private array $items = [];

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->items;
    }
PHP;
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function runArtisan(string $command, array $args): void
    {
        $exitCode = Artisan::call($command, $args);
        $output = trim(Artisan::output());
        if ($exitCode !== 0) {
            throw new InvalidArgumentException($output !== '' ? $output : "Command '{$command}' failed.");
        }
    }
}
