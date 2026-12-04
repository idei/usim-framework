<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\Models\UsimLanguage;
use Illuminate\Database\Eloquent\Builder;

/**
 * Eloquent-backed adapter for LanguageRepositoryInterface using the `usim_languages` table.
 */
class EloquentLanguageRepository implements LanguageRepositoryInterface
{
    public function all(bool $activeOnly = false): array
    {
        /** @var list<LanguageRecord> $records */
        $records = UsimLanguage::query()
            ->when($activeOnly, static function (Builder $query): void {
                $query->where('is_active', true);
            })
            ->orderByDesc('is_fallback')
            ->orderBy('name')
            ->get()
            ->map(fn (UsimLanguage $model): LanguageRecord => $this->toRecord($model))
            ->values()
            ->all();

        return $records;
    }

    public function findByCode(string $code): ?LanguageRecord
    {
        $normalized = trim($code);
        if ($normalized === '') {
            return null;
        }

        $model = UsimLanguage::query()->byCode($normalized)->first();

        return $model instanceof UsimLanguage ? $this->toRecord($model) : null;
    }

    public function findFallback(): ?LanguageRecord
    {
        $model = UsimLanguage::query()->where('is_fallback', true)->first();

        return $model instanceof UsimLanguage ? $this->toRecord($model) : null;
    }

    public function upsert(LanguageRecord $language): LanguageRecord
    {
        $code = trim($language->code);
        if ($code === '') {
            throw new \InvalidArgumentException('Language code cannot be empty.');
        }

        $name = trim($language->name) !== '' ? trim($language->name) : strtoupper($code);
        $nativeName = $language->nativeName !== null && trim($language->nativeName) !== ''
            ? trim($language->nativeName)
            : null;

        $model = UsimLanguage::query()->updateOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'native_name' => $nativeName,
                'is_active' => $language->isActive,
                'is_fallback' => $language->isFallback,
            ]
        );

        if ($language->isFallback) {
            UsimLanguage::query()
                ->where('id', '!=', $model->id)
                ->update(['is_fallback' => false]);
        }

        return $this->toRecord($model);
    }

    public function delete(string $code): bool
    {
        $normalized = trim($code);
        if ($normalized === '') {
            return false;
        }

        $model = UsimLanguage::query()->byCode($normalized)->first();
        if (! $model instanceof UsimLanguage || (bool) $model->is_fallback) {
            return false;
        }

        return (bool) $model->delete();
    }

    private function toRecord(UsimLanguage $model): LanguageRecord
    {
        $rawNative = is_string($model->native_name) ? trim($model->native_name) : '';

        return new LanguageRecord(
            code: (string) $model->code,
            name: (string) $model->name,
            nativeName: $rawNative !== '' ? $rawNative : null,
            isActive: (bool) $model->is_active,
            isFallback: (bool) $model->is_fallback,
            id: (int) $model->id,
        );
    }
}
