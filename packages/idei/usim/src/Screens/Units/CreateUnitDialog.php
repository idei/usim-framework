<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Units;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Select;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\Enums\Style;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Units\Concerns\InteractsWithUnitsWorkspace;
use Idei\Usim\Services\Units\UnitGovernancePolicy;
use Idei\Usim\Services\Units\UnitWorkspaceService;
use Idei\Usim\Support\Config\UnitMembershipPolicy;
use Idei\Usim\Support\UsimConfig;

/**
 * Focused vendor-first modal Screen for creating a new organizational unit with initial participants and roles.
 */
class CreateUnitDialog extends Screen
{
    use InteractsWithUnitsWorkspace;

    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $layout = null;

    public static bool $showInMenu = false;

    protected NewLabel $lbl_title;

    protected Button $btn_close;

    protected Input $input_name;

    protected Select $sel_icon;

    protected Input $input_description;

    protected Input $input_member_search;

    protected Button $btn_search_users;

    protected ItemList $lst_candidate_users;

    protected Checkbox $chk_initial_roles;

    protected Button $btn_stage_member;

    protected ItemList $lst_staged_members;

    protected NewLabel $lbl_min_hint;

    protected Button $btn_remove_staged;

    protected Button $btn_cancel;

    protected Button $btn_submit_create;

    /** @var array<string, array{label: string, roles: list<string>}> */
    protected array $state_staged_members = [];

    private readonly UserRepositoryInterface $users;

    private readonly RoleRepositoryInterface $roles;

    private readonly UnitWorkspaceService $workspace;

    private readonly UnitGovernancePolicy $policy;

    public function __construct(
        ?UserRepositoryInterface $users = null,
        ?RoleRepositoryInterface $roles = null,
        ?UnitWorkspaceService $workspace = null,
        ?UnitGovernancePolicy $policy = null,
    ) {
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
        $this->workspace = $workspace ?? app(UnitWorkspaceService::class);
        $this->policy = $policy ?? new UnitGovernancePolicy;
        parent::__construct();
    }

    protected function startingUI(): Container
    {
        $selfManaged = UsimConfig::unitsPolicy()->selfManaged;
        $this->sel_icon
            ->options($this->buildUnitIconOptions())
            ->value($selfManaged->defaultIcon);

        $roleOptions = $this->resolveInitialRoleOptions();
        $this->chk_initial_roles
            ->options($roleOptions)
            ->selectedValues([$selfManaged->defaultMemberRole]);

        $this->refreshStagedList();

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->refreshStagedList();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSearchUsers(array $params): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null) {
            return;
        }

        $query = $this->readStringInput($params, ['input_member_search', 'query']);
        $excludeIds = [$actor->identifier(), ...array_keys($this->state_staged_members)];
        $matches = $this->users->searchDirectory($query, 10, $excludeIds);

        $items = [];
        foreach ($matches as $entry) {
            $items[] = ListItemDTO::make(
                id: $entry->id,
                label: $entry->name,
                subtitle: $entry->displayHandle() ?? '',
                icon: 'user',
            );
        }

        $this->lst_candidate_users->items($items)->clearSelection();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onStageMember(array $params): void
    {
        $rawSelected = $params['lst_candidate_users'] ?? $this->lst_candidate_users->getSelectedIds();
        $selectedList = is_array($rawSelected) ? $rawSelected : [$rawSelected];
        $candidateId = isset($selectedList[0]) && (is_int($selectedList[0]) || is_string($selectedList[0]))
            ? trim((string) $selectedList[0])
            : '';

        if ($candidateId === '') {
            $this->toast('Selecciona un usuario de los resultados de búsqueda.', 'warning');

            return;
        }

        $user = $this->users->find($candidateId);
        if ($user === null) {
            return;
        }

        $roles = $this->readRoleSelection($params['chk_initial_roles'] ?? $this->chk_initial_roles->getSelectedValues());
        if ($roles === []) {
            $roles = [$this->policy->defaultMemberRoleName()];
        }

        $handle = $user->formattedUsername();
        $this->state_staged_members[(string) $user->identifier()] = [
            'label' => $handle !== null ? "{$user->name} ({$handle})" : $user->name,
            'roles' => $roles,
        ];

        $this->lst_candidate_users->removeItem($user->identifier());
        $this->refreshStagedList();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRemoveStaged(array $params): void
    {
        $rawSelected = $params['lst_staged_members'] ?? $this->lst_staged_members->getSelectedIds();
        $selectedList = is_array($rawSelected) ? $rawSelected : [$rawSelected];
        $targetId = isset($selectedList[0]) && (is_int($selectedList[0]) || is_string($selectedList[0]))
            ? trim((string) $selectedList[0])
            : '';

        if ($targetId !== '' && isset($this->state_staged_members[$targetId])) {
            unset($this->state_staged_members[$targetId]);
            $this->refreshStagedList();
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSubmitCreate(array $params): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null) {
            return;
        }

        $this->input_name->error(null);
        $this->lst_staged_members->error(null);

        $name = $this->readStringInput($params, ['input_name', 'name']);
        $description = $this->readStringInput($params, ['input_description', 'description']);
        $icon = $this->readStringInput($params, ['sel_icon', 'icon']);

        $selections = [];
        foreach ($this->state_staged_members as $userId => $meta) {
            $selections[] = [
                'user_id' => $userId,
                'roles' => $meta['roles'],
            ];
        }

        $result = $this->workspace->createUnit(
            creator: $actor,
            name: $name,
            description: $description !== '' ? $description : null,
            icon: $icon !== '' ? $icon : null,
            initialSelections: $selections,
        );

        if (! $result->ok || $result->unit === null) {
            if (isset($result->errors['name'][0])) {
                $this->input_name->error($result->errors['name'][0]);
            }
            if (isset($result->errors['members'][0])) {
                $this->lst_staged_members->error($result->errors['members'][0]);
            }
            $this->toast($result->message, 'error');

            return;
        }

        $this->broadcastWorkspaceMutation('unit_created', $result->unit->slug);
        event(new UsimEvent('unit_workspace_created', [
            'unit_slug' => $result->unit->slug,
        ]));

        $this->toast($result->message, 'success');
        $this->closeModal();
    }

    public function onCloseDialog(): void
    {
        $this->closeModal();
    }

    private function refreshStagedList(): void
    {
        $items = [];
        foreach ($this->state_staged_members as $userId => $meta) {
            $items[] = ListItemDTO::make(
                id: $userId,
                label: $meta['label'],
                badge: implode(', ', $meta['roles']),
                badgeStyle: Style::INFO,
                icon: 'user',
            );
        }

        $this->lst_staged_members->items($items);

        $selfManaged = UsimConfig::unitsPolicy()->selfManaged;
        $needed = max(0, $selfManaged->minMembers - 1);
        $modeLabel = $selfManaged->membershipPolicy === UnitMembershipPolicy::INVITATION
            ? 'recibirán invitación'
            : 'ingresarán directamente';

        $this->lbl_min_hint->text("Mínimo requerido: {$needed} usuario(s) adicional(es) ({$modeLabel}).");
        $this->btn_remove_staged->visible($items !== []);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function resolveInitialRoleOptions(): array
    {
        $allowDelegation = UsimConfig::unitsPolicy()->selfManaged->allowAdminDelegation;
        $adminRole = $this->policy->adminRoleName();
        $options = [];

        foreach ($this->roles->all('web') as $role) {
            if ($this->policy->isReservedSystemRole($role->name)) {
                continue;
            }
            if (! $allowDelegation && ($role->name === $adminRole || $role->name === 'admin')) {
                continue;
            }
            $options[] = [
                'value' => $role->name,
                'label' => $role->resolvedDisplayName(),
            ];
        }

        if ($options !== []) {
            return $options;
        }

        return [
            ['value' => $this->policy->defaultMemberRoleName(), 'label' => ucfirst($this->policy->defaultMemberRoleName())],
        ];
    }
}
