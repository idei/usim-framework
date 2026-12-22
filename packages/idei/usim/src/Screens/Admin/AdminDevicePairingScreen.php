<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Admin;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\Label;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Http\Requests\ApprovePairingRequest;
use Idei\Usim\Screen;
use Idei\Usim\Services\Admin\DeviceMasterDetailService;
use Idei\Usim\Support\UsimConfig;
use Idei\Usim\UI;
use Idei\Usim\ValueObjects\Size;
use Idei\Usim\ValueObjects\Spacing;

class AdminDevicePairingScreen extends Screen
{
    public static function isFeatureEnabled(): bool
    {
        return UsimConfig::devicesEnabled();
    }

    public static bool $showInMenu = false;

    protected Label $lbl_instruction;

    protected Input $input_pin;

    protected Button $btn_submit;

    protected Label $lbl_result;

    protected function buildBaseUI(Container $container, mixed ...$params): void
    {
        $container
            ->maxWidth(Size::px(500))
            ->centerHorizontal()
            ->shadow(2)
            ->padding(Spacing::px(30));

        $container->add(
            UI::label('lbl_instruction')
                ->text('Ingresa el PIN de 4 dígitos que aparece en la pantalla del televisor o en la salida del sensor.')
                ->style('info')
        );

        $container->add(
            UI::input('input_pin')
                ->label('PIN de Emparejamiento')
                ->placeholder('Ej: 4419')
                ->value('')
                ->required(true)
                ->type('number')
                ->width(Size::full())
        );

        $container->add(
            UI::button('btn_submit')
                ->label('Vincular Dispositivo')
                ->action('approve_pairing')
                ->style('primary')
        );

        $container->add(
            UI::label('lbl_result')
                ->text('')
                ->style('secondary')
                ->width(Size::full())
        );
    }

    public function onApprovePairing(ApprovePairingRequest $request): void
    {
        $pin = $request->pin;

        /** @var DeviceRepositoryInterface $devices */
        $devices = app(DeviceRepositoryInterface::class);
        $device = $devices->first();

        if ($device === null) {
            $this->toast('No hay dispositivos registrados en la base de datos.', 'error');

            return;
        }

        /** @var DeviceMasterDetailService $service */
        $service = app(DeviceMasterDetailService::class);
        $result = $service->pairDevice($device->identifier(), $pin);

        if ($result['success']) {
            $this->lbl_result
                ->text("¡El dispositivo '{$device->name}' ha sido autorizado exitosamente!")
                ->style('success');

            $this->input_pin->value('');
            $this->toast('Emparejamiento exitoso.', 'success');

            return;
        }

        $this->lbl_result
            ->text('El PIN ingresado es incorrecto, expiró, o no hay ningún dispositivo esperando vinculación.')
            ->style('danger');
        $this->input_pin->error('PIN inválido');
    }
}
