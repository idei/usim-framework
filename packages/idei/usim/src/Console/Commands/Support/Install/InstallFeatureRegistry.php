<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Install;

/**
 * Declarative registry of USIM installer features.
 *
 * Centralizes built-in capabilities (`units`, `registration_approval`, `devices`,
 * `i18n_management`, `invitations`, `username`) and allows future capabilities
 * to be registered programmatically or via `config('usim.install.features')`
 * without rewriting the installer workflow.
 */
final class InstallFeatureRegistry
{
    /** @var list<string> */
    public const BUILT_IN_IDS = [
        'units',
        'registration_approval',
        'devices',
        'i18n_management',
        'invitations',
        'username',
    ];

    /** @var array<string, InstallFeatureDescriptor> */
    private array $features = [];

    public function __construct(bool $loadConfigured = true)
    {
        $this->registerBuiltIns();

        if ($loadConfigured) {
            $this->loadConfiguredFeatures();
        }
    }

    public function register(InstallFeatureDescriptor $descriptor): void
    {
        if ($descriptor->id === '') {
            return;
        }

        $this->features[$descriptor->id] = $descriptor;
    }

    /**
     * @return array<string, InstallFeatureDescriptor>
     */
    public function all(): array
    {
        return $this->features;
    }

    public function get(string $id): ?InstallFeatureDescriptor
    {
        return $this->features[strtolower(trim($id))] ?? null;
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->features);
    }

    /**
     * @return array<string, InstallFeatureDescriptor>
     */
    public function customFeatures(): array
    {
        $custom = [];
        foreach ($this->features as $id => $descriptor) {
            if (! in_array($id, self::BUILT_IN_IDS, true)) {
                $custom[$id] = $descriptor;
            }
        }

        return $custom;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_values(array_map(
            static fn (InstallFeatureDescriptor $d): array => $d->toArray(),
            $this->features
        ));
    }

    private function registerBuiltIns(): void
    {
        $this->register(new InstallFeatureDescriptor(
            id: 'units',
            label: 'Organizational Units / Groups',
            description: 'Enables multi-unit management screens and selectors. Even when disabled (single-unit mode), Spatie keeps permission.teams=true with an invisible system unit `main`.',
            category: 'organization',
            defaultEnabled: false,
            envKeys: [
                'USIM_UNITS_ENABLED',
                'USIM_UNITS_ALLOW_ADMIN_MANAGEMENT',
                'USIM_UNITS_PREDEFINED',
                'USIM_SELF_MANAGED_UNITS_ENABLED',
                'USIM_UNIT_MEMBERSHIP_POLICY',
            ],
            configKeys: ['usim.units.enabled'],
            adminPermissions: ['admin.units_manager.access'],
            meta: [
                'modes' => [
                    InstallPlan::UNIT_MODE_NONE,
                    InstallPlan::UNIT_MODE_INSTITUTIONAL,
                    InstallPlan::UNIT_MODE_COLLABORATIVE,
                ],
                'preserves_spatie_teams' => true,
            ],
        ));

        $this->register(new InstallFeatureDescriptor(
            id: 'registration_approval',
            label: 'Registration Approval (Waiting Screen)',
            description: 'Holds newly self-registered users on the vendor-first Registered waiting screen until an administrator assigns a unit or role.',
            category: 'auth',
            defaultEnabled: false,
            envKeys: ['USIM_REGISTRATION_MODE'],
            configKeys: ['usim.default_registering_role', 'usim.units.registration_mode'],
            roles: ['registered'],
            meta: [
                'waiting_screen' => 'Idei\\Usim\\Screens\\Registered',
            ],
        ));

        $this->register(new InstallFeatureDescriptor(
            id: 'devices',
            label: 'Hardware Devices / IoT & Personal Devices',
            description: 'Enables device management, PIN pairing, headless IoT API keys, personal delegated devices (VR, accessibility, elder care), Kiosk mode, and device-guard roles (smart_tv, sensor).',
            category: 'hardware',
            defaultEnabled: false,
            envKeys: [
                'USIM_DEVICES_ENABLED',
                'USIM_DEVICES_PAIRING_ENABLED',
                'USIM_DEVICES_API_KEYS_ENABLED',
                'USIM_DEVICES_PERSONAL_ENABLED',
            ],
            configKeys: [
                'usim.devices_enabled',
                'usim.devices_policy.api_keys_enabled',
                'usim.devices_policy.personal_devices_enabled',
            ],
            roles: ['smart_tv', 'sensor'],
            adminPermissions: [
                'admin.admin_device_pairing.access',
                'device.edit_device.access',
                'device.link.access',
            ],
            meta: [
                'capabilities' => ['pairing', 'api_key', 'personal_devices'],
            ],
        ));

        $this->register(new InstallFeatureDescriptor(
            id: 'i18n_management',
            label: 'Language & Translation Administration',
            description: 'Enables LanguagesManager and TranslateManager screens and the translator role. Runtime locale switching stays enabled even when disabled.',
            category: 'localization',
            defaultEnabled: false,
            envKeys: ['USIM_I18N_MANAGEMENT_ENABLED'],
            configKeys: ['usim.i18n.management_enabled'],
            roles: ['translator'],
            adminPermissions: ['admin.languages_manager.access'],
        ));

        $this->register(new InstallFeatureDescriptor(
            id: 'invitations',
            label: 'User Invitation Codes',
            description: 'Enables single-use invitation links/codes generated from UsersManager and redeemed during registration.',
            category: 'auth',
            defaultEnabled: false,
            envKeys: ['USIM_INVITATIONS_ENABLED'],
            configKeys: ['usim.invitations.enabled'],
        ));

        $this->register(new InstallFeatureDescriptor(
            id: 'username',
            label: 'Orthogonal @username Identity',
            description: 'Adds a unique @username handle (and optional email-or-username login) to hide emails in invitations or peer-to-peer interactions.',
            category: 'auth',
            defaultEnabled: false,
            envKeys: ['USIM_USERNAME_ENABLED'],
            configKeys: ['usim.identity.username.enabled'],
        ));
    }

    private function loadConfiguredFeatures(): void
    {
        if (! function_exists('config')) {
            return;
        }

        $configured = config('usim.install.features', []);
        if (! is_array($configured)) {
            return;
        }

        foreach ($configured as $key => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $id = is_string($key) && trim($key) !== ''
                ? $key
                : (is_string($entry['id'] ?? null) ? $entry['id'] : '');
            if (trim($id) === '') {
                continue;
            }

            $this->register(InstallFeatureDescriptor::fromArray($id, $entry));
        }
    }
}
