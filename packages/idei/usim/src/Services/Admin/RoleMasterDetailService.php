<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Admin;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\DTOs\Admin\RoleDetailDTO;
use Idei\Usim\DTOs\DetailMutationResult;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\Enums\Style;
use Idei\Usim\Services\Access\PermissionChangeNotifier;
use Illuminate\Support\Collection;

/**
 * Package-distributable ORM-agnostic Master-Detail service for role and permission administration.
 *
 * @implements Detailable<RoleDetailDTO>
 * @implements CreatableDetail<RoleDetailDTO>
 * @implements UpdatableDetail<RoleDetailDTO>
 */
class RoleMasterDetailService implements CreatableDetail, DeletableDetail, Detailable, Listable, UpdatableDetail
{
    private const NAME_PATTERN = '/^[a-zA-Z0-9][a-zA-Z0-9_.-]{1,63}$/';

    private readonly RoleRepositoryInterface $repository;

    private readonly ?PermissionChangeNotifier $explicitPermissionNotifier;

    public function __construct(
        ?RoleRepositoryInterface $repository = null,
        ?PermissionChangeNotifier $permissionNotifier = null,
    ) {
        $this->repository = $repository ?? app(RoleRepositoryInterface::class);
        $this->explicitPermissionNotifier = $permissionNotifier;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        $term = mb_strtolower(trim($search));
        $items = [];

        foreach ($this->repository->all() as $role) {
            if ($term !== '' && ! $this->matchesSearch($role, $term)) {
                continue;
            }

            $items[] = $this->toListItem($role);
        }

        return collect($items);
    }

    public function findDetail(int|string $id): ?RoleDetailDTO
    {
        $record = $this->repository->find($id);

        return $record !== null ? $this->toDetailDto($record) : null;
    }

    public function createDetail(object $dto): RoleDetailDTO
    {
        $roleDto = $this->assertRoleDto($dto);
        $result = $this->createWithResult($roleDto);

        if (! $result->isSuccess() || ! ($result->dto instanceof RoleDetailDTO)) {
            throw new \RuntimeException($result->message);
        }

        return $result->dto;
    }

    /**
     * @return DetailMutationResult<RoleDetailDTO>
     */
    public function createWithResult(RoleDetailDTO $dto): DetailMutationResult
    {
        $name = trim($dto->name);
        $guard = trim($dto->guardName) !== '' ? trim($dto->guardName) : 'web';
        $errors = $this->validateCreate($name, $guard);

        if ($errors !== []) {
            return DetailMutationResult::failed(
                t('screens.admin.roles_manager.messages.validation_error'),
                $errors
            );
        }

        $homeScreen = trim($dto->homeScreen) !== '' && trim($dto->homeScreen) !== '-'
            ? trim($dto->homeScreen)
            : 'home';

        $created = $this->repository->upsert(new RoleRecord(
            name: $name,
            guardName: $guard,
            homeScreen: $homeScreen,
            priority: $dto->priority,
        ));

        $synced = $dto->permissionIds !== []
            ? ($this->repository->syncPermissions($created->identifier(), $dto->permissionIds, $guard) ?? $created)
            : $created;

        return DetailMutationResult::success(
            message: t('screens.admin.roles_manager.messages.created'),
            dto: $this->toDetailDto($synced),
        );
    }

    public function updateDetail(int|string $id, object $dto): ?RoleDetailDTO
    {
        $roleDto = $this->assertRoleDto($dto);
        $result = $this->updateWithResult($id, $roleDto);

        if ($result->notFound) {
            return null;
        }

        if (! $result->isSuccess()) {
            throw new \RuntimeException($result->message);
        }

        return $result->dto instanceof RoleDetailDTO ? $result->dto : null;
    }

    /**
     * @return DetailMutationResult<RoleDetailDTO>
     */
    public function updateWithResult(int|string $id, RoleDetailDTO $dto): DetailMutationResult
    {
        $existing = $this->repository->find($id);
        if ($existing === null) {
            return DetailMutationResult::notFound(t('screens.admin.roles_manager.messages.not_found'));
        }

        $previousRole = $existing;
        $resolvedHome = $this->resolveUpdatedHomeScreen($existing, $dto->homeScreen);
        if ($resolvedHome !== $existing->homeScreen || $dto->priority !== $existing->priority) {
            $existing = $this->repository->upsert(new RoleRecord(
                name: $existing->name,
                guardName: $existing->guardName,
                homeScreen: $resolvedHome,
                priority: $dto->priority,
                id: $existing->id,
            ));
        }

        $synced = $this->repository->syncPermissions(
            $existing->identifier(),
            $dto->permissionIds,
            $existing->guardName
        ) ?? $existing;

        $this->resolvePermissionNotifier()->notifyRolePermissionsChanged(
            previousRole: $previousRole,
            updatedRole: $synced,
            unitSlug: $synced->unitSlug,
            unitName: null,
            reason: 'role_permissions_updated',
        );

        return DetailMutationResult::success(
            message: t('screens.admin.roles_manager.messages.updated'),
            dto: $this->toDetailDto($synced),
        );
    }

    public function deleteDetail(int|string $id): bool
    {
        return $this->deleteWithResult($id)->isSuccess();
    }

    /**
     * @return DetailMutationResult<never>
     */
    public function deleteWithResult(int|string $id): DetailMutationResult
    {
        $existing = $this->repository->find($id);
        if ($existing === null) {
            return DetailMutationResult::notFound(t('screens.admin.roles_manager.messages.not_found'));
        }

        $defaultRegistering = config('usim.default_registering_role');
        $defaultRole = is_string($defaultRegistering) ? $defaultRegistering : null;

        if ($existing->isSystemRole($defaultRole)) {
            return DetailMutationResult::failed(t('screens.admin.roles_manager.messages.cannot_delete_system'));
        }

        if (! $this->repository->delete($existing->identifier(), $existing->guardName)) {
            return DetailMutationResult::failed(t('screens.admin.roles_manager.messages.not_found'));
        }

        return DetailMutationResult::ok(t('screens.admin.roles_manager.messages.deleted'));
    }

    protected function toListItem(RoleRecord $role): ListItemDTO
    {
        $homeScreen = $role->formattedHomeScreen();

        return ListItemDTO::make(
            id: $role->identifier(),
            label: $role->resolvedDisplayName(),
            subtitle: "{$role->guardName} · #{$role->priority} · {$homeScreen}",
            badge: (string) count($role->permissionIds),
            badgeStyle: $role->guardName === 'device' ? Style::WARNING : Style::INFO,
            editable: false,
            deletable: false,
        );
    }

    protected function toDetailDto(RoleRecord $role): RoleDetailDTO
    {
        return new RoleDetailDTO(
            id: $role->identifier(),
            name: $role->name,
            displayName: $role->resolvedDisplayName(),
            description: $role->resolvedDescription(),
            guardName: $role->guardName,
            homeScreen: $role->formattedHomeScreen(),
            priority: $role->priority,
            permissionIds: $role->permissionIds,
        );
    }

    /**
     * @return array<string, list<string>>
     */
    protected function validateCreate(string $name, string $guard): array
    {
        if ($name === '' || preg_match(self::NAME_PATTERN, $name) !== 1) {
            return ['name' => [t('screens.admin.roles_manager.validation.invalid_name')]];
        }

        if ($this->repository->findByName($name, $guard) !== null) {
            return ['name' => [t('screens.admin.roles_manager.validation.duplicate_name')]];
        }

        return [];
    }

    protected function resolveUpdatedHomeScreen(RoleRecord $existing, string $candidate): string
    {
        $trimmed = trim($candidate);
        if ($trimmed === '' || $trimmed === '-' || $trimmed === $existing->formattedHomeScreen()) {
            return $existing->homeScreen;
        }

        return $trimmed;
    }

    protected function matchesSearch(RoleRecord $role, string $term): bool
    {
        $haystack = mb_strtolower(implode(' ', [
            $role->resolvedDisplayName(),
            $role->name,
            $role->guardName,
            $role->formattedHomeScreen(),
        ]));

        return str_contains($haystack, $term);
    }

    private function resolvePermissionNotifier(): PermissionChangeNotifier
    {
        if ($this->explicitPermissionNotifier !== null) {
            return $this->explicitPermissionNotifier;
        }

        if (app()->bound(PermissionChangeNotifier::class)) {
            $candidate = app(PermissionChangeNotifier::class);
            if ($candidate instanceof PermissionChangeNotifier) {
                return $candidate;
            }
        }

        return new PermissionChangeNotifier;
    }

    protected function assertRoleDto(object $dto): RoleDetailDTO
    {
        if (! ($dto instanceof RoleDetailDTO)) {
            throw new \InvalidArgumentException('Expected instance of '.RoleDetailDTO::class);
        }

        return $dto;
    }
}
