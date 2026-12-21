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
use Idei\Usim\Enums\DialogType;
use Idei\Usim\Enums\Style;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Modals\ConfirmDialog;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Units\Concerns\InteractsWithUnitsWorkspace;
use Idei\Usim\Services\Units\UnitGovernancePolicy;
use Idei\Usim\Services\Units\UnitInvitationService;
use Idei\Usim\Services\Units\UnitRoleManagementService;
use Idei\Usim\Services\Units\UnitWorkspaceService;
use Idei\Usim\Support\Config\UnitMembershipPolicy;
use Idei\Usim\Support\UsimConfig;

/**
 * Embedded sub-screen for managing members, role assignments, and invitations within a single unit.
 */
class UnitMembersPanel extends Screen
{
    use InteractsWithUnitsWorkspace;

    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $layout = null;

    public static bool $showInMenu = false;

    protected NewLabel $lbl_members_title;

    protected Button $btn_leave_unit;

    protected ItemList $lst_members;

    protected Container $cnt_member_editor;

    protected NewLabel $lbl_editing_member;

    protected Checkbox $chk_member_roles;

    protected Button $btn_save_member_roles;

    protected Button $btn_remove_member;

    protected Container $cnt_invite_card;

    protected NewLabel $lbl_invite_title;

    protected Input $input_user_search;

    protected Button $btn_find_users;

    protected ItemList $lst_found_users;

    protected Checkbox $chk_invite_roles;

    protected Button $btn_send_invite;

    protected Container $cnt_outgoing_box;

    protected ItemList $lst_outgoing_invitations;

    protected Button $btn_revoke_outgoing;

    protected string $state_unit_slug = '';

    protected string $state_selected_member_id = '';

    private readonly UserRepositoryInterface $users;

    private readonly UnitWorkspaceService $workspace;

    private readonly UnitInvitationService $invitations;

    private readonly UnitRoleManagementService $roleManager;

    private readonly UnitGovernancePolicy $policy;

    public function __construct(
        ?UserRepositoryInterface $users = null,
        ?UnitWorkspaceService $workspace = null,
        ?UnitInvitationService $invitations = null,
        ?UnitRoleManagementService $roleManager = null,
        ?UnitGovernancePolicy $policy = null,
    ) {
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->workspace = $workspace ?? app(UnitWorkspaceService::class);
        $this->invitations = $invitations ?? app(UnitInvitationService::class);
        $this->roleManager = $roleManager ?? app(UnitRoleManagementService::class);
        $this->policy = $policy ?? new UnitGovernancePolicy;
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
            $this->state_selected_member_id = '';
        }
        $this->hydratePanel();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onMemberSelected(array $params): void
    {
        $selected = $params['selected'] ?? [];
        $memberId = is_array($selected) && isset($selected[0]) && is_scalar($selected[0])
            ? trim((string) $selected[0])
            : '';

        $this->state_selected_member_id = $memberId;
        $this->hydrateSelectedMemberEditor();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSaveMemberRoles(array $params): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '' || $this->state_selected_member_id === '') {
            return;
        }

        $roles = $this->readRoleSelection($params['chk_member_roles'] ?? []);
        $result = $this->workspace->updateMemberRoles($actor, $this->state_unit_slug, $this->state_selected_member_id, $roles);

        if (! $result->ok) {
            $this->toast($result->message, 'error');

            return;
        }

        $this->hydratePanel();
        $this->broadcastWorkspaceMutation('member_roles_updated', $this->state_unit_slug);
        event(new UsimEvent('unit_changed', ['unit_slug' => $this->state_unit_slug]));
        $this->toast($result->message, 'success');
    }

    public function onRemoveMember(): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '' || $this->state_selected_member_id === '') {
            return;
        }

        $result = $this->workspace->removeMember($actor, $this->state_unit_slug, $this->state_selected_member_id);
        if (! $result->ok) {
            $this->toast($result->message, 'error');

            return;
        }

        $this->state_selected_member_id = '';
        $this->hydratePanel();
        $this->broadcastWorkspaceMutation('member_removed', $this->state_unit_slug);
        $this->toast($result->message, 'success');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onFindUsers(array $params): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '') {
            return;
        }

        $query = $this->readStringInput($params, ['input_user_search', 'query']);
        $existingIds = array_map(
            static fn ($m): int|string => $m->user->identifier(),
            $this->workspace->listUnitMembers($actor, $this->state_unit_slug),
        );

        $matches = $this->users->searchDirectory($query, 10, $existingIds);
        $items = [];
        foreach ($matches as $entry) {
            $items[] = ListItemDTO::make(
                id: $entry->id,
                label: $entry->name,
                subtitle: $entry->displayHandle() ?? '',
                icon: 'user',
            );
        }

        $this->lst_found_users->items($items)->clearSelection();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSendInvite(array $params): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '') {
            return;
        }

        $rawSelected = $params['lst_found_users'] ?? $this->lst_found_users->getSelectedIds();
        $selectedList = is_array($rawSelected) ? $rawSelected : [$rawSelected];
        $targetId = isset($selectedList[0]) && is_scalar($selectedList[0]) ? trim((string) $selectedList[0]) : '';

        if ($targetId === '') {
            $this->toast('Selecciona un usuario de la búsqueda.', 'warning');

            return;
        }

        $roles = $this->readRoleSelection($params['chk_invite_roles'] ?? $this->chk_invite_roles->getSelectedValues());
        $result = $this->workspace->addOrInviteMember($actor, $this->state_unit_slug, $targetId, $roles);

        if (! $result->ok) {
            $this->toast($result->message, 'error');

            return;
        }

        $this->lst_found_users->removeItem($targetId);
        $this->hydratePanel();
        $this->broadcastWorkspaceMutation('member_invited', $this->state_unit_slug);
        $this->toast($result->message, 'success');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRevokeOutgoing(array $params): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null) {
            return;
        }

        $rawSelected = $params['lst_outgoing_invitations'] ?? $this->lst_outgoing_invitations->getSelectedIds();
        $selectedList = is_array($rawSelected) ? $rawSelected : [$rawSelected];
        $invitationId = isset($selectedList[0]) && is_scalar($selectedList[0]) ? trim((string) $selectedList[0]) : '';

        if ($invitationId === '') {
            return;
        }

        $result = $this->invitations->revoke($actor, $invitationId);
        if (! $result->ok) {
            $this->toast($result->message, 'error');

            return;
        }

        $this->hydratePanel();
        $this->broadcastWorkspaceMutation('invitation_revoked', $this->state_unit_slug);
        $this->toast($result->message, 'info');
    }

    public function onRequestLeaveUnit(): void
    {
        ConfirmDialog::open(
            caller: $this,
            type: DialogType::CONFIRM,
            title: 'Abandonar unidad',
            message: '¿Estás seguro de que deseas abandonar esta unidad? Si eres el único administrador y quedan integrantes, se asignará automáticamente como administrador al miembro más antiguo.',
            confirmAction: 'confirm_leave_unit',
        );
    }

    public function onConfirmLeaveUnit(): void
    {
        $this->closeModal();

        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '') {
            return;
        }

        $leavingSlug = $this->state_unit_slug;
        $result = $this->workspace->leaveUnit($actor, $leavingSlug);
        if (! $result->ok) {
            $this->toast($result->message, 'error');

            return;
        }

        $this->broadcastWorkspaceMutation('left_unit', $leavingSlug);
        event(new UsimEvent('unit_workspace_removed', ['unit_slug' => $leavingSlug]));
        event(new UsimEvent('unit_changed', ['user_id' => $actor->identifier()]));
        $this->toast($result->message, 'success');
    }

    private function hydratePanel(): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '') {
            return;
        }

        $summary = $this->workspace->findUnitSummary($actor, $this->state_unit_slug);
        if ($summary === null) {
            return;
        }

        $this->btn_leave_unit->visible(! $summary->isBaseline);

        $members = $this->workspace->listUnitMembers($actor, $this->state_unit_slug);
        $items = [];
        $adminRole = $this->policy->adminRoleName();

        foreach ($members as $member) {
            $handle = $member->user->formattedUsername();
            $isMemberAdmin = $member->hasRole($adminRole) || $member->hasRole('admin');
            $items[] = ListItemDTO::make(
                id: $member->user->identifier(),
                label: $member->user->name,
                subtitle: $handle ?? '',
                badge: implode(', ', $member->roles),
                badgeStyle: $isMemberAdmin ? Style::WARNING : Style::INFO,
                icon: 'user',
            );
        }

        $this->lst_members->items($items);

        $roleOptions = $this->buildRoleOptionsForCurrentUnit();
        $this->chk_member_roles->options($roleOptions);
        $this->chk_invite_roles
            ->options($roleOptions)
            ->selectedValues([$this->policy->defaultMemberRoleName()]);

        $canManageMembers = $summary->isAdmin && ! $summary->isBaseline;
        $this->cnt_invite_card->visible($canManageMembers);

        $isInvitationPolicy = UsimConfig::unitsPolicy()->selfManaged->membershipPolicy === UnitMembershipPolicy::INVITATION;
        $this->btn_send_invite->label($isInvitationPolicy ? 'Enviar invitación' : 'Agregar miembro');

        if ($canManageMembers) {
            $this->hydrateOutgoingInvitations($actor);
        } else {
            $this->cnt_outgoing_box->visible(false);
        }

        $this->hydrateSelectedMemberEditor();
    }

    private function hydrateSelectedMemberEditor(): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '' || $this->state_selected_member_id === '') {
            $this->cnt_member_editor->visible(false);

            return;
        }

        $summary = $this->workspace->findUnitSummary($actor, $this->state_unit_slug);
        if ($summary === null || ! $summary->isAdmin || $summary->isBaseline) {
            $this->cnt_member_editor->visible(false);

            return;
        }

        $target = $this->users->find($this->state_selected_member_id);
        if ($target === null || ! $this->policy->isMember($target, $this->state_unit_slug)) {
            $this->cnt_member_editor->visible(false);

            return;
        }

        $handle = $target->formattedUsername();
        $label = $handle !== null ? "{$target->name} ({$handle})" : $target->name;
        $isSelf = trim((string) $target->identifier()) === trim((string) $actor->identifier());

        $this->lbl_editing_member->text("Gestionar integrante: {$label}");
        $this->chk_member_roles->selectedValues($target->rolesForUnit($this->state_unit_slug));
        $this->btn_remove_member->visible(! $isSelf);
        $this->cnt_member_editor->visible(true);
    }

    private function hydrateOutgoingInvitations(\Idei\Usim\DTOs\Persistence\UserRecord $actor): void
    {
        $outgoing = $this->invitations->listOutgoingForUnit($actor, $this->state_unit_slug);
        if ($outgoing === []) {
            $this->cnt_outgoing_box->visible(false);
            $this->lst_outgoing_invitations->clearItems();

            return;
        }

        $items = [];
        foreach ($outgoing as $inv) {
            $items[] = ListItemDTO::make(
                id: $inv->id,
                label: $inv->inviteeDisplay(),
                subtitle: "Expira: {$inv->expiresAtFormatted}",
                badge: implode(', ', $inv->roles),
                badgeStyle: Style::SECONDARY,
                icon: 'mail',
            );
        }

        $this->lst_outgoing_invitations->items($items);
        $this->cnt_outgoing_box->visible(true);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function buildRoleOptionsForCurrentUnit(): array
    {
        $options = [];
        foreach ($this->roleManager->availableRolesForUnit($this->state_unit_slug) as $role) {
            $suffix = $role->isGlobal() ? '' : ' (propio)';
            $options[] = [
                'value' => $role->name,
                'label' => $role->resolvedDisplayName().$suffix,
            ];
        }

        return $options;
    }
}
