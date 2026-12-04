<?php

declare(strict_types=1);

// @usim: feature="admin", type="service"

namespace App\Services\Units;

use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Persistence\Eloquent\EloquentUnitRepository;
use Idei\Usim\Services\Units\UnitsSyncService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class UnitsService extends UnitsSyncService
{
    private readonly UnitRepositoryInterface $unitRepository;

    public function __construct(
        UnitTranslationGenerator $translationGenerator,
        protected ?DatabaseManager $database = null,
        ?UnitRepositoryInterface $units = null,
    ) {
        $resolvedUnits = $units ?? app(UnitRepositoryInterface::class);
        $this->unitRepository = $resolvedUnits;
        parent::__construct($resolvedUnits, $translationGenerator);
    }

    /**
     * @param array<string, array{
     *     type?: string|null,
     *     parent?: string|null,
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

        $runner = function () use ($structure, $onProgress, $baseLangPath): UnitSyncResult {
            $baseResult = parent::sync($structure, $onProgress, $baseLangPath);

            return new UnitSyncResult(
                skipped: $baseResult->skipped,
                skipReason: $baseResult->skipReason,
                deletedCount: $baseResult->deletedCount,
                upsertedCount: $baseResult->upsertedCount,
                hierarchyUpdatedCount: $baseResult->hierarchyUpdatedCount,
                generatedTranslationFiles: $baseResult->generatedTranslationFiles,
                errors: $baseResult->errors,
            );
        };

        if (! ($this->unitRepository instanceof EloquentUnitRepository)) {
            return $runner();
        }

        if ($this->database !== null) {
            return $this->database->transaction($runner);
        }

        return DB::transaction($runner);
    }

    public function findBySlug(string $slug): ?UsimUnit
    {
        return UsimUnit::where('slug', $slug)->first();
    }

    /**
     * @return Collection<int, UsimUnit>
     */
    public function all(): Collection
    {
        return UsimUnit::all();
    }
}
