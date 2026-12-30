<?php

declare(strict_types=1);

namespace Idei\Usim\Concerns;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\CardGrid;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Select;
use Idei\Usim\Components\Table;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Contracts\ItemList\Deletable as ItemListDeletable;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\Enums\DialogType;
use Idei\Usim\Modals\ConfirmDialog;
use Idei\Usim\Screen;
use Idei\Usim\Upload\UploadService;
use Illuminate\Support\Str;

/**
 * Reusable Octane-safe Master-Detail state machine for USIM Screens.
 *
 * Coordinates:
 * - Master collection: either left-panel `ItemList` (`$lst_items`) or main-slot `CardGrid` (`$grd_items`, drill-down mode)
 * - Central panel empty state (`$cnt_empty_state`) / grid (`$grd_items`) vs detail container (`$cnt_detail_form`)
 * - Direct-edit, create-new, back-to-list, reset/cancel, and confirmed deletion workflows
 * - Post-mutation synchronization of `ItemList` / `CardGrid` items and active selection without ghost state
 *
 * @mixin Screen
 */
trait InteractsWithMasterDetail
{
    protected Container $cnt_detail_form;

    protected NewLabel $lbl_detail_heading;

    /**
     * Current Master-Detail mode ('empty' | 'viewing' | 'editing' | 'creating').
     */
    protected string $state_detail_mode = 'empty';

    /**
     * Currently active entity identifier, or null when empty / creating.
     */
    protected int|string|null $state_selected_id = null;

    /**
     * Server-side map of Uploader component names whose existing media preview was cleared (`×`)
     * during the active edit session (deferred physical deletion until `onSaveDetail`).
     *
     * @var array<string, bool>
     */
    protected array $state_cleared_media = [];

    /**
     * SHA-256 fingerprint of the currently hydrated detail DTO to detect external updates
     * without overwriting unsaved edits during automatic refreshes.
     */
    protected ?string $state_detail_fingerprint = null;

    /**
     * Return the domain service backing this Master-Detail screen.
     *
     * @return Detailable<object>
     */
    abstract protected function detailService(): Detailable;

    /**
     * Hydrate the central detail components from the resolved entity DTO.
     */
    abstract protected function hydrateDetailFields(object $dto): void;

    /**
     * Reset detail form inputs to their blank/default values when entering create mode.
     */
    protected function resetDetailFields(): void
    {
        // Overridden by screens whose service implements CreatableDetail.
    }

    /**
     * Clear validation error messages across detail form components.
     */
    protected function clearDetailValidationErrors(): void
    {
        // Overridden by editable screens to clear field errors on selection/reset.
    }

    /**
     * Optional hook to populate relational option components (such as 1:N Select dropdowns).
     */
    protected function initializeDetailRelations(): void
    {
        // Overridden by screens with 1:N BelongsTo Select components.
    }

    /**
     * Optional hook invoked after a new detail record is persisted.
     */
    protected function afterDetailCreated(object $dto): void
    {
        // Overridden by screens that want to emit domain events or side effects after create.
    }

    /**
     * Optional hook invoked after an existing detail record is updated.
     */
    protected function afterDetailUpdated(object $dto): void
    {
        // Overridden by screens that want to emit domain events or side effects after update.
    }

    /**
     * Optional hook invoked after a detail record is deleted.
     */
    protected function afterDetailDeleted(int|string $id): void
    {
        // Overridden by screens that want to emit domain events or side effects after delete.
    }

    /**
     * Synchronize relation options, master collection, and panel visibility on initial load or full reload.
     */
    protected function postLoadUI(): void
    {
        $this->initializeDetailRelations();
        $this->refreshMasterCollection();

        if ($this->state_detail_mode === 'creating' && $this->supportsCreateDetail()) {
            $this->selectMasterItem(null);
            $this->state_detail_fingerprint = null;
            $this->syncMasterDetailVisibility();

            return;
        }

        if ($this->state_selected_id !== null) {
            $dto = $this->detailService()->findDetail($this->state_selected_id);
            if ($dto !== null) {
                $this->selectMasterItem($this->state_selected_id);
                if (! ($this->wasRebuiltFromClientContext() && $this->state_detail_mode === 'editing')) {
                    $this->hydrateDetailFields($dto);
                }
                $this->state_detail_mode = $this->supportsUpdateDetail() ? 'editing' : 'viewing';
                $this->state_detail_fingerprint = $this->computeDetailFingerprint($dto);
                $this->syncMasterDetailVisibility($dto);

                return;
            }
        }

        $this->enterEmptyDetailState();
    }

    /**
     * Handle `on_select` from ItemList, `on_card_click` from CardGrid, or `on_row_click` from Table.
     *
     * @param  array<string, mixed>  $params
     */
    public function onItemSelected(array $params): void
    {
        $selectedId = $this->extractFirstSelectedId(
            $params['selected'] ?? $params['id'] ?? $params['model_id'] ?? $params['item_id'] ?? []
        );
        if ($selectedId === null) {
            $this->enterEmptyDetailState();

            return;
        }

        $dto = $this->detailService()->findDetail($selectedId);
        if ($dto === null) {
            $this->refreshMasterCollection();
            $this->enterEmptyDetailState();
            $this->toast($this->t('.messages.not_found'), 'warning');

            return;
        }

        $this->state_selected_id = $selectedId;
        $this->state_detail_mode = $this->supportsUpdateDetail() ? 'editing' : 'viewing';
        $this->state_cleared_media = [];
        $this->state_detail_fingerprint = $this->computeDetailFingerprint($dto);
        $this->selectMasterItem($selectedId);
        $this->clearDetailValidationErrors();
        $this->initializeDetailRelations();
        $this->hydrateDetailFields($dto);
        $this->syncMasterDetailVisibility($dto);
    }

    /**
     * Return from the detail/create form back to the master CardGrid or Table (drill-down mode).
     */
    public function onBackToList(): void
    {
        $this->refreshMasterCollection();
        $this->enterEmptyDetailState();
    }

    /**
     * Canonical domain topic emitted and observed for this Master-Detail entity.
     */
    protected function crudMutationTopic(): string
    {
        return Screen::resolveServiceTopic($this->detailService()::class);
    }

    /**
     * Additional related entity topics (e.g., BelongsTo lookup services) that trigger refreshes.
     *
     * @return list<string>
     */
    protected function relatedCrudTopics(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function subscribedTopics(): array
    {
        return array_values(array_unique([
            $this->crudMutationTopic(),
            ...$this->relatedCrudTopics(),
        ]));
    }

    /**
     * Refresh master collection, relational options, and active detail (protecting unsaved edits
     * on automatic timer/push/cross-screen refreshes).
     *
     * @param  array<string, mixed>  $params
     */
    public function onRefresh(array $params = []): void
    {
        $isAutomatic = isset($params['timer_name'])
            || in_array($params['source'] ?? null, ['timer', 'push', 'event', 'focus'], true);

        $this->refreshView(
            forceHydrateDetail: ! $isAutomatic,
            notifyOnManual: ! $isAutomatic,
        );
    }

    /**
     * React to organizational unit switches emitted by shell screens (`unit_changed`).
     *
     * @param  array<string, mixed>  $params
     */
    public function onUnitChanged(array $params = []): void
    {
        $this->refreshView(forceHydrateDetail: true, notifyOnManual: false);
    }

    /**
     * Handle column header sort clicks on `tbl_items` (table drill-down mode).
     *
     * @param  array<string, mixed>  $params
     */
    public function onTblItemsColumnClicked(array $params): void
    {
        $table = $this->resolveMasterTable();
        $column = $params['sort_by'] ?? null;
        if ($table === null || ! is_string($column) || trim($column) === '') {
            return;
        }

        $table->sortedBy(trim($column));
        $table->page(1);
    }

    /**
     * Handle pagination clicks on `tbl_items` (table drill-down mode).
     *
     * @param  array<string, mixed>  $params
     */
    public function onChangePage(array $params): void
    {
        $table = $this->resolveMasterTable();
        if ($table === null) {
            return;
        }

        $rawPage = $params['page'] ?? 1;
        $page = is_numeric($rawPage) ? max(1, (int) $rawPage) : 1;
        $table->page($page);
    }

    /**
     * Handle live search updates for `tbl_items` (table drill-down mode).
     *
     * @param  array<string, mixed>  $params
     */
    public function onTableSearch(array $params): void
    {
        $table = $this->resolveMasterTable();
        if ($table === null) {
            return;
        }

        $raw = $params['value'] ?? $params['input_table_search'] ?? '';
        $search = is_scalar($raw) ? trim((string) $raw) : '';
        $table->setSearchTerm($search);
        $table->page(1);
    }

    /**
     * Enter create mode in the central detail form (`+ New` button).
     */
    public function onStartCreate(): void
    {
        if (! $this->supportsCreateDetail()) {
            return;
        }

        $this->state_selected_id = null;
        $this->state_detail_mode = 'creating';
        $this->state_cleared_media = [];
        $this->state_detail_fingerprint = null;
        $this->selectMasterItem(null);
        $this->clearDetailValidationErrors();
        $this->initializeDetailRelations();
        $this->resetDetailFields();
        $this->syncMasterDetailVisibility();
    }

    /**
     * Discard unsaved changes (reloading the active item) or cancel create mode.
     */
    public function onCancelDetail(): void
    {
        $this->state_cleared_media = [];
        $this->clearDetailValidationErrors();

        if ($this->state_detail_mode === 'creating' || $this->state_selected_id === null) {
            $this->enterEmptyDetailState();

            return;
        }

        $dto = $this->detailService()->findDetail($this->state_selected_id);
        if ($dto === null) {
            $this->enterEmptyDetailState();

            return;
        }

        $this->state_detail_fingerprint = $this->computeDetailFingerprint($dto);
        $this->hydrateDetailFields($dto);
        $this->syncMasterDetailVisibility($dto);
        $this->toast($this->t('.messages.changes_discarded'), 'info');
    }

    /**
     * Persist a validated DTO (creating when in `creating` mode, updating when in `editing` mode).
     */
    protected function persistDetailDto(object $dto): void
    {
        $service = $this->detailService();

        if ($this->state_detail_mode === 'creating') {
            if (! ($service instanceof CreatableDetail)) {
                return;
            }

            $created = $service->createDetail($dto);
            $createdId = $this->extractEntityId($created);

            $this->refreshMasterCollection();
            $this->clearDetailValidationErrors();

            if ($createdId !== null) {
                $this->state_selected_id = $createdId;
                $this->state_detail_mode = $this->supportsUpdateDetail() ? 'editing' : 'viewing';
                $this->state_detail_fingerprint = $this->computeDetailFingerprint($created);
                $this->selectMasterItem($createdId);
                $this->hydrateDetailFields($created);
                $this->syncMasterDetailVisibility($created);
            } else {
                $this->enterEmptyDetailState();
            }

            $this->afterDetailCreated($created);
            $this->notifyCrudMutation('created', $createdId, $created);
            $this->toast($this->t('.messages.created'), 'success');

            return;
        }

        if ($this->state_selected_id === null || ! ($service instanceof UpdatableDetail)) {
            return;
        }

        $updated = $service->updateDetail($this->state_selected_id, $dto);
        if ($updated === null) {
            $this->refreshMasterCollection();
            $this->enterEmptyDetailState();
            $this->toast($this->t('.messages.not_found'), 'warning');

            return;
        }

        $updatedId = $this->extractEntityId($updated) ?? $this->state_selected_id;
        $this->state_selected_id = $updatedId;
        $this->state_detail_fingerprint = $this->computeDetailFingerprint($updated);
        $this->refreshMasterCollection();
        $this->selectMasterItem($updatedId);
        $this->clearDetailValidationErrors();
        $this->hydrateDetailFields($updated);
        $this->syncMasterDetailVisibility($updated);

        $this->afterDetailUpdated($updated);
        $this->notifyCrudMutation('updated', $updatedId, $updated);
        $this->toast($this->t('.messages.updated'), 'success');
    }

    /**
     * Open confirmation modal before deleting the currently selected item.
     */
    public function onRequestDelete(): void
    {
        if ($this->state_selected_id === null || ! $this->supportsDeleteDetail()) {
            return;
        }

        $label = $this->resolveMasterItemLabel($this->state_selected_id);

        ConfirmDialog::open(
            caller: $this,
            type: DialogType::CONFIRM,
            title: $this->t('.confirm_delete.title'),
            message: $this->t('.confirm_delete.message', ['item' => $label]),
            confirmAction: 'confirm_delete',
            cancelAction: 'cancel_delete',
        );
    }

    /**
     * Execute deletion after user confirms in ConfirmDialog.
     */
    public function onConfirmDelete(): void
    {
        $this->closeModal();

        $targetId = $this->state_selected_id;
        if ($targetId === null) {
            return;
        }

        $deleted = $this->performServiceDelete($targetId);
        $this->refreshMasterCollection();

        if (! $deleted) {
            $this->toast($this->t('.messages.not_found'), 'warning');
            $this->enterEmptyDetailState();

            return;
        }

        $this->afterDetailDeleted($targetId);
        $this->notifyCrudMutation('deleted', $targetId, null);
        $this->enterEmptyDetailState();
        $this->toast($this->t('.messages.deleted'), 'success');
    }

    protected function notifyCrudMutation(string $operation, int|string|null $id, ?object $dto = null): void
    {
        $version = $dto !== null
            ? $this->computeDetailFingerprint($dto)
            : (string) microtime(true);

        $this->notifyTopicChanged($this->crudMutationTopic(), [
            'operation' => $operation,
            'id' => $id,
            'service' => $this->detailService()::class,
            'version' => $version,
        ]);
    }

    /**
     * Close ConfirmDialog when deletion is cancelled.
     */
    public function onCancelDelete(): void
    {
        $this->closeModal();
    }

    /**
     * Populate a `Select` component's options from any `Listable` service.
     */
    protected function loadSelectOptionsFromService(Select $select, Listable $service): void
    {
        /** @var list<array<string, mixed>> $options */
        $options = array_values(
            $service->list()
                ->map(static fn (ListItemDTO $item): array => [
                    'value' => (string) $item->id,
                    'label' => $item->label,
                ])
                ->all()
        );

        $select->options($options);
    }

    /**
     * Populate a `Select` component's options from a PHP `BackedEnum` class.
     *
     * @param  class-string<\BackedEnum>  $enumClass
     */
    protected function loadSelectOptionsFromEnum(Select $select, string $enumClass): void
    {
        /** @var list<array<string, mixed>> $options */
        $options = [];
        foreach ($enumClass::cases() as $case) {
            $label = method_exists($case, 'label')
                ? (string) $case->label()
                : Str::headline(strtolower($case->name));

            $options[] = [
                'value' => (string) $case->value,
                'label' => $label,
            ];
        }

        $select->options($options);
    }

    /**
     * Handle `remove_action: clear_media` dispatched by a single-image `Uploader` component.
     *
     * Marks the media field as cleared in server-side `state_cleared_media` and emits an
     * `Uploader::clear()` diff while deferring physical file deletion until `onSaveDetail`.
     */
    public function onClearMedia(string $component = ''): void
    {
        $uploader = $this->resolveOptionalUploader($component);
        if ($uploader === null) {
            return;
        }

        $key = $uploader->getName() ?? $component;
        $this->state_cleared_media[$key] = true;
        $uploader->clear();
    }

    /**
     * Confirm a single-image Uploader field if a temporary file was uploaded in `$params`,
     * delete and return `null` when cleared via `onClearMedia`, or preserve `$currentImage`.
     *
     * @param  array<string, mixed>  $params
     */
    protected function resolveUploadedImage(
        Uploader $uploader,
        array $params,
        ?string $currentImage = null,
        string $category = 'images',
    ): ?string {
        $wasCleared = $this->consumeClearedMediaFlag($uploader->getName());
        $deletableOldFile = $this->extractLocalStoredFilename($currentImage);

        $confirmed = $uploader->confirm($params, $category, $deletableOldFile);
        $uploader->clear();

        $persisted = $this->extractConfirmedFilename($confirmed);
        if ($persisted !== null) {
            return $persisted;
        }

        if ($wasCleared) {
            $this->deleteLocalMediaIfPresent($category, $deletableOldFile);

            return null;
        }

        return $currentImage;
    }

    /**
     * Resolve a human-readable heading label for the given detail DTO.
     */
    protected function resolveDetailItemTitle(object $dto): string
    {
        foreach (['name', 'title', 'label', 'code', 'sku', 'email'] as $candidate) {
            if (property_exists($dto, $candidate)) {
                /** @var mixed $val */
                $val = $dto->{$candidate};
                if (is_scalar($val) && trim((string) $val) !== '') {
                    return trim((string) $val);
                }
            }
        }

        $id = $this->extractEntityId($dto) ?? $this->state_selected_id;

        return $id !== null ? '#'.$id : '';
    }

    protected function enterEmptyDetailState(): void
    {
        $this->state_selected_id = null;
        $this->state_detail_mode = 'empty';
        $this->state_cleared_media = [];
        $this->state_detail_fingerprint = null;
        $this->selectMasterItem(null);
        $this->clearDetailValidationErrors();
        $this->syncMasterDetailVisibility();
    }

    protected function syncMasterDetailVisibility(?object $dto = null): void
    {
        $isEmpty = $this->state_detail_mode === 'empty';
        $masterGrid = $this->resolveMasterGrid();
        $masterTable = $this->resolveMasterTable();
        $isDrillDown = ($masterGrid !== null || $masterTable !== null) && $this->resolveMasterList() === null;

        $this->resolveEmptyStateContainer()?->visible($isEmpty);
        $masterGrid?->visible($isEmpty);
        $masterTable?->visible($isEmpty);
        $this->resolveTableToolbarContainer()?->visible($isEmpty);
        $this->cnt_detail_form->visible(! $isEmpty);

        $this->resolveOptionalButton('btn_back')?->visible(! $isEmpty);

        if ($isDrillDown) {
            $this->resolveOptionalButton('btn_new')?->visible($isEmpty && $this->supportsCreateDetail());
        }

        $deleteButton = $this->resolveOptionalButton('btn_delete');
        if ($deleteButton !== null) {
            $canDeleteCurrent = ! $isEmpty
                && $this->state_detail_mode !== 'creating'
                && $this->state_selected_id !== null
                && $this->supportsDeleteDetail();
            $deleteButton->visible($canDeleteCurrent);
        }

        if ($isEmpty) {
            $this->lbl_detail_heading->text($this->t('.detail.empty_heading'));

            return;
        }

        if ($this->state_detail_mode === 'creating') {
            $this->lbl_detail_heading->text($this->t('.detail.creating_heading'));

            return;
        }

        $itemTitle = $dto !== null ? $this->resolveDetailItemTitle($dto) : ('#'.($this->state_selected_id ?? ''));
        $headingKey = $this->state_detail_mode === 'editing'
            ? '.detail.editing_heading'
            : '.detail.viewing_heading';

        $this->lbl_detail_heading->text($this->t($headingKey, ['item' => $itemTitle]));
    }

    protected function supportsCreateDetail(): bool
    {
        return $this->detailService() instanceof CreatableDetail;
    }

    protected function supportsUpdateDetail(): bool
    {
        return $this->detailService() instanceof UpdatableDetail;
    }

    protected function supportsDeleteDetail(): bool
    {
        $service = $this->detailService();

        return ($service instanceof DeletableDetail) || ($service instanceof ItemListDeletable);
    }

    private function performServiceDelete(int|string $id): bool
    {
        $service = $this->detailService();

        if ($service instanceof DeletableDetail) {
            return $service->deleteDetail($id);
        }

        if ($service instanceof ItemListDeletable) {
            return $service->delete($id);
        }

        return false;
    }

    protected function resolveMasterList(): ?ItemList
    {
        $value = $this->resolveInitializedProperty('lst_items');

        return $value instanceof ItemList ? $value : null;
    }

    protected function resolveMasterGrid(): ?CardGrid
    {
        $value = $this->resolveInitializedProperty('grd_items');

        return $value instanceof CardGrid ? $value : null;
    }

    protected function resolveMasterTable(): ?Table
    {
        $value = $this->resolveInitializedProperty('tbl_items');

        return $value instanceof Table ? $value : null;
    }

    private function resolveTableToolbarContainer(): ?Container
    {
        $value = $this->resolveInitializedProperty('cnt_table_toolbar');

        return $value instanceof Container ? $value : null;
    }

    private function resolveEmptyStateContainer(): ?Container
    {
        $value = $this->resolveInitializedProperty('cnt_empty_state');

        return $value instanceof Container ? $value : null;
    }

    protected function refreshView(bool $forceHydrateDetail = false, bool $notifyOnManual = false): void
    {
        $this->initializeDetailRelations();
        $this->refreshMasterCollection();
        $this->refreshActiveDetail($forceHydrateDetail, $notifyOnManual);
    }

    protected function refreshMasterCollection(): void
    {
        $this->resolveMasterList()?->refreshFromService();
        $this->resolveMasterGrid()?->reload();
        $this->resolveMasterTable()?->refresh();
    }

    protected function refreshActiveDetail(bool $forceHydrateDetail = false, bool $notifyOnManual = false): void
    {
        if ($this->state_detail_mode === 'creating' || $this->state_selected_id === null) {
            if ($notifyOnManual) {
                $this->toast($this->translateMasterDetailMessage('.messages.refreshed', 'Data refreshed.'), 'info');
            }

            return;
        }

        $dto = $this->detailService()->findDetail($this->state_selected_id);
        if ($dto === null) {
            if ($forceHydrateDetail || $this->state_detail_mode === 'viewing') {
                $this->enterEmptyDetailState();
            }

            $this->toast(
                $this->translateMasterDetailMessage('.messages.not_found', 'The requested record no longer exists.'),
                'warning'
            );

            return;
        }

        $newFingerprint = $this->computeDetailFingerprint($dto);

        if ($forceHydrateDetail || $this->state_detail_mode === 'viewing') {
            $this->selectMasterItem($this->state_selected_id);
            $this->clearDetailValidationErrors();
            $this->hydrateDetailFields($dto);
            $this->state_detail_fingerprint = $newFingerprint;
            $this->syncMasterDetailVisibility($dto);

            if ($notifyOnManual) {
                $this->toast($this->translateMasterDetailMessage('.messages.refreshed', 'Data refreshed.'), 'info');
            }

            return;
        }

        if ($this->state_detail_fingerprint !== null && $newFingerprint !== $this->state_detail_fingerprint) {
            $this->state_detail_fingerprint = $newFingerprint;
            $this->toast(
                $this->translateMasterDetailMessage(
                    '.messages.external_update',
                    'This record was updated elsewhere. Click Refresh to load the latest version.'
                ),
                'warning'
            );
        }
    }

    protected function computeDetailFingerprint(object $dto): string
    {
        $payload = method_exists($dto, 'toArray')
            ? $dto->toArray()
            : get_object_vars($dto);

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', is_string($encoded) ? $encoded : serialize($payload));
    }

    private function translateMasterDetailMessage(string $relativeKey, string $fallback): string
    {
        $translated = $this->t($relativeKey);
        if ($translated === '' || $translated === $relativeKey || str_ends_with($translated, $relativeKey)) {
            return $fallback;
        }

        return $translated;
    }

    private function selectMasterItem(int|string|null $id): void
    {
        $this->resolveMasterList()?->select($id !== null ? [$id] : []);
    }

    private function resolveMasterItemLabel(int|string $id): string
    {
        $masterList = $this->resolveMasterList();
        if ($masterList !== null) {
            $item = $masterList->findItem($id);
            if (is_array($item) && isset($item['label']) && is_string($item['label']) && $item['label'] !== '') {
                return $item['label'];
            }
        }

        $masterGrid = $this->resolveMasterGrid();
        if ($masterGrid !== null) {
            $card = $masterGrid->card($id);
            $cardTitle = $card?->get('title');
            if (is_string($cardTitle) && trim($cardTitle) !== '') {
                return trim($cardTitle);
            }
        }

        $dto = $this->detailService()->findDetail($id);
        if ($dto !== null) {
            $title = $this->resolveDetailItemTitle($dto);
            if ($title !== '') {
                return $title;
            }
        }

        return (string) $id;
    }

    private function resolveOptionalButton(string $propertyName): ?Button
    {
        $value = $this->resolveInitializedProperty($propertyName);

        return $value instanceof Button ? $value : null;
    }

    private function resolveOptionalUploader(string $propertyName): ?Uploader
    {
        $value = $this->resolveInitializedProperty($propertyName);

        return $value instanceof Uploader ? $value : null;
    }

    private function resolveInitializedProperty(string $propertyName): mixed
    {
        if ($propertyName === '' || ! property_exists($this, $propertyName)) {
            return null;
        }

        $reflection = new \ReflectionProperty($this, $propertyName);
        if (! $reflection->isInitialized($this)) {
            return null;
        }

        return $reflection->getValue($this);
    }

    private function consumeClearedMediaFlag(?string $componentName): bool
    {
        if ($componentName === null || $componentName === '') {
            return false;
        }

        $wasCleared = $this->state_cleared_media[$componentName] ?? false;
        unset($this->state_cleared_media[$componentName]);

        return $wasCleared;
    }

    private function deleteLocalMediaIfPresent(string $category, ?string $filename): void
    {
        if ($filename !== null) {
            UploadService::deleteFile($category, $filename);
        }
    }

    private function extractLocalStoredFilename(?string $currentImage): ?string
    {
        if ($currentImage === null || preg_match('/^[^\/:]+$/', $currentImage) !== 1) {
            return null;
        }

        return $currentImage;
    }

    /**
     * @param  list<string>|string|null  $confirmed
     */
    private function extractConfirmedFilename(string|array|null $confirmed): ?string
    {
        $candidate = is_array($confirmed) ? ($confirmed[0] ?? null) : $confirmed;

        return (is_string($candidate) && $candidate !== '') ? $candidate : null;
    }

    private function extractFirstSelectedId(mixed $rawSelected): int|string|null
    {
        if (is_int($rawSelected) || is_string($rawSelected)) {
            return $rawSelected !== '' ? $rawSelected : null;
        }

        if (! is_array($rawSelected)) {
            return null;
        }

        foreach ($rawSelected as $candidate) {
            if (is_int($candidate) || (is_string($candidate) && $candidate !== '')) {
                return $candidate;
            }
        }

        return null;
    }

    private function extractEntityId(object $dto): int|string|null
    {
        if (! property_exists($dto, 'id')) {
            return null;
        }

        /** @var mixed $rawId */
        $rawId = $dto->id;

        if (is_int($rawId)) {
            return $rawId;
        }

        if (is_string($rawId) && trim($rawId) !== '') {
            return $rawId;
        }

        return null;
    }
}
