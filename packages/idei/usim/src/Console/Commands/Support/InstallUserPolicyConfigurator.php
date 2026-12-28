<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

use Idei\Usim\Console\Commands\Support\Install\InstallConfigPatcher;
use Idei\Usim\Console\Commands\Support\Install\InstallFeatureRegistry;
use Idei\Usim\Console\Commands\Support\Install\InstallPlan;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

/**
 * Configures user identity (`username`), organizational units (`none`/`institutional`/`collaborative`),
 * registration onboarding approval (`Registered` waiting screen), modular capabilities
 * (`devices`, `i18n_management`, `invitations`, and custom registry features), and RBAC
 * roles/permissions during `php artisan usim:install`.
 */
final class InstallUserPolicyConfigurator
{
    private readonly InstallFeatureRegistry $registry;

    private readonly InstallConfigPatcher $configPatcher;

    public function __construct(
        private readonly Filesystem $files = new Filesystem,
        ?InstallFeatureRegistry $registry = null,
        ?InstallConfigPatcher $configPatcher = null,
    ) {
        $this->registry = $registry ?? new InstallFeatureRegistry;
        $this->configPatcher = $configPatcher ?? new InstallConfigPatcher($this->files);
    }

    public function registry(): InstallFeatureRegistry
    {
        return $this->registry;
    }

    /**
     * Resolve a full modular `InstallPlan` from CLI flags or interactive prompts
     * without blocking `--no-interaction` callers.
     */
    public function resolvePlanFromCommand(Command $command, bool $inputInteractive = true): ?InstallPlan
    {
        $rawMode = $command->option('user-mode');
        $withApproval = (bool) $command->option('with-approval');
        $withoutApproval = (bool) $command->option('without-approval');
        $withDevices = (bool) $command->option('with-devices');
        $withoutDevices = (bool) $command->option('without-devices');
        $withDeviceApiKeys = (bool) $command->option('with-device-api-keys');
        $withoutDeviceApiKeys = (bool) $command->option('without-device-api-keys');
        $withPersonalDevices = (bool) $command->option('with-personal-devices');
        $withoutPersonalDevices = (bool) $command->option('without-personal-devices');
        $withI18n = (bool) $command->option('with-i18n-management');
        $withoutI18n = (bool) $command->option('without-i18n-management');
        $withInvitations = (bool) $command->option('with-invitations');
        $withoutInvitations = (bool) $command->option('without-invitations');
        $withUsername = (bool) $command->option('with-username');
        $withoutUsername = (bool) $command->option('without-username');
        $rawMembership = $command->option('membership-policy');
        $rawRoles = $command->option('roles');
        $rawPermissions = $command->option('permissions');

        $hasExplicitFlags = (is_string($rawMode) && trim($rawMode) !== '')
            || $withApproval || $withoutApproval
            || $withDevices || $withoutDevices
            || $withDeviceApiKeys || $withoutDeviceApiKeys
            || $withPersonalDevices || $withoutPersonalDevices
            || $withI18n || $withoutI18n
            || $withInvitations || $withoutInvitations
            || $withUsername || $withoutUsername
            || (is_string($rawMembership) && trim($rawMembership) !== '')
            || (is_string($rawRoles) && trim($rawRoles) !== '')
            || (is_string($rawPermissions) && trim($rawPermissions) !== '');

        $isInteractive = $inputInteractive && ! (bool) $command->option('no-interaction');
        if (! $hasExplicitFlags && ! $isInteractive) {
            return null;
        }

        if ($hasExplicitFlags) {
            $unitMode = InstallPlan::normalizeUnitMode($rawMode, InstallPlan::UNIT_MODE_INSTITUTIONAL);
            $membershipPolicy = InstallPlan::normalizeMembershipPolicy($rawMembership);

            $registrationApproval = $this->resolveBoolFlag(
                $withApproval,
                $withoutApproval,
                InstallPlan::defaultRegistrationApproval($unitMode)
            );
            $devicesEnabled = $this->resolveBoolFlag($withDevices, $withoutDevices, false);
            $deviceApiKeysEnabled = $this->resolveBoolFlag($withDeviceApiKeys, $withoutDeviceApiKeys, $devicesEnabled);
            $personalDevicesEnabled = $this->resolveBoolFlag($withPersonalDevices, $withoutPersonalDevices, $devicesEnabled);
            $i18nManagementEnabled = $this->resolveBoolFlag($withI18n, $withoutI18n, false);
            $invitationsEnabled = $this->resolveBoolFlag(
                $withInvitations,
                $withoutInvitations,
                InstallPlan::defaultInvitationsEnabled($unitMode)
            );
            $usernameEnabled = $this->resolveBoolFlag(
                $withUsername,
                $withoutUsername,
                InstallPlan::defaultUsernameEnabled($unitMode, $membershipPolicy)
            );

            $customRoles = InstallPlan::parseRolesSpec($rawRoles);
            $customPermissions = InstallPlan::parsePermissionsSpec($rawPermissions);

            $extraFeatures = [];
            foreach ($this->registry->customFeatures() as $id => $descriptor) {
                $extraFeatures[$id] = $descriptor->defaultEnabled;
            }

            return new InstallPlan(
                unitMode: $unitMode,
                registrationApproval: $registrationApproval,
                devicesEnabled: $devicesEnabled,
                i18nManagementEnabled: $i18nManagementEnabled,
                invitationsEnabled: $invitationsEnabled,
                usernameEnabled: $usernameEnabled,
                membershipPolicy: $membershipPolicy,
                roles: InstallPlan::buildDefaultRoles(
                    unitMode: $unitMode,
                    registrationApproval: $registrationApproval,
                    devicesEnabled: $devicesEnabled,
                    i18nManagementEnabled: $i18nManagementEnabled,
                    customRoles: $customRoles,
                ),
                permissions: InstallPlan::buildDefaultPermissions($customPermissions, $customRoles),
                extraFeatures: $extraFeatures,
                deviceApiKeysEnabled: $deviceApiKeysEnabled,
                personalDevicesEnabled: $personalDevicesEnabled,
            );
        }

        // Interactive guided setup
        $chosenMode = $command->choice(
            'Select organizational units / groups operating model',
            [
                InstallPlan::UNIT_MODE_NONE => 'No visible groups (implicit single-unit on `main`; Spatie keeps teams=true)',
                InstallPlan::UNIT_MODE_INSTITUTIONAL => 'Institutional (predefined organizational units)',
                InstallPlan::UNIT_MODE_COLLABORATIVE => 'Collaborative (self-managed user-created units)',
            ],
            InstallPlan::UNIT_MODE_NONE
        );
        $unitMode = InstallPlan::normalizeUnitMode($chosenMode, InstallPlan::UNIT_MODE_NONE);

        $approvalPrompt = $unitMode === InstallPlan::UNIT_MODE_NONE
            ? 'Require manual admin role approval after self-registration (enables Registered waiting screen)?'
            : 'Require manual admin unit/role approval after self-registration (enables lobby + Registered waiting screen)?';
        $registrationApproval = $command->confirm(
            $approvalPrompt,
            InstallPlan::defaultRegistrationApproval($unitMode)
        );

        $membershipPolicy = 'invitation';
        if ($unitMode === InstallPlan::UNIT_MODE_COLLABORATIVE) {
            $chosenPolicy = $command->choice(
                'How should existing users join user-created units?',
                [
                    'invitation' => 'By invitation (target user accepts or declines)',
                    'direct' => 'Direct addition by unit administrator',
                ],
                'invitation'
            );
            $membershipPolicy = InstallPlan::normalizeMembershipPolicy($chosenPolicy);
        }

        $devicesEnabled = $command->confirm(
            'Enable hardware devices / IoT module (pairing, Kiosk mode, smart_tv & sensor roles)?',
            false
        );

        $deviceApiKeysEnabled = false;
        $personalDevicesEnabled = false;
        if ($devicesEnabled) {
            $deviceApiKeysEnabled = $command->confirm(
                'Enable static IoT API keys for headless devices (alongside PIN pairing)?',
                true
            );
            $personalDevicesEnabled = $command->confirm(
                'Enable personal devices linked to human users (VR, accessibility, elder care)?',
                true
            );
        }

        $i18nManagementEnabled = $command->confirm(
            'Enable language & translation administration screens (runtime EN/ES switching stays active either way)?',
            false
        );

        $invitationsEnabled = $command->confirm(
            'Enable single-use user invitation codes?',
            InstallPlan::defaultInvitationsEnabled($unitMode)
        );

        $usernameEnabled = $command->confirm(
            'Enable unique @username handle (hide email in invitations or peer-to-peer interactions)?',
            InstallPlan::defaultUsernameEnabled($unitMode, $membershipPolicy)
        );

        $rawCustomRoles = $command->ask(
            'Additional roles to seed (optional, e.g. editor:articles.edit+home.access,viewer)',
            ''
        );
        $rawCustomPermissions = $command->ask(
            'Additional permissions to seed (optional, comma-separated e.g. reports.export,billing.manage)',
            ''
        );

        $customRoles = InstallPlan::parseRolesSpec(is_string($rawCustomRoles) ? $rawCustomRoles : '');
        $customPermissions = InstallPlan::parsePermissionsSpec(is_string($rawCustomPermissions) ? $rawCustomPermissions : '');

        $extraFeatures = [];
        foreach ($this->registry->customFeatures() as $id => $descriptor) {
            $prompt = $descriptor->description !== ''
                ? "Enable {$descriptor->label} ({$descriptor->description})?"
                : "Enable {$descriptor->label}?";
            $extraFeatures[$id] = $command->confirm($prompt, $descriptor->defaultEnabled);
        }

        return new InstallPlan(
            unitMode: $unitMode,
            registrationApproval: $registrationApproval,
            devicesEnabled: $devicesEnabled,
            i18nManagementEnabled: $i18nManagementEnabled,
            invitationsEnabled: $invitationsEnabled,
            usernameEnabled: $usernameEnabled,
            membershipPolicy: $membershipPolicy,
            roles: InstallPlan::buildDefaultRoles(
                unitMode: $unitMode,
                registrationApproval: $registrationApproval,
                devicesEnabled: $devicesEnabled,
                i18nManagementEnabled: $i18nManagementEnabled,
                customRoles: $customRoles,
            ),
            permissions: InstallPlan::buildDefaultPermissions($customPermissions, $customRoles),
            extraFeatures: $extraFeatures,
            deviceApiKeysEnabled: $deviceApiKeysEnabled,
            personalDevicesEnabled: $personalDevicesEnabled,
        );
    }

    /**
     * Persist resolved `InstallPlan` into `config/usim.php` and live Laravel config.
     */
    public function applyConfig(InstallPlan $plan, ?string $configPath = null): void
    {
        $targetConfigPath = $configPath ?? config_path('usim.php');
        if ($this->files->isFile($targetConfigPath)) {
            $this->configPatcher->patch($targetConfigPath, $plan);
        }

        config($plan->toLiveConfig($this->registry));
    }

    /**
     * Persist resolved `InstallPlan` environment variables into `.env`.
     */
    public function applyEnv(InstallPlan $plan, string $envPath): void
    {
        if ($envPath !== '' && $this->files->isFile($envPath)) {
            $this->upsertEnvVariables($envPath, $plan->toEnvVariables($this->registry));
        }
    }

    /**
     * Convenience method persisting both `config/usim.php`, live config, and `.env`.
     */
    public function applyPlan(InstallPlan $plan, string $envPath = '', ?string $configPath = null): void
    {
        $this->applyConfig($plan, $configPath);
        $this->applyEnv($plan, $envPath);
    }

    /**
     * Legacy v4.1–v4.8 policy resolver kept for 100% backwards compatibility.
     *
     * @return array{
     *     user_mode: 'institutional'|'collaborative',
     *     username_enabled: bool,
     *     membership_policy: 'invitation'|'direct'
     * }|null
     */
    public function resolveFromCommand(Command $command, bool $inputInteractive = true): ?array
    {
        $rawMode = $command->option('user-mode');
        $withUsername = (bool) $command->option('with-username');
        $withoutUsername = (bool) $command->option('without-username');
        $rawMembership = $command->option('membership-policy');

        $hasExplicitFlags = (is_string($rawMode) && trim($rawMode) !== '')
            || $withUsername
            || $withoutUsername
            || (is_string($rawMembership) && trim($rawMembership) !== '');

        $isInteractive = $inputInteractive && ! (bool) $command->option('no-interaction');
        if (! $hasExplicitFlags && ! $isInteractive) {
            return null;
        }

        if ($hasExplicitFlags) {
            $mode = $this->normalizeLegacyMode($rawMode);
            $membership = InstallPlan::normalizeMembershipPolicy($rawMembership);
            $usernameEnabled = $withUsername ? true : ($withoutUsername ? false : false);

            return [
                'user_mode' => $mode,
                'username_enabled' => $usernameEnabled,
                'membership_policy' => $membership,
            ];
        }

        $chosenMode = $command->choice(
            'Select user & unit operating model',
            [
                'institutional' => 'Institutional (predefined units + lobby approval)',
                'collaborative' => 'Collaborative (direct entry to general + self-managed units)',
            ],
            'institutional'
        );
        $mode = $this->normalizeLegacyMode($chosenMode);

        $membership = 'invitation';
        if ($mode === 'collaborative') {
            $chosenPolicy = $command->choice(
                'How should existing users join user-created units?',
                [
                    'invitation' => 'By invitation (target user accepts or declines)',
                    'direct' => 'Direct addition by unit administrator',
                ],
                'invitation'
            );
            $membership = InstallPlan::normalizeMembershipPolicy($chosenPolicy);
        }

        $usernameEnabled = $command->confirm(
            'Enable unique @username identification (also usable for login and unit invitations)?',
            $mode === 'collaborative'
        );

        return [
            'user_mode' => $mode,
            'username_enabled' => $usernameEnabled,
            'membership_policy' => $membership,
        ];
    }

    /**
     * Legacy v4.1–v4.8 applier kept for 100% backwards compatibility.
     *
     * @param  array{
     *     user_mode: 'institutional'|'collaborative',
     *     username_enabled: bool,
     *     membership_policy: 'invitation'|'direct'
     * }  $selection
     */
    public function apply(array $selection, string $envPath = '', ?string $configPath = null): void
    {
        $isCollaborative = $selection['user_mode'] === 'collaborative';
        $usernameEnabled = $selection['username_enabled'];
        $membershipPolicy = $selection['membership_policy'];

        $envPairs = [
            'USIM_USERNAME_ENABLED' => $usernameEnabled ? 'true' : 'false',
            'USIM_UNITS_PREDEFINED' => $isCollaborative ? 'false' : 'true',
            'USIM_REGISTRATION_MODE' => $isCollaborative ? 'direct' : 'lobby',
            'USIM_SELF_MANAGED_UNITS_ENABLED' => $isCollaborative ? 'true' : 'false',
            'USIM_UNIT_MEMBERSHIP_POLICY' => $membershipPolicy,
        ];

        if ($envPath !== '' && $this->files->isFile($envPath)) {
            $this->upsertEnvVariables($envPath, $envPairs);
        }

        $targetConfigPath = $configPath ?? config_path('usim.php');
        if ($this->files->isFile($targetConfigPath)) {
            $this->patchLegacyPublishedConfig($targetConfigPath, $isCollaborative, $usernameEnabled, $membershipPolicy);
        }

        config([
            'usim.identity.username.enabled' => $usernameEnabled,
            'usim.units.predefined' => ! $isCollaborative,
            'usim.units.registration_mode' => $isCollaborative ? 'direct' : 'lobby',
            'usim.units.self_managed.enabled' => $isCollaborative,
            'usim.units.self_managed.membership_policy' => $membershipPolicy,
        ]);

        if ($isCollaborative) {
            /** @var array<int, string> $existingMemberPerms */
            $existingMemberPerms = is_array(config('usim.roles.member.permissions'))
                ? config('usim.roles.member.permissions')
                : ['home.access'];

            if (! in_array('units.my_units_manager.access', $existingMemberPerms, true)) {
                $existingMemberPerms[] = 'units.my_units_manager.access';
                config(['usim.roles.member.permissions' => array_values($existingMemberPerms)]);
            }
        }
    }

    private function resolveBoolFlag(bool $withFlag, bool $withoutFlag, bool $default): bool
    {
        if ($withFlag) {
            return true;
        }

        if ($withoutFlag) {
            return false;
        }

        return $default;
    }

    /**
     * @return 'institutional'|'collaborative'
     */
    private function normalizeLegacyMode(mixed $raw): string
    {
        return is_string($raw) && strtolower(trim($raw)) === 'collaborative'
            ? 'collaborative'
            : 'institutional';
    }

    /**
     * @param  array<string, string>  $pairs
     */
    private function upsertEnvVariables(string $envPath, array $pairs): void
    {
        $contents = $this->files->get($envPath);

        foreach ($pairs as $key => $value) {
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            if (preg_match($pattern, $contents) === 1) {
                $contents = (string) preg_replace($pattern, "{$key}={$value}", $contents);
            } else {
                $contents = rtrim($contents)."\n{$key}={$value}\n";
            }
        }

        $this->files->put($envPath, $contents);
    }

    private function patchLegacyPublishedConfig(
        string $configPath,
        bool $isCollaborative,
        bool $usernameEnabled,
        string $membershipPolicy,
    ): void {
        $contents = $this->files->get($configPath);

        $replacements = [
            "env('USIM_USERNAME_ENABLED', false)" => sprintf("env('USIM_USERNAME_ENABLED', %s)", $usernameEnabled ? 'true' : 'false'),
            "env('USIM_UNITS_PREDEFINED', true)" => sprintf("env('USIM_UNITS_PREDEFINED', %s)", $isCollaborative ? 'false' : 'true'),
            "env('USIM_REGISTRATION_MODE', 'lobby')" => sprintf("env('USIM_REGISTRATION_MODE', '%s')", $isCollaborative ? 'direct' : 'lobby'),
            "env('USIM_SELF_MANAGED_UNITS_ENABLED', false)" => sprintf("env('USIM_SELF_MANAGED_UNITS_ENABLED', %s)", $isCollaborative ? 'true' : 'false'),
            "env('USIM_UNIT_MEMBERSHIP_POLICY', 'invitation')" => sprintf("env('USIM_UNIT_MEMBERSHIP_POLICY', '%s')", $membershipPolicy),
        ];

        $contents = str_replace(array_keys($replacements), array_values($replacements), $contents);

        if ($isCollaborative && ! str_contains($contents, 'units.my_units_manager.access')) {
            $contents = str_replace(
                "'permissions' => ['home.access'],",
                "'permissions' => ['home.access', 'units.my_units_manager.access'],",
                $contents,
            );
        }

        $this->files->put($configPath, $contents);
    }
}
