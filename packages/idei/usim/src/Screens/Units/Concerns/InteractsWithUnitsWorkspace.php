<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Units\Concerns;

use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screen;
use Idei\Usim\Services\Units\UnitGovernancePolicy;
use Idei\Usim\Services\Units\UnitWorkspaceService;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Support\Facades\Auth;

/**
 * Shared helpers for modular unit workspace screens and modals.
 *
 * @mixin Screen
 */
trait InteractsWithUnitsWorkspace
{
    public static function isFeatureEnabled(): bool
    {
        return UsimConfig::unitsPolicy()->isSelfManagedEnabled();
    }

    public static function authorize(): bool
    {
        return Auth::check() && static::isFeatureEnabled();
    }

    protected function resolveCurrentUserRecord(UserRepositoryInterface $users): ?UserRecord
    {
        $authId = Auth::id();
        if (! is_int($authId) && ! is_string($authId)) {
            return null;
        }

        return $users->find($authId);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    protected function buildUnitIconOptions(): array
    {
        $options = [];
        foreach (UnitGovernancePolicy::allowedIcons() as $icon) {
            $options[] = [
                'value' => $icon,
                'label' => ucfirst(str_replace('-', ' ', $icon)),
            ];
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $keys
     */
    protected function readStringInput(array $params, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($params[$key]) && is_scalar($params[$key])) {
                return trim((string) $params[$key]);
            }
        }

        return '';
    }

    /**
     * @return list<string>
     */
    protected function readRoleSelection(mixed $raw): array
    {
        if (is_string($raw)) {
            $trimmed = trim($raw);

            return $trimmed !== '' ? [$trimmed] : [];
        }

        if (! is_array($raw)) {
            return [];
        }

        $roles = [];
        foreach ($raw as $entry) {
            if (is_string($entry) && trim($entry) !== '') {
                $roles[trim($entry)] = true;
            }
        }

        return array_keys($roles);
    }

    protected function broadcastWorkspaceMutation(string $operation, ?string $unitSlug = null): void
    {
        event(new UsimEvent('units_workspace_updated', [
            'operation' => $operation,
            'unit_slug' => $unitSlug,
        ]));

        $this->notifyTopicChanged(UnitWorkspaceService::TOPIC, [
            'operation' => $operation,
            'unit_slug' => $unitSlug,
            'version' => (string) microtime(true),
        ]);
    }
}
