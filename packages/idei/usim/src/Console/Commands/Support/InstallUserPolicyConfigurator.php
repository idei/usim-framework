<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

/**
 * Configures user identity (`username`), registration onboarding (`lobby` vs `direct`),
 * and self-managed unit governance during `php artisan usim:install`.
 */
final class InstallUserPolicyConfigurator
{
    public function __construct(
        private readonly Filesystem $files = new Filesystem,
    ) {}

    /**
     * Resolve policy selections from CLI flags or interactive prompts without blocking `--no-interaction`.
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
            $mode = $this->normalizeMode($rawMode);
            $membership = $this->normalizeMembership($rawMembership);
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
        $mode = $this->normalizeMode($chosenMode);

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
            $membership = $this->normalizeMembership($chosenPolicy);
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
     * Persist resolved policy selections into `.env`, `config/usim.php`, and live Laravel config.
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
            $this->patchPublishedConfig($targetConfigPath, $isCollaborative, $usernameEnabled, $membershipPolicy);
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

    /**
     * @return 'institutional'|'collaborative'
     */
    private function normalizeMode(mixed $raw): string
    {
        return is_string($raw) && strtolower(trim($raw)) === 'collaborative'
            ? 'collaborative'
            : 'institutional';
    }

    /**
     * @return 'invitation'|'direct'
     */
    private function normalizeMembership(mixed $raw): string
    {
        return is_string($raw) && strtolower(trim($raw)) === 'direct'
            ? 'direct'
            : 'invitation';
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

    private function patchPublishedConfig(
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
