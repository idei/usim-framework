<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Admin;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Select;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\DTOs\Admin\UnitDetailDTO;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screens\MasterDetailScreen;
use Idei\Usim\Services\Admin\UnitMasterDetailService;
use Idei\Usim\Support\UsimConfig;

/**
 * Built-in package Master-Detail Screen for ORM-agnostic organizational unit administration.
 */
class UnitsManager extends MasterDetailScreen
{
    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $menuIcon = 'layout-grid';

    public static ?int $menuOrder = 35;

    protected NewLabel $lbl_system_notice;

    protected Input $input_slug;

    protected Input $input_type;

    protected Select $sel_parent;

    protected Button $btn_new;

    protected Button $btn_empty_create;

    protected Button $btn_cancel;

    protected Button $btn_save;

    protected Button $btn_delete;

    protected NewLabel $lbl_status_summary;

    protected bool $state_editing_system = false;

    protected UnitMasterDetailService $service;

    public function __construct(?UnitMasterDetailService $service = null)
    {
        $this->service = $service ?? app(UnitMasterDetailService::class);
        parent::__construct();
    }

    public static function isFeatureEnabled(): bool
    {
        return UsimConfig::unitsPolicy()->allowsAdminManagement();
    }

    public static function getMenuLabel(): string
    {
        return t('screens.admin.units_manager.menu_label');
    }

    protected function detailService(): Detailable
    {
        return $this->service;
    }

    protected function resolveDetailItemTitle(object $dto): string
    {
        if ($dto instanceof UnitDetailDTO && $dto->displayName !== '') {
            return $dto->displayName;
        }

        return parent::resolveDetailItemTitle($dto);
    }

    protected function hydrateDetailFields(object $dto): void
    {
        if (! ($dto instanceof UnitDetailDTO)) {
            return;
        }

        $this->state_editing_system = $dto->isSystem;

        $this->input_slug->value($dto->slug)->readonly(true);
        $this->input_type->value($dto->type ?? '')->readonly($dto->isSystem);

        $this->sel_parent
            ->options($this->service->parentOptions($dto->slug))
            ->value($dto->parentSlug)
            ->disabled($dto->isSystem);

        $this->lbl_system_notice->visible($dto->isSystem);
        $this->btn_save->label($this->t('.actions.save'))->enabled(! $dto->isSystem);
        $this->updateStatusSummary($dto);
    }

    protected function resetDetailFields(): void
    {
        $this->state_editing_system = false;

        $this->input_slug->value('')->readonly(false);
        $this->input_type->value('')->readonly(false);

        $this->sel_parent
            ->options($this->service->parentOptions(null))
            ->value(null)
            ->disabled(false);

        $this->lbl_system_notice->visible(false);
        $this->btn_save->label($this->t('.actions.create'))->enabled(true);
        $this->updateStatusSummary(null);
    }

    protected function clearDetailValidationErrors(): void
    {
        $this->input_slug->error(null);
        $this->input_type->error(null);
        $this->sel_parent->errorMessage(null);
    }

    protected function syncMasterDetailVisibility(?object $dto = null): void
    {
        parent::syncMasterDetailVisibility($dto);

        if ($this->state_detail_mode === 'editing') {
            $isSystem = $dto instanceof UnitDetailDTO ? $dto->isSystem : $this->state_editing_system;
            $this->btn_delete->visible(! $isSystem);
        }

        if ($this->state_detail_mode === 'empty') {
            $this->lbl_system_notice->visible(false);
            $this->updateStatusSummary(null);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSaveDetail(array $params): void
    {
        $this->clearDetailValidationErrors();

        $slug = trim($this->readStringParam($params, ['input_slug', 'slug']));
        $type = trim($this->readStringParam($params, ['input_type', 'type']));
        $parent = trim($this->readStringParam($params, ['sel_parent', 'parent_slug', 'parent']));

        $targetSlug = $this->state_detail_mode === 'creating' ? $slug : (string) $this->state_selected_id;

        $dto = new UnitDetailDTO(
            id: $this->state_detail_mode === 'creating' ? null : $targetSlug,
            slug: $targetSlug,
            type: $type !== '' ? $type : null,
            parentSlug: $parent !== '' ? $parent : null,
        );

        $result = $this->state_detail_mode === 'creating'
            ? $this->service->createWithResult($dto)
            : $this->service->updateWithResult($targetSlug, $dto);

        if (! $result->isSuccess() || ! ($result->dto instanceof UnitDetailDTO)) {
            $this->applyValidationErrors($result->errors);
            $this->toast($result->message, 'error');

            return;
        }

        $saved = $result->dto;
        $this->state_selected_id = $saved->slug;
        $this->state_detail_mode = 'editing';
        $this->lst_items->refreshFromService()->select([$saved->slug]);
        $this->hydrateDetailFields($saved);
        $this->syncMasterDetailVisibility($saved);

        event(new UsimEvent('units_updated', ['slug' => $saved->slug]));
        $this->toast($result->message, 'success');
    }

    public function onConfirmDelete(): void
    {
        $this->closeModal();

        $targetSlug = $this->state_selected_id;
        if ($targetSlug === null) {
            return;
        }

        $result = $this->service->deleteWithResult($targetSlug);
        $this->lst_items->refreshFromService();

        if (! $result->isSuccess()) {
            $this->toast($result->message, 'error');

            return;
        }

        event(new UsimEvent('units_updated', ['slug' => (string) $targetSlug]));
        $this->enterEmptyDetailState();
        $this->toast($result->message, 'success');
    }

    protected function updateStatusSummary(?UnitDetailDTO $dto): void
    {
        if ($this->state_detail_mode === 'creating') {
            $this->lbl_status_summary->text($this->t('.status.creating'));

            return;
        }

        if ($dto === null) {
            $this->lbl_status_summary->text($this->t('.status.ready'));

            return;
        }

        $kind = $dto->isSystem
            ? $this->t('.badges.system')
            : ($dto->type ?? $this->t('.badges.operational'));

        $this->lbl_status_summary->text($this->t('.status.selected', [
            'name' => $dto->displayName,
            'slug' => $dto->slug,
            'type' => $kind,
        ]));
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    protected function applyValidationErrors(array $errors): void
    {
        foreach ($errors as $field => $messages) {
            $text = implode(' ', $messages);
            match ($field) {
                'slug', 'input_slug' => $this->input_slug->error($text),
                'type', 'input_type' => $this->input_type->error($text),
                'parent', 'sel_parent' => $this->sel_parent->errorMessage($text),
                default => null,
            };
        }
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $keys
     */
    protected function readStringParam(array $params, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($params[$key]) && is_scalar($params[$key])) {
                return (string) $params[$key];
            }
        }

        return '';
    }
}
