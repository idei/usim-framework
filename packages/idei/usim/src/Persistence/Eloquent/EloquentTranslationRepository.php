<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\Repositories\TranslationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\RepositoryPageResult;
use Idei\Usim\DTOs\Persistence\TranslationKeyRecord;
use Idei\Usim\DTOs\Persistence\TranslationQueryCriteria;
use Idei\Usim\DTOs\Persistence\TranslationValueRecord;
use Idei\Usim\Models\UsimLanguage;
use Idei\Usim\Models\UsimTextKey;
use Idei\Usim\Models\UsimTextValue;
use Illuminate\Database\Eloquent\Builder;

/**
 * Eloquent-backed adapter for TranslationRepositoryInterface using `usim_text_keys` and `usim_text_values`.
 */
class EloquentTranslationRepository implements TranslationRepositoryInterface
{
    public function paginate(TranslationQueryCriteria $criteria): RepositoryPageResult
    {
        $query = $this->buildCriteriaQuery($criteria);
        $total = (clone $query)->count();
        $page = $criteria->normalizedPage();
        $perPage = $criteria->normalizedPerPage();

        /** @var list<TranslationKeyRecord> $items */
        $items = $query
            ->with(['values.language'])
            ->orderBy($criteria->normalizedSortBy(), $criteria->normalizedDirection())
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (UsimTextKey $model): TranslationKeyRecord => $this->toKeyRecord($model))
            ->values()
            ->all();

        return new RepositoryPageResult(
            items: $items,
            total: $total,
            page: $page,
            perPage: $perPage,
        );
    }

    public function listGroups(bool $activeOnly = true): array
    {
        /** @var list<string> $groups */
        $groups = UsimTextKey::query()
            ->when($activeOnly, static function (Builder $query): void {
                $query->where('is_active', true);
            })
            ->whereNotNull('group')
            ->where('group', '!=', '')
            ->distinct()
            ->orderBy('group')
            ->pluck('group')
            ->filter(static fn (mixed $g): bool => is_string($g) && $g !== '')
            ->values()
            ->all();

        return $groups;
    }

    public function findByPrefix(string $prefix, array $languageCodes = [], bool $activeOnly = true): array
    {
        $normalizedPrefix = rtrim(trim($prefix), '.');
        if ($normalizedPrefix === '') {
            return [];
        }

        /** @var list<TranslationKeyRecord> $records */
        $records = UsimTextKey::query()
            ->when($activeOnly, static function (Builder $query): void {
                $query->where('is_active', true);
            })
            ->where('key', 'like', $normalizedPrefix.'.%')
            ->with(['values' => static function ($valQuery) use ($languageCodes, $activeOnly): void {
                $valQuery->with('language')->whereHas('language', static function ($langQuery) use ($languageCodes, $activeOnly): void {
                    if ($activeOnly) {
                        $langQuery->where('is_active', true);
                    }
                    if ($languageCodes !== []) {
                        $langQuery->whereIn('code', $languageCodes);
                    }
                });
            }])
            ->get()
            ->map(fn (UsimTextKey $model): TranslationKeyRecord => $this->toKeyRecord($model))
            ->values()
            ->all();

        return $records;
    }

    public function findKey(string $key): ?TranslationKeyRecord
    {
        $normalized = trim($key);
        if ($normalized === '') {
            return null;
        }

        $model = UsimTextKey::query()
            ->byKey($normalized)
            ->with(['values.language'])
            ->first();

        return $model instanceof UsimTextKey ? $this->toKeyRecord($model) : null;
    }

    public function findValue(string $key, string $languageCode, bool $activeOnly = true): ?TranslationValueRecord
    {
        $normalizedKey = trim($key);
        $locale = trim($languageCode);
        if ($normalizedKey === '' || $locale === '') {
            return null;
        }

        $entry = UsimTextValue::query()
            ->whereHas('textKey', static function (Builder $q) use ($normalizedKey, $activeOnly): void {
                $q->where('key', $normalizedKey);
                if ($activeOnly) {
                    $q->where('is_active', true);
                }
            })
            ->whereHas('language', static function (Builder $q) use ($locale, $activeOnly): void {
                $q->where('code', $locale);
                if ($activeOnly) {
                    $q->where('is_active', true);
                }
            })
            ->first();

        return $entry instanceof UsimTextValue
            ? $this->toValueRecord($normalizedKey, $locale, $entry)
            : null;
    }

    public function upsertKey(string $key, ?string $group = null, ?bool $isActive = null): TranslationKeyRecord
    {
        $normalizedKey = trim($key);
        if ($normalizedKey === '') {
            throw new \InvalidArgumentException('Translation key cannot be empty.');
        }

        $model = $this->persistKeyModel($normalizedKey, $group, $isActive);
        $model->loadMissing(['values.language']);

        return $this->toKeyRecord($model);
    }

    public function upsertValue(TranslationValueRecord $value, ?string $group = null): TranslationValueRecord
    {
        $normalizedKey = trim($value->key);
        $locale = trim($value->languageCode);

        $keyModel = $this->persistKeyModel($normalizedKey, $group, null);
        $language = UsimLanguage::query()->byCode($locale)->firstOrFail();

        $stored = UsimTextValue::query()->updateOrCreate(
            [
                'text_key_id' => $keyModel->id,
                'language_id' => $language->id,
            ],
            [
                'text_value' => $value->text,
                'needs_review' => $value->needsReview,
                'media_url' => $value->mediaUrl,
                'media_meta' => $value->mediaMeta,
            ]
        );

        return $this->toValueRecord($normalizedKey, $locale, $stored);
    }

    public function deleteKey(string $key): bool
    {
        $normalized = trim($key);

        return $normalized !== '' && (bool) UsimTextKey::query()->byKey($normalized)->delete();
    }

    public function deleteValue(string $key, string $languageCode): bool
    {
        $textKey = UsimTextKey::query()->byKey(trim($key))->first();
        $language = UsimLanguage::query()->byCode(trim($languageCode))->first();

        if (! $textKey instanceof UsimTextKey || ! $language instanceof UsimLanguage) {
            return false;
        }

        return (bool) UsimTextValue::query()
            ->where('text_key_id', $textKey->id)
            ->where('language_id', $language->id)
            ->delete();
    }

    private function persistKeyModel(string $normalizedKey, ?string $group, ?bool $isActive): UsimTextKey
    {
        $model = UsimTextKey::query()->firstOrNew(['key' => $normalizedKey]);

        if (! $model->exists) {
            $model->is_active = $isActive ?? true;
            $model->group = $group ?? TranslationKeyRecord::inferGroup($normalizedKey);
        } else {
            if ($group !== null) {
                $model->group = trim($group) !== '' ? trim($group) : null;
            }
            if ($isActive !== null) {
                $model->is_active = $isActive;
            }
        }

        $model->save();

        return $model;
    }

    /**
     * @return Builder<UsimTextKey>
     */
    private function buildCriteriaQuery(TranslationQueryCriteria $criteria): Builder
    {
        $query = UsimTextKey::query();

        if ($criteria->activeOnly) {
            $query->where('is_active', true);
        }

        $group = $criteria->normalizedGroup();
        if ($group !== null) {
            $query->where('group', $group);
        }

        $this->applySearchFilter($query, $criteria->normalizedSearch());
        $this->applyMissingLocaleFilter($query, $criteria->missingInLocale);
        $this->applyNeedsReviewFilter($query, $criteria->needsReview);

        return $query;
    }

    /**
     * @param  Builder<UsimTextKey>  $query
     */
    private function applySearchFilter(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $like = '%'.$search.'%';
        $query->where(static function (Builder $sub) use ($like): void {
            $sub->where('key', 'like', $like)
                ->orWhere('group', 'like', $like);
        });
    }

    /**
     * @param  Builder<UsimTextKey>  $query
     */
    private function applyMissingLocaleFilter(Builder $query, ?string $missingInLocale): void
    {
        if ($missingInLocale === null || trim($missingInLocale) === '') {
            return;
        }

        $locale = trim($missingInLocale);
        $query->whereDoesntHave('values', static function (Builder $valQuery) use ($locale): void {
            $valQuery->whereNotNull('text_value')
                ->where('text_value', '!=', '')
                ->whereHas('language', static function (Builder $langQuery) use ($locale): void {
                    $langQuery->where('code', $locale);
                });
        });
    }

    /**
     * @param  Builder<UsimTextKey>  $query
     */
    private function applyNeedsReviewFilter(Builder $query, ?bool $needsReview): void
    {
        if ($needsReview === null) {
            return;
        }

        if ($needsReview) {
            $query->whereHas('values', static function (Builder $valQuery): void {
                $valQuery->where('needs_review', true);
            });

            return;
        }

        $query->whereDoesntHave('values', static function (Builder $valQuery): void {
            $valQuery->where('needs_review', true);
        });
    }

    private function toKeyRecord(UsimTextKey $model): TranslationKeyRecord
    {
        /** @var array<string, TranslationValueRecord> $values */
        $values = [];

        foreach ($model->values as $valModel) {
            $code = $valModel->language?->code;
            if (is_string($code) && $code !== '') {
                $values[$code] = $this->toValueRecord($model->key, $code, $valModel);
            }
        }

        return new TranslationKeyRecord(
            key: $model->key,
            group: $model->group,
            isActive: (bool) $model->is_active,
            values: $values,
            id: $model->id,
        );
    }

    private function toValueRecord(string $key, string $languageCode, UsimTextValue $model): TranslationValueRecord
    {
        return new TranslationValueRecord(
            key: $key,
            languageCode: $languageCode,
            text: $model->text_value,
            needsReview: (bool) $model->needs_review,
            mediaUrl: $model->media_url,
            mediaMeta: $model->media_meta,
        );
    }
}
