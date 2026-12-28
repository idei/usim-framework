<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Admin;

use Idei\Usim\Contracts\DeviceApiKeyServiceInterface;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\DTOs\Admin\DeviceDetailDTO;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Enums\DeviceProvisioningMode;
use Idei\Usim\Enums\DeviceScope;
use Idei\Usim\Enums\Style;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Support\DevicePairingManager;
use Idei\Usim\Support\UsimConfig;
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

    private readonly UserRepositoryInterface $users;

    private readonly DeviceApiKeyServiceInterface $apiKeyService;

    public function __construct(
        ?DeviceRepositoryInterface $devices = null,
        ?UnitRepositoryInterface $units = null,
        ?RoleRepositoryInterface $roles = null,
        ?DevicePairingManager $pairingManager = null,
        ?UserRepositoryInterface $users = null,
        ?DeviceApiKeyServiceInterface $apiKeyService = null,
    ) {
        $this->devices = $devices ?? app(DeviceRepositoryInterface::class);
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
        $this->pairingManager = $pairingManager ?? app(DevicePairingManager::class);
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->apiKeyService = $apiKeyService ?? app(DeviceApiKeyServiceInterface::class);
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
        $scope = DeviceScope::fromMixed($deviceDto->scope)->value;
        $mode = DeviceProvisioningMode::fromMixed($deviceDto->provisioningMode)->value;
        $isPersonal = $scope === DeviceScope::PERSONAL->value;
        $policy = UsimConfig::devicesPolicy();

        $delegatedScopes = $isPersonal
            ? $policy->filterAllowedPersonalScopes(
                $deviceDto->delegatedScopes !== [] ? $deviceDto->delegatedScopes : $policy->defaultPersonalScopes
            )
            : [];

        $saved = $this->devices->upsert(new DeviceRecord(
            name: trim($deviceDto->name),
            unitIds: $deviceDto->unitIds,
            roles: $isPersonal ? [] : $deviceDto->roles,
            provisioningMode: $mode,
            scope: $scope,
            ownerUserId: $isPersonal ? $deviceDto->ownerUserId : null,
            delegatedScopes: $delegatedScopes,
            pairedByUserId: $isPersonal ? $this->currentActorId() : null,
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

        $scope = DeviceScope::fromMixed($deviceDto->scope)->value;
        $mode = DeviceProvisioningMode::fromMixed($deviceDto->provisioningMode)->value;
        $isPersonal = $scope === DeviceScope::PERSONAL->value;
        $policy = UsimConfig::devicesPolicy();

        $delegatedScopes = $isPersonal
            ? $policy->filterAllowedPersonalScopes(
                $deviceDto->delegatedScopes !== []
                    ? $deviceDto->delegatedScopes
                    : ($existing->delegatedScopes !== [] ? $existing->delegatedScopes : $policy->defaultPersonalScopes)
            )
            : [];

        $saved = $this->devices->upsert(new DeviceRecord(
            name: trim($deviceDto->name),
            unitIds: $deviceDto->unitIds,
            roles: $isPersonal ? [] : $deviceDto->roles,
            pairingPin: $existing->pairingPin,
            deviceToken: $existing->deviceToken,
            hasSanctumTokens: $existing->hasSanctumTokens,
            specs: $existing->specs,
            attributes: $existing->attributes,
            id: $existing->id,
            provisioningMode: $mode,
            scope: $scope,
            ownerUserId: $isPersonal ? $deviceDto->ownerUserId : null,
            apiKeyPrefix: $existing->apiKeyPrefix,
            apiKeyHash: $existing->apiKeyHash,
            apiKeyExpiresAt: $existing->apiKeyExpiresAt,
            apiKeyLastUsedAt: $existing->apiKeyLastUsedAt,
            delegatedScopes: $delegatedScopes,
            pairedByUserId: $isPersonal ? ($existing->pairedByUserId ?? $this->currentActorId()) : null,
        ));

        return $this->toDetailDto($saved);
    }

    /**
     * @return array{plain_text_key: string, prefix: string, expires_at: ?string, device: DeviceRecord}
     */
    public function generateApiKey(int|string $id, ?int $expiresInDays = null): array
    {
        return $this->apiKeyService->rotate($id, $expiresInDays);
    }

    public function revokeApiKey(int|string $id): bool
    {
        return $this->apiKeyService->revoke($id);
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

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getScopeOptions(): array
    {
        $options = [
            [
                'value' => DeviceScope::INSTITUTIONAL->value,
                'label' => t('screens.admin.devices_manager.scopes.institutional'),
            ],
        ];

        if (UsimConfig::devicesPolicy()->isPersonalDevicesAvailable()) {
            $options[] = [
                'value' => DeviceScope::PERSONAL->value,
                'label' => t('screens.admin.devices_manager.scopes.personal'),
            ];
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getProvisioningModeOptions(): array
    {
        $policy = UsimConfig::devicesPolicy();
        $options = [];

        if ($policy->isPairingAvailable()) {
            $options[] = [
                'value' => DeviceProvisioningMode::PAIRING->value,
                'label' => t('screens.admin.devices_manager.provisioning_modes.pairing'),
            ];
        }

        if ($policy->isApiKeysAvailable()) {
            $options[] = [
                'value' => DeviceProvisioningMode::API_KEY->value,
                'label' => t('screens.admin.devices_manager.provisioning_modes.api_key'),
            ];
        }

        if ($options === []) {
            $options[] = [
                'value' => DeviceProvisioningMode::PAIRING->value,
                'label' => t('screens.admin.devices_manager.provisioning_modes.pairing'),
            ];
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getOwnerUserOptions(): array
    {
        $options = [];
        foreach ($this->users->all(sortBy: 'name', sortDirection: 'asc') as $user) {
            $label = $user->username !== null && $user->username !== ''
                ? "{$user->name} (@{$user->username})"
                : "{$user->name} ({$user->email})";
            $options[] = [
                'value' => (string) $user->identifier(),
                'label' => $label,
            ];
        }

        return $options;
    }

    protected function toListItem(DeviceRecord $device): ListItemDTO
    {
        $isPaired = $device->isPaired();
        $unitsSummary = $this->formatUnits($device);
        $rolesSummary = $device->isPersonal()
            ? t('screens.admin.devices_manager.scopes.personal_short')
            : $this->formatRoles($device);
        $modeTag = $device->isApiKeyMode() ? 'API Key' : '';

        $subtitleParts = array_values(array_filter(
            [$unitsSummary, $rolesSummary, $modeTag],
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
        $ownerLabel = '';
        if ($device->ownerUserId !== null) {
            $owner = $this->users->find($device->ownerUserId);
            $ownerLabel = $owner !== null ? $owner->name : (string) $device->ownerUserId;
        }

        return new DeviceDetailDTO(
            id: $device->identifier(),
            name: $device->name,
            unitIds: $device->unitIds,
            roles: $device->roles,
            isPaired: $device->isPaired(),
            pairingPin: $device->pairingPin,
            unitsSummary: $this->formatUnits($device),
            scope: $device->scope,
            provisioningMode: $device->provisioningMode,
            ownerUserId: $device->ownerUserId,
            ownerLabel: $ownerLabel,
            apiKeyPrefix: $device->apiKeyPrefix,
            apiKeyExpiresAt: $device->apiKeyExpiresAt,
            apiKeyLastUsedAt: $device->apiKeyLastUsedAt,
            hasActiveApiKey: $device->hasActiveApiKey(),
            delegatedScopes: $device->delegatedScopes,
        );
    }

    private function currentActorId(): int|string|null
    {
        $id = Auth::id();

        return is_int($id) || is_string($id) ? $id : null;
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
