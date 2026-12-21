<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\DTOs\Persistence\UnitRecord;

/**
 * ORM-agnostic repository port for managing organizational units (teams).
 */
interface UnitRepositoryInterface
{
    /**
     * List units in deterministic order.
     *
     * @return list<UnitRecord>
     */
    public function all(bool $operationalOnly = false): array;

    public function findById(int|string $id): ?UnitRecord;

    public function findBySlug(string $slug): ?UnitRecord;

    /**
     * Fetch units indexed by slug for a list of unit slugs.
     *
     * @param  list<string>  $slugs
     * @return array<string, UnitRecord>
     */
    public function findBySlugs(array $slugs): array;

    public function hasOperationalUnits(): bool;

    public function firstOperational(): ?UnitRecord;

    /**
     * Create or update a unit by slug, linking its parent via $unit->parentSlug when provided.
     */
    public function upsert(UnitRecord $unit): UnitRecord;

    /**
     * Delete a unit by slug after detaching any direct child units to prevent cascade loss.
     */
    public function delete(string $slug): bool;

    /**
     * Delete all units whose slug is not in $keptSlugs, detaching children of deleted units first.
     *
     * @param  list<string>  $keptSlugs
     */
    public function deleteNotInSlugs(array $keptSlugs): int;

    /**
     * Delete only predefined/config-managed units (`is_predefined = true` and `created_by IS NULL`)
     * whose slug is not in $keptSlugs, preserving runtime user-created units.
     *
     * @param  list<string>  $keptSlugs
     */
    public function deletePredefinedNotInSlugs(array $keptSlugs): int;
}
