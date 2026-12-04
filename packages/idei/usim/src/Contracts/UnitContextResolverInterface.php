<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts;

use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Models\UsimUnit;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Resolves and applies active organizational units / teams for requests.
 */
interface UnitContextResolverInterface
{
    /**
     * Resolve the unit the given user should operate in, without applying it.
     */
    public function resolveUserUnit(?Authenticatable $user, ?string $slug): UsimUnit|UnitRecord|null;

    /**
     * Resolve the unit context for the given user and apply it as the current permissions team.
     */
    public function applyUserUnit(?Authenticatable $user, ?string $slug): UsimUnit|UnitRecord|null;

    /**
     * Return operational units accessible by the given user (or currently authenticated user when null).
     *
     * @return list<UnitRecord>
     */
    public function availableOperationalUnits(?Authenticatable $user = null): array;

    /**
     * Return the unit slugs and assigned role names for the given user.
     *
     * @return array<string, list<string>>
     */
    public function userUnitsWithRoles(Authenticatable $user): array;
}
