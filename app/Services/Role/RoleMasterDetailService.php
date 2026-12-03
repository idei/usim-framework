<?php

declare(strict_types=1);

// @usim: feature="admin", type="service"

namespace App\Services\Role;

use App\DTOs\Admin\RoleDetailDTO;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\Enums\Style;
use Idei\Usim\Models\UsimRole;
use Illuminate\Support\Collection;

/**
 * Domain service adapting Role & Permission administration to USIM Master-Detail contracts.
 *
 * @implements Detailable<RoleDetailDTO>
 * @implements UpdatableDetail<RoleDetailDTO>
 */
class RoleMasterDetailService implements Detailable, Listable, UpdatableDetail
{
    protected RoleService $roleService;

    public function __construct(
        ?RoleService $roleService = null,
    ) {
        $this->roleService = $roleService ?? app(RoleService::class);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        $term = mb_strtolower(trim($search));

        /** @var Collection<int, UsimRole> $roles */
        $roles = UsimRole::with(['usimSetting', 'permissions'])
            ->get()
            ->sortBy(static fn (UsimRole $role): array => [
                (int) ($role->priority ?? 999),
                strtolower((string) $role->name),
            ])
            ->values();

        $items = [];
        foreach ($roles as $role) {
            $displayName = $this->resolveDisplayName($role);
            $homeScreen = $this->formatHomeScreen($role);

            if ($term !== '') {
                $haystack = mb_strtolower("{$displayName} {$role->name} {$role->guard_name} {$homeScreen}");
                if (! str_contains($haystack, $term)) {
                    continue;
                }
            }

            $permCount = $role->permissions->count();

            $items[] = ListItemDTO::make(
                id: (int) $role->id,
                label: $displayName,
                subtitle: "{$role->guard_name} · #{$role->priority} · {$homeScreen}",
                badge: (string) $permCount,
                badgeStyle: $role->guard_name === 'device' ? Style::WARNING : Style::INFO,
                editable: false,
                deletable: false,
            );
        }

        return collect($items);
    }

    public function findDetail(int|string $id): ?RoleDetailDTO
    {
        $role = $this->roleService->findRole($id);
        if (! $role instanceof UsimRole) {
            return null;
        }

        $role->loadMissing(['usimSetting', 'permissions']);

        /** @var list<int> $permissionIds */
        $permissionIds = array_values(array_map(
            static fn (int|string $permId): int => (int) $permId,
            $this->roleService->getPermissionIds($role)
        ));

        return new RoleDetailDTO(
            id: (int) $role->id,
            name: (string) $role->name,
            displayName: $this->resolveDisplayName($role),
            description: $this->resolveDescription($role),
            guardName: (string) $role->guard_name,
            homeScreen: $this->formatHomeScreen($role),
            priority: (int) ($role->priority ?? 0),
            permissionIds: $permissionIds,
        );
    }

    public function updateDetail(int|string $id, object $dto): ?RoleDetailDTO
    {
        if (! ($dto instanceof RoleDetailDTO)) {
            throw new \InvalidArgumentException('Expected instance of '.RoleDetailDTO::class);
        }

        $role = $this->roleService->findRole($id);
        if (! $role instanceof UsimRole) {
            return null;
        }

        $this->roleService->syncPermissions($role, $dto->permissionIds);

        return $this->findDetail($role->id);
    }

    protected function resolveDisplayName(UsimRole $role): string
    {
        $key = "role.{$role->name}.name";
        $translated = t($key);

        return $translated !== $key ? $translated : (string) $role->name;
    }

    protected function resolveDescription(UsimRole $role): string
    {
        $key = "role.{$role->name}.description";
        $translated = t($key);

        return $translated !== $key ? $translated : '';
    }

    protected function formatHomeScreen(UsimRole $role): string
    {
        $raw = (string) ($role->home_screen ?? '');
        if ($raw === '') {
            return '-';
        }

        return str_replace('App\\UI\\Screens\\', '', $raw);
    }
}
