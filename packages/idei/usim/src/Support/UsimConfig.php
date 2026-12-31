<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

use App\Models\Device;
use App\Models\User;
use Idei\Usim\Screen;
use Idei\Usim\Support\Config\ConfigReader;
use Idei\Usim\Support\Config\DeviceConfig;
use Idei\Usim\Support\Config\DevicesPolicyConfig;
use Idei\Usim\Support\Config\I18nConfig;
use Idei\Usim\Support\Config\IdentityConfig;
use Idei\Usim\Support\Config\LanguageConfig;
use Idei\Usim\Support\Config\NavigationConfig;
use Idei\Usim\Support\Config\PermissionConfig;
use Idei\Usim\Support\Config\RoleConfig;
use Idei\Usim\Support\Config\UnitConfig;
use Idei\Usim\Support\Config\UnitsPolicyConfig;
use Idei\Usim\Support\Config\UserConfig;
use Illuminate\Support\Str;

final class UsimConfig
{
    /** @var list<string> */
    public const array DEFAULT_RESET_BUTTON_ENVIRONMENTS = ['local', 'development', 'staging', 'testing'];

    // Escalares Base
    public private(set) string $appName;

    public private(set) string $apiUrl;

    public private(set) string $frontStoreKey;

    public private(set) string $screensNamespace;

    public private(set) string $screensPath;

    public private(set) string $requestsNamespace;

    public private(set) string $requestsPath;

    public private(set) string $dtosNamespace;

    public private(set) string $dtosPath;

    public private(set) string $enumsNamespace;

    public private(set) string $enumsPath;

    public private(set) string $uploadDisk;

    public private(set) bool $headlessMode;

    public private(set) bool $devicesEnabled = true;

    public private(set) bool $invitationsEnabled = true;

    public private(set) string $defaultRegisteringRole;

    public private(set) string $defaultLayout;

    public private(set) ?string $guestLayout = null;

    public private(set) string $defaultMenuScreen;

    public private(set) ?string $defaultSidebarMenuScreen = null;

    public private(set) ?string $defaultStatusBarScreen = null;

    public private(set) int $uiCacheTtl;

    public private(set) bool $resetButtonEnabled = true;

    /** @var list<string> */
    public private(set) array $resetButtonEnvironments = self::DEFAULT_RESET_BUTTON_ENVIRONMENTS;

    /** @var array<string, string> */
    public private(set) array $models = [];

    // Colecciones DTO
    /** @var array<string, RoleConfig> */
    public private(set) array $roles = [];

    /** @var array<string, UserConfig> */
    public private(set) array $users = [];

    public private(set) ?UserConfig $rootUser = null;

    /** @var array<string, DeviceConfig> */
    public private(set) array $devices = [];

    /** @var array<string, UnitConfig> */
    public private(set) array $units = [];

    /** @var array<string, PermissionConfig> */
    public private(set) array $permissions = [];

    public private(set) IdentityConfig $identity;

    public private(set) UnitsPolicyConfig $unitsPolicy;

    public private(set) I18nConfig $i18n;

    public private(set) NavigationConfig $navigation;

    /** @var array<string, mixed> */
    private array $memoizationCache = [];

    public function __construct()
    {
        $config = ConfigReader::fromMixed(config('usim'));

        $this->loadBaseScalars($config);
        $this->models = $this->parseModels($config->section('models'));
        $this->identity = IdentityConfig::fromArray($config->array('identity'));
        $rawUnits = $config->raw('units');
        $this->unitsPolicy = self::parseUnitsPolicy($rawUnits);
        $this->units = $this->unitsPolicy->enabled
            ? ConfigReader::mapEntries($config->section('units')->array('structure'), UnitConfig::fromArray(...))
            : [];
        $this->permissions = ConfigReader::mapEntries($config->array('permissions'), PermissionConfig::fromArray(...));
        $this->i18n = I18nConfig::fromArray($config->array('i18n'));
        $this->navigation = NavigationConfig::fromArray($config->array('navigation'));
        $this->roles = ConfigReader::mapEntries($config->array('roles'), RoleConfig::fromArray(...));
        $this->loadUsers($config->array('users'));
        $this->devices = ConfigReader::mapEntries($config->array('devices'), DeviceConfig::fromArray(...));
    }

    /**
     * Resolve live `usim.identity` policy (Octane- and test-mutation-safe).
     */
    public static function identity(): IdentityConfig
    {
        $raw = config('usim.identity');

        return IdentityConfig::fromArray(\is_array($raw) ? $raw : []);
    }

    /**
     * Resolve live `usim.units` policy (Octane- and test-mutation-safe).
     */
    public static function unitsPolicy(): UnitsPolicyConfig
    {
        return self::parseUnitsPolicy(config('usim.units'));
    }

    /**
     * Whether hardware devices / IoT management and pairing screens are enabled.
     */
    public static function devicesEnabled(): bool
    {
        return (bool) config('usim.devices_enabled', true);
    }

    /**
     * Resolve live `usim.devices_policy` configuration (Octane- and test-mutation-safe).
     */
    public static function devicesPolicy(): DevicesPolicyConfig
    {
        $raw = config('usim.devices_policy');

        return DevicesPolicyConfig::fromConfig(
            devicesEnabled: self::devicesEnabled(),
            policyData: \is_array($raw) ? $raw : [],
        );
    }

    /**
     * Whether language & translation administration screens (`LanguagesManager`, `TranslateManager`) are enabled.
     */
    public static function i18nManagementEnabled(): bool
    {
        return (bool) config('usim.i18n.management_enabled', true);
    }

    /**
     * Whether single-use user registration invitations are enabled (`+ Invite` in UsersManager
     * and invitation-code redemption in Register).
     */
    public static function invitationsEnabled(): bool
    {
        return (bool) config('usim.invitations.enabled', true);
    }

    /**
     * Whether USIM transactional mailables (OTP codes, security notices) should be queued.
     */
    public static function mailQueueEnabled(): bool
    {
        return (bool) config('usim.mail.queue', false);
    }

    /**
     * Optional queue name for queued USIM transactional mailables & notifications (defaults to 'emails').
     */
    public static function mailQueueName(): ?string
    {
        $raw = config('usim.mail.queue_name', 'emails');

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : null;
    }

    /**
     * Optional queue connection override for queued USIM transactional mailables & notifications.
     */
    public static function mailQueueConnection(): ?string
    {
        $raw = config('usim.mail.connection');

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : null;
    }

    /**
     * Whether affected users receive real-time UI notifications when their roles or permissions change.
     */
    public static function notifyPermissionsChangedRealtime(): bool
    {
        return (bool) config('usim.notifications.permissions_changed.realtime', true);
    }

    /**
     * Whether affected users receive email notifications when their roles or permissions change.
     */
    public static function notifyPermissionsChangedEmail(): bool
    {
        return (bool) config('usim.notifications.permissions_changed.email', true);
    }

    private static function parseUnitsPolicy(mixed $raw): UnitsPolicyConfig
    {
        if ($raw === false || $raw === null) {
            return UnitsPolicyConfig::disabled();
        }

        return UnitsPolicyConfig::fromArray(\is_array($raw) ? $raw : []);
    }

    private function loadBaseScalars(ConfigReader $config): void
    {
        $defaultApiUrl = ConfigReader::stringValue(config('app.url', 'http://localhost'), 'http://localhost');

        $this->appName = $config->string('app_name', 'USIM Framework');
        $this->apiUrl = $config->string('api_url', $defaultApiUrl);
        $this->frontStoreKey = $config->string('front_store_key', 'usim');
        $this->screensNamespace = $config->string('screens_namespace', 'App\\UI\\Screens');
        $this->screensPath = $config->string('screens_path', app_path('UI/Screens'));
        $this->requestsNamespace = $config->string('requests_namespace', 'App\\UI\\Requests');
        $this->requestsPath = $config->string('requests_path', app_path('UI/Requests'));
        $this->dtosNamespace = $config->string('dtos_namespace', 'App\\DTOs');
        $this->dtosPath = $config->string('dtos_path', app_path('DTOs'));
        $this->enumsNamespace = $config->string('enums_namespace', 'App\\Enums');
        $this->enumsPath = $config->string('enums_path', app_path('Enums'));
        $this->uploadDisk = $config->string('upload_disk', 'local');
        $this->headlessMode = $config->bool('headless_mode', false);
        $this->devicesEnabled = $config->bool('devices_enabled', true);
        $this->invitationsEnabled = $config->section('invitations')->bool('enabled', true);
        $this->defaultRegisteringRole = $config->string('default_registering_role', 'registered');
        $this->defaultLayout = $config->string('default_layout', 'App\\UI\\Layouts\\WorkbenchLayout');
        $this->guestLayout = $config->nonEmptyString('guest_layout');
        $this->defaultMenuScreen = $config->string('default_menu_screen', 'App\\UI\\Screens\\Menu');
        $this->defaultSidebarMenuScreen = $config->nonEmptyString('default_sidebar_menu_screen');
        $this->defaultStatusBarScreen = $config->nonEmptyString('default_status_bar_screen');
        $this->uiCacheTtl = $config->int('ui_cache_ttl', 7200);

        $resetButton = self::parseResetButtonConfig($config->raw('reset_button'));
        $this->resetButtonEnabled = $resetButton['enabled'];
        $this->resetButtonEnvironments = $resetButton['environments'];
    }

    /**
     * Determine whether the shell Reset button is enabled for this config instance and environment.
     */
    public function isResetButtonEnabled(?string $environment = null): bool
    {
        return self::evaluateResetButtonState(
            $this->resetButtonEnabled,
            $this->resetButtonEnvironments,
            $environment
        );
    }

    /**
     * Determine whether the shell Reset button should be shown using the live `config('usim.reset_button')`
     * and the current application environment.
     */
    public static function shouldShowResetButton(?string $environment = null): bool
    {
        $parsed = self::parseResetButtonConfig(config('usim.reset_button'));

        return self::evaluateResetButtonState(
            $parsed['enabled'],
            $parsed['environments'],
            $environment
        );
    }

    /**
     * @return array{enabled: bool, environments: list<string>}
     */
    private static function parseResetButtonConfig(mixed $raw): array
    {
        if (is_bool($raw)) {
            return [
                'enabled' => $raw,
                'environments' => self::DEFAULT_RESET_BUTTON_ENVIRONMENTS,
            ];
        }

        if (! is_array($raw)) {
            return [
                'enabled' => true,
                'environments' => self::DEFAULT_RESET_BUTTON_ENVIRONMENTS,
            ];
        }

        $enabled = true;
        if (array_key_exists('enabled', $raw)) {
            $parsedBool = filter_var($raw['enabled'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $enabled = $parsedBool ?? (bool) $raw['enabled'];
        }

        $environments = self::DEFAULT_RESET_BUTTON_ENVIRONMENTS;
        if (array_key_exists('environments', $raw)) {
            $rawEnvs = $raw['environments'];
            if (is_string($rawEnvs)) {
                $environments = array_values(array_filter(
                    array_map('trim', explode(',', $rawEnvs)),
                    static fn (string $env): bool => $env !== ''
                ));
            } elseif (is_array($rawEnvs)) {
                $environments = array_values(array_filter(
                    array_map(
                        static fn (mixed $env): string => is_string($env) ? trim($env) : '',
                        $rawEnvs
                    ),
                    static fn (string $env): bool => $env !== ''
                ));
            }
        }

        return [
            'enabled' => $enabled,
            'environments' => $environments,
        ];
    }

    /**
     * @param  list<string>  $environments
     */
    private static function evaluateResetButtonState(bool $enabled, array $environments, ?string $environment = null): bool
    {
        if (! $enabled || $environments === []) {
            return false;
        }

        if (in_array('*', $environments, true)) {
            return true;
        }

        $currentEnv = $environment ?? (string) app()->environment();

        return in_array($currentEnv, $environments, true);
    }

    /**
     * @return array<string, string>
     */
    private function parseModels(ConfigReader $models): array
    {
        return [
            'user' => $models->string('user', User::class),
            'device' => $models->string('device', Device::class),
        ];
    }

    /**
     * @param  array<mixed, mixed>  $rawUsers
     */
    private function loadUsers(array $rawUsers): void
    {
        $parsedUsers = ConfigReader::mapEntries($rawUsers, UserConfig::fromArray(...));

        if (isset($parsedUsers['root'])) {
            $this->rootUser = $parsedUsers['root'];
            unset($parsedUsers['root']);
        }

        $this->users = $parsedUsers;
    }

    /** @var array<int, string> */
    public array $roleNames {
        get {
            /** @var array<int, string> $cached */
            $cached = $this->memoizationCache['roleNames'] ??= array_keys($this->roles);

            return $cached;
        }
    }

    /** @var array<string, RoleConfig> */
    public array $deviceRoles {
        get {
            /** @var array<string, RoleConfig> $cached */
            $cached = $this->memoizationCache['deviceRoles'] ??= array_filter(
                $this->roles,
                fn (RoleConfig $role) => $role->guardName === 'device'
            );

            return $cached;
        }
    }

    /** @var array<int, string> */
    public array $activeLanguageCodes {
        get {
            /** @var array<int, string> $cached */
            $cached = $this->memoizationCache['activeLanguageCodes'] ??= array_values(array_unique(array_filter(
                array_map(
                    static fn (LanguageConfig $lang): string => $lang->active ? trim($lang->code) : '',
                    $this->i18n->languages
                ),
                static fn (string $code): bool => $code !== ''
            )));

            return $cached;
        }
    }

    /**
     * Resolve a screen class from a route slug (e.g. 'admin/users-manager' -> 'App\UI\Screens\Admin\UsersManager').
     *
     * @return class-string<Screen>|null
     */
    public function resolveScreenClass(string $screenRoute): ?string
    {
        return ScreenRootRegistry::resolveScreenClass($screenRoute, $this);
    }

    /**
     * Resolve a route slug from a screen class.
     */
    public function resolveScreenSlug(string $screenClass): string
    {
        if (class_exists($screenClass) && method_exists($screenClass, 'getRoutePath')) {
            return ltrim($screenClass::getRoutePath(), '/');
        }

        $relative = ScreenRootRegistry::extractRelativeClass($screenClass, $this->screensNamespace);
        if ($relative !== null && trim($relative, '\\') !== '') {
            $segments = explode('\\', trim($relative, '\\'));
            $urlSegments = array_map(fn ($s) => Str::kebab($s), $segments);

            return implode('/', $urlSegments);
        }

        return Str::kebab(class_basename($screenClass));
    }
}
