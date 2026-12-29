<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Extend;

use Idei\Usim\Console\Commands\Support\Fields\FieldPatchOutcome;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Generates clean inheritance-based overrides in `app/` for vendor-first USIM screens
 * (e.g. `auth:register`, `auth:profile`, `auth:login`, `auth`, or `screen:Auth/Register`),
 * copying the `.layout.yaml` for visual editing and optionally subclassing the linked
 * `UIRequest` and domain service without duplicating framework boilerplate.
 */
final class VendorScreenExtendGenerator
{
    /**
     * @var array<string, array{
     *     relative: string,
     *     label: string,
     *     description: string,
     *     request?: string,
     *     request_parent?: class-string,
     *     service?: string,
     *     service_parent?: class-string,
     *     service_interface?: class-string
     * }>
     */
    public const AUTH_TARGETS = [
        'auth:login' => [
            'relative' => 'Auth/Login',
            'label' => 'Auth Login',
            'description' => 'Override Login screen, layout YAML, LoginRequest & optional LoginService.',
            'request' => 'Auth/LoginRequest',
            'request_parent' => \Idei\Usim\Http\Requests\Auth\LoginRequest::class,
            'service' => 'Auth/LoginService',
            'service_parent' => \Idei\Usim\Services\Auth\LoginService::class,
            'service_interface' => \Idei\Usim\Contracts\LoginActionInterface::class,
        ],
        'auth:register' => [
            'relative' => 'Auth/Register',
            'label' => 'Auth Register',
            'description' => 'Override Register screen, layout YAML, RegisterRequest & optional RegisterService.',
            'request' => 'Auth/RegisterRequest',
            'request_parent' => \Idei\Usim\Http\Requests\Auth\RegisterRequest::class,
            'service' => 'Auth/RegisterService',
            'service_parent' => \Idei\Usim\Services\Auth\RegisterService::class,
            'service_interface' => \Idei\Usim\Contracts\RegisterActionInterface::class,
        ],
        'auth:profile' => [
            'relative' => 'Auth/Profile',
            'label' => 'Auth Profile',
            'description' => 'Override Profile screen, layout YAML, UpdateProfileRequest & optional ProfileUpdateAction.',
            'request' => 'Auth/UpdateProfileRequest',
            'request_parent' => \Idei\Usim\Http\Requests\Auth\UpdateProfileRequest::class,
            'service' => 'Auth/ProfileUpdateAction',
            'service_parent' => \Idei\Usim\Services\Auth\ProfileUpdateAction::class,
            'service_interface' => \Idei\Usim\Contracts\UpdateProfileActionInterface::class,
        ],
        'auth:forgot-password' => [
            'relative' => 'Auth/ForgotPassword',
            'label' => 'Auth Forgot Password',
            'description' => 'Override ForgotPassword screen, layout YAML, ForgotPasswordRequest & optional PasswordResetAction.',
            'request' => 'Auth/ForgotPasswordRequest',
            'request_parent' => \Idei\Usim\Http\Requests\Auth\ForgotPasswordRequest::class,
            'service' => 'Auth/PasswordResetAction',
            'service_parent' => \Idei\Usim\Services\Auth\PasswordResetAction::class,
            'service_interface' => \Idei\Usim\Contracts\PasswordResetActionInterface::class,
        ],
        'auth:reset-password' => [
            'relative' => 'Auth/ResetPassword',
            'label' => 'Auth Reset Password',
            'description' => 'Override ResetPassword screen, layout YAML, ResetPasswordRequest & optional PasswordResetAction.',
            'request' => 'Auth/ResetPasswordRequest',
            'request_parent' => \Idei\Usim\Http\Requests\Auth\ResetPasswordRequest::class,
            'service' => 'Auth/PasswordResetAction',
            'service_parent' => \Idei\Usim\Services\Auth\PasswordResetAction::class,
            'service_interface' => \Idei\Usim\Contracts\PasswordResetActionInterface::class,
        ],
        'auth:change-email' => [
            'relative' => 'Auth/ChangeEmailDialog',
            'label' => 'Auth Change Email Dialog',
            'description' => 'Override ChangeEmailDialog modal screen, layout YAML & ChangeEmailRequest.',
            'request' => 'Auth/ChangeEmailRequest',
            'request_parent' => \Idei\Usim\Http\Requests\Auth\ChangeEmailRequest::class,
        ],
        'auth:change-password' => [
            'relative' => 'Auth/ChangePasswordDialog',
            'label' => 'Auth Change Password Dialog',
            'description' => 'Override ChangePasswordDialog modal screen, layout YAML & ChangePasswordRequest.',
            'request' => 'Auth/ChangePasswordRequest',
            'request_parent' => \Idei\Usim\Http\Requests\Auth\ChangePasswordRequest::class,
        ],
        'auth:legal-terms' => [
            'relative' => 'Auth/LegalTerms',
            'label' => 'Auth Legal Terms',
            'description' => 'Override LegalTerms screen in app/UI/Screens/Auth/LegalTerms.php.',
        ],
        'auth:registered' => [
            'relative' => 'Registered',
            'label' => 'Auth Registered (Waiting Screen)',
            'description' => 'Override Registered waiting screen and registered.layout.yaml in app/UI/Screens/Registered.php.',
        ],
        'auth:personal-devices' => [
            'relative' => 'Auth/PersonalDevicesDialog',
            'label' => 'Auth Personal Devices Dialog',
            'description' => 'Override PersonalDevicesDialog modal screen and layout YAML for self-paired personal devices.',
        ],
    ];

    /**
     * @var array<string, array{
     *     relative: string,
     *     label: string,
     *     description: string,
     *     request?: string,
     *     request_parent?: class-string,
     *     service?: string,
     *     service_parent?: class-string,
     *     service_interface?: class-string
     * }>
     */
    public const ADMIN_TARGETS = [
        'admin:users-manager' => [
            'relative' => 'Admin/UsersManager',
            'label' => 'Admin Users Manager',
            'description' => 'Override UsersManager screen and users-manager.layout.yaml in app/UI/Screens/Admin/UsersManager.php.',
        ],
    ];

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly UsimConfig $config,
    ) {}

    public static function supportsTarget(string $target): bool
    {
        $normalized = strtolower(trim($target));

        return $normalized === 'auth'
            || array_key_exists($normalized, self::AUTH_TARGETS)
            || array_key_exists($normalized, self::ADMIN_TARGETS)
            || str_starts_with($normalized, 'screen:');
    }

    /**
     * @return list<FieldPatchOutcome>
     */
    public function plan(string $target, bool $withService = false, bool $force = false): array
    {
        $specs = $this->resolveTargetSpecs($target);
        $outcomes = [];
        $seenPaths = [];

        foreach ($specs as $spec) {
            foreach ($this->planSingle($spec, $withService, $force) as $outcome) {
                if (isset($seenPaths[$outcome->path])) {
                    continue;
                }
                $seenPaths[$outcome->path] = true;
                $outcomes[] = $outcome;
            }
        }

        return $outcomes;
    }

    /**
     * @return list<array{
     *     relative: string,
     *     label: string,
     *     description: string,
     *     request?: string,
     *     request_parent?: class-string,
     *     service?: string,
     *     service_parent?: class-string,
     *     service_interface?: class-string
     * }>
     */
    private function resolveTargetSpecs(string $target): array
    {
        $normalized = strtolower(trim($target));

        if ($normalized === 'auth') {
            return array_values(self::AUTH_TARGETS);
        }

        if (isset(self::AUTH_TARGETS[$normalized])) {
            return [self::AUTH_TARGETS[$normalized]];
        }

        if (isset(self::ADMIN_TARGETS[$normalized])) {
            return [self::ADMIN_TARGETS[$normalized]];
        }

        if (str_starts_with($normalized, 'screen:')) {
            $rawRel = trim(substr(trim($target), 7), '/\\');
            $rawRel = str_replace('\\', '/', $rawRel);
            if ($rawRel === '') {
                throw new InvalidArgumentException('Missing vendor screen path after `screen:` (e.g. `screen:Auth/Register`).');
            }

            // Strip optional leading `vendor/` prefix from Layout Studio IDs
            if (str_starts_with(strtolower($rawRel), 'vendor/')) {
                $rawRel = substr($rawRel, 7);
            }

            // Match known Auth/Admin target for richer UIRequest / Service metadata
            foreach (array_merge(self::AUTH_TARGETS, self::ADMIN_TARGETS) as $known) {
                if (strcasecmp($known['relative'], $rawRel) === 0) {
                    return [$known];
                }
            }

            $segments = array_map(
                static fn (string $s): string => Str::studly(str_replace('-', '_', $s)),
                array_values(array_filter(explode('/', $rawRel)))
            );
            $relative = implode('/', $segments);

            $vendorClass = 'Idei\\Usim\\Screens\\'.str_replace('/', '\\', $relative);
            if (! class_exists($vendorClass)) {
                throw new InvalidArgumentException("Vendor screen '{$vendorClass}' was not found.");
            }

            return [[
                'relative' => $relative,
                'label' => $relative,
                'description' => "Override {$relative} screen from vendor/idei/usim.",
            ]];
        }

        throw new InvalidArgumentException("Unsupported vendor extend target '{$target}'.");
    }

    /**
     * @param  array{
     *     relative: string,
     *     label: string,
     *     description: string,
     *     request?: string,
     *     request_parent?: class-string,
     *     service?: string,
     *     service_parent?: class-string,
     *     service_interface?: class-string
     * }  $spec
     * @return list<FieldPatchOutcome>
     */
    private function planSingle(array $spec, bool $withService, bool $force): array
    {
        $outcomes = [];
        $relative = $spec['relative'];
        $parts = explode('/', $relative);
        $className = array_pop($parts);
        $subDir = implode('/', $parts);
        $subNs = $subDir !== '' ? '\\'.str_replace('/', '\\', $subDir) : '';

        $appScreensNs = trim($this->config->screensNamespace, '\\');
        $appScreensPath = rtrim($this->config->screensPath, '/\\');
        $vendorScreensRoot = dirname(__DIR__, 4).'/Screens';

        $vendorFqcn = 'Idei\\Usim\\Screens\\'.str_replace('/', '\\', $relative);
        $appFqcn = $appScreensNs.$subNs.'\\'.$className;
        $screenPath = $appScreensPath.'/'.($subDir !== '' ? $subDir.'/' : '').$className.'.php';

        $outcomes[] = $this->buildScreenOverride(
            screenPath: $screenPath,
            namespace: $appScreensNs.$subNs,
            className: $className,
            vendorFqcn: $vendorFqcn,
            appFqcn: $appFqcn,
            force: $force,
        );

        $kebabBase = Str::kebab($className);
        $vendorYamlPath = $vendorScreensRoot.'/'.($subDir !== '' ? $subDir.'/' : '').$kebabBase.'.layout.yaml';
        if ($this->filesystem->exists($vendorYamlPath)) {
            $appYamlPath = $appScreensPath.'/'.($subDir !== '' ? $subDir.'/' : '').$kebabBase.'.layout.yaml';
            $outcomes[] = $this->buildLayoutCopy($vendorYamlPath, $appYamlPath, $kebabBase.'.layout.yaml', $force);
        }

        if (isset($spec['request'], $spec['request_parent'])) {
            $outcomes[] = $this->buildRequestOverride($spec['request'], $spec['request_parent'], $force);
        }

        if ($withService && isset($spec['service'], $spec['service_parent'])) {
            $outcomes[] = $this->buildServiceOverride($spec['service'], $spec['service_parent'], $force);
        }

        return $outcomes;
    }

    private function buildScreenOverride(
        string $screenPath,
        string $namespace,
        string $className,
        string $vendorFqcn,
        string $appFqcn,
        bool $force,
    ): FieldPatchOutcome {
        if ($this->filesystem->exists($screenPath) && ! $force) {
            return new FieldPatchOutcome(
                label: 'Screen PHP',
                path: $screenPath,
                status: 'skipped',
                summary: "{$appFqcn} already exists (use --force to overwrite).",
            );
        }

        $alias = 'Base'.$className;
        $content = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use {$vendorFqcn} as {$alias};

/**
 * Application override for {$vendorFqcn}.
 *
 * Inherited properties, validation, and handlers continue to run from vendor.
 * Add custom properties, override hooks, or edit the sibling .layout.yaml via
 * USIM Layout Studio (`php artisan usim:design`) or `usim:field`.
 */
class {$className} extends {$alias}
{
}
PHP;

        return new FieldPatchOutcome(
            label: 'Screen PHP',
            path: $screenPath,
            status: $this->filesystem->exists($screenPath) ? 'patched' : 'created',
            summary: "{$appFqcn} extends {$vendorFqcn}",
            newContent: $content."\n",
        );
    }

    private function buildLayoutCopy(string $vendorYamlPath, string $appYamlPath, string $label, bool $force): FieldPatchOutcome
    {
        if ($this->filesystem->exists($appYamlPath) && ! $force) {
            return new FieldPatchOutcome(
                label: 'Layout YAML',
                path: $appYamlPath,
                status: 'skipped',
                summary: "{$label} already exists (use --force to overwrite).",
            );
        }

        return new FieldPatchOutcome(
            label: 'Layout YAML',
            path: $appYamlPath,
            status: $this->filesystem->exists($appYamlPath) ? 'patched' : 'created',
            summary: "Copied {$label} for app customization",
            newContent: $this->filesystem->get($vendorYamlPath),
        );
    }

    /**
     * @param  class-string  $parentFqcn
     */
    private function buildRequestOverride(string $relative, string $parentFqcn, bool $force): FieldPatchOutcome
    {
        $parts = explode('/', $relative);
        $className = array_pop($parts);
        $subDir = implode('/', $parts);
        $subNs = $subDir !== '' ? '\\'.str_replace('/', '\\', $subDir) : '';

        $requestsNs = 'App\\UI\\Requests';
        $configuredNs = config('usim.requests_namespace');
        if (is_string($configuredNs) && trim($configuredNs, '\\') !== '') {
            $requestsNs = trim($configuredNs, '\\');
        }

        $basePath = app_path('UI/Requests');
        $targetPath = $basePath.'/'.($subDir !== '' ? $subDir.'/' : '').$className.'.php';
        $namespace = $requestsNs.$subNs;
        $appFqcn = $namespace.'\\'.$className;

        if ($this->filesystem->exists($targetPath) && ! $force) {
            return new FieldPatchOutcome(
                label: 'UIRequest',
                path: $targetPath,
                status: 'skipped',
                summary: "{$appFqcn} already exists (use --force to overwrite).",
            );
        }

        $alias = 'Base'.$className;
        $content = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use {$parentFqcn} as {$alias};

/**
 * Application override for {$parentFqcn}.
 *
 * Automatically injected into the vendor Screen handler by UsimServiceProvider.
 * Extend `map()`, `rules()`, or `attributes()` while preserving `parent::` entries.
 */
class {$className} extends {$alias}
{
    /**
     * @return array<string, string>
     */
    public function map(): array
    {
        return array_merge(parent::map(), [
            // 'custom_field' => 'input_custom_field',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            // 'custom_field' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            // 'custom_field' => 'Custom field',
        ]);
    }
}
PHP;

        return new FieldPatchOutcome(
            label: 'UIRequest',
            path: $targetPath,
            status: $this->filesystem->exists($targetPath) ? 'patched' : 'created',
            summary: "{$appFqcn} extends {$parentFqcn}",
            newContent: $content."\n",
        );
    }

    /**
     * @param  class-string  $parentFqcn
     */
    private function buildServiceOverride(string $relative, string $parentFqcn, bool $force): FieldPatchOutcome
    {
        $parts = explode('/', $relative);
        $className = array_pop($parts);
        $subDir = implode('/', $parts);
        $subNs = $subDir !== '' ? '\\'.str_replace('/', '\\', $subDir) : '';

        $targetPath = app_path('Services/'.($subDir !== '' ? $subDir.'/' : '').$className.'.php');
        $namespace = 'App\\Services'.$subNs;
        $appFqcn = $namespace.'\\'.$className;

        if ($this->filesystem->exists($targetPath) && ! $force) {
            return new FieldPatchOutcome(
                label: 'Service',
                path: $targetPath,
                status: 'skipped',
                summary: "{$appFqcn} already exists (use --force to overwrite).",
            );
        }

        $alias = 'Base'.$className;
        $content = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use {$parentFqcn} as {$alias};

/**
 * Application override for {$parentFqcn}.
 *
 * Automatically bound by UsimServiceProvider when present.
 */
class {$className} extends {$alias}
{
}
PHP;

        return new FieldPatchOutcome(
            label: 'Service',
            path: $targetPath,
            status: $this->filesystem->exists($targetPath) ? 'patched' : 'created',
            summary: "{$appFqcn} extends {$parentFqcn}",
            newContent: $content."\n",
        );
    }
}
