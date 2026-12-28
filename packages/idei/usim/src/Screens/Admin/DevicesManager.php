<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Admin;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Select;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\DTOs\Admin\DeviceDetailDTO;
use Idei\Usim\Enums\DeviceProvisioningMode;
use Idei\Usim\Enums\DeviceScope;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screens\MasterDetailScreen;
use Idei\Usim\Services\Admin\DeviceMasterDetailService;
use Idei\Usim\Support\UsimConfig;

/**
 * Built-in package Master-Detail Screen for ORM-agnostic hardware device management and PIN pairing.
 */
class DevicesManager extends MasterDetailScreen
{
    public static function isFeatureEnabled(): bool
    {
        return UsimConfig::devicesEnabled();
    }

    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $menuIcon = 'monitor';

    public static ?int $menuOrder = 20;

    protected NewLabel $lbl_pairing_status;

    protected Input $input_name;

    protected Select $sel_scope;

    protected Select $sel_provisioning_mode;

    protected Select $sel_owner_user;

    protected Checkbox $chk_units;

    protected Checkbox $chk_roles;

    protected Container $cnt_pairing_section;

    protected NewLabel $lbl_pairing_title;

    protected NewLabel $lbl_pairing_instruction;

    protected Input $input_pin;

    protected Button $btn_pair_device;

    protected Container $cnt_api_key_section;

    protected NewLabel $lbl_api_key_title;

    protected NewLabel $lbl_api_key_status;

    protected NewLabel $lbl_generated_api_key;

    protected Button $btn_generate_api_key;

    protected Button $btn_revoke_api_key;

    protected Button $btn_new;

    protected Button $btn_empty_create;

    protected Button $btn_unpair;

    protected Button $btn_delete;

    protected Button $btn_cancel;

    protected Button $btn_save;

    protected NewLabel $lbl_status_summary;

    protected bool $state_is_paired = false;

    protected string $state_scope = 'institutional';

    protected string $state_provisioning_mode = 'pairing';

    protected bool $state_has_api_key = false;

    protected DeviceMasterDetailService $service;

    public function __construct(?DeviceMasterDetailService $service = null)
    {
        $this->service = $service ?? app(DeviceMasterDetailService::class);
        parent::__construct();
    }

    public static function getMenuLabel(): string
    {
        return t('screens.admin.devices_manager.menu_label');
    }

    protected function detailService(): Detailable
    {
        return $this->service;
    }

    protected function initializeDetailRelations(): void
    {
        $this->chk_units->options($this->service->getUnitOptions());
        $this->chk_roles->options($this->service->getRoleOptions());
        $this->sel_scope->options($this->service->getScopeOptions());
        $this->sel_provisioning_mode->options($this->service->getProvisioningModeOptions());
        $this->sel_owner_user->options($this->service->getOwnerUserOptions());
    }

    protected function hydrateDetailFields(object $dto): void
    {
        if (! ($dto instanceof DeviceDetailDTO)) {
            return;
        }

        $this->state_is_paired = $dto->isPaired;
        $this->state_scope = DeviceScope::fromMixed($dto->scope)->value;
        $this->state_provisioning_mode = DeviceProvisioningMode::fromMixed($dto->provisioningMode)->value;
        $this->state_has_api_key = $dto->hasActiveApiKey;

        $this->input_name->value($dto->name);
        $this->sel_scope->value($this->state_scope);
        $this->sel_provisioning_mode->value($this->state_provisioning_mode);
        $this->sel_owner_user->value($dto->ownerUserId !== null ? (string) $dto->ownerUserId : '');
        $this->chk_units->selectedValues(array_map(static fn (int|string $id): string => (string) $id, $dto->unitIds));
        $this->chk_roles->selectedValues($dto->roles);

        $isPersonal = $this->state_scope === DeviceScope::PERSONAL->value;
        $this->sel_owner_user->visible($isPersonal);
        $this->chk_roles->visible(! $isPersonal);

        $this->lbl_pairing_status
            ->text($dto->isPaired ? $this->t('.status.paired_badge') : $this->t('.status.unpaired_badge'))
            ->style($dto->isPaired ? 'success' : 'warning')
            ->visible(true);

        $isApiKeyMode = $this->state_provisioning_mode === DeviceProvisioningMode::API_KEY->value;
        $this->input_pin->value('');
        $this->cnt_pairing_section->visible(! $dto->isPaired && ! $isApiKeyMode);
        $this->cnt_api_key_section->visible($isApiKeyMode);
        $this->lbl_generated_api_key->text('')->visible(false);
        $this->lbl_api_key_status->text(
            $dto->hasActiveApiKey
                ? $this->t('.status.api_key_active', ['prefix' => (string) ($dto->apiKeyPrefix ?? '')])
                : $this->t('.status.api_key_none')
        );
        $this->btn_revoke_api_key->visible($dto->hasActiveApiKey);
        $this->btn_generate_api_key->label(
            $dto->hasActiveApiKey ? $this->t('.actions.rotate_api_key') : $this->t('.actions.generate_api_key')
        );

        $this->btn_save->label($this->t('.actions.save'));
        $this->updateStatusSummary($dto);
    }

    protected function resetDetailFields(): void
    {
        $this->state_is_paired = false;
        $this->state_scope = DeviceScope::INSTITUTIONAL->value;
        $this->state_provisioning_mode = DeviceProvisioningMode::PAIRING->value;
        $this->state_has_api_key = false;

        $this->input_name->value('');
        $this->sel_scope
            ->options($this->service->getScopeOptions())
            ->value($this->state_scope);
        $this->sel_provisioning_mode
            ->options($this->service->getProvisioningModeOptions())
            ->value($this->state_provisioning_mode);
        $this->sel_owner_user
            ->options($this->service->getOwnerUserOptions())
            ->value('')
            ->visible(false);
        $this->chk_units
            ->options($this->service->getUnitOptions())
            ->selectedValues($this->service->defaultSelectedUnitIds());
        $this->chk_roles
            ->options($this->service->getRoleOptions())
            ->selectedValues($this->service->defaultSelectedRoles())
            ->visible(true);

        $this->lbl_pairing_status->visible(false);
        $this->input_pin->value('');
        $this->cnt_pairing_section->visible(false);
        $this->cnt_api_key_section->visible(false);
        $this->lbl_generated_api_key->text('')->visible(false);

        $this->btn_save->label($this->t('.actions.create'));
        $this->updateStatusSummary(null);
    }

    protected function clearDetailValidationErrors(): void
    {
        $this->input_name->error(null);
        $this->chk_roles->errorMessage(null);
        $this->input_pin->error(null);
        $this->sel_owner_user->errorMessage(null);
    }

    protected function syncMasterDetailVisibility(?object $dto = null): void
    {
        parent::syncMasterDetailVisibility($dto);

        $isEditing = $this->state_detail_mode === 'editing' && $this->state_selected_id !== null;
        $isPaired = ($dto instanceof DeviceDetailDTO) ? $dto->isPaired : $this->state_is_paired;
        $mode = ($dto instanceof DeviceDetailDTO) ? $dto->provisioningMode : $this->state_provisioning_mode;
        $isApiKeyMode = DeviceProvisioningMode::fromMixed($mode) === DeviceProvisioningMode::API_KEY;

        $this->btn_unpair->visible($isEditing && $isPaired);
        $this->btn_delete->visible($isEditing)->enabled(! $isPaired);

        if (! $isEditing) {
            $this->cnt_pairing_section->visible(false);
            $this->cnt_api_key_section->visible(false);
        } elseif ($isApiKeyMode) {
            $this->cnt_pairing_section->visible(false);
            $this->cnt_api_key_section->visible(true);
        } else {
            $this->cnt_api_key_section->visible(false);
            $this->cnt_pairing_section->visible(! $isPaired);
        }

        if ($this->state_detail_mode === 'empty') {
            $this->updateStatusSummary(null);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onScopeChanged(array $params = []): void
    {
        $raw = $this->readStringParam($params, ['sel_scope', 'value']);
        $this->state_scope = DeviceScope::fromMixed($raw !== '' ? $raw : $this->state_scope)->value;
        $isPersonal = $this->state_scope === DeviceScope::PERSONAL->value;

        $this->sel_owner_user->visible($isPersonal);
        $this->chk_roles->visible(! $isPersonal);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onProvisioningModeChanged(array $params = []): void
    {
        $raw = $this->readStringParam($params, ['sel_provisioning_mode', 'value']);
        $this->state_provisioning_mode = DeviceProvisioningMode::fromMixed($raw !== '' ? $raw : $this->state_provisioning_mode)->value;

        $this->syncMasterDetailVisibility();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSaveDetail(array $params): void
    {
        $this->clearDetailValidationErrors();

        $name = trim($this->readStringParam($params, ['input_name', 'device_name', 'name']));
        $rawScope = $this->readStringParam($params, ['sel_scope', 'scope']);
        $scope = DeviceScope::fromMixed($rawScope !== '' ? $rawScope : $this->state_scope)->value;
        $rawMode = $this->readStringParam($params, ['sel_provisioning_mode', 'provisioning_mode']);
        $mode = DeviceProvisioningMode::fromMixed($rawMode !== '' ? $rawMode : $this->state_provisioning_mode)->value;
        $rawOwner = trim($this->readStringParam($params, ['sel_owner_user', 'owner_user_id']));
        $ownerUserId = $rawOwner !== '' ? (ctype_digit($rawOwner) ? (int) $rawOwner : $rawOwner) : null;
        $isPersonal = $scope === DeviceScope::PERSONAL->value;

        $unitIds = $this->normalizeUnitIds($params['chk_units'] ?? $params['device_units'] ?? $params['unit_ids'] ?? []);
        $roles = $this->normalizeRoles($params['chk_roles'] ?? $params['device_roles'] ?? $params['roles'] ?? []);

        $hasErrors = false;
        if ($name === '') {
            $this->input_name->error(t('validation.required', ['attribute' => $this->t('.fields.name.label')]));
            $hasErrors = true;
        }
        if ($isPersonal && $ownerUserId === null) {
            $this->sel_owner_user->errorMessage(t('validation.required', ['attribute' => $this->t('.fields.owner_user.label')]));
            $hasErrors = true;
        }
        if (! $isPersonal && $roles === []) {
            $this->chk_roles->errorMessage(t('validation.required', ['attribute' => $this->t('.fields.roles.label')]));
            $hasErrors = true;
        }

        if ($hasErrors) {
            $this->toast($this->t('.messages.validation_error'), 'error');

            return;
        }

        $isCreating = $this->state_detail_mode === 'creating';
        $dto = new DeviceDetailDTO(
            id: $isCreating ? null : $this->state_selected_id,
            name: $name,
            unitIds: $unitIds,
            roles: $isPersonal ? [] : $roles,
            scope: $scope,
            provisioningMode: $mode,
            ownerUserId: $isPersonal ? $ownerUserId : null,
        );

        $this->persistDetailDto($dto);

        if ($this->state_selected_id !== null) {
            event(new UsimEvent($isCreating ? 'device_created' : 'device_updated', [
                'device_id' => $this->state_selected_id,
            ]));
        }
    }

    public function onGenerateApiKey(): void
    {
        if ($this->state_selected_id === null) {
            $this->toast($this->t('.messages.not_found'), 'error');

            return;
        }

        try {
            $issued = $this->service->generateApiKey($this->state_selected_id);
        } catch (\Throwable $e) {
            $this->toast($e->getMessage(), 'error');

            return;
        }

        $this->lst_items->refreshFromService();
        $refreshed = $this->service->findDetail($this->state_selected_id);
        if ($refreshed !== null) {
            $this->lst_items->select([$this->state_selected_id]);
            $this->hydrateDetailFields($refreshed);
            $this->syncMasterDetailVisibility($refreshed);
        }

        $this->lbl_generated_api_key
            ->text($this->t('.messages.api_key_generated_once', ['key' => $issued['plain_text_key']]))
            ->visible(true);

        event(new UsimEvent('device_paired', ['device_id' => $this->state_selected_id]));
        $this->toast($this->t('.messages.api_key_generated'), 'success');
    }

    public function onRevokeApiKey(): void
    {
        if ($this->state_selected_id === null) {
            return;
        }

        if (! $this->service->revokeApiKey($this->state_selected_id)) {
            $this->toast($this->t('.messages.not_found'), 'warning');

            return;
        }

        $this->lst_items->refreshFromService();
        $refreshed = $this->service->findDetail($this->state_selected_id);
        if ($refreshed !== null) {
            $this->lst_items->select([$this->state_selected_id]);
            $this->hydrateDetailFields($refreshed);
            $this->syncMasterDetailVisibility($refreshed);
        }

        event(new UsimEvent('device_unpaired', ['device_id' => $this->state_selected_id]));
        $this->toast($this->t('.messages.api_key_revoked'), 'success');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onPairDevice(array $params): void
    {
        $this->input_pin->error(null);

        if ($this->state_selected_id === null) {
            $this->toast($this->t('.messages.not_found'), 'error');

            return;
        }

        $pin = trim($this->readStringParam($params, ['input_pin', 'pin']));
        if (strlen($pin) !== 4) {
            $errorMsg = $this->t('.messages.pin_length_error');
            $this->input_pin->error($errorMsg);
            $this->toast($errorMsg, 'error');

            return;
        }

        $result = $this->service->pairDevice($this->state_selected_id, $pin);
        if (! $result['success']) {
            $this->input_pin->error($result['message']);
            $this->toast($result['message'], 'error');

            return;
        }

        $this->input_pin->value('');
        $this->lst_items->refreshFromService();

        $refreshed = $this->service->findDetail($this->state_selected_id);
        if ($refreshed !== null) {
            $this->lst_items->select([$this->state_selected_id]);
            $this->hydrateDetailFields($refreshed);
            $this->syncMasterDetailVisibility($refreshed);
        }

        event(new UsimEvent('device_paired', [
            'device_id' => $this->state_selected_id,
            'message' => $result['message'],
        ]));

        $this->toast($result['message'], 'success');
    }

    public function onUnpairDevice(): void
    {
        if ($this->state_selected_id === null) {
            return;
        }

        if (! $this->service->unpairDevice($this->state_selected_id)) {
            $this->toast($this->t('.messages.not_found'), 'warning');

            return;
        }

        $this->lst_items->refreshFromService();
        $refreshed = $this->service->findDetail($this->state_selected_id);
        if ($refreshed !== null) {
            $this->lst_items->select([$this->state_selected_id]);
            $this->hydrateDetailFields($refreshed);
            $this->syncMasterDetailVisibility($refreshed);
        }

        event(new UsimEvent('device_unpaired', ['device_id' => $this->state_selected_id]));
        $this->toast($this->t('.messages.unpaired'), 'success');
    }

    public function onRequestDelete(): void
    {
        if ($this->state_is_paired) {
            $this->toast($this->t('.messages.cannot_delete_paired'), 'warning');

            return;
        }

        parent::onRequestDelete();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onUnitChanged(array $params = []): void
    {
        $this->lst_items->refreshFromService();

        if ($this->state_selected_id !== null && $this->lst_items->findItem($this->state_selected_id) === null) {
            $this->enterEmptyDetailState();
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onDeviceCreated(array $params = []): void
    {
        $this->lst_items->refreshFromService();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onDeviceUpdated(array $params = []): void
    {
        $this->lst_items->refreshFromService();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onDeviceDeleted(array $params = []): void
    {
        $this->lst_items->refreshFromService();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onDevicePaired(array $params = []): void
    {
        $this->lst_items->refreshFromService();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onDeviceUnpaired(array $params = []): void
    {
        $this->lst_items->refreshFromService();
    }

    protected function updateStatusSummary(?DeviceDetailDTO $dto): void
    {
        if ($this->state_detail_mode === 'creating') {
            $this->lbl_status_summary->text($this->t('.status.creating'));

            return;
        }

        if ($dto instanceof DeviceDetailDTO) {
            $stateText = $dto->isPaired ? $this->t('.status.paired') : $this->t('.status.unpaired');
            $this->lbl_status_summary->text($this->t('.status.selected', [
                'name' => $dto->name,
                'status' => $stateText,
                'units' => $dto->unitsSummary,
            ]));

            return;
        }

        $this->lbl_status_summary->text($this->t('.status.ready'));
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
     * @return list<int|string>
     */
    protected function normalizeUnitIds(mixed $rawUnits): array
    {
        $items = is_array($rawUnits) ? $rawUnits : [$rawUnits];
        $ids = [];

        foreach ($items as $unit) {
            $normalized = $this->normalizeSingleUnitId($unit);
            if ($normalized !== null) {
                $ids[(string) $normalized] = $normalized;
            }
        }

        return array_values($ids);
    }

    protected function normalizeSingleUnitId(mixed $unit): int|string|null
    {
        if (is_int($unit)) {
            return $unit > 0 ? $unit : null;
        }

        if (! is_string($unit)) {
            return null;
        }

        $trimmed = trim($unit);
        if ($trimmed === '') {
            return null;
        }

        if (ctype_digit($trimmed)) {
            $numeric = (int) $trimmed;

            return $numeric > 0 ? $numeric : null;
        }

        return $trimmed;
    }

    /**
     * @return list<string>
     */
    protected function normalizeRoles(mixed $rawRoles): array
    {
        if (is_string($rawRoles)) {
            $trimmed = trim($rawRoles);

            return $trimmed !== '' ? [$trimmed] : [];
        }

        if (! is_array($rawRoles)) {
            return [];
        }

        $roles = [];
        foreach ($rawRoles as $role) {
            if (is_string($role) && trim($role) !== '') {
                $roles[] = trim($role);
            }
        }

        return array_values(array_unique($roles));
    }
}
