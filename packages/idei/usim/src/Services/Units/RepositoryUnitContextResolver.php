<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Units;

use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;

/**
 * ORM-agnostic UnitContextResolverInterface backed by UnitRepositoryInterface and UserRepositoryInterface.
 */
class RepositoryUnitContextResolver implements UnitContextResolverInterface
{
    private readonly UnitRepositoryInterface $units;

    private readonly UserRepositoryInterface $users;

    public function __construct(
        ?UnitRepositoryInterface $units = null,
        ?UserRepositoryInterface $users = null,
    ) {
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->users = $users ?? app(UserRepositoryInterface::class);
    }

    public function resolveUserUnit(?Authenticatable $user, ?string $slug): ?UnitRecord
    {
        if ($user === null) {
            return null;
        }

        $isRoot = method_exists($user, 'isRoot') && $user->isRoot();
        $allowedSlugs = $isRoot ? null : $this->resolveUserAllowedSlugs($user);

        foreach ([$slug, UIStateManager::getActiveUnit()] as $candidate) {
            $matched = $this->matchSlugCandidate($candidate, $allowedSlugs);
            if ($matched !== null) {
                return $matched;
            }
        }

        $teamMatched = $this->matchCurrentTeamId($allowedSlugs);
        if ($teamMatched !== null) {
            return $teamMatched;
        }

        return $this->fallbackUnit($isRoot, $allowedSlugs);
    }

    public function applyUserUnit(?Authenticatable $user, ?string $slug): ?UnitRecord
    {
        $unit = $this->resolveUserUnit($user, $slug);
        if ($unit !== null && function_exists('setPermissionsTeamId')) {
            setPermissionsTeamId($unit->id ?? $unit->slug);
        }

        return $unit;
    }

    /**
     * @return list<UnitRecord>
     */
    public function availableOperationalUnits(?Authenticatable $user = null): array
    {
        if (! UsimConfig::unitsPolicy()->enabled) {
            return [];
        }

        $targetUser = $user ?? (Auth::check() ? Auth::user() : null);
        if ($targetUser === null) {
            return [];
        }

        $nonSystemUnits = array_values(array_filter(
            $this->units->all(operationalOnly: false),
            static fn (UnitRecord $unit): bool => $unit->type !== 'system',
        ));
        if (method_exists($targetUser, 'isRoot') && $targetUser->isRoot()) {
            return $nonSystemUnits;
        }

        $allowedSlugs = $this->resolveUserAllowedSlugs($targetUser);
        if ($allowedSlugs === []) {
            return [];
        }

        return array_values(array_filter(
            $nonSystemUnits,
            static fn (UnitRecord $unit): bool => isset($allowedSlugs[$unit->slug]),
        ));
    }

    /**
     * @return array<string, list<string>>
     */
    public function userUnitsWithRoles(Authenticatable $user): array
    {
        $authId = $user->getAuthIdentifier();
        if (! is_int($authId) && ! is_string($authId)) {
            return [];
        }

        $record = $this->users->find($authId);

        return $record !== null ? $record->unitRoles : [];
    }

    /**
     * @return array<string, bool>
     */
    private function resolveUserAllowedSlugs(Authenticatable $user): array
    {
        $authId = $user->getAuthIdentifier();
        if (! is_int($authId) && ! is_string($authId)) {
            return [];
        }

        $record = $this->users->find($authId);
        if ($record === null) {
            return [];
        }

        return array_fill_keys(array_keys($record->unitRoles), true);
    }

    /**
     * @param  array<string, bool>|null  $allowedSlugs
     */
    private function matchSlugCandidate(?string $slug, ?array $allowedSlugs): ?UnitRecord
    {
        if ($slug === null || trim($slug) === '') {
            return null;
        }

        $clean = trim($slug);
        if ($allowedSlugs !== null && ! isset($allowedSlugs[$clean])) {
            return null;
        }

        return $this->units->findBySlug($clean);
    }

    /**
     * @param  array<string, bool>|null  $allowedSlugs
     */
    private function matchCurrentTeamId(?array $allowedSlugs): ?UnitRecord
    {
        if (! function_exists('getPermissionsTeamId')) {
            return null;
        }

        $teamId = getPermissionsTeamId();
        if (! is_int($teamId) && (! is_string($teamId) || trim($teamId) === '')) {
            return null;
        }

        $found = $this->units->findById($teamId);
        if ($found === null) {
            return null;
        }

        if ($allowedSlugs !== null && ! isset($allowedSlugs[$found->slug])) {
            return null;
        }

        return $found;
    }

    /**
     * @param  array<string, bool>|null  $allowedSlugs
     */
    private function fallbackUnit(bool $isRoot, ?array $allowedSlugs): ?UnitRecord
    {
        if ($isRoot) {
            return $this->units->firstOperational() ?? $this->units->findBySlug('main');
        }

        if ($allowedSlugs === null || $allowedSlugs === []) {
            return null;
        }

        $firstAny = null;
        foreach ($this->units->all(operationalOnly: false) as $unit) {
            if (! isset($allowedSlugs[$unit->slug])) {
                continue;
            }
            $firstAny ??= $unit;
            if ($unit->type !== 'system') {
                return $unit;
            }
        }

        return $firstAny;
    }
}
