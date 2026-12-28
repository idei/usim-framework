<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Auth;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Select;
use Idei\Usim\Contracts\PersonalDeviceServiceInterface;
use Idei\Usim\Screen;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Support\Facades\Auth;

/**
 * Vendor-first declarative modal allowing users to self-pair and revoke
 * their personal delegated devices (e.g. VR headsets, assistive devices).
 */
class PersonalDevicesDialog extends Screen
{
    public static bool $showInMenu = false;

    protected NewLabel $lbl_title;

    protected Button $btn_close_modal;

    protected NewLabel $lbl_description;

    protected Container $cnt_devices_list;

    protected NewLabel $lbl_list_title;

    protected NewLabel $lbl_devices_list;

    protected Container $cnt_revoke_row;

    protected Select $sel_revoke_device;

    protected Button $btn_revoke_personal_device;

    protected Container $cnt_pair_personal_form;

    protected NewLabel $lbl_pair_title;

    protected Input $input_device_name;

    protected Input $input_pin;

    protected Button $btn_pair_personal_device;

    public static function isFeatureEnabled(): bool
    {
        $policy = UsimConfig::devicesPolicy();

        return $policy->isPersonalDevicesAvailable() && $policy->allowSelfPairing;
    }

    public static function authorize(): bool
    {
        return self::requireAuth();
    }

    protected function startingUI(): Container
    {
        $this->hydratePersonalDevices();

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->hydratePersonalDevices();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onPairPersonalDevice(array $params = []): void
    {
        $this->input_device_name->error(null);
        $this->input_pin->error(null);

        $userId = Auth::id();
        if (! is_int($userId) && ! is_string($userId)) {
            $this->toast($this->t('.messages.unauthenticated'), 'error');

            return;
        }

        $name = trim(isset($params['input_device_name']) && is_scalar($params['input_device_name'])
            ? (string) $params['input_device_name']
            : '');
        $pin = trim(isset($params['input_pin']) && is_scalar($params['input_pin'])
            ? (string) $params['input_pin']
            : '');

        if ($name === '') {
            $this->input_device_name->error($this->t('.messages.name_required'));
            $this->toast($this->t('.messages.name_required'), 'error');

            return;
        }

        /** @var PersonalDeviceServiceInterface $service */
        $service = app(PersonalDeviceServiceInterface::class);
        $result = $service->pairPersonalDevice(
            ownerUserId: $userId,
            pin: $pin,
            deviceName: $name,
            actingUserId: $userId,
        );

        if (! $result['success']) {
            $this->input_pin->error($result['message']);
            $this->toast($result['message'], 'error');

            return;
        }

        $this->input_device_name->value('');
        $this->input_pin->value('');
        $this->hydratePersonalDevices();
        $this->toast($result['message'], 'success');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRevokePersonalDevice(array $params = []): void
    {
        $userId = Auth::id();
        if (! is_int($userId) && ! is_string($userId)) {
            $this->toast($this->t('.messages.unauthenticated'), 'error');

            return;
        }

        $rawDeviceId = isset($params['sel_revoke_device']) && is_scalar($params['sel_revoke_device'])
            ? trim((string) $params['sel_revoke_device'])
            : '';
        if ($rawDeviceId === '') {
            $this->toast($this->t('.messages.select_device'), 'warning');

            return;
        }

        /** @var PersonalDeviceServiceInterface $service */
        $service = app(PersonalDeviceServiceInterface::class);
        $deviceId = ctype_digit($rawDeviceId) ? (int) $rawDeviceId : $rawDeviceId;
        if (! $service->revokePersonalDevice($deviceId, $userId)) {
            $this->toast($this->t('.messages.revoke_failed'), 'error');

            return;
        }

        $this->hydratePersonalDevices();
        $this->toast($this->t('.messages.revoked'), 'success');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onCloseModal(array $params = []): void
    {
        $this->closeModal();
    }

    private function hydratePersonalDevices(): void
    {
        $userId = Auth::id();
        if (! is_int($userId) && ! is_string($userId)) {
            $this->lbl_devices_list->text($this->t('.messages.empty'));
            $this->cnt_revoke_row->visible(false);

            return;
        }

        /** @var PersonalDeviceServiceInterface $service */
        $service = app(PersonalDeviceServiceInterface::class);
        $devices = $service->listForUser($userId);

        if ($devices === []) {
            $this->lbl_devices_list->text($this->t('.messages.empty'));
            $this->sel_revoke_device->options([])->value('');
            $this->cnt_revoke_row->visible(false);

            return;
        }

        $lines = [];
        $options = [];
        foreach ($devices as $device) {
            $status = $device->isPaired()
                ? $this->t('.status.paired')
                : $this->t('.status.unpaired');
            $lines[] = "• {$device->name} ({$status})";
            $options[] = [
                'value' => (string) $device->identifier(),
                'label' => $device->name,
            ];
        }

        $this->lbl_devices_list->text(implode("\n", $lines));
        $this->sel_revoke_device->options($options)->value($options[0]['value']);
        $this->cnt_revoke_row->visible(true);
    }
}
