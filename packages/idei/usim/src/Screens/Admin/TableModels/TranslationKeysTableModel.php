<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Admin\TableModels;

use Idei\Usim\Components\Table;
use Idei\Usim\DataTable\AbstractTableModel;
use Idei\Usim\DTOs\Persistence\RepositoryPageResult;
use Idei\Usim\DTOs\Persistence\TranslationKeyRecord;
use Idei\Usim\DTOs\Persistence\TranslationQueryCriteria;
use Idei\Usim\Support\TranslationService;
use Idei\Usim\Support\UIStateManager;

class TranslationKeysTableModel extends AbstractTableModel
{
    protected const MAX_CELL_STRING_LENGTH = 47;

    protected const SEARCH_KEY = 'translation_table_search';

    protected const LANGUAGE_FILTER_KEY = 'translation_table_language_filter';

    protected const GROUP_FILTER_KEY = 'translation_table_group_filter';

    protected TranslationService $translationService;

    /** @var array<string, string> */
    protected array $languages = [];

    /** @var list<string> */
    protected array $languageCodes = [];

    protected string $fallbackCode = 'en';

    /** @var RepositoryPageResult<TranslationKeyRecord>|null */
    private ?RepositoryPageResult $cachedPageResult = null;

    private ?string $cachedCriteriaHash = null;

    private const EDIT_ICON_SVG = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>
SVG;

    private const DELETE_ICON_SVG = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-2 14H7L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
SVG;

    public function __construct(Table $tableBuilder)
    {
        parent::__construct($tableBuilder);

        $this->translationService = app(TranslationService::class);
        $this->hydrateActiveLanguages();
    }

    public function getColumns(): array
    {
        $fallbackName = $this->languages[$this->fallbackCode] ?? strtoupper($this->fallbackCode);

        return [
            'key' => ['label' => t('datatable.translation_keys.columns.key'), 'width' => 320, 'sort_by' => 'key'],
            'completion' => ['label' => t('datatable.translation_keys.columns.completion'), 'width' => 52],
            'lang_fallback' => [
                'label' => strtoupper($this->fallbackCode).' ('.$fallbackName.')',
                'width' => 320,
            ],
            'lang_selected' => $this->resolveSelectedLanguageColumn(),
            'edit' => ['label' => '', 'width' => 20],
            'delete' => ['label' => '', 'width' => 20],
        ];
    }

    protected function countTotal(): int
    {
        return $this->resolvePageResult()->total;
    }

    public function setLanguageFilter(?string $languageCode): void
    {
        UIStateManager::storeKeyValue(self::LANGUAGE_FILTER_KEY, $this->normalizeFilterValue($languageCode));
    }

    public function getLanguageFilter(): string
    {
        $value = UIStateManager::getKeyValue(self::LANGUAGE_FILTER_KEY);

        return $this->normalizeFilterValue($this->mixedToNullableString($value));
    }

    public function setGroupFilter(?string $group): void
    {
        UIStateManager::storeKeyValue(self::GROUP_FILTER_KEY, $this->normalizeFilterValue($group));
    }

    public function getGroupFilter(): string
    {
        $value = UIStateManager::getKeyValue(self::GROUP_FILTER_KEY);

        return $this->normalizeFilterValue($this->mixedToNullableString($value));
    }

    public function getPageData(): array
    {
        return array_map(
            static fn (TranslationKeyRecord $row): array => [
                'key' => $row->key,
                'group' => $row->group,
            ],
            $this->resolvePageResult()->items
        );
    }

    public function getFormattedPageData(int $currentPage, int $perPage): array
    {
        $rows = $this->resolvePageResult($currentPage, $perPage)->items;
        $formatted = [];

        foreach ($rows as $row) {
            $formatted[] = $this->formatRow($row);
        }

        return $formatted;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRow(TranslationKeyRecord $row): array
    {
        $valuesByCode = [];
        foreach ($row->values as $code => $value) {
            $valuesByCode[$code] = [
                'text' => $value->text,
                'needs_review' => $value->needsReview,
            ];
        }

        $selectedCode = $this->getLanguageFilter();
        $hasSelectedLang = $this->isSelectableSecondaryLanguage($selectedCode);

        return [
            'key' => $this->truncateCellString($row->key),
            'completion' => $this->buildCompletionCell($valuesByCode),
            'lang_fallback' => $this->buildTranslationCell($valuesByCode[$this->fallbackCode] ?? null),
            'lang_selected' => $hasSelectedLang
                ? $this->buildTranslationCell($valuesByCode[$selectedCode] ?? null)
                : '',
            'edit' => $this->buildActionCell('edit', $row),
            'delete' => $this->buildActionCell('delete', $row),
        ];
    }

    /**
     * @return array{button: array<string, mixed>}
     */
    private function buildActionCell(string $kind, TranslationKeyRecord $row): array
    {
        $isDelete = $kind === 'delete';

        return [
            'button' => [
                'aria_label' => t("datatable.translation_keys.actions.{$kind}.label"),
                'icon' => $this->svgDataUri($isDelete ? self::DELETE_ICON_SVG : self::EDIT_ICON_SVG),
                'tooltip' => t("datatable.translation_keys.actions.{$kind}.tooltip"),
                'action' => $isDelete ? 'delete_translation' : 'edit_translation',
                'style' => $isDelete ? 'danger' : 'secondary',
                'parameters' => [
                    'key' => $row->key,
                    'group' => $row->group,
                ],
            ],
        ];
    }

    /**
     * @return array{label: string, width: int}
     */
    private function resolveSelectedLanguageColumn(): array
    {
        $selectedCode = $this->getLanguageFilter();
        if (! $this->isSelectableSecondaryLanguage($selectedCode)) {
            return ['label' => '', 'width' => 0];
        }

        $selectedName = $this->languages[$selectedCode];

        return [
            'label' => strtoupper($selectedCode).' ('.$selectedName.')',
            'width' => 320,
        ];
    }

    private function isSelectableSecondaryLanguage(string $code): bool
    {
        return $code !== 'all'
            && $code !== $this->fallbackCode
            && isset($this->languages[$code]);
    }

    private function hydrateActiveLanguages(): void
    {
        foreach ($this->translationService->listLanguages(activeOnly: true) as $language) {
            $this->languages[$language->code] = $language->displayLabel();
            $this->languageCodes[] = $language->code;
            if ($language->isFallback) {
                $this->fallbackCode = $language->code;
            }
        }
    }

    /**
     * @return RepositoryPageResult<TranslationKeyRecord>
     */
    private function resolvePageResult(?int $overridePage = null, ?int $overridePerPage = null): RepositoryPageResult
    {
        $pagination = $this->tableBuilder->getPaginationData();
        $page = $overridePage ?? (int) $pagination['current_page'];
        $perPage = $overridePerPage ?? (int) $pagination['per_page'];
        $criteria = $this->buildCriteria($page, $perPage);
        $hash = serialize($criteria);

        if ($this->cachedPageResult !== null && $this->cachedCriteriaHash === $hash) {
            return $this->cachedPageResult;
        }

        $this->cachedCriteriaHash = $hash;
        $this->cachedPageResult = $this->translationService->paginateKeys($criteria);

        return $this->cachedPageResult;
    }

    private function buildCriteria(int $page, int $perPage): TranslationQueryCriteria
    {
        $sortBy = $this->tableBuilder->getSortColumn();
        $sortDirection = (string) $this->tableBuilder->getSortDirection();
        $groupFilter = $this->getGroupFilter();

        return new TranslationQueryCriteria(
            search: trim((string) ($this->tableBuilder->getSearchTerm() ?? '')),
            group: $groupFilter !== 'all' ? $groupFilter : null,
            activeOnly: true,
            sortBy: $sortBy === 'key' ? 'key' : 'key',
            sortDirection: strtolower($sortDirection) === 'desc' ? 'desc' : 'asc',
            page: max(1, $page),
            perPage: max(1, $perPage),
        );
    }

    /**
     * @param  array{text?: mixed, needs_review?: bool}|null  $entry
     * @return string|array<string, string>
     */
    protected function buildTranslationCell(?array $entry): string|array
    {
        $text = trim($this->mixedToString($entry['text'] ?? null));
        if ($text === '') {
            return '—';
        }

        $display = $this->truncateCellString($text);
        if (! (bool) ($entry['needs_review'] ?? false)) {
            return $display;
        }

        return [
            'text' => $display,
            'background_color' => 'var(--usim-label-warning-bg, rgba(243, 156, 18, 0.18))',
            'text_color' => 'var(--usim-label-warning-text, #8a5b12)',
            'border_color' => 'var(--usim-label-warning-border, rgba(243, 156, 18, 0.35))',
        ];
    }

    protected function truncateCellString(string $text): string
    {
        return mb_strlen($text) > self::MAX_CELL_STRING_LENGTH
            ? mb_strimwidth($text, 0, self::MAX_CELL_STRING_LENGTH, '...')
            : $text;
    }

    /**
     * @param  array<string, array{text?: mixed, needs_review?: bool}>  $valuesByCode
     * @return array<string, string>
     */
    protected function buildCompletionCell(array $valuesByCode): array
    {
        $totalLanguages = count($this->languageCodes);
        $completedTranslations = 0;

        foreach ($this->languageCodes as $code) {
            $entry = $valuesByCode[$code] ?? null;
            if (trim($this->mixedToString($entry['text'] ?? null)) !== '') {
                $completedTranslations++;
            }
        }

        $percentage = $totalLanguages > 0
            ? (int) round(($completedTranslations / $totalLanguages) * 100)
            : 0;

        return [
            'text' => $percentage.'%',
            'background_color' => $this->resolveCompletionBackgroundColor($percentage),
            'text_color' => $this->resolveCompletionTextColor($percentage),
            'border_color' => $this->resolveCompletionBorderColor($percentage),
        ];
    }

    protected function resolveCompletionBackgroundColor(int $percentage): string
    {
        if ($percentage >= 100) {
            return 'var(--usim-label-success-bg, rgba(46, 204, 113, 0.16))';
        }

        return $percentage >= 60
            ? 'var(--usim-label-warning-bg, rgba(243, 156, 18, 0.18))'
            : 'rgba(230, 126, 34, 0.16)';
    }

    protected function resolveCompletionTextColor(int $percentage): string
    {
        if ($percentage >= 100) {
            return 'var(--usim-label-success-text, #1d6f44)';
        }

        return $percentage >= 60
            ? 'var(--usim-label-warning-text, #8a5b12)'
            : '#9a5614';
    }

    protected function resolveCompletionBorderColor(int $percentage): string
    {
        if ($percentage >= 100) {
            return 'var(--usim-label-success-border, rgba(46, 204, 113, 0.35))';
        }

        return $percentage >= 60
            ? 'var(--usim-label-warning-border, rgba(243, 156, 18, 0.35))'
            : 'rgba(230, 126, 34, 0.32)';
    }

    protected function normalizeFilterValue(?string $value): string
    {
        $normalized = trim((string) $value);

        return $normalized === '' ? 'all' : $normalized;
    }

    protected function svgDataUri(string $svg): string
    {
        return 'data:image/svg+xml;utf8,'.rawurlencode($svg);
    }

    private function mixedToNullableString(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value) || is_bool($value)) {
            return (string) $value;
        }

        return null;
    }

    private function mixedToString(mixed $value): string
    {
        return $this->mixedToNullableString($value) ?? '';
    }
}
