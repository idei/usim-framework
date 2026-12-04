<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Models\UsimUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent-backed UnitRepositoryInterface adapter wrapping UsimUnit.
 */
class EloquentUnitRepository implements UnitRepositoryInterface
{
    public function all(bool $operationalOnly = false): array
    {
        $query = UsimUnit::query()->with('parent')->orderBy('id');
        if ($operationalOnly) {
            $this->applyOperationalScope($query);
        }

        $records = [];
        /** @var UsimUnit $model */
        foreach ($query->get() as $model) {
            $records[] = $this->toRecord($model);
        }

        return $records;
    }

    public function findById(int|string $id): ?UnitRecord
    {
        if (is_int($id) || ctype_digit($id)) {
            /** @var UsimUnit|null $found */
            $found = UsimUnit::query()->with('parent')->find((int) $id);
            if ($found !== null) {
                return $this->toRecord($found);
            }
        }

        return $this->findBySlug((string) $id);
    }

    public function findBySlug(string $slug): ?UnitRecord
    {
        $normalized = trim($slug);
        if ($normalized === '') {
            return null;
        }

        /** @var UsimUnit|null $found */
        $found = UsimUnit::query()->with('parent')->where('slug', $normalized)->first();

        return $found !== null ? $this->toRecord($found) : null;
    }

    public function findBySlugs(array $slugs): array
    {
        $cleanSlugs = array_values(array_filter(array_map('trim', $slugs), static fn (string $s): bool => $s !== ''));
        if ($cleanSlugs === []) {
            return [];
        }

        $matched = [];
        /** @var UsimUnit $model */
        foreach (UsimUnit::query()->with('parent')->whereIn('slug', $cleanSlugs)->orderBy('id')->get() as $model) {
            $record = $this->toRecord($model);
            $matched[$record->slug] = $record;
        }

        return $matched;
    }

    public function hasOperationalUnits(): bool
    {
        $query = UsimUnit::query();
        $this->applyOperationalScope($query);

        return $query->exists();
    }

    public function firstOperational(): ?UnitRecord
    {
        $query = UsimUnit::query()->with('parent')->orderBy('id');
        $this->applyOperationalScope($query);

        /** @var UsimUnit|null $first */
        $first = $query->first();

        return $first !== null ? $this->toRecord($first) : null;
    }

    public function upsert(UnitRecord $unit): UnitRecord
    {
        $slug = trim($unit->slug);
        if ($slug === '') {
            throw new \InvalidArgumentException('Unit slug cannot be empty.');
        }

        $type = $unit->type !== null && trim($unit->type) !== '' ? trim($unit->type) : null;
        $parentSlug = $unit->parentSlug !== null ? trim($unit->parentSlug) : '';
        $parentId = null;

        if ($parentSlug !== '' && $parentSlug !== $slug) {
            $rawParentId = UsimUnit::query()->where('slug', $parentSlug)->value('id');
            $parentId = is_numeric($rawParentId) ? (int) $rawParentId : null;
        }

        /** @var UsimUnit $model */
        $model = UsimUnit::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'type' => $type,
                'parent_id' => $parentId,
            ]
        );

        $model->load('parent');

        return $this->toRecord($model);
    }

    public function delete(string $slug): bool
    {
        $normalized = trim($slug);
        if ($normalized === '') {
            return false;
        }

        /** @var UsimUnit|null $existing */
        $existing = UsimUnit::query()->where('slug', $normalized)->first();
        if ($existing === null) {
            return false;
        }

        DB::transaction(static function () use ($existing): void {
            UsimUnit::query()->where('parent_id', $existing->id)->update(['parent_id' => null]);
            $existing->delete();
        });

        return true;
    }

    public function deleteNotInSlugs(array $keptSlugs): int
    {
        $cleanKept = array_values(array_filter(array_map('trim', $keptSlugs), static fn (string $s): bool => $s !== ''));

        $obsoleteIds = $cleanKept === []
            ? UsimUnit::query()->pluck('id')
            : UsimUnit::query()->whereNotIn('slug', $cleanKept)->pluck('id');

        if ($obsoleteIds->isEmpty()) {
            return 0;
        }

        return DB::transaction(static function () use ($obsoleteIds): int {
            UsimUnit::query()->whereIn('parent_id', $obsoleteIds)->update(['parent_id' => null]);

            /** @var int $deleted */
            $deleted = UsimUnit::query()->whereIn('id', $obsoleteIds)->delete();

            return $deleted;
        });
    }

    /**
     * @param  Builder<UsimUnit>  $query
     */
    private function applyOperationalScope(Builder $query): void
    {
        $query->where(static function (Builder $nested): void {
            $nested->where('type', '!=', 'system')->orWhereNull('type');
        })->whereNotIn('slug', ['main', 'lobby']);
    }

    private function toRecord(UsimUnit $model): UnitRecord
    {
        /** @var UsimUnit|null $parent */
        $parent = $model->relationLoaded('parent') ? $model->getRelation('parent') : $model->parent()->first();
        $rawSlug = $model->getAttribute('slug');
        $rawType = $model->getAttribute('type');
        $rawParentSlug = $parent?->getAttribute('slug');
        $rawParentId = $model->getAttribute('parent_id');
        $rawId = $model->getKey();

        return new UnitRecord(
            slug: is_string($rawSlug) ? $rawSlug : '',
            type: is_string($rawType) && trim($rawType) !== '' ? trim($rawType) : null,
            parentSlug: is_string($rawParentSlug) && trim($rawParentSlug) !== '' ? trim($rawParentSlug) : null,
            id: is_numeric($rawId) ? (int) $rawId : 0,
            parentId: is_numeric($rawParentId) ? (int) $rawParentId : null,
        );
    }
}
