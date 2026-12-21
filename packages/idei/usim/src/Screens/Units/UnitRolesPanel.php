<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Units;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\Enums\Style;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Units\Concerns\InteractsWithUnitsWorkspace;
use Idei\Usim\Services\Units\UnitRoleManagementService;

/**
 * Embedded sub-screen allowing unit administrators to define unit-scoped custom roles and permissions.
 */
class UnitRolesPanel extends Screen
{
    use InteractsWithUnitsWorkspace;

    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $layout = null;

    public static bool $showInMenu = false;

    protected NewLabel $lbl_roles_heading;

    protected Button $btn_new_role;

    protected ItemList $lst_unit_roles;

    protected NewLabel $lbl_form_title;

    protected Input $input_role_name;

    protected Checkbox $chk_role_permissions;

    protected NewLabel $lbl_permissions_notice;

    protected Button $btn_delete_role;

    protected Button $btn_save_role;

    protected string $state_unit_slug = '';

    protected string $state_selected_role_name = '';

    private readonly UserRepositoryInterface $users;

    private readonly UnitRoleManagementService $roleManager;

    public function __construct(
        ?UserRepositoryInterface $users = null,
        ?UnitRoleManagementService $roleManager = null,
    ) {
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->roleManager = $roleManager ?? app(UnitRoleManagementService::class);
        parent::__construct();
    }

    protected function startingUI(string $unit_slug = ''): Container
    {
        if (trim($unit_slug) !== '') {
            $this->state_unit_slug = trim($unit_slug);
        }
        $this->hydratePanel();

        return $this->layoutContainer();
    }

    protected function postLoadUI(string $unit_slug = ''): void
    {
        if (trim($unit_slug) !== '' && trim($unit_slug) !== $this->state_unit_slug) {
            $this->state_unit_slug = trim($unit_slug);
            $this->state_selected_role_name = '';
        }
        $this->hydratePanel();
    }

    public function onStartNewRole(): void
    {
        $this->state_selected_role_name = '';
        $this->lst_unit_roles->clearSelection();
        $this->input_role_name->value('')->readonly(false)->error(null);
        $this->chk_role_permissions->selectedValues([]);
        $this->btn_delete_role->visible(false);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRoleSelected(array $params): void
    {
        $selected = $params['selected'] ?? [];
        $roleName = is_array($selected) && isset($selected[0]) && is_scalar($selected[0])
            ? trim((string) $selected[0])
            : '';

        $this->state_selected_role_name = $roleName;
        $this->hydrateSelectedRole();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSaveRole(array $params): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '') {
            return;
        }

        $this->input_role_name->error(null);
        $roleName = $this->state_selected_role_name !== ''
            ? $this->state_selected_role_name
            : $this->readStringInput($params, ['input_role_name', 'role_name']);

        $permissions = $this->readRoleSelection($params['chk_role_permissions'] ?? []);
        $result = $this->roleManager->saveCustomRole($actor, $this->state_unit_slug, $roleName, $permissions);

        if (! $result->ok) {
            if (isset($result->errors['role_name'][0])) {
                $this->input_role_name->error($result->errors['role_name'][0]);
            }
            $this->toast($result->message, 'error');

            return;
        }

        $this->state_selected_role_name = trim($roleName);
        $this->hydratePanel();
        $this->broadcastWorkspaceMutation('unit_role_saved', $this->state_unit_slug);
        $this->toast($result->message, 'success');
    }

    public function onDeleteRole(): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '' || $this->state_selected_role_name === '') {
            return;
        }

        $result = $this->roleManager->deleteCustomRole($actor, $this->state_unit_slug, $this->state_selected_role_name);
        if (! $result->ok) {
            $this->toast($result->message, 'error');

            return;
        }

        $this->state_selected_role_name = '';
        $this->onStartNewRole();
        $this->hydratePanel();
        $this->broadcastWorkspaceMutation('unit_role_deleted', $this->state_unit_slug);
        $this->toast($result->message, 'success');
    }

    private function hydratePanel(): void
    {
        if ($this->state_unit_slug === '') {
            return;
        }

        $customRoles = $this->roleManager->customRolesForUnit($this->state_unit_slug);
        $items = [];
        foreach ($customRoles as $role) {
            $items[] = ListItemDTO::make(
                id: $role->name,
                label: $role->name,
                subtitle: implode(', ', $role->permissionNames),
                badge: (string) count($role->permissionNames),
                badgeStyle: Style::INFO,
                icon: 'shield',
            );
        }

        $this->lst_unit_roles->items($items);

        $permOptions = [];
        foreach ($this->roleManager->assignablePermissions() as $perm) {
            $label = $perm->resolvedLabel();
            $permOptions[] = [
                'value' => $perm->name,
                'label' => $label !== $perm->name ? "{$label} ({$perm->name})" : $perm->name,
            ];
        }

        $this->chk_role_permissions->options($permOptions);
        $this->lbl_permissions_notice->text(
            $permOptions === []
                ? 'No hay permisos delegables configurados en assignable_permissions. Los roles creados servirán como etiquetas de circuito de la unidad.'
                : 'Solo se listan los permisos autorizados por assignable_permissions.'
        );

        $this->hydrateSelectedRole();
    }

    private function hydrateSelectedRole(): void
    {
        if ($this->state_selected_role_name === '') {
            $this->btn_delete_role->visible(false);

            return;
        }

        foreach ($this->roleManager->customRolesForUnit($this->state_unit_slug) as $role) {
            if ($role->name === $this->state_selected_role_name) {
                $this->lst_unit_roles->select([$role->name]);
                $this->input_role_name->value($role->name)->readonly(true)->error(null);
                $this->chk_role_permissions->selectedValues($role->permissionNames);
                $this->btn_delete_role->visible(true);

                return;
            }
        }

        $this->state_selected_role_name = '';
        $this->btn_delete_role->visible(false);
    }
}
