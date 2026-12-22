<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Admin;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\DTOs\Admin\LanguageDetailDTO;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screens\MasterDetailScreen;
use Idei\Usim\Services\Admin\LanguageMasterDetailService;
use Idei\Usim\Support\UsimConfig;

/**
 * Built-in package Master-Detail Screen for ORM-agnostic language administration.
 */
class LanguagesManager extends MasterDetailScreen
{
    public static function isFeatureEnabled(): bool
    {
        return UsimConfig::i18nManagementEnabled();
    }

    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $menuIcon = 'globe';

    public static ?int $menuOrder = 40;

    protected NewLabel $lbl_fallback_notice;

    protected Input $input_code;

    protected Input $input_name;

    protected Input $input_native_name;

    protected Checkbox $chk_is_active;

    protected Checkbox $chk_is_fallback;

    protected Button $btn_new;

    protected Button $btn_empty_create;

    protected Button $btn_cancel;

    protected Button $btn_save;

    protected Button $btn_delete;

    protected NewLabel $lbl_status_summary;

    protected bool $state_editing_fallback = false;

    protected LanguageMasterDetailService $service;

    public function __construct(?LanguageMasterDetailService $service = null)
    {
        $this->service = $service ?? app(LanguageMasterDetailService::class);
        parent::__construct();
    }

    public static function getMenuLabel(): string
    {
        return t('screens.admin.languages_manager.menu_label');
    }

    protected function detailService(): Detailable
    {
        return $this->service;
    }

    protected function hydrateDetailFields(object $dto): void
    {
        if (! ($dto instanceof LanguageDetailDTO)) {
            return;
        }

        $this->state_editing_fallback = $dto->isFallback;

        $this->input_code->value($dto->code)->readonly(true);
        $this->input_name->value($dto->name);
        $this->input_native_name->value($dto->nativeName ?? '');

        $this->chk_is_active
            ->checked($dto->isActive)
            ->disabled($dto->isFallback);

        $this->chk_is_fallback
            ->checked($dto->isFallback)
            ->disabled($dto->isFallback);

        $this->lbl_fallback_notice->visible($dto->isFallback);
        $this->btn_save->label($this->t('.actions.save'));
        $this->updateStatusSummary($dto);
    }

    protected function resetDetailFields(): void
    {
        $this->state_editing_fallback = false;

        $this->input_code->value('')->readonly(false);
        $this->input_name->value('');
        $this->input_native_name->value('');

        $this->chk_is_active->checked(true)->disabled(false);
        $this->chk_is_fallback->checked(false)->disabled(false);

        $this->lbl_fallback_notice->visible(false);
        $this->btn_save->label($this->t('.actions.create'));
        $this->updateStatusSummary(null);
    }

    protected function clearDetailValidationErrors(): void
    {
        $this->input_code->error(null);
        $this->input_name->error(null);
    }

    protected function syncMasterDetailVisibility(?object $dto = null): void
    {
        parent::syncMasterDetailVisibility($dto);

        if ($this->state_detail_mode === 'editing') {
            $isFallback = $dto instanceof LanguageDetailDTO ? $dto->isFallback : $this->state_editing_fallback;
            $this->btn_delete->visible(! $isFallback);
        }

        if ($this->state_detail_mode === 'empty') {
            $this->lbl_fallback_notice->visible(false);
            $this->updateStatusSummary(null);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSaveDetail(array $params): void
    {
        $this->clearDetailValidationErrors();

        $code = trim($this->readStringParam($params, ['input_code', 'code']));
        $name = trim($this->readStringParam($params, ['input_name', 'name']));
        $nativeName = trim($this->readStringParam($params, ['input_native_name', 'native_name']));
        $isActive = $this->readBoolParam($params, ['chk_is_active', 'is_active'], true);
        $isFallback = $this->readBoolParam($params, ['chk_is_fallback', 'is_fallback'], false);

        $dto = new LanguageDetailDTO(
            id: $this->state_detail_mode === 'creating' ? null : (string) $this->state_selected_id,
            code: $this->state_detail_mode === 'creating' ? $code : (string) $this->state_selected_id,
            name: $name,
            nativeName: $nativeName !== '' ? $nativeName : null,
            isActive: $isActive,
            isFallback: $isFallback,
        );

        $result = $this->state_detail_mode === 'creating'
            ? $this->service->createWithResult($dto)
            : $this->service->updateWithResult((string) $this->state_selected_id, $dto);

        if (! $result->isSuccess() || ! ($result->dto instanceof LanguageDetailDTO)) {
            $this->applyValidationErrors($result->errors);
            $this->toast($result->message, 'error');

            return;
        }

        $saved = $result->dto;
        $this->state_selected_id = $saved->code;
        $this->state_detail_mode = 'editing';
        $this->lst_items->refreshFromService()->select([$saved->code]);
        $this->hydrateDetailFields($saved);
        $this->syncMasterDetailVisibility($saved);

        event(new UsimEvent('languages_updated', ['code' => $saved->code]));
        $this->toast($result->message, 'success');
    }

    public function onConfirmDelete(): void
    {
        $this->closeModal();

        $targetCode = $this->state_selected_id;
        if ($targetCode === null) {
            return;
        }

        $result = $this->service->deleteWithResult($targetCode);
        $this->lst_items->refreshFromService();

        if (! $result->isSuccess()) {
            $this->toast($result->message, 'error');

            return;
        }

        event(new UsimEvent('languages_updated', ['code' => (string) $targetCode]));
        $this->enterEmptyDetailState();
        $this->toast($result->message, 'success');
    }

    protected function updateStatusSummary(?LanguageDetailDTO $dto): void
    {
        if ($this->state_detail_mode === 'creating') {
            $this->lbl_status_summary->text($this->t('.status.creating'));

            return;
        }

        if ($dto === null) {
            $this->lbl_status_summary->text($this->t('.status.ready'));

            return;
        }

        $stateLabel = $dto->isFallback
            ? $this->t('.badges.fallback')
            : ($dto->isActive ? $this->t('.badges.active') : $this->t('.badges.inactive'));

        $this->lbl_status_summary->text($this->t('.status.selected', [
            'name' => $dto->name,
            'code' => strtoupper($dto->code),
            'status' => $stateLabel,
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
                'code', 'input_code' => $this->input_code->error($text),
                'name', 'input_name' => $this->input_name->error($text),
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

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $keys
     */
    protected function readBoolParam(array $params, array $keys, bool $default): bool
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $params)) {
                continue;
            }

            $value = $params[$key];
            if (is_bool($value)) {
                return $value;
            }

            if (is_int($value)) {
                return $value === 1;
            }

            if (is_string($value)) {
                return in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes'], true);
            }
        }

        return $default;
    }
}
