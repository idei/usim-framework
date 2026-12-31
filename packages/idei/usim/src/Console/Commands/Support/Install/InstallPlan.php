<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Install;

use Illuminate\Support\Str;

/**
 * Immutable, serializable installation blueprint produced by CLI flags, interactive
 * prompts, or a future web installer and consumed uniformly by config/env patchers.
 */
final readonly class InstallPlan
{
    public const UNIT_MODE_NONE = 'none';

    public const UNIT_MODE_INSTITUTIONAL = 'institutional';

    public const UNIT_MODE_COLLABORATIVE = 'collaborative';

    /**
     * @param  'none'|'institutional'|'collaborative'  $unitMode
     * @param  'invitation'|'direct'  $membershipPolicy
     * @param  array<string, array<string, mixed>>  $roles
     * @param  array<string, array<string, mixed>>  $permissions
     * @param  array<string, bool>  $extraFeatures
     */
    public function __construct(
        public string $unitMode,
        public bool $registrationApproval,
        public bool $devicesEnabled,
        public bool $i18nManagementEnabled,
        public bool $invitationsEnabled,
        public bool $usernameEnabled,
        public string $membershipPolicy = 'invitation',
        public array $roles = [],
        public array $permissions = [],
        public array $extraFeatures = [],
        public bool $deviceApiKeysEnabled = true,
        public bool $personalDevicesEnabled = true,
    ) {}

    public function unitsEnabled(): bool
    {
        return $this->unitMode !== self::UNIT_MODE_NONE;
    }

    public function unitsPredefined(): bool
    {
        return $this->unitMode === self::UNIT_MODE_INSTITUTIONAL;
    }

    public function selfManagedUnitsEnabled(): bool
    {
        return $this->unitMode === self::UNIT_MODE_COLLABORATIVE;
    }

    public function registrationMode(): string
    {
        return $this->unitsEnabled() && $this->registrationApproval ? 'lobby' : 'direct';
    }

    public function defaultUnit(): string
    {
        return $this->unitsEnabled() ? 'general' : 'main';
    }

    public function standardUserRole(): string
    {
        return $this->unitMode === self::UNIT_MODE_NONE ? 'user' : 'member';
    }

    public function defaultRegisteringRole(): string
    {
        return $this->registrationApproval ? 'registered' : $this->standardUserRole();
    }

    public function defaultDirectRole(): string
    {
        return $this->standardUserRole();
    }

    /**
     * @return 'none'|'institutional'|'collaborative'
     */
    public static function normalizeUnitMode(mixed $raw, string $default = self::UNIT_MODE_INSTITUTIONAL): string
    {
        if (! is_string($raw)) {
            return in_array($default, [self::UNIT_MODE_NONE, self::UNIT_MODE_INSTITUTIONAL, self::UNIT_MODE_COLLABORATIVE], true)
                ? $default
                : self::UNIT_MODE_INSTITUTIONAL;
        }

        return match (strtolower(trim($raw))) {
            'none', 'single', 'single-unit', 'single_unit', 'no-groups', 'no_groups' => self::UNIT_MODE_NONE,
            'collaborative', 'collab' => self::UNIT_MODE_COLLABORATIVE,
            'institutional', 'predefined' => self::UNIT_MODE_INSTITUTIONAL,
            default => in_array($default, [self::UNIT_MODE_NONE, self::UNIT_MODE_INSTITUTIONAL, self::UNIT_MODE_COLLABORATIVE], true)
                ? $default
                : self::UNIT_MODE_INSTITUTIONAL,
        };
    }

    /**
     * @return 'invitation'|'direct'
     */
    public static function normalizeMembershipPolicy(mixed $raw): string
    {
        return is_string($raw) && strtolower(trim($raw)) === 'direct'
            ? 'direct'
            : 'invitation';
    }

    public static function defaultUsernameEnabled(string $unitMode, string $membershipPolicy): bool
    {
        return $unitMode === self::UNIT_MODE_COLLABORATIVE && $membershipPolicy === 'invitation';
    }

    public static function defaultRegistrationApproval(string $unitMode): bool
    {
        return $unitMode === self::UNIT_MODE_INSTITUTIONAL;
    }

    public static function defaultInvitationsEnabled(string $unitMode): bool
    {
        return $unitMode !== self::UNIT_MODE_NONE;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function unitStructure(): array
    {
        $main = [
            'parent' => null,
            'type' => 'system',
            'default_translations' => [
                'en' => ['display_name' => 'Initial', 'description' => 'Default system unit.'],
                'es' => ['display_name' => 'Inicial', 'description' => 'Unidad base del sistema.'],
            ],
        ];

        if (! $this->unitsEnabled()) {
            return ['main' => $main];
        }

        $structure = ['main' => $main];

        if ($this->registrationApproval) {
            $structure['lobby'] = [
                'type' => 'system',
                'default_translations' => [
                    'en' => ['display_name' => 'Lobby', 'description' => 'Default system unit.'],
                    'es' => ['display_name' => 'Espera', 'description' => 'Unidad base del sistema.'],
                ],
            ];
        }

        $structure['general'] = [
            'parent' => 'main',
            'type' => 'department',
            'default_translations' => [
                'en' => ['display_name' => 'General', 'description' => 'Generic example operational unit.'],
                'es' => ['display_name' => 'General', 'description' => 'Unidad operativa genérica de ejemplo.'],
            ],
        ];

        return $structure;
    }

    /**
     * Derive a clean RBAC role map strictly from active features and optional custom role specs.
     *
     * @param  array<string, list<string>>  $customRoles
     * @return array<string, array<string, mixed>>
     */
    public static function buildDefaultRoles(
        string $unitMode,
        bool $registrationApproval,
        bool $devicesEnabled,
        bool $i18nManagementEnabled,
        array $customRoles = [],
    ): array {
        $unitsEnabled = $unitMode !== self::UNIT_MODE_NONE;
        $standardRole = $unitMode === self::UNIT_MODE_NONE ? 'user' : 'member';

        $rootPermissions = [
            'admin.users_manager.access',
            'admin.roles_manager.access',
        ];
        if ($unitsEnabled) {
            $rootPermissions[] = 'admin.units_manager.access';
        }
        if ($i18nManagementEnabled) {
            $rootPermissions[] = 'admin.languages_manager.access';
        }
        $rootPermissions[] = 'manage.roles';
        $rootPermissions[] = 'debug';

        $adminPermissions = [
            'admin.users_manager.access',
            'admin.edit_user.access',
        ];
        if ($devicesEnabled) {
            $adminPermissions[] = 'admin.admin_device_pairing.access';
            $adminPermissions[] = 'device.edit_device.access';
            $adminPermissions[] = 'device.link.access';
        }

        $roles = [
            'root' => [
                'default_translations' => [
                    'en' => ['display_name' => 'Root', 'description' => 'User with total and unconditional access to all features.'],
                    'es' => ['display_name' => 'Raíz', 'description' => 'Usuario con acceso total e incondicional a todas las funciones.'],
                ],
                'priority' => 1,
                'home_screen' => 'Idei\\Usim\\Screens\\Admin\\UsersManager',
                'permissions' => $rootPermissions,
            ],
            'admin' => [
                'default_translations' => [
                    'en' => ['display_name' => 'Administrator', 'description' => 'Manages the system and users.'],
                    'es' => ['display_name' => 'Administrador', 'description' => 'Gestiona el sistema y los usuarios.'],
                ],
                'priority' => 2,
                'home_screen' => 'Idei\\Usim\\Screens\\Admin\\UsersManager',
                'permissions' => $adminPermissions,
            ],
            'developer' => [
                'default_translations' => [
                    'en' => ['display_name' => 'Developer', 'description' => 'User with access to development and debugging tools.'],
                    'es' => ['display_name' => 'Programador', 'description' => 'Usuario con acceso a herramientas de desarrollo y depuración.'],
                ],
                'priority' => 3,
                'home_screen' => 'App\\UI\\Screens\\Home',
                'permissions' => ['home.access', 'debug'],
            ],
        ];

        if ($i18nManagementEnabled) {
            $roles['translator'] = [
                'default_translations' => [
                    'en' => ['display_name' => 'Translator', 'description' => 'User responsible for managing translations.'],
                    'es' => ['display_name' => 'Traductor', 'description' => 'Usuario responsable de gestionar las traducciones.'],
                ],
                'priority' => 4,
                'home_screen' => 'Idei\\Usim\\Screens\\Admin\\TranslateManager',
                'permissions' => [
                    'admin.translate_manager.access',
                    'admin.languages_manager.access',
                    'admin.edit_translation_dialog.access',
                ],
            ];
        }

        $standardPermissions = ['home.access'];
        if ($unitMode === self::UNIT_MODE_COLLABORATIVE) {
            $standardPermissions[] = 'units.my_units_manager.access';
        }

        $roles[$standardRole] = [
            'default_translations' => $standardRole === 'user'
                ? [
                    'en' => ['display_name' => 'User', 'description' => 'Standard application user.'],
                    'es' => ['display_name' => 'Usuario', 'description' => 'Usuario estándar de la aplicación.'],
                ]
                : [
                    'en' => ['display_name' => 'Member', 'description' => 'User with access to specific features.'],
                    'es' => ['display_name' => 'Miembro', 'description' => 'Usuario con acceso a funciones específicas.'],
                ],
            'priority' => 5,
            'home_screen' => 'App\\UI\\Screens\\Home',
            'permissions' => $standardPermissions,
        ];

        if ($registrationApproval) {
            $roles['registered'] = [
                'default_translations' => [
                    'en' => ['display_name' => 'Registered User', 'description' => 'User awaiting unit or role assignment.'],
                    'es' => ['display_name' => 'Usuario Registrado', 'description' => 'Usuario en espera de asignación de unidad o rol.'],
                ],
                'priority' => 5,
                'home_screen' => 'Idei\\Usim\\Screens\\Registered',
                'permissions' => ['registered.access'],
            ];
        }

        $nextPriority = 6;
        foreach ($customRoles as $rawName => $perms) {
            $name = self::sanitizeIdentifier($rawName);
            if ($name === '' || isset($roles[$name])) {
                continue;
            }

            $display = Str::headline($name);
            $resolvedPerms = $perms !== [] ? array_values(array_unique($perms)) : ['home.access', "{$name}.access"];

            $roles[$name] = [
                'default_translations' => [
                    'en' => ['display_name' => $display, 'description' => "{$display} role."],
                    'es' => ['display_name' => $display, 'description' => "Rol {$display}."],
                ],
                'priority' => $nextPriority++,
                'home_screen' => 'App\\UI\\Screens\\Home',
                'permissions' => $resolvedPerms,
            ];
        }

        if ($devicesEnabled) {
            $roles['smart_tv'] = [
                'default_translations' => [
                    'en' => ['display_name' => 'Smart TV', 'description' => 'Kiosk mode display.'],
                    'es' => ['display_name' => 'Smart TV', 'description' => 'Pantalla en modo kiosco.'],
                ],
                'priority' => 10,
                'home_screen' => 'Idei\\Usim\\Screens\\Device\\KioskScreen',
                'permissions' => ['device.kiosk_screen.access'],
                'guard_name' => 'device',
            ];
            $roles['sensor'] = [
                'default_translations' => [
                    'en' => ['display_name' => 'Hardware Sensor', 'description' => 'IoT data provider.'],
                    'es' => ['display_name' => 'Sensor de Hardware', 'description' => 'Proveedor de datos IoT.'],
                ],
                'priority' => 11,
                'home_screen' => 'home',
                'permissions' => [],
                'guard_name' => 'device',
            ];
        }

        return $roles;
    }

    /**
     * Build base permissions plus any custom declared or role-referenced permissions.
     *
     * @param  list<string>  $customPermissions
     * @param  array<string, list<string>>  $customRoles
     * @return array<string, array<string, mixed>>
     */
    public static function buildDefaultPermissions(
        array $customPermissions = [],
        array $customRoles = [],
    ): array {
        $permissions = [
            'manage.roles' => [
                'default_translations' => [
                    'en' => ['display_name' => 'Manage Roles', 'description' => 'Allows creating, editing, and deleting roles and their permissions.'],
                    'es' => ['display_name' => 'Gestionar Roles', 'description' => 'Permite crear, editar y eliminar roles y sus permisos.'],
                ],
            ],
            'create.users' => [
                'default_translations' => [
                    'en' => ['display_name' => 'Create Users', 'description' => 'Allows creating new users in the system.'],
                    'es' => ['display_name' => 'Crear Usuarios', 'description' => 'Permite crear nuevos usuarios en el sistema.'],
                ],
            ],
            'remove.users' => [
                'default_translations' => [
                    'en' => ['display_name' => 'Remove Users', 'description' => 'Allows removing users from the system.'],
                    'es' => ['display_name' => 'Eliminar Usuarios', 'description' => 'Permite eliminar usuarios del sistema.'],
                ],
            ],
            'debug' => [
                'default_translations' => [
                    'en' => [
                        'display_name' => 'Debug',
                        'description' => 'Allows inspecting and clearing application log files and using diagnostic tools.',
                    ],
                    'es' => [
                        'display_name' => 'Depuración',
                        'description' => 'Permite inspeccionar y limpiar los archivos de logs de la aplicación y usar herramientas de diagnóstico.',
                    ],
                ],
            ],
        ];

        $extras = $customPermissions;
        foreach ($customRoles as $perms) {
            foreach ($perms as $perm) {
                $extras[] = $perm;
            }
        }

        foreach ($extras as $rawPerm) {
            $perm = self::sanitizePermissionName($rawPerm);
            if ($perm === '' || isset($permissions[$perm]) || $perm === 'home.access') {
                continue;
            }

            $display = Str::headline(str_replace('.', ' ', $perm));
            $permissions[$perm] = [
                'default_translations' => [
                    'en' => ['display_name' => $display, 'description' => "Permission: {$perm}."],
                    'es' => ['display_name' => $display, 'description' => "Permiso: {$perm}."],
                ],
            ];
        }

        return $permissions;
    }

    /**
     * Parse `--roles` string syntax: `editor:articles.edit+home.access,viewer`.
     *
     * @return array<string, list<string>>
     */
    public static function parseRolesSpec(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $parsed = [];
        foreach (explode(',', $raw) as $chunk) {
            $entry = trim($chunk);
            if ($entry === '') {
                continue;
            }

            if (str_contains($entry, ':')) {
                [$rawName, $rawPerms] = explode(':', $entry, 2);
                $name = self::sanitizeIdentifier($rawName);
                if ($name === '') {
                    continue;
                }

                $perms = [];
                foreach (explode('+', $rawPerms) as $p) {
                    $clean = self::sanitizePermissionName($p);
                    if ($clean !== '') {
                        $perms[] = $clean;
                    }
                }
                $parsed[$name] = array_values(array_unique($perms));
            } else {
                $name = self::sanitizeIdentifier($entry);
                if ($name !== '') {
                    $parsed[$name] = [];
                }
            }
        }

        return $parsed;
    }

    /**
     * Parse `--permissions` string syntax: `reports.export,billing.manage`.
     *
     * @return list<string>
     */
    public static function parsePermissionsSpec(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $result = [];
        foreach (explode(',', $raw) as $chunk) {
            $clean = self::sanitizePermissionName($chunk);
            if ($clean !== '') {
                $result[] = $clean;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * @return array<string, string>
     */
    public function toEnvVariables(?InstallFeatureRegistry $registry = null): array
    {
        $vars = [
            'USIM_USERNAME_ENABLED' => $this->usernameEnabled ? 'true' : 'false',
            'USIM_UNITS_ENABLED' => $this->unitsEnabled() ? 'true' : 'false',
            'USIM_UNITS_ALLOW_ADMIN_MANAGEMENT' => $this->unitsEnabled() ? 'true' : 'false',
            'USIM_UNITS_PREDEFINED' => $this->unitsPredefined() ? 'true' : 'false',
            'USIM_REGISTRATION_MODE' => $this->registrationMode(),
            'USIM_DEFAULT_UNIT' => $this->defaultUnit(),
            'USIM_DEFAULT_DIRECT_ROLE' => $this->defaultDirectRole(),
            'USIM_SELF_MANAGED_UNITS_ENABLED' => $this->selfManagedUnitsEnabled() ? 'true' : 'false',
            'USIM_UNIT_MEMBERSHIP_POLICY' => $this->membershipPolicy,
            'USIM_DEVICES_ENABLED' => $this->devicesEnabled ? 'true' : 'false',
            'USIM_DEVICES_API_KEYS_ENABLED' => $this->deviceApiKeysEnabled ? 'true' : 'false',
            'USIM_DEVICES_PERSONAL_ENABLED' => $this->personalDevicesEnabled ? 'true' : 'false',
            'USIM_I18N_MANAGEMENT_ENABLED' => $this->i18nManagementEnabled ? 'true' : 'false',
            'USIM_INVITATIONS_ENABLED' => $this->invitationsEnabled ? 'true' : 'false',
        ];

        if ($registry !== null && $this->extraFeatures !== []) {
            foreach ($registry->customFeatures() as $id => $descriptor) {
                if (! array_key_exists($id, $this->extraFeatures)) {
                    continue;
                }
                $val = $this->extraFeatures[$id] ? 'true' : 'false';
                foreach ($descriptor->envKeys as $envKey) {
                    $vars[$envKey] = $val;
                }
            }
        }

        return $vars;
    }

    /**
     * @return array<string, mixed>
     */
    public function toLiveConfig(?InstallFeatureRegistry $registry = null): array
    {
        $cfg = [
            'usim.identity.username.enabled' => $this->usernameEnabled,
            'usim.units.enabled' => $this->unitsEnabled(),
            'usim.units.allow_admin_management' => $this->unitsEnabled(),
            'usim.units.predefined' => $this->unitsPredefined(),
            'usim.units.registration_mode' => $this->registrationMode(),
            'usim.units.default_unit' => $this->defaultUnit(),
            'usim.units.default_direct_role' => $this->defaultDirectRole(),
            'usim.units.self_managed.enabled' => $this->selfManagedUnitsEnabled(),
            'usim.units.self_managed.membership_policy' => $this->membershipPolicy,
            'usim.units.structure' => $this->unitStructure(),
            'usim.devices_enabled' => $this->devicesEnabled,
            'usim.devices_policy.api_keys_enabled' => $this->deviceApiKeysEnabled,
            'usim.devices_policy.personal_devices_enabled' => $this->personalDevicesEnabled,
            'usim.i18n.management_enabled' => $this->i18nManagementEnabled,
            'usim.invitations.enabled' => $this->invitationsEnabled,
            'usim.default_registering_role' => $this->defaultRegisteringRole(),
        ];

        if ($this->roles !== []) {
            $cfg['usim.roles'] = $this->roles;
        }
        if ($this->permissions !== []) {
            $cfg['usim.permissions'] = $this->permissions;
        }

        if ($registry !== null && $this->extraFeatures !== []) {
            foreach ($registry->customFeatures() as $id => $descriptor) {
                if (! array_key_exists($id, $this->extraFeatures)) {
                    continue;
                }
                foreach ($descriptor->configKeys as $cfgKey) {
                    $cfg[$cfgKey] = $this->extraFeatures[$id];
                }
            }
        }

        return $cfg;
    }

    /**
     * @return array{
     *     unit_mode: 'none'|'institutional'|'collaborative',
     *     registration_approval: bool,
     *     devices_enabled: bool,
     *     i18n_management_enabled: bool,
     *     invitations_enabled: bool,
     *     username_enabled: bool,
     *     membership_policy: 'invitation'|'direct',
     *     roles: array<string, array<string, mixed>>,
     *     permissions: array<string, array<string, mixed>>,
     *     extra_features: array<string, bool>,
     *     device_api_keys_enabled: bool,
     *     personal_devices_enabled: bool
     * }
     */
    public function toArray(): array
    {
        return [
            'unit_mode' => $this->unitMode,
            'registration_approval' => $this->registrationApproval,
            'devices_enabled' => $this->devicesEnabled,
            'i18n_management_enabled' => $this->i18nManagementEnabled,
            'invitations_enabled' => $this->invitationsEnabled,
            'username_enabled' => $this->usernameEnabled,
            'membership_policy' => $this->membershipPolicy,
            'roles' => $this->roles,
            'permissions' => $this->permissions,
            'extra_features' => $this->extraFeatures,
            'device_api_keys_enabled' => $this->deviceApiKeysEnabled,
            'personal_devices_enabled' => $this->personalDevicesEnabled,
        ];
    }

    /**
     * Build a reproducible non-interactive CLI command mirroring this plan.
     */
    public function toCliCommand(): string
    {
        $parts = [
            'php artisan usim:install',
            '--user-mode='.$this->unitMode,
            $this->registrationApproval ? '--with-approval' : '--without-approval',
            $this->devicesEnabled ? '--with-devices' : '--without-devices',
        ];

        if ($this->devicesEnabled) {
            $parts[] = $this->deviceApiKeysEnabled ? '--with-device-api-keys' : '--without-device-api-keys';
            $parts[] = $this->personalDevicesEnabled ? '--with-personal-devices' : '--without-personal-devices';
        }

        $parts[] = $this->i18nManagementEnabled ? '--with-i18n-management' : '--without-i18n-management';
        $parts[] = $this->invitationsEnabled ? '--with-invitations' : '--without-invitations';
        $parts[] = $this->usernameEnabled ? '--with-username' : '--without-username';

        if ($this->unitMode === self::UNIT_MODE_COLLABORATIVE) {
            $parts[] = '--membership-policy='.$this->membershipPolicy;
        }

        $defaultRoles = array_keys(self::buildDefaultRoles(
            $this->unitMode,
            $this->registrationApproval,
            $this->devicesEnabled,
            $this->i18nManagementEnabled,
        ));
        $customRoleSpecs = [];
        foreach ($this->roles as $roleName => $meta) {
            if (in_array($roleName, $defaultRoles, true)) {
                continue;
            }
            $rawPerms = is_array($meta['permissions'] ?? null) ? $meta['permissions'] : [];
            $perms = array_values(array_filter(array_map(
                static fn (mixed $p): string => is_string($p) ? trim($p) : '',
                $rawPerms
            ), static fn (string $p): bool => $p !== ''));
            $customRoleSpecs[] = $perms !== [] ? $roleName.':'.implode('+', $perms) : $roleName;
        }
        if ($customRoleSpecs !== []) {
            $parts[] = '--roles="'.implode(',', $customRoleSpecs).'"';
        }

        $defaultPerms = array_keys(self::buildDefaultPermissions());
        $customPerms = [];
        foreach (array_keys($this->permissions) as $permName) {
            if (! in_array($permName, $defaultPerms, true)) {
                $customPerms[] = $permName;
            }
        }
        if ($customPerms !== []) {
            $parts[] = '--permissions="'.implode(',', $customPerms).'"';
        }

        $parts[] = '--no-interaction';

        return implode(' ', $parts);
    }

    /**
     * Build CLI argument list suitable for `Symfony\Component\Process\Process`
     * (`[PHP_BINARY, 'artisan', 'usim:install', ...$plan->toCliArguments()]`).
     *
     * @return list<string>
     */
    public function toCliArguments(bool $force = false): array
    {
        $args = [
            '--user-mode='.$this->unitMode,
            $this->registrationApproval ? '--with-approval' : '--without-approval',
            $this->devicesEnabled ? '--with-devices' : '--without-devices',
        ];

        if ($this->devicesEnabled) {
            $args[] = $this->deviceApiKeysEnabled ? '--with-device-api-keys' : '--without-device-api-keys';
            $args[] = $this->personalDevicesEnabled ? '--with-personal-devices' : '--without-personal-devices';
        }

        $args[] = $this->i18nManagementEnabled ? '--with-i18n-management' : '--without-i18n-management';
        $args[] = $this->invitationsEnabled ? '--with-invitations' : '--without-invitations';
        $args[] = $this->usernameEnabled ? '--with-username' : '--without-username';

        if ($this->unitMode === self::UNIT_MODE_COLLABORATIVE) {
            $args[] = '--membership-policy='.$this->membershipPolicy;
        }

        $defaultRoles = array_keys(self::buildDefaultRoles(
            $this->unitMode,
            $this->registrationApproval,
            $this->devicesEnabled,
            $this->i18nManagementEnabled,
        ));
        $customRoleSpecs = [];
        foreach ($this->roles as $roleName => $meta) {
            if (in_array($roleName, $defaultRoles, true)) {
                continue;
            }
            $rawPerms = is_array($meta['permissions'] ?? null) ? $meta['permissions'] : [];
            $perms = array_values(array_filter(array_map(
                static fn (mixed $p): string => is_string($p) ? trim($p) : '',
                $rawPerms
            ), static fn (string $p): bool => $p !== ''));
            $customRoleSpecs[] = $perms !== [] ? $roleName.':'.implode('+', $perms) : $roleName;
        }
        if ($customRoleSpecs !== []) {
            $args[] = '--roles='.implode(',', $customRoleSpecs);
        }

        $defaultPerms = array_keys(self::buildDefaultPermissions());
        $customPerms = array_values(array_filter(
            array_keys($this->permissions),
            static fn (string $perm): bool => ! in_array($perm, $defaultPerms, true)
        ));
        if ($customPerms !== []) {
            $args[] = '--permissions='.implode(',', $customPerms);
        }

        if ($force) {
            $args[] = '--force';
        }

        $args[] = '--no-interaction';

        return $args;
    }

    /**
     * Build associative Artisan arguments suitable for `Artisan::call('usim:install', ...)`.
     *
     * @return array<string, mixed>
     */
    public function toArtisanArguments(bool $force = false): array
    {
        $args = [
            '--user-mode' => $this->unitMode,
            '--with-approval' => $this->registrationApproval,
            '--without-approval' => ! $this->registrationApproval,
            '--with-devices' => $this->devicesEnabled,
            '--without-devices' => ! $this->devicesEnabled,
            '--with-device-api-keys' => $this->deviceApiKeysEnabled,
            '--without-device-api-keys' => ! $this->deviceApiKeysEnabled,
            '--with-personal-devices' => $this->personalDevicesEnabled,
            '--without-personal-devices' => ! $this->personalDevicesEnabled,
            '--with-i18n-management' => $this->i18nManagementEnabled,
            '--without-i18n-management' => ! $this->i18nManagementEnabled,
            '--with-invitations' => $this->invitationsEnabled,
            '--without-invitations' => ! $this->invitationsEnabled,
            '--with-username' => $this->usernameEnabled,
            '--without-username' => ! $this->usernameEnabled,
            '--no-interaction' => true,
        ];

        if ($force) {
            $args['--force'] = true;
        }

        if ($this->unitMode === self::UNIT_MODE_COLLABORATIVE) {
            $args['--membership-policy'] = $this->membershipPolicy;
        }

        $defaultRoles = array_keys(self::buildDefaultRoles(
            $this->unitMode,
            $this->registrationApproval,
            $this->devicesEnabled,
            $this->i18nManagementEnabled,
        ));
        $customRoleSpecs = [];
        foreach ($this->roles as $roleName => $meta) {
            if (in_array($roleName, $defaultRoles, true)) {
                continue;
            }
            $rawPerms = is_array($meta['permissions'] ?? null) ? $meta['permissions'] : [];
            $perms = array_values(array_filter(array_map(
                static fn (mixed $p): string => is_string($p) ? trim($p) : '',
                $rawPerms
            ), static fn (string $p): bool => $p !== ''));
            $customRoleSpecs[] = $perms !== [] ? $roleName.':'.implode('+', $perms) : $roleName;
        }
        if ($customRoleSpecs !== []) {
            $args['--roles'] = implode(',', $customRoleSpecs);
        }

        $defaultPerms = array_keys(self::buildDefaultPermissions());
        $customPerms = array_values(array_filter(
            array_keys($this->permissions),
            static fn (string $perm): bool => ! in_array($perm, $defaultPerms, true)
        ));
        if ($customPerms !== []) {
            $args['--permissions'] = implode(',', $customPerms);
        }

        return $args;
    }

    /**
     * Compute the live UML-style Actors / Devices / Use-Cases model for this plan.
     *
     * @return array{
     *     actors: list<array{id: string, name: string, label: string, kind: string, home_screen: ?string, is_custom: bool, permissions: list<string>}>,
     *     devices: list<array{id: string, name: string, label: string, provisioning_mode: string, scope: string, is_custom: bool, permissions: list<string>}>,
     *     use_cases: list<array{id: string, label: string, permission: ?string, category: string, is_custom: bool}>,
     *     links: list<array{id: string, from: string, to: string, kind: string, permission: ?string}>
     * }
     */
    public function toUseCaseDiagram(): array
    {
        $builtInHuman = ['root', 'admin', 'translator', 'user', 'member', 'registered'];
        $builtInDevice = ['smart_tv', 'sensor'];

        /** @var list<array{id: string, name: string, label: string, kind: string, home_screen: ?string, is_custom: bool, permissions: list<string>}> $actors */
        $actors = [
            [
                'id' => 'actor:guest',
                'name' => 'guest',
                'label' => 'Guest',
                'kind' => 'guest',
                'home_screen' => 'Auth/Login',
                'is_custom' => false,
                'permissions' => [],
            ],
        ];
        /** @var list<array{id: string, name: string, label: string, provisioning_mode: string, scope: string, is_custom: bool, permissions: list<string>}> $devices */
        $devices = [];
        /** @var list<array{id: string, label: string, permission: ?string, category: string, is_custom: bool}> $useCases */
        $useCases = [
            ['id' => 'uc:auth_access', 'label' => 'Sign in & Register', 'permission' => null, 'category' => 'auth', 'is_custom' => false],
            ['id' => 'uc:home_workspace', 'label' => 'Home Workspace', 'permission' => 'home.access', 'category' => 'core', 'is_custom' => false],
            ['id' => 'uc:admin_users_roles', 'label' => 'Manage Users & Roles', 'permission' => 'admin.users_manager.access', 'category' => 'admin', 'is_custom' => false],
        ];

        $links = [
            ['id' => 'link:guest->auth', 'from' => 'actor:guest', 'to' => 'uc:auth_access', 'kind' => 'uses', 'permission' => null],
        ];

        if ($this->registrationApproval) {
            $useCases[] = ['id' => 'uc:waiting_approval', 'label' => 'Waiting Approval (Registered)', 'permission' => 'registered.access', 'category' => 'auth', 'is_custom' => false];
        }
        if ($this->unitsEnabled()) {
            $useCases[] = ['id' => 'uc:units_management', 'label' => 'Manage Units', 'permission' => 'admin.units_manager.access', 'category' => 'organization', 'is_custom' => false];
        }
        if ($this->selfManagedUnitsEnabled()) {
            $useCases[] = ['id' => 'uc:self_managed_units', 'label' => 'My Units & Custom Roles', 'permission' => 'units.my_units_manager.access', 'category' => 'organization', 'is_custom' => false];
        }
        if ($this->i18nManagementEnabled) {
            $useCases[] = ['id' => 'uc:i18n_admin', 'label' => 'Languages & Translations', 'permission' => 'admin.languages_manager.access', 'category' => 'localization', 'is_custom' => false];
        }
        if ($this->invitationsEnabled) {
            $useCases[] = ['id' => 'uc:user_invitations', 'label' => 'Invitation Codes', 'permission' => 'create.users', 'category' => 'auth', 'is_custom' => false];
        }
        if ($this->devicesEnabled) {
            $useCases[] = ['id' => 'uc:device_kiosk', 'label' => 'Kiosk Display Mode', 'permission' => 'device.kiosk_screen.access', 'category' => 'hardware', 'is_custom' => false];
            if ($this->deviceApiKeysEnabled) {
                $useCases[] = ['id' => 'uc:iot_api_telemetry', 'label' => 'Headless IoT API', 'permission' => 'iot.telemetry', 'category' => 'hardware', 'is_custom' => false];
            }
            if ($this->personalDevicesEnabled) {
                $useCases[] = ['id' => 'uc:personal_device_actions', 'label' => 'Delegated User Actions', 'permission' => 'device.personal.activity', 'category' => 'hardware', 'is_custom' => false];
            }
        }

        $mappedPermissions = ['home.access', 'registered.access', 'admin.users_manager.access', 'admin.roles_manager.access', 'manage.roles', 'debug', 'admin.units_manager.access', 'units.my_units_manager.access', 'admin.languages_manager.access', 'admin.translate_manager.access', 'admin.edit_translation_dialog.access', 'create.users', 'remove.users', 'admin.edit_user.access', 'admin.admin_device_pairing.access', 'device.edit_device.access', 'device.link.access', 'device.kiosk_screen.access', 'iot.telemetry', 'device.personal.activity'];

        foreach (array_keys($this->permissions) as $perm) {
            if (in_array($perm, $mappedPermissions, true)) {
                continue;
            }
            $useCases[] = [
                'id' => 'uc:'.$perm,
                'label' => Str::headline(str_replace('.', ' ', $perm)),
                'permission' => $perm,
                'category' => 'custom',
                'is_custom' => true,
            ];
            $mappedPermissions[] = $perm;
        }

        $standardActorId = 'actor:'.$this->standardUserRole();

        foreach ($this->roles as $roleName => $meta) {
            $guard = is_string($meta['guard_name'] ?? null) ? $meta['guard_name'] : 'web';
            $rawPerms = is_array($meta['permissions'] ?? null) ? $meta['permissions'] : [];
            $perms = array_values(array_unique(array_filter(array_map(
                static fn (mixed $p): string => is_string($p) ? trim($p) : '',
                $rawPerms
            ), static fn (string $p): bool => $p !== '')));
            $homeScreen = is_string($meta['home_screen'] ?? null) ? $meta['home_screen'] : null;

            $label = Str::headline($roleName);
            $trans = is_array($meta['default_translations'] ?? null) ? $meta['default_translations'] : [];
            $enTrans = is_array($trans['en'] ?? null) ? $trans['en'] : [];
            if (is_string($enTrans['display_name'] ?? null) && trim($enTrans['display_name']) !== '') {
                $label = trim($enTrans['display_name']);
            }

            if ($guard === 'device') {
                if (! $this->devicesEnabled) {
                    continue;
                }
                if ($roleName === 'sensor' && ! $this->deviceApiKeysEnabled) {
                    continue;
                }
                $deviceId = 'device:'.$roleName;
                $devices[] = [
                    'id' => $deviceId,
                    'name' => $roleName,
                    'label' => $label,
                    'provisioning_mode' => $roleName === 'sensor' ? 'api_key' : 'pairing',
                    'scope' => 'institutional',
                    'is_custom' => ! in_array($roleName, $builtInDevice, true),
                    'permissions' => $perms,
                ];
                if ($roleName === 'smart_tv') {
                    $links[] = ['id' => "link:{$deviceId}->kiosk", 'from' => $deviceId, 'to' => 'uc:device_kiosk', 'kind' => 'uses', 'permission' => 'device.kiosk_screen.access'];
                }
                if ($roleName === 'sensor' && $this->deviceApiKeysEnabled) {
                    $links[] = ['id' => "link:{$deviceId}->iot", 'from' => $deviceId, 'to' => 'uc:iot_api_telemetry', 'kind' => 'uses', 'permission' => 'iot.telemetry'];
                }
                foreach ($perms as $perm) {
                    $ucId = 'uc:'.$perm;
                    if (! in_array($perm, ['device.kiosk_screen.access', 'iot.telemetry'], true) && $this->hasUseCase($useCases, $ucId)) {
                        $links[] = ['id' => "link:{$deviceId}->{$ucId}", 'from' => $deviceId, 'to' => $ucId, 'kind' => 'uses', 'permission' => $perm];
                    }
                }

                continue;
            }

            $actorId = 'actor:'.$roleName;
            $actors[] = [
                'id' => $actorId,
                'name' => $roleName,
                'label' => $label,
                'kind' => $roleName === 'root' ? 'system' : 'human',
                'home_screen' => $homeScreen,
                'is_custom' => ! in_array($roleName, $builtInHuman, true),
                'permissions' => $perms,
            ];

            foreach ($useCases as $uc) {
                $ucPerm = $uc['permission'];
                if ($ucPerm === null) {
                    continue;
                }
                if (in_array($ucPerm, $perms, true)) {
                    $links[] = ['id' => "link:{$actorId}->{$uc['id']}", 'from' => $actorId, 'to' => $uc['id'], 'kind' => 'uses', 'permission' => $ucPerm];
                }
            }
        }

        if ($this->devicesEnabled && $this->personalDevicesEnabled) {
            $personalId = 'device:personal_device';
            $devices[] = [
                'id' => $personalId,
                'name' => 'personal_device',
                'label' => 'Personal Device (VR / Assistive)',
                'provisioning_mode' => 'pairing',
                'scope' => 'personal',
                'is_custom' => false,
                'permissions' => ['home.access', 'device.personal.activity'],
            ];
            $links[] = [
                'id' => "link:{$standardActorId}->{$personalId}",
                'from' => $standardActorId,
                'to' => $personalId,
                'kind' => 'delegates',
                'permission' => null,
            ];
            $links[] = [
                'id' => "link:{$personalId}->uc:personal_device_actions",
                'from' => $personalId,
                'to' => 'uc:personal_device_actions',
                'kind' => 'uses',
                'permission' => 'device.personal.activity',
            ];
        }

        return [
            'actors' => $actors,
            'devices' => $devices,
            'use_cases' => $useCases,
            'links' => $links,
        ];
    }

    /**
     * @param  list<array{id: string, label: string, permission: ?string, category: string, is_custom: bool}>  $useCases
     */
    private function hasUseCase(array $useCases, string $id): bool
    {
        foreach ($useCases as $uc) {
            if ($uc['id'] === $id) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $unitMode = self::normalizeUnitMode($data['unit_mode'] ?? null, self::UNIT_MODE_NONE);
        $membershipPolicy = self::normalizeMembershipPolicy($data['membership_policy'] ?? null);
        $registrationApproval = array_key_exists('registration_approval', $data)
            ? (bool) $data['registration_approval']
            : self::defaultRegistrationApproval($unitMode);
        $devicesEnabled = (bool) ($data['devices_enabled'] ?? false);
        $i18nManagementEnabled = (bool) ($data['i18n_management_enabled'] ?? false);
        $invitationsEnabled = array_key_exists('invitations_enabled', $data)
            ? (bool) $data['invitations_enabled']
            : self::defaultInvitationsEnabled($unitMode);
        $usernameEnabled = array_key_exists('username_enabled', $data)
            ? (bool) $data['username_enabled']
            : self::defaultUsernameEnabled($unitMode, $membershipPolicy);

        /** @var array<string, array<string, mixed>> $roles */
        $roles = [];
        if (is_array($data['roles'] ?? null) && $data['roles'] !== []) {
            foreach ($data['roles'] as $name => $meta) {
                if (is_string($name) && is_array($meta)) {
                    /** @var array<string, mixed> $typedMeta */
                    $typedMeta = $meta;
                    $roles[$name] = $typedMeta;
                }
            }
        } else {
            $roles = self::buildDefaultRoles($unitMode, $registrationApproval, $devicesEnabled, $i18nManagementEnabled);
        }

        /** @var array<string, array<string, mixed>> $permissions */
        $permissions = [];
        if (is_array($data['permissions'] ?? null) && $data['permissions'] !== []) {
            foreach ($data['permissions'] as $name => $meta) {
                if (is_string($name) && is_array($meta)) {
                    /** @var array<string, mixed> $typedMeta */
                    $typedMeta = $meta;
                    $permissions[$name] = $typedMeta;
                }
            }
        } else {
            $permissions = self::buildDefaultPermissions();
        }

        /** @var array<string, bool> $extraFeatures */
        $extraFeatures = [];
        if (is_array($data['extra_features'] ?? null)) {
            foreach ($data['extra_features'] as $k => $v) {
                if (is_string($k) && trim($k) !== '') {
                    $extraFeatures[strtolower(trim($k))] = (bool) $v;
                }
            }
        }

        return new self(
            unitMode: $unitMode,
            registrationApproval: $registrationApproval,
            devicesEnabled: $devicesEnabled,
            i18nManagementEnabled: $i18nManagementEnabled,
            invitationsEnabled: $invitationsEnabled,
            usernameEnabled: $usernameEnabled,
            membershipPolicy: $membershipPolicy,
            roles: $roles,
            permissions: $permissions,
            extraFeatures: $extraFeatures,
            deviceApiKeysEnabled: array_key_exists('device_api_keys_enabled', $data) ? (bool) $data['device_api_keys_enabled'] : true,
            personalDevicesEnabled: array_key_exists('personal_devices_enabled', $data) ? (bool) $data['personal_devices_enabled'] : true,
        );
    }

    private static function sanitizeIdentifier(string $raw): string
    {
        $clean = strtolower(trim($raw));
        $clean = (string) preg_replace('/[^a-z0-9_]/', '_', $clean);

        return trim($clean, '_');
    }

    private static function sanitizePermissionName(string $raw): string
    {
        $clean = strtolower(trim($raw));
        $clean = (string) preg_replace('/[^a-z0-9._-]/', '', $clean);

        return trim($clean, '.');
    }
}
