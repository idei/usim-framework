<?php

declare(strict_types=1);

// @usim: feature="admin", type="service"

namespace App\Services\Device;

use App\DTOs\Admin\DeviceDetailDTO;
use App\Models\Device;
use App\Services\Role\RoleService;
use App\Services\Units\UsimUnitsService;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\Enums\Style;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Illuminate\Support\Collection;

/**
 * Domain service adapting Device administration and PIN pairing to USIM Master-Detail contracts.
 *
 * @implements Detailable<DeviceDetailDTO>
 * @implements CreatableDetail<DeviceDetailDTO>
 * @implements UpdatableDetail<DeviceDetailDTO>
 */
class DeviceMasterDetailService implements CreatableDetail, DeletableDetail, Detailable, Listable, UpdatableDetail
{
    protected DeviceListingService $listingService;

    protected DeviceService $deviceService;

    protected UsimUnitsService $unitsService;

    protected RoleService $roleService;

    public function __construct(
        ?DeviceListingService $listingService = null,
        ?DeviceService $deviceService = null,
        ?UsimUnitsService $unitsService = null,
        ?RoleService $roleService = null,
    ) {
        $this->listingService = $listingService ?? app(DeviceListingService::class);
        $this->deviceService = $deviceService ?? app(DeviceService::class);
        $this->unitsService = $unitsService ?? app(UsimUnitsService::class);
        $this->roleService = $roleService ?? app(RoleService::class);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        $term = trim($search);
        $result = $this->listingService->paginate(
            page: 1,
            perPage: 200,
            search: $term !== '' ? $term : null,
            sortField: 'name',
            sortDirection: 'asc',
        );

        $items = [];
        foreach ($result['items'] as $device) {
            $items[] = $this->toListItem($device);
        }

        return collect($items);
    }

    public function findDetail(int|string $id): ?DeviceDetailDTO
    {
        $deviceId = is_numeric($id) ? (int) $id : 0;
        if ($deviceId <= 0) {
            return null;
        }

        $device = $this->deviceService->getDevice($deviceId);
        if ($device === null) {
            return null;
        }

        return $this->toDetailDto($device);
    }

    public function createDetail(object $dto): DeviceDetailDTO
    {
        if (! ($dto instanceof DeviceDetailDTO)) {
            throw new \InvalidArgumentException('Expected instance of '.DeviceDetailDTO::class);
        }

        $device = $this->deviceService->createDevice([
            'name' => $dto->name,
            'roles' => $dto->roles,
            'unit_ids' => $dto->unitIds,
        ]);

        $fresh = $this->deviceService->getDevice($device->id) ?? $device;

        return $this->toDetailDto($fresh);
    }

    public function updateDetail(int|string $id, object $dto): ?DeviceDetailDTO
    {
        if (! ($dto instanceof DeviceDetailDTO)) {
            throw new \InvalidArgumentException('Expected instance of '.DeviceDetailDTO::class);
        }

        $device = $this->deviceService->updateDevice($id, [
            'name' => $dto->name,
            'roles' => $dto->roles,
            'unit_ids' => $dto->unitIds,
        ]);

        if ($device === null) {
            return null;
        }

        $fresh = $this->deviceService->getDevice($device->id) ?? $device;

        return $this->toDetailDto($fresh);
    }

    public function deleteDetail(int|string $id): bool
    {
        return $this->deviceService->deleteDevice($id);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function pairDevice(int|string $id, string $pin): array
    {
        return $this->deviceService->pairDevice($id, $pin);
    }

    public function unpairDevice(int|string $id): bool
    {
        return $this->deviceService->unpairDevice($id);
    }

    /**
     * Resolve selectable organizational units (including institutional main unit).
     *
     * @return list<array{value: string, label: string}>
     */
    public function getUnitOptions(): array
    {
        $units = $this->unitsService->getAvailableUnits();
        $mainUnit = UsimUnit::where('slug', 'main')->first();
        if ($mainUnit !== null && ! $units->contains('id', $mainUnit->id)) {
            $units = $units->prepend($mainUnit);
        }

        $options = [];
        foreach ($units as $unit) {
            $unitName = ($unit->display_name !== $unit->translation_key)
                ? (string) $unit->display_name
                : ucfirst((string) $unit->slug);

            $label = $unit->slug === 'main'
                ? t('screens.admin.devices_manager.unit_institutional', [], "🏛️ Institucional ({$unitName})")
                : $unitName;

            $options[] = [
                'value' => (string) $unit->id,
                'label' => $label,
            ];
        }

        return $options;
    }

    /**
     * Resolve device-guard role options.
     *
     * @return list<array{value: string, label: string}>
     */
    public function getRoleOptions(): array
    {
        $roles = $this->roleService->getRolesForActor(Device::class);

        return array_map(static fn (UsimRole $role): array => [
            'value' => (string) $role->name,
            'label' => t("role.{$role->name}.name"),
        ], $roles);
    }

    /**
     * @return list<string>
     */
    public function defaultSelectedUnitIds(): array
    {
        $activeUnitId = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;
        if (is_int($activeUnitId) || (is_string($activeUnitId) && ctype_digit($activeUnitId))) {
            return [(string) $activeUnitId];
        }

        $mainUnit = UsimUnit::where('slug', 'main')->first();
        if ($mainUnit !== null) {
            return [(string) $mainUnit->id];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    public function defaultSelectedRoles(): array
    {
        $options = $this->getRoleOptions();
        if ($options !== []) {
            return [$options[0]['value']];
        }

        return [];
    }

    protected function toListItem(Device $device): ListItemDTO
    {
        $isPaired = $device->tokens->isNotEmpty() || ! empty($device->device_token);
        $unitsSummary = $this->formatUnits($device);
        $rolesSummary = $this->formatRoles($device);

        $subtitleParts = array_values(array_filter(
            [$unitsSummary, $rolesSummary],
            static fn (string $part): bool => $part !== '' && $part !== '-'
        ));

        return ListItemDTO::make(
            id: (int) $device->id,
            label: (string) $device->name,
            subtitle: $subtitleParts !== [] ? implode(' · ', $subtitleParts) : null,
            badge: $isPaired
                ? t('screens.admin.devices_manager.status.paired')
                : t('screens.admin.devices_manager.status.unpaired'),
            badgeStyle: $isPaired ? Style::SUCCESS : Style::WARNING,
            editable: false,
            deletable: false,
        );
    }

    protected function toDetailDto(Device $device): DeviceDetailDTO
    {
        $isPaired = $device->tokens->isNotEmpty() || ! empty($device->device_token);

        /** @var list<int> $unitIds */
        $unitIds = array_values(array_filter(
            array_map(
                static fn (mixed $id): ?int => is_numeric($id) ? (int) $id : null,
                $device->usimUnits->pluck('id')->all()
            ),
            static fn (?int $id): bool => $id !== null && $id > 0
        ));

        $rolesCollection = $device->roles->isNotEmpty()
            ? $device->roles
            : ($device->relationLoaded('globalRoles') && $device->globalRoles->isNotEmpty()
                ? $device->globalRoles
                : $device->roles);

        /** @var list<string> $roles */
        $roles = array_values(array_unique(array_filter(
            $rolesCollection->pluck('name')->all(),
            static fn (mixed $name): bool => is_string($name) && $name !== ''
        )));

        return new DeviceDetailDTO(
            id: (int) $device->id,
            name: (string) $device->name,
            unitIds: $unitIds,
            roles: $roles,
            isPaired: $isPaired,
            pairingPin: is_string($device->pairing_pin) ? $device->pairing_pin : null,
            unitsSummary: $this->formatUnits($device),
        );
    }

    protected function formatUnits(Device $device): string
    {
        $units = $device->relationLoaded('usimUnits') ? $device->usimUnits : $device->usimUnits()->get();

        $operationalUnits = $units->filter(static function (UsimUnit $unit): bool {
            return $unit->type !== 'system' && ! in_array($unit->slug, ['main', 'lobby'], true);
        })->values();

        $isPublic = $units->isEmpty() || $units->contains('slug', 'main');

        if ($isPublic && $operationalUnits->isEmpty()) {
            return t('screens.admin.devices_manager.unit_institutional');
        }

        if ($operationalUnits->isNotEmpty()) {
            /** @var UsimUnit $first */
            $first = $operationalUnits->first();
            $firstName = ($first->display_name !== $first->translation_key)
                ? (string) $first->display_name
                : ucfirst((string) $first->slug);

            $extraCount = $operationalUnits->count() - 1;
            $suffix = $extraCount > 0 ? " (+{$extraCount})" : '';

            return $isPublic ? "🏛️ {$firstName}{$suffix}" : "{$firstName}{$suffix}";
        }

        return '-';
    }

    protected function formatRoles(Device $device): string
    {
        $rolesCollection = $device->roles->isNotEmpty()
            ? $device->roles
            : ($device->relationLoaded('globalRoles') && $device->globalRoles->isNotEmpty()
                ? $device->globalRoles
                : $device->roles);

        $roleNames = array_values(array_unique(array_filter(
            $rolesCollection->pluck('name')->all(),
            static fn (mixed $name): bool => is_string($name) && $name !== ''
        )));

        $translated = array_map(
            static fn (string $name): string => t("role.{$name}.name"),
            $roleNames
        );

        return $translated !== [] ? implode(', ', $translated) : '-';
    }
}
