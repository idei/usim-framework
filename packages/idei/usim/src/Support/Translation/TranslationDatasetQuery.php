<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Translation;

use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\Contracts\Repositories\TranslationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\DTOs\Persistence\TranslationKeyRecord;
use Idei\Usim\DTOs\Persistence\TranslationQueryCriteria;

class TranslationDatasetQuery
{
    public function __construct(
        private readonly LanguageRepositoryInterface $languageRepository,
        private readonly TranslationRepositoryInterface $translationRepository,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, count: int, type: string}
     */
    public function listLanguagesDataset(bool $includeInactive = false): array
    {
        $languages = $this->languageRepository->all(activeOnly: ! $includeInactive);
        $items = array_map(static fn (LanguageRecord $lang): array => $lang->toDatasetItem(), $languages);

        return [
            'items' => $items,
            'count' => count($items),
            'type' => 'list',
        ];
    }

    /**
     * @return array{items: list<array{group: string}>, count: int, type: string}
     */
    public function listKeyGroupsDataset(): array
    {
        $groups = $this->translationRepository->listGroups(activeOnly: false);
        $items = array_map(static fn (string $group): array => ['group' => $group], $groups);

        return [
            'items' => $items,
            'count' => count($items),
            'type' => 'list',
        ];
    }

    /**
     * @return array{items: list<array<string, mixed>>, pagination: array<string, mixed>, count: int, type: string}
     */
    public function listKeysByLanguageDataset(
        string $languageCode,
        ?string $group = null,
        ?string $filter = null,
        string $sortBy = 'key',
        string $sortDirection = 'asc',
        int $perPage = 50,
        int $page = 1,
    ): array {
        $language = $this->languageRepository->findByCode($languageCode);
        if ($language === null) {
            throw new \RuntimeException("Language [{$languageCode}] not found.");
        }

        $result = $this->translationRepository->paginate(new TranslationQueryCriteria(
            search: $filter ?? '',
            group: $group,
            activeOnly: true,
            sortBy: $sortBy,
            sortDirection: $sortDirection,
            page: $page,
            perPage: $perPage,
        ));

        $items = array_map(
            fn (TranslationKeyRecord $record): array => $this->formatKeyForLocale($record, $language->code),
            $result->items
        );

        return [
            'items' => $items,
            'pagination' => [
                'current_page' => $result->page,
                'per_page' => $result->perPage,
                'total' => $result->total,
                'total_pages' => $result->totalPages(),
                'has_next' => $result->hasNextPage(),
                'has_previous' => $result->hasPreviousPage(),
                'next_page' => $result->hasNextPage() ? $result->page + 1 : null,
                'previous_page' => $result->hasPreviousPage() ? $result->page - 1 : null,
            ],
            'count' => count($items),
            'type' => 'paginated_list',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatKeyForLocale(TranslationKeyRecord $record, string $languageCode): array
    {
        $value = $record->valueFor($languageCode);
        if ($value === null) {
            return [
                'id' => $record->id,
                'key' => $record->key,
                'group' => $record->group,
                'needs_review' => false,
                'is_active' => $record->isActive,
                'has_representation' => false,
                'missing_representation' => true,
                'text' => null,
                'media_url' => null,
                'media_meta' => null,
            ];
        }

        return [
            'id' => $record->id,
            'key' => $record->key,
            'group' => $record->group,
            'needs_review' => $value->needsReview,
            'is_active' => $record->isActive,
            'has_representation' => true,
            'missing_representation' => false,
            'text' => $value->text,
            'media_url' => $value->mediaUrl,
            'media_meta' => $value->mediaMeta,
        ];
    }
}
