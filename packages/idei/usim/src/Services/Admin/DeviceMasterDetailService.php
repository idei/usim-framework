<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Admin;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\DTOs\Admin\DeviceDetailDTO;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Enums\Style;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Support\DevicePairingManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Package-distributable ORM-agnostic Master-Detail service for hardware device administration and PIN pairing.
 *
 * @implements Detailable<DeviceDetailDTO>
 * @implements CreatableDetail<DeviceDetailDTO>
 * @implements UpdatableDetail<DeviceDetailDTO>
 */
class DeviceMasterDetailService implements CreatableDetail, DeletableDetail, Detailable, Listable, UpdatableDetail
{
    private readonly DeviceRepositoryInterface $devices;

    private readonly UnitRepositoryInterface $units;

    private readonly RoleRepositoryInterface $roles;

    private readonly DevicePairingManager $pairingManager;

    public function __construct(
        ?DeviceRepositoryInterface $devices = null,
        ?UnitRepositoryInterface $units = null,
        ?RoleRepositoryInterface $roles = null,
        ?DevicePairingManager $pairingManager = null,
    ) {
        $this->devices = $devices ?? app(DeviceRepositoryInterface::class);
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
        $this->pairingManager = $pairingManager ?? app(DevicePairingManager::class);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        $rawUnitFilter = $context['unit_id'] ?? $context['unit'] ?? null;
        $unitFilter = is_int($rawUnitFilter) || is_string($rawUnitFilter) ? $rawUnitFilter : null;

        $items = [];
        foreach ($this->devices->all(search: trim($search), sortBy: 'name', sortDirection: 'asc') as $device) {
            if (! $device->isVisibleInUnit($unitFilter)) {
                continue;
            }
            $items[] = $this->toListItem($device);
        }

        return collect($items);
    }

    public function findDetail(int|string $id): ?DeviceDetailDTO
    {
        if (trim((string) $id) === '') {
            return null;
        }

        $device = $this->devices->find($id);

        return $device !== null ? $this->toDetailDto($device) : null;
    }

    public function createDetail(object $dto): DeviceDetailDTO
    {
        $deviceDto = $this->assertDeviceDto($dto);

        $saved = $this->devices->upsert(new DeviceRecord(
            name: trim($deviceDto->name),
            unitIds: $deviceDto->unitIds,
            roles: $deviceDto->roles,
        ));

        return $this->toDetailDto($saved);
    }

    public function updateDetail(int|string $id, object $dto): ?DeviceDetailDTO
    {
        $deviceDto = $this->assertDeviceDto($dto);
        $existing = $this->devices->find($id);

        if ($existing === null) {
            return null;
        }

        $saved = $this->devices->upsert(new DeviceRecord(
            name: trim($deviceDto->name),
            unitIds: $deviceDto->unitIds,
            roles: $deviceDto->roles,
            pairingPin: $existing->pairingPin,
            deviceToken: $existing->deviceToken,
            hasSanctumTokens: $existing->hasSanctumTokens,
            specs: $existing->specs,
            attributes: $existing->attributes,
            id: $existing->id,
        ));

        return $this->toDetailDto($saved);
    }

    public function deleteDetail(int|string $id): bool
    {
        return $this->devices->delete($id);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function pairDevice(int|string $id, string $pin): array
    {
        $cleanPin = trim($pin);
        if (strlen($cleanPin) !== 4) {
            return [
                'success' => false,
                'message' => t('screens.admin.devices_manager.messages.pin_length_error'),
            ];
        }

        $existing = $this->devices->find($id);
        if ($existing === null) {
            return [
                'success' => false,
                'message' => t('screens.admin.devices_manager.messages.not_found'),
            ];
        }

        $actor = $this->devices->findAuthenticatable($existing->identifier());
        $token = $this->pairingManager->approveAndIssueToken($cleanPin, $actor ?? $existing);

        if ($token === null) {
            return [
                'success' => false,
                'message' => t('screens.admin.devices_manager.messages.invalid_pin'),
            ];
        }

        $this->devices->savePairingCredentials($existing->identifier(), $cleanPin, $token);

        return [
            'success' => true,
            'message' => t('screens.admin.devices_manager.messages.paired_success'),
        ];
    }

    public function unpairDevice(int|string $id): bool
    {
        return $this->devices->clearPairingCredentials($id);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getUnitOptions(): array
    {
        $available = $this->resolveSelectableUnits();
        $options = [];

        foreach ($available as $unit) {
            $unitName = $unit->resolvedDisplayName();
            $label = $unit->slug === 'main'
                ? t('screens.admin.devices_manager.unit_institutional', [], "🏛️ Institucional ({$unitName})")
                : $unitName;

            $options[] = [
                'value' => (string) ($unit->id ?? $unit->slug),
                'label' => $label,
            ];
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getRoleOptions(): array
    {
        $defaultReg = config('usim.default_registering_role');
        $defaultRole = is_string($defaultReg) ? $defaultReg : null;
        $options = [];

        foreach ($this->roles->all('device') as $role) {
            if ($role->isSystemRole($defaultRole)) {
                continue;
            }
            $options[] = [
                'value' => $role->name,
                'label' => t("role.{$role->name}.name"),
            ];
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public function defaultSelectedUnitIds(): array
    {
        $activeUnitId = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;
        if (is_int($activeUnitId) || (is_string($activeUnitId) && trim($activeUnitId) !== '')) {
            return [(string) $activeUnitId];
        }

        $main = $this->units->findBySlug('main');
        if ($main !== null) {
            return [(string) $main->identifier()];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    public function defaultSelectedRoles(): array
    {
        $options = $this->getRoleOptions();

        return $options !== [] ? [$options[0]['value']] : [];
    }

    protected function toListItem(DeviceRecord $device): ListItemDTO
    {
        $isPaired = $device->isPaired();
        $unitsSummary = $this->formatUnits($device);
        $rolesSummary = $this->formatRoles($device);

        $subtitleParts = array_values(array_filter(
            [$unitsSummary, $rolesSummary],
            static fn (string $part): bool => $part !== '' && $part !== '-'
        ));

        return ListItemDTO::make(
            id: $device->identifier(),
            label: $device->name,
            subtitle: $subtitleParts !== [] ? implode(' · ', $subtitleParts) : null,
            badge: $isPaired
                ? t('screens.admin.devices_manager.status.paired')
                : t('screens.admin.devices_manager.status.unpaired'),
            badgeStyle: $isPaired ? Style::SUCCESS : Style::WARNING,
            editable: false,
            deletable: false,
        );
    }

    protected function toDetailDto(DeviceRecord $device): DeviceDetailDTO
    {
        return new DeviceDetailDTO(
            id: $device->identifier(),
            name: $device->name,
            unitIds: $device->unitIds,
            roles: $device->roles,
            isPaired: $device->isPaired(),
            pairingPin: $device->pairingPin,
            unitsSummary: $this->formatUnits($device),
        );
    }

    protected function formatUnits(DeviceRecord $device): string
    {
        $records = array_values($this->units->findBySlugs($device->unitSlugs));
        $operational = array_values(array_filter(
            $records,
            static fn (UnitRecord $unit): bool => $unit->isOperational()
        ));

        $isPublic = $device->isPublic();
        if ($isPublic && $operational === []) {
            return t('screens.admin.devices_manager.unit_institutional');
        }

        if ($operational !== []) {
            $firstName = $operational[0]->resolvedDisplayName();
            $extraCount = count($operational) - 1;
            $suffix = $extraCount > 0 ? " (+{$extraCount})" : '';

            return $isPublic ? "🏛️ {$firstName}{$suffix}" : "{$firstName}{$suffix}";
        }

        return '-';
    }

    protected function formatRoles(DeviceRecord $device): string
    {
        if ($device->roles === []) {
            return '-';
        }

        return implode(', ', array_map(
            static fn (string $name): string => t("role.{$name}.name"),
            $device->roles
        ));
    }

    /**
     * @return list<UsimUnit|UnitRecord>
     */
    private function resolveSelectableUnits(): array
    {
        $items = [];
        $main = $this->units->findBySlug('main');
        if ($main !== null) {
            $items[] = $main;
        }

        $user = Auth::user();
        $isRoot = $user !== null && method_exists($user, 'isRoot') && $user->isRoot();

        if (! $isRoot && $user !== null && app()->bound(UnitContextResolverInterface::class)) {
            $userUnits = app(UnitContextResolverInterface::class)->availableOperationalUnits($user);
            foreach ($userUnits as $u) {
                if ($u->slug !== 'main') {
                    $items[] = $u;
                }
            }

            return $items;
        }

        foreach ($this->units->all(operationalOnly: true) as $unit) {
            $items[] = $unit;
        }

        return $items;
    }

    private function assertDeviceDto(object $dto): DeviceDetailDTO
    {
        if (! ($dto instanceof DeviceDetailDTO)) {
            throw new \InvalidArgumentException('Expected instance of '.DeviceDetailDTO::class);
        }

        return $dto;
    }
}
