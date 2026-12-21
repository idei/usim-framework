<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;

/**
 * Ephemeral in-memory UnitRepositoryInterface implementation for testing and non-SQL runtimes.
 */
class InMemoryUnitRepository implements UnitRepositoryInterface
{
    /** @var array<string, UnitRecord> */
    private array $units = [];

    /**
     * @param  list<UnitRecord>  $seed
     */
    public function __construct(array $seed = [])
    {
        foreach ($seed as $unit) {
            $this->upsert($unit);
        }
    }

    public function all(bool $operationalOnly = false): array
    {
        return AccessControlCollectionEvaluator::sortUnits($this->units, $operationalOnly);
    }

    public function findById(int|string $id): ?UnitRecord
    {
        $needle = trim((string) $id);
        if ($needle === '') {
            return null;
        }

        if (isset($this->units[$needle])) {
            return $this->units[$needle];
        }

        foreach ($this->units as $unit) {
            if ((string) $unit->identifier() === $needle) {
                return $unit;
            }
        }

        return null;
    }

    public function findBySlug(string $slug): ?UnitRecord
    {
        $normalized = trim($slug);
        if ($normalized === '') {
            return null;
        }

        return $this->units[$normalized] ?? null;
    }

    public function findBySlugs(array $slugs): array
    {
        $matched = [];
        foreach ($slugs as $slug) {
            $found = $this->findBySlug($slug);
            if ($found !== null) {
                $matched[$found->slug] = $found;
            }
        }

        return $matched;
    }

    public function hasOperationalUnits(): bool
    {
        return $this->firstOperational() !== null;
    }

    public function firstOperational(): ?UnitRecord
    {
        foreach ($this->units as $unit) {
            if ($unit->isOperational()) {
                return $unit;
            }
        }

        return null;
    }

    public function upsert(UnitRecord $unit): UnitRecord
    {
        $slug = trim($unit->slug);
        if ($slug === '') {
            throw new \InvalidArgumentException('Unit slug cannot be empty.');
        }

        $existing = $this->units[$slug] ?? null;
        $type = $unit->type !== null && trim($unit->type) !== '' ? trim($unit->type) : $existing?->type;
        $candidateParent = $unit->parentSlug !== null ? trim($unit->parentSlug) : '';
        $resolvedParent = ($candidateParent !== '' && $candidateParent !== $slug && isset($this->units[$candidateParent]))
            ? $candidateParent
            : null;

        $stored = new UnitRecord(
            slug: $slug,
            type: $type,
            parentSlug: $resolvedParent,
            id: $unit->id ?? ($existing->id ?? $slug),
            parentId: $resolvedParent !== null ? ($this->units[$resolvedParent]->id ?? $resolvedParent) : null,
            name: $unit->name !== null ? $this->optionalText($unit->name) : $existing?->name,
            description: $unit->description !== null ? $this->optionalText($unit->description) : $existing?->description,
            icon: $unit->icon !== null ? $this->optionalText($unit->icon) : $existing?->icon,
            createdBy: $unit->createdBy ?? $existing?->createdBy,
            isPredefined: $unit->isPredefined || ($existing !== null && $existing->isPredefined && $unit->createdBy === null),
        );

        $this->units[$slug] = $stored;

        return $stored;
    }

    public function delete(string $slug): bool
    {
        $normalized = trim($slug);
        if ($normalized === '' || ! isset($this->units[$normalized])) {
            return false;
        }

        $this->detachChildrenOf([$normalized]);
        unset($this->units[$normalized]);

        return true;
    }

    public function deleteNotInSlugs(array $keptSlugs): int
    {
        $keptMap = array_fill_keys(array_map('trim', $keptSlugs), true);
        $obsoleteSlugs = [];

        foreach ($this->units as $slug => $record) {
            if (! isset($keptMap[$slug]) && $record->createdBy === null) {
                $obsoleteSlugs[] = $slug;
            }
        }

        return $this->pruneObsolete($obsoleteSlugs);
    }

    public function deletePredefinedNotInSlugs(array $keptSlugs): int
    {
        $keptMap = array_fill_keys(array_map('trim', $keptSlugs), true);
        $obsoleteSlugs = [];

        foreach ($this->units as $slug => $record) {
            if (! isset($keptMap[$slug]) && $record->isPredefined && $record->createdBy === null) {
                $obsoleteSlugs[] = $slug;
            }
        }

        return $this->pruneObsolete($obsoleteSlugs);
    }

    /**
     * @param  list<string>  $obsoleteSlugs
     */
    private function pruneObsolete(array $obsoleteSlugs): int
    {
        if ($obsoleteSlugs === []) {
            return 0;
        }

        $this->detachChildrenOf($obsoleteSlugs);
        foreach ($obsoleteSlugs as $obsolete) {
            unset($this->units[$obsolete]);
        }

        return count($obsoleteSlugs);
    }

    /**
     * @param  list<string>  $parentSlugs
     */
    private function detachChildrenOf(array $parentSlugs): void
    {
        $targets = array_fill_keys($parentSlugs, true);

        foreach ($this->units as $slug => $record) {
            if ($record->parentSlug !== null && isset($targets[$record->parentSlug])) {
                $this->units[$slug] = new UnitRecord(
                    slug: $record->slug,
                    type: $record->type,
                    parentSlug: null,
                    id: $record->id,
                    parentId: null,
                    name: $record->name,
                    description: $record->description,
                    icon: $record->icon,
                    createdBy: $record->createdBy,
                    isPredefined: $record->isPredefined,
                );
            }
        }
    }

    private function optionalText(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? trim($value) : null;
    }
}
