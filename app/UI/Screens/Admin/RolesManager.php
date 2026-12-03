<?php

declare(strict_types=1);

// @usim: feature="admin", type="screen"

namespace App\UI\Screens\Admin;

use App\DTOs\Admin\RoleDetailDTO;
use App\Services\Role\RoleMasterDetailService;
use Idei\Usim\Components\Button;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screens\MasterDetailScreen;

/**
 * Master-Detail Screen for managing roles and their permissions via multi-select ItemList.
 */
class RolesManager extends MasterDetailScreen
{
    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $menuIcon = 'shield-check';

    public static ?int $menuOrder = 30;

    protected NewLabel $lbl_role_description;

    protected NewLabel $lbl_role_home_screen;

    protected NewLabel $lbl_role_guard;

    protected NewLabel $lbl_role_priority;

    protected ItemList $lst_permissions;

    protected Button $btn_cancel;

    protected Button $btn_save;

    protected NewLabel $lbl_status_summary;

    protected string $state_role_display_name = '';

    protected string $state_role_guard = 'web';

    protected RoleMasterDetailService $service;

    public function __construct(
        ?RoleMasterDetailService $service = null,
    ) {
        $this->service = $service ?? app(RoleMasterDetailService::class);
        parent::__construct();
    }

    public static function getMenuLabel(): string
    {
        return t('screens.admin.roles_manager.menu_label');
    }

    protected function detailService(): Detailable
    {
        return $this->service;
    }

    protected function resolveDetailItemTitle(object $dto): string
    {
        if ($dto instanceof RoleDetailDTO && $dto->displayName !== '') {
            return $dto->displayName;
        }

        return parent::resolveDetailItemTitle($dto);
    }

    protected function hydrateDetailFields(object $dto): void
    {
        if (! ($dto instanceof RoleDetailDTO)) {
            return;
        }

        $this->state_role_display_name = $dto->displayName;
        $this->state_role_guard = $dto->guardName;

        $this->lbl_role_description
            ->text($dto->description !== '' ? $dto->description : $this->t('.labels.no_description'))
            ->visible(true);

        $this->lbl_role_home_screen->text(
            $this->t('.labels.home_screen', ['screen' => $dto->homeScreen])
        );

        $this->lbl_role_guard
            ->text($this->t('.labels.guard', ['guard' => $dto->guardName]))
            ->style($dto->guardName === 'device' ? 'warning' : 'secondary');

        $this->lbl_role_priority->text(
            $this->t('.labels.priority', ['priority' => $dto->priority])
        );

        $this->lst_permissions
            ->parameters(['guard_name' => $dto->guardName])
            ->refreshFromService()
            ->select($dto->permissionIds);

        $this->updateStatusSummary($dto->displayName, $dto->guardName, count($dto->permissionIds));
    }

    protected function clearDetailValidationErrors(): void
    {
        $this->lst_permissions->error(null);
    }

    protected function syncMasterDetailVisibility(?object $dto = null): void
    {
        parent::syncMasterDetailVisibility($dto);

        if ($this->state_detail_mode === 'empty') {
            $this->state_role_display_name = '';
            $this->lbl_status_summary->text($this->t('.status.ready'));
        }
    }

    /**
     * Handle live selection updates on the permissions multi-select ItemList.
     *
     * @param  array<string, mixed>  $params
     */
    public function onPermissionsSelected(array $params): void
    {
        $selectedIds = $this->normalizePermissionIds($params['selected'] ?? []);
        $this->lst_permissions->select($selectedIds);

        if ($this->state_role_display_name !== '') {
            $this->updateStatusSummary($this->state_role_display_name, $this->state_role_guard, count($selectedIds));
        }
    }

    /**
     * Persist selected permissions for the active role.
     *
     * @param  array<string, mixed>  $params
     */
    public function onSaveDetail(array $params): void
    {
        if ($this->state_selected_id === null) {
            return;
        }

        $current = $this->service->findDetail($this->state_selected_id);
        if ($current === null) {
            $this->lst_items->refreshFromService();
            $this->enterEmptyDetailState();
            $this->toast($this->t('.messages.not_found'), 'warning');

            return;
        }

        $rawSelected = array_key_exists('lst_permissions', $params)
            ? $params['lst_permissions']
            : $this->lst_permissions->getSelectedIds();

        $permissionIds = $this->normalizePermissionIds($rawSelected);

        $updatedDto = new RoleDetailDTO(
            id: $current->id,
            name: $current->name,
            displayName: $current->displayName,
            description: $current->description,
            guardName: $current->guardName,
            homeScreen: $current->homeScreen,
            priority: $current->priority,
            permissionIds: $permissionIds,
        );

        $this->persistDetailDto($updatedDto);
    }

    protected function updateStatusSummary(string $roleName, string $guardName, int $selectedCount): void
    {
        $this->lbl_status_summary->text(
            $this->t('.status.selected', [
                'role' => $roleName,
                'guard' => $guardName,
                'count' => $selectedCount,
            ])
        );
    }

    /**
     * @return list<int>
     */
    protected function normalizePermissionIds(mixed $rawSelected): array
    {
        if (! is_array($rawSelected)) {
            if (is_numeric($rawSelected) && (int) $rawSelected > 0) {
                return [(int) $rawSelected];
            }

            return [];
        }

        $ids = [];
        foreach ($rawSelected as $item) {
            if (is_numeric($item) && (int) $item > 0) {
                $ids[] = (int) $item;
            }
        }

        return array_values(array_unique($ids));
    }
}
