<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Units;

use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\UnitsServiceInterface;
use Idei\Usim\Contracts\UnitSyncResult;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Support\UsimConfig;

/**
 * ORM-agnostic implementation of UnitsServiceInterface backed by UnitRepositoryInterface.
 */
class UnitsSyncService implements UnitsServiceInterface
{
    private readonly UnitRepositoryInterface $units;

    private readonly UnitTranslationGenerator $translationGenerator;

    public function __construct(
        ?UnitRepositoryInterface $units = null,
        ?UnitTranslationGenerator $translationGenerator = null,
    ) {
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->translationGenerator = $translationGenerator ?? app(UnitTranslationGenerator::class);
    }

    public function isTeamsEnabled(): bool
    {
        return (bool) config('permission.teams', false);
    }

    /**
     * @param array<string, array{
     *     type?: string|null,
     *     parent?: string|null,
     *     icon?: string|null,
     *     name?: string|null,
     *     description?: string|null,
     *     default_translations?: array<string, mixed>
     * }>|null $structure
     * @param  (callable(int $current, int $total, string $slug): void)|null  $onProgress
     */
    public function sync(?array $structure = null, ?callable $onProgress = null, ?string $baseLangPath = null): UnitSyncResult
    {
        if (! $this->isTeamsEnabled()) {
            return UnitSyncResult::skipped(
                'Units are disabled in the Spatie (permission.php) configuration. Skipping unit synchronization.'
            );
        }

        $resolvedStructure = $structure ?? $this->getEffectiveStructure();
        $configuredSlugs = array_values(array_map('strval', array_keys($resolvedStructure)));

        $deletedCount = $this->deleteObsoleteUnits($configuredSlugs);
        $upsertedCount = $this->upsertUnits($resolvedStructure, $onProgress);
        $hierarchyUpdatedCount = $this->updateHierarchy($resolvedStructure);
        $generatedFiles = $this->syncTranslations($resolvedStructure, 'unit', $baseLangPath);

        return new UnitSyncResult(
            skipped: false,
            deletedCount: $deletedCount,
            upsertedCount: $upsertedCount,
            hierarchyUpdatedCount: $hierarchyUpdatedCount,
            generatedTranslationFiles: $generatedFiles,
        );
    }

    /**
     * @param  array<int, string>  $configuredSlugs
     */
    public function deleteObsoleteUnits(array $configuredSlugs): int
    {
        $policy = UsimConfig::unitsPolicy();
        if (! $policy->predefined || $policy->selfManaged->enabled) {
            return $this->units->deletePredefinedNotInSlugs(array_values($configuredSlugs));
        }

        return $this->units->deleteNotInSlugs(array_values($configuredSlugs));
    }

    /**
     * @param array<string, array{
     *     type?: string|null,
     *     parent?: string|null,
     *     icon?: string|null,
     *     name?: string|null,
     *     description?: string|null,
     *     default_translations?: array<string, mixed>
     * }> $structure
     * @param  (callable(int $current, int $total, string $slug): void)|null  $onProgress
     */
    public function upsertUnits(array $structure, ?callable $onProgress = null): int
    {
        $total = count($structure);
        $current = 0;

        foreach ($structure as $rawSlug => $data) {
            $slug = trim((string) $rawSlug);
            if ($slug === '') {
                continue;
            }

            $existing = $this->units->findBySlug($slug);
            $this->units->upsert(new UnitRecord(
                slug: $slug,
                type: $data['type'] ?? null,
                parentSlug: $existing?->parentSlug,
                name: isset($data['name']) && is_string($data['name']) ? $data['name'] : $existing?->name,
                description: isset($data['description']) && is_string($data['description']) ? $data['description'] : $existing?->description,
                icon: isset($data['icon']) && is_string($data['icon']) ? $data['icon'] : $existing?->icon,
                isPredefined: true,
            ));

            $current++;
            if ($onProgress !== null) {
                $onProgress($current, $total, $slug);
            }
        }

        return $current;
    }

    /**
     * @param array<string, array{
     *     type?: string|null,
     *     parent?: string|null,
     *     icon?: string|null,
     *     name?: string|null,
     *     description?: string|null,
     *     default_translations?: array<string, mixed>
     * }> $structure
     */
    public function updateHierarchy(array $structure): int
    {
        $updated = 0;

        foreach ($structure as $rawSlug => $data) {
            $slug = trim((string) $rawSlug);
            if ($slug === '') {
                continue;
            }

            $existing = $this->units->findBySlug($slug);
            $type = $existing !== null ? $existing->type : ($data['type'] ?? null);
            $parentSlug = isset($data['parent']) && is_string($data['parent']) && trim($data['parent']) !== ''
                ? trim($data['parent'])
                : null;

            $this->units->upsert(new UnitRecord(
                slug: $slug,
                type: $type,
                parentSlug: $parentSlug,
                name: $existing?->name,
                description: $existing?->description,
                icon: isset($data['icon']) && is_string($data['icon']) ? $data['icon'] : $existing?->icon,
                isPredefined: true,
            ));

            $updated++;
        }

        return $updated;
    }

    /**
     * @param array<string, array{
     *     type?: string|null,
     *     parent?: string|null,
     *     default_translations?: array<string, mixed>
     * }> $structure
     * @return array<int, string>
     */
    public function syncTranslations(array $structure, string $filePrefix = 'unit', ?string $baseLangPath = null): array
    {
        return $this->translationGenerator->generate($structure, $filePrefix, $baseLangPath);
    }

    /**
     * @return array<string, array{
     *     type?: string|null,
     *     parent?: string|null,
     *     icon?: string|null,
     *     name?: string|null,
     *     description?: string|null,
     *     default_translations?: array<string, mixed>
     * }>
     */
    public function getStructure(): array
    {
        $structure = config('usim.units.structure', []);

        /** @var array<string, array{
         *     type?: string|null,
         *     parent?: string|null,
         *     icon?: string|null,
         *     name?: string|null,
         *     description?: string|null,
         *     default_translations?: array<string, mixed>
         * }> $resolved
         */
        $resolved = is_array($structure) ? $structure : [];

        return $resolved;
    }

    /**
     * Resolve effective config structure honoring `units.predefined` and `units.registration_mode`.
     *
     * @return array<string, array{
     *     type?: string|null,
     *     parent?: string|null,
     *     icon?: string|null,
     *     name?: string|null,
     *     description?: string|null,
     *     default_translations?: array<string, mixed>
     * }>
     */
    public function getEffectiveStructure(): array
    {
        $configured = $this->getStructure();
        $policy = UsimConfig::unitsPolicy();

        if (! $policy->enabled) {
            return [
                'main' => $configured['main'] ?? [
                    'parent' => null,
                    'type' => 'system',
                    'default_translations' => [
                        'en' => ['display_name' => 'Initial', 'description' => 'Default system unit.'],
                        'es' => ['display_name' => 'Inicial', 'description' => 'Unidad base del sistema.'],
                    ],
                ],
            ];
        }

        if ($policy->predefined) {
            return $configured;
        }

        $baseline = [];
        $baseline['main'] = $configured['main'] ?? [
            'parent' => null,
            'type' => 'system',
            'default_translations' => [
                'en' => ['display_name' => 'Initial', 'description' => 'Default system unit.'],
                'es' => ['display_name' => 'Inicial', 'description' => 'Unidad base del sistema.'],
            ],
        ];

        if ($policy->usesLobby()) {
            $baseline['lobby'] = $configured['lobby'] ?? [
                'type' => 'system',
                'default_translations' => [
                    'en' => ['display_name' => 'Lobby', 'description' => 'Default system unit.'],
                    'es' => ['display_name' => 'Espera', 'description' => 'Unidad base del sistema.'],
                ],
            ];
        }

        $defaultUnit = $policy->defaultUnit;
        if ($defaultUnit !== '' && ! isset($baseline[$defaultUnit])) {
            $baseline[$defaultUnit] = $configured[$defaultUnit] ?? [
                'parent' => 'main',
                'type' => 'department',
                'icon' => 'globe',
                'default_translations' => [
                    'en' => ['display_name' => ucfirst($defaultUnit), 'description' => 'Default operational unit.'],
                    'es' => ['display_name' => ucfirst($defaultUnit), 'description' => 'Unidad operativa general.'],
                ],
            ];
        }

        return $baseline;
    }
}
