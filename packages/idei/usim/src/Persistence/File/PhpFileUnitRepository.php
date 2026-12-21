<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Illuminate\Support\Facades\File;

/**
 * Filesystem-backed UnitRepositoryInterface storing organizational units in `usim_units.json`
 * and bootstrapping from `config('usim.units.structure')` when the manifest does not exist yet.
 */
class PhpFileUnitRepository implements UnitRepositoryInterface
{
    private const MANIFEST_FILENAME = 'usim_units.json';

    private readonly string $storagePath;

    public function __construct(
        ?string $storagePath = null,
        private readonly bool $seedFromConfigWhenMissing = true,
    ) {
        $this->storagePath = AccessControlCollectionEvaluator::resolveStorageDirectory($storagePath);
    }

    public function all(bool $operationalOnly = false): array
    {
        return AccessControlCollectionEvaluator::sortUnits($this->readAllMap(), $operationalOnly);
    }

    public function findById(int|string $id): ?UnitRecord
    {
        return $this->findBySlug((string) $id);
    }

    public function findBySlug(string $slug): ?UnitRecord
    {
        $normalized = trim($slug);
        if ($normalized === '') {
            return null;
        }

        return $this->readAllMap()[$normalized] ?? null;
    }

    public function findBySlugs(array $slugs): array
    {
        $map = $this->readAllMap();
        $matched = [];

        foreach ($slugs as $slug) {
            $normalized = trim($slug);
            if ($normalized !== '' && isset($map[$normalized])) {
                $matched[$normalized] = $map[$normalized];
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
        foreach ($this->readAllMap() as $unit) {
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

        $map = $this->readAllMap();
        $existing = $map[$slug] ?? null;
        $type = $unit->type !== null && trim($unit->type) !== '' ? trim($unit->type) : $existing?->type;
        $candidateParent = $unit->parentSlug !== null ? trim($unit->parentSlug) : '';
        $resolvedParent = ($candidateParent !== '' && $candidateParent !== $slug && isset($map[$candidateParent]))
            ? $candidateParent
            : null;

        $stored = new UnitRecord(
            slug: $slug,
            type: $type,
            parentSlug: $resolvedParent,
            id: $unit->id ?? ($existing->id ?? $slug),
            parentId: $resolvedParent !== null ? ($map[$resolvedParent]->id ?? $resolvedParent) : null,
            name: $unit->name !== null ? $this->optionalText($unit->name) : $existing?->name,
            description: $unit->description !== null ? $this->optionalText($unit->description) : $existing?->description,
            icon: $unit->icon !== null ? $this->optionalText($unit->icon) : $existing?->icon,
            createdBy: $unit->createdBy ?? $existing?->createdBy,
            isPredefined: $unit->isPredefined || ($existing !== null && $existing->isPredefined && $unit->createdBy === null),
        );

        $map[$slug] = $stored;
        $this->writeManifest($map);

        return $stored;
    }

    public function delete(string $slug): bool
    {
        $normalized = trim($slug);
        $map = $this->readAllMap();

        if ($normalized === '' || ! isset($map[$normalized])) {
            return false;
        }

        $map = $this->detachChildren($map, [$normalized]);
        unset($map[$normalized]);
        $this->writeManifest($map);

        return true;
    }

    public function deleteNotInSlugs(array $keptSlugs): int
    {
        $map = $this->readAllMap();
        $keptMap = array_fill_keys(array_map('trim', $keptSlugs), true);
        $obsolete = [];

        foreach ($map as $slug => $record) {
            if (! isset($keptMap[$slug]) && $record->createdBy === null) {
                $obsolete[] = $slug;
            }
        }

        return $this->pruneObsolete($map, $obsolete);
    }

    public function deletePredefinedNotInSlugs(array $keptSlugs): int
    {
        $map = $this->readAllMap();
        $keptMap = array_fill_keys(array_map('trim', $keptSlugs), true);
        $obsolete = [];

        foreach ($map as $slug => $record) {
            if (! isset($keptMap[$slug]) && $record->isPredefined && $record->createdBy === null) {
                $obsolete[] = $slug;
            }
        }

        return $this->pruneObsolete($map, $obsolete);
    }

    /**
     * @param  array<string, UnitRecord>  $map
     * @param  list<string>  $obsolete
     */
    private function pruneObsolete(array $map, array $obsolete): int
    {
        if ($obsolete === []) {
            return 0;
        }

        $map = $this->detachChildren($map, $obsolete);
        foreach ($obsolete as $slug) {
            unset($map[$slug]);
        }

        $this->writeManifest($map);

        return count($obsolete);
    }

    /**
     * @return array<string, UnitRecord>
     */
    private function readAllMap(): array
    {
        $manifest = $this->manifestPath();
        if (! is_file($manifest)) {
            return $this->seedFromConfigWhenMissing ? $this->seedFromConfig() : [];
        }

        $decoded = json_decode(File::get($manifest), true);
        if (! is_array($decoded)) {
            return $this->seedFromConfigWhenMissing ? $this->seedFromConfig() : [];
        }

        return $this->parseItems($decoded);
    }

    /**
     * @param  array<mixed>  $items
     * @return array<string, UnitRecord>
     */
    private function parseItems(array $items): array
    {
        $rawEntries = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['slug'] ?? null)) {
                continue;
            }

            $slug = trim($item['slug']);
            if ($slug === '') {
                continue;
            }

            $createdBy = is_int($item['created_by'] ?? null) || is_string($item['created_by'] ?? null)
                ? $item['created_by']
                : null;

            $rawEntries[$slug] = [
                'type' => $this->optionalMixedString($item['type'] ?? null),
                'parent' => is_string($item['parent_slug'] ?? null) ? trim($item['parent_slug']) : '',
                'name' => $this->optionalMixedString($item['name'] ?? null),
                'description' => $this->optionalMixedString($item['description'] ?? null),
                'icon' => $this->optionalMixedString($item['icon'] ?? null),
                'created_by' => $createdBy,
                'is_predefined' => (bool) ($item['is_predefined'] ?? false),
            ];
        }

        return $this->buildValidatedHierarchy($rawEntries);
    }

    /**
     * @return array<string, UnitRecord>
     */
    private function seedFromConfig(): array
    {
        $structure = config('usim.units.structure', []);
        if (! is_array($structure)) {
            return [];
        }

        $rawEntries = [];
        foreach ($structure as $rawSlug => $meta) {
            $slug = trim((string) $rawSlug);
            if ($slug === '' || ! is_array($meta)) {
                continue;
            }

            $rawEntries[$slug] = [
                'type' => $this->optionalMixedString($meta['type'] ?? null),
                'parent' => is_string($meta['parent'] ?? null) ? trim($meta['parent']) : '',
                'name' => $this->optionalMixedString($meta['name'] ?? null),
                'description' => $this->optionalMixedString($meta['description'] ?? null),
                'icon' => $this->optionalMixedString($meta['icon'] ?? null),
                'created_by' => null,
                'is_predefined' => true,
            ];
        }

        return $this->buildValidatedHierarchy($rawEntries);
    }

    /**
     * @param  array<string, array{
     *     type: ?string,
     *     parent: string,
     *     name: ?string,
     *     description: ?string,
     *     icon: ?string,
     *     created_by: int|string|null,
     *     is_predefined: bool
     * }>  $entries
     * @return array<string, UnitRecord>
     */
    private function buildValidatedHierarchy(array $entries): array
    {
        $map = [];
        foreach ($entries as $slug => $entry) {
            $parent = $entry['parent'];
            $validParent = ($parent !== '' && $parent !== $slug && isset($entries[$parent])) ? $parent : null;

            $map[$slug] = new UnitRecord(
                slug: $slug,
                type: $entry['type'],
                parentSlug: $validParent,
                id: $slug,
                parentId: $validParent,
                name: $entry['name'],
                description: $entry['description'],
                icon: $entry['icon'],
                createdBy: $entry['created_by'],
                isPredefined: $entry['is_predefined'],
            );
        }

        return $map;
    }

    /**
     * @param  array<string, UnitRecord>  $map
     * @param  list<string>  $obsoleteSlugs
     * @return array<string, UnitRecord>
     */
    private function detachChildren(array $map, array $obsoleteSlugs): array
    {
        $targets = array_fill_keys($obsoleteSlugs, true);

        foreach ($map as $slug => $record) {
            if ($record->parentSlug !== null && isset($targets[$record->parentSlug])) {
                $map[$slug] = new UnitRecord(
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

        return $map;
    }

    private function optionalText(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? trim($value) : null;
    }

    private function optionalMixedString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @param  array<string, UnitRecord>  $map
     */
    private function writeManifest(array $map): void
    {
        if (! File::exists($this->storagePath)) {
            File::makeDirectory($this->storagePath, 0755, true);
        }

        $payload = array_map(
            static fn (UnitRecord $unit): array => $unit->toDatasetItem(),
            array_values($map)
        );

        File::put(
            $this->manifestPath(),
            (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
        );
    }

    private function manifestPath(): string
    {
        return $this->storagePath.DIRECTORY_SEPARATOR.self::MANIFEST_FILENAME;
    }
}
