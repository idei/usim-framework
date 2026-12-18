<?php

declare(strict_types=1);

use Idei\Usim\Components\Container;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Select;
use Idei\Usim\Concerns\InteractsWithMasterDetail;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\Screen;
use Idei\Usim\Testing\ScreenTestHarness;
use Idei\Usim\UI;
use Illuminate\Support\Collection;
use Tests\Fixtures\Crud\FixtureArticleStatus;

/**
 * In-memory category lookup service whose list can mutate across requests.
 */
final class DynamicCategoryLookupService implements Listable
{
    /**
     * @param  list<array{id: int, label: string}>  $items
     */
    public function __construct(public array $items) {}

    public function list(string $search = '', array $context = []): Collection
    {
        return collect(array_map(
            static fn (array $row): ListItemDTO => new ListItemDTO(id: $row['id'], label: $row['label']),
            $this->items,
        ));
    }
}

/**
 * In-memory article Master-Detail service implementing Listable + Detailable.
 *
 * @implements Detailable<object>
 */
final class InMemoryArticleDetailService implements Detailable, Listable
{
    /**
     * @param  array<int, object{id: int, title: string, status: string, category_id: int}>  $records
     */
    public function __construct(public array $records) {}

    public function list(string $search = '', array $context = []): Collection
    {
        return collect(array_values(array_map(
            static fn (object $row): ListItemDTO => new ListItemDTO(id: $row->id, label: $row->title),
            $this->records,
        )));
    }

    public function findDetail(int|string $id): ?object
    {
        return $this->records[(int) $id] ?? null;
    }
}

/**
 * Minimal Master-Detail screen using enum + 1:N dynamic service Select components.
 */
final class SelectMasterDetailTestScreen extends Screen
{
    use InteractsWithMasterDetail;

    protected ItemList $lst_items;

    protected Select $sel_status;

    protected Select $sel_category;

    public static ?InMemoryArticleDetailService $articleService = null;

    public static ?DynamicCategoryLookupService $categoryService = null;

    protected function buildBaseUI(Container $container, ...$params): void
    {
        $this->lst_items = UI::itemList('lst_items')
            ->onSelect('item_selected');

        $this->cnt_detail_form = UI::container('cnt_detail_form');
        $this->lbl_detail_heading = UI::newLabel('lbl_detail_heading')->text('Detail');
        $this->sel_status = UI::select('sel_status')
            ->label('Status')
            ->placeholder('Select status...');
        $this->sel_category = UI::select('sel_category')
            ->label('Category')
            ->placeholder('Select category...');

        $this->cnt_detail_form
            ->add($this->lbl_detail_heading)
            ->add($this->sel_status)
            ->add($this->sel_category);

        $container
            ->add($this->lst_items)
            ->add($this->cnt_detail_form);
    }

    protected function detailService(): Detailable
    {
        assert(self::$articleService !== null);

        return self::$articleService;
    }

    protected function initializeDetailRelations(): void
    {
        $this->loadSelectOptionsFromEnum($this->sel_status, FixtureArticleStatus::class);

        assert(self::$categoryService !== null);
        $this->loadSelectOptionsFromService($this->sel_category, self::$categoryService);
    }

    protected function hydrateDetailFields(object $dto): void
    {
        /** @var object{id: int, title: string, status: string, category_id: int} $dto */
        $this->sel_status->value($dto->status);
        $this->sel_category->value((string) $dto->category_id);
    }
}

test('Select::options() is idempotent and only marks options dirty when the array changes', function (): void {
    $initialOptions = [
        ['value' => 'draft', 'label' => 'Draft'],
        ['value' => 'published', 'label' => 'Published'],
    ];

    $select = UI::select('sel_status')->options($initialOptions);
    expect($select->getDirtyKeys())->toContain('options');

    // Clear dirty keys as happens when deserializing a cached snapshot
    $select->clearDirtyKeys();
    expect($select->getDirtyKeys())->toBe([]);

    // Re-applying identical options must NOT mark options as dirty
    $select->options([
        ['value' => 'draft', 'label' => 'Draft'],
        ['value' => 'published', 'label' => 'Published'],
    ]);
    expect($select->getDirtyKeys())->toBe([]);

    // Changing any option (adding, renaming, or clearing) MUST mark options dirty
    $select->options([
        ['value' => 'draft', 'label' => 'Draft'],
        ['value' => 'published', 'label' => 'Published'],
        ['value' => 'archived', 'label' => 'Archived'],
    ]);
    expect($select->getDirtyKeys())->toContain('options');

    $select->clearDirtyKeys();
    $select->options([]);
    expect($select->getDirtyKeys())->toContain('options');
});

test('InteractsWithMasterDetail emits value without redundant options diff for unchanged enum selects', function (): void {
    SelectMasterDetailTestScreen::$articleService = new InMemoryArticleDetailService([
        1 => (object) ['id' => 1, 'title' => 'First Draft', 'status' => 'draft', 'category_id' => 10],
        2 => (object) ['id' => 2, 'title' => 'Published Article', 'status' => 'published', 'category_id' => 20],
    ]);
    SelectMasterDetailTestScreen::$categoryService = new DynamicCategoryLookupService([
        ['id' => 10, 'label' => 'News'],
        ['id' => 20, 'label' => 'Tech'],
    ]);

    $harness = ScreenTestHarness::for(SelectMasterDetailTestScreen::class);
    $harness->render();
    $initial = $harness->getChanges()->getChanges();

    $statusId = $harness->findComponent('sel_status')?->getId();
    $categoryId = $harness->findComponent('sel_category')?->getId();
    assert(is_int($statusId) && is_int($categoryId));

    // Initial render includes full options payload
    $initialStatus = is_array($initial[$statusId] ?? null) ? $initial[$statusId] : [];
    $initialCategory = is_array($initial[$categoryId] ?? null) ? $initial[$categoryId] : [];
    expect($initialStatus['options'] ?? null)->toHaveCount(3)
        ->and($initialCategory['options'] ?? null)->toHaveCount(2);

    // Selecting article #2 (status = 'published') emits value without redundant options diff
    $harness->getChanges()->reset();
    $harness->call('item_selected', ['selected' => [2]]);
    $selectedChanges = $harness->getChanges()->getChanges();
    $selectedStatus = is_array($selectedChanges[$statusId] ?? null) ? $selectedChanges[$statusId] : [];
    $selectedCategory = is_array($selectedChanges[$categoryId] ?? null) ? $selectedChanges[$categoryId] : [];

    expect($selectedStatus['value'] ?? null)->toBe('published')
        ->and(array_key_exists('options', $selectedStatus))->toBeFalse()
        ->and($selectedCategory['value'] ?? null)->toBe('20')
        ->and(array_key_exists('options', $selectedCategory))->toBeFalse();

    // Focus refresh without backend option changes does NOT emit options diff
    $harness->getChanges()->reset();
    $harness->call('refresh', ['source' => 'focus']);
    $focusChanges = $harness->getChanges()->getChanges();
    $focusStatus = is_array($focusChanges[$statusId] ?? null) ? $focusChanges[$statusId] : [];
    $focusCategory = is_array($focusChanges[$categoryId] ?? null) ? $focusChanges[$categoryId] : [];

    expect(array_key_exists('options', $focusStatus))->toBeFalse()
        ->and(array_key_exists('options', $focusCategory))->toBeFalse();
});

test('InteractsWithMasterDetail emits updated options diff when a dynamic 1:N relation changes', function (): void {
    $categoryService = new DynamicCategoryLookupService([
        ['id' => 10, 'label' => 'News'],
        ['id' => 20, 'label' => 'Tech'],
    ]);
    SelectMasterDetailTestScreen::$articleService = new InMemoryArticleDetailService([
        1 => (object) ['id' => 1, 'title' => 'First Draft', 'status' => 'draft', 'category_id' => 10],
        2 => (object) ['id' => 2, 'title' => 'Published Article', 'status' => 'published', 'category_id' => 20],
    ]);
    SelectMasterDetailTestScreen::$categoryService = $categoryService;

    $harness = ScreenTestHarness::for(SelectMasterDetailTestScreen::class);
    $harness->render();

    $statusId = $harness->findComponent('sel_status')?->getId();
    $categoryId = $harness->findComponent('sel_category')?->getId();
    assert(is_int($statusId) && is_int($categoryId));

    // Add a new category in the backing 1:N service
    $categoryService->items[] = ['id' => 30, 'label' => 'Science'];

    // Selecting article #2 emits updated category options alongside value, while unchanged enum stays silent
    $harness->getChanges()->reset();
    $harness->call('item_selected', ['selected' => [2]]);
    $selectedChanges = $harness->getChanges()->getChanges();
    $selectedStatus = is_array($selectedChanges[$statusId] ?? null) ? $selectedChanges[$statusId] : [];
    $selectedCategory = is_array($selectedChanges[$categoryId] ?? null) ? $selectedChanges[$categoryId] : [];

    expect($selectedCategory['value'] ?? null)->toBe('20')
        ->and($selectedCategory['options'] ?? null)->toBe([
            ['value' => '10', 'label' => 'News'],
            ['value' => '20', 'label' => 'Tech'],
            ['value' => '30', 'label' => 'Science'],
        ])
        ->and($selectedStatus['value'] ?? null)->toBe('published')
        ->and(array_key_exists('options', $selectedStatus))->toBeFalse();

    // Subsequent focus refresh after another category addition also emits the updated options
    $categoryService->items[] = ['id' => 40, 'label' => 'Culture'];
    $harness->getChanges()->reset();
    $harness->call('refresh', ['source' => 'focus']);
    $refreshChanges = $harness->getChanges()->getChanges();
    $refreshCategory = is_array($refreshChanges[$categoryId] ?? null) ? $refreshChanges[$categoryId] : [];

    expect($refreshCategory['options'] ?? null)->toBe([
        ['value' => '10', 'label' => 'News'],
        ['value' => '20', 'label' => 'Tech'],
        ['value' => '30', 'label' => 'Science'],
        ['value' => '40', 'label' => 'Culture'],
    ]);
});
