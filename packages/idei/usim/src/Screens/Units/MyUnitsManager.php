<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Units;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Timer;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\Units\UnitWorkspaceSummaryDTO;
use Idei\Usim\Enums\Style;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Units\Concerns\InteractsWithUnitsWorkspace;
use Idei\Usim\Services\Units\UnitInvitationService;
use Idei\Usim\Services\Units\UnitWorkspaceService;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Support\Facades\Auth;

/**
 * Vendor-first Master-Detail workspace Screen for user-created organizational units,
 * unit-scoped RBAC roles, and membership invitations.
 */
class MyUnitsManager extends Screen
{
    use InteractsWithUnitsWorkspace;

    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $layout = 'workbench';

    public static ?string $menuIcon = 'users';

    public static ?int $menuOrder = 15;

    protected Timer $tmr_auto_refresh;

    protected Container $cnt_empty_state;

    protected NewLabel $lbl_empty_title;

    protected NewLabel $lbl_empty_description;

    protected Button $btn_empty_create;

    protected Container $cnt_panel_host;

    protected NewLabel $lbl_detail_heading;

    protected Button $btn_tab_members;

    protected Button $btn_tab_roles;

    protected Button $btn_tab_settings;

    protected Button $btn_activate_context;

    protected NewLabel $lbl_master_title;

    protected Button $btn_invitations;

    protected Button $btn_new_unit;

    protected ItemList $lst_my_units;

    protected NewLabel $lbl_status_summary;

    protected string $state_selected_unit_slug = '';

    protected string $state_active_tab = 'members';

    private readonly UserRepositoryInterface $users;

    private readonly UnitRepositoryInterface $units;

    private readonly UnitWorkspaceService $workspace;

    private readonly UnitInvitationService $invitations;

    public function __construct(
        ?UserRepositoryInterface $users = null,
        ?UnitRepositoryInterface $units = null,
        ?UnitWorkspaceService $workspace = null,
        ?UnitInvitationService $invitations = null,
    ) {
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->workspace = $workspace ?? app(UnitWorkspaceService::class);
        $this->invitations = $invitations ?? app(UnitInvitationService::class);
        parent::__construct();
    }

    public static function shouldShowInMenu(): bool
    {
        return Auth::check() && UsimConfig::unitsPolicy()->selfManaged->enabled;
    }

    public static function getMenuLabel(): string
    {
        return t('screens.units.my_units_manager.menu_label');
    }

    protected function startingUI(): Container
    {
        $requestedUnit = $this->query('unit');
        if (is_string($requestedUnit) && trim($requestedUnit) !== '') {
            $this->state_selected_unit_slug = trim($requestedUnit);
        }

        $this->refreshWorkspace(remountPanel: true);

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->refreshWorkspace(remountPanel: false);
    }

    public function onOpenCreateUnit(): void
    {
        $this->openModal(CreateUnitDialog::class);
    }

    public function onOpenInvitations(): void
    {
        $this->openModal(UnitInvitationsDialog::class);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onUnitSelected(array $params): void
    {
        $selected = $params['selected'] ?? [];
        $slug = is_array($selected) && isset($selected[0]) && is_scalar($selected[0])
            ? trim((string) $selected[0])
            : '';

        if ($slug === $this->state_selected_unit_slug) {
            return;
        }

        $this->state_selected_unit_slug = $slug;
        $this->state_active_tab = 'members';
        $this->refreshWorkspace(remountPanel: true);
    }

    public function onSelectTabMembers(): void
    {
        $this->switchTab('members');
    }

    public function onSelectTabRoles(): void
    {
        $this->switchTab('roles');
    }

    public function onSelectTabSettings(): void
    {
        $this->switchTab('settings');
    }

    public function onActivateUnitContext(): void
    {
        if ($this->state_selected_unit_slug === '') {
            return;
        }

        $unit = $this->units->findBySlug($this->state_selected_unit_slug);
        if ($unit === null) {
            return;
        }

        UIStateManager::setActiveUnit($unit->slug);
        if (function_exists('setPermissionsTeamId')) {
            setPermissionsTeamId($unit->id ?? $unit->slug);
        }

        event(new UsimEvent('unit_changed', [
            'unit_id' => $unit->id,
            'unit_slug' => $unit->slug,
            'user_id' => Auth::id(),
        ]));

        $this->refreshWorkspace(remountPanel: false);
        $this->toast("Ahora estás trabajando en {$unit->resolvedDisplayName()}.", 'success');
    }

    public function onRefresh(): void
    {
        $this->refreshWorkspace(remountPanel: true);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onUnitWorkspaceCreated(array $params): void
    {
        $slug = is_string($params['unit_slug'] ?? null) ? trim($params['unit_slug']) : '';
        if ($slug !== '') {
            $this->state_selected_unit_slug = $slug;
            $this->state_active_tab = 'members';
        }
        $this->refreshWorkspace(remountPanel: true);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onUnitWorkspaceRemoved(array $params): void
    {
        $removedSlug = is_string($params['unit_slug'] ?? null) ? trim($params['unit_slug']) : '';
        if ($removedSlug !== '' && $removedSlug === $this->state_selected_unit_slug) {
            $this->state_selected_unit_slug = '';
            $this->state_active_tab = 'members';
        }
        $this->refreshWorkspace(remountPanel: true);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onUnitsWorkspaceUpdated(array $params = []): void
    {
        $this->refreshWorkspace(remountPanel: false);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onUnitChanged(array $params = []): void
    {
        $this->refreshWorkspace(remountPanel: false);
    }

    private function switchTab(string $tab): void
    {
        if ($this->state_active_tab === $tab || $this->state_selected_unit_slug === '') {
            return;
        }

        $this->state_active_tab = $tab;
        $this->refreshWorkspace(remountPanel: true);
    }

    private function refreshWorkspace(bool $remountPanel): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null) {
            return;
        }

        $pendingCount = $this->invitations->countIncomingForUser($actor->identifier());
        $invLabel = $pendingCount > 0
            ? $this->t('.master.invitations_count', ['count' => $pendingCount])
            : $this->t('.master.invitations');
        $this->btn_invitations
            ->label($invLabel)
            ->style($pendingCount > 0 ? 'warning' : 'secondary');

        $summaries = $this->workspace->listUserUnits($actor);
        $items = [];
        $selectedSummary = null;

        foreach ($summaries as $summary) {
            $items[] = $this->toMasterListItem($summary);
            if ($summary->slug === $this->state_selected_unit_slug) {
                $selectedSummary = $summary;
            }
        }

        $this->lst_my_units->items($items);

        if ($selectedSummary === null) {
            $this->state_selected_unit_slug = '';
            $this->lst_my_units->clearSelection();
            $this->applyEmptyState();

            return;
        }

        $this->lst_my_units->select([$selectedSummary->slug]);
        $this->applySelectedState($selectedSummary, $remountPanel);
    }

    private function toMasterListItem(UnitWorkspaceSummaryDTO $summary): ListItemDTO
    {
        if ($summary->isBaseline) {
            $badge = $this->t('.badges.baseline');
            $style = Style::SECONDARY;
        } elseif ($summary->isPendingActivation()) {
            $badge = $this->t('.badges.pending', [
                'count' => $summary->activeMemberCount,
                'min' => $summary->minMembers,
            ]);
            $style = Style::WARNING;
        } else {
            $badge = $this->t('.badges.active', ['count' => $summary->activeMemberCount]);
            $style = Style::SUCCESS;
        }

        return ListItemDTO::make(
            id: $summary->slug,
            label: $summary->name,
            subtitle: implode(', ', $summary->userRoles),
            badge: $badge,
            badgeStyle: $style,
            icon: $summary->icon,
        );
    }

    private function applyEmptyState(): void
    {
        $this->cnt_empty_state->visible(true);
        $this->cnt_panel_host->visible(false);
        $this->lbl_detail_heading->text($this->t('.title'));
        $this->btn_tab_members->visible(false);
        $this->btn_tab_roles->visible(false);
        $this->btn_tab_settings->visible(false);
        $this->btn_activate_context->visible(false);
        $this->lbl_status_summary->text($this->t('.status.ready'));
    }

    private function applySelectedState(UnitWorkspaceSummaryDTO $summary, bool $remountPanel): void
    {
        $this->cnt_empty_state->visible(false);
        $this->cnt_panel_host->visible(true);
        $this->lbl_detail_heading->text($summary->name);

        $canManageUnit = $summary->isAdmin && ! $summary->isBaseline;
        $allowCustomRoles = $canManageUnit && UsimConfig::unitsPolicy()->selfManaged->allowCustomRoles;

        if (($this->state_active_tab === 'roles' && ! $allowCustomRoles)
            || ($this->state_active_tab === 'settings' && ! $canManageUnit)
        ) {
            $this->state_active_tab = 'members';
            $remountPanel = true;
        }

        $this->btn_tab_members
            ->visible(true)
            ->style($this->state_active_tab === 'members' ? 'primary' : 'secondary');
        $this->btn_tab_roles
            ->visible($allowCustomRoles)
            ->style($this->state_active_tab === 'roles' ? 'primary' : 'secondary');
        $this->btn_tab_settings
            ->visible($canManageUnit)
            ->style($this->state_active_tab === 'settings' ? 'primary' : 'secondary');

        $isActiveContext = UIStateManager::getActiveUnit() === $summary->slug;
        $this->btn_activate_context
            ->visible(! $summary->isPendingActivation())
            ->enabled(! $isActiveContext)
            ->label($isActiveContext ? $this->t('.actions.active_context') : $this->t('.actions.activate_context'));

        $this->lbl_status_summary->text($this->t('.status.selected', [
            'unit' => $summary->name,
            'members' => $summary->activeMemberCount,
        ]));

        if ($remountPanel || $this->cnt_panel_host->getChildren() === []) {
            $panelClass = match ($this->state_active_tab) {
                'roles' => UnitRolesPanel::class,
                'settings' => UnitSettingsPanel::class,
                default => UnitMembersPanel::class,
            };
            $this->cnt_panel_host->embed($panelClass, ['unit_slug' => $summary->slug]);
        }
    }
}
