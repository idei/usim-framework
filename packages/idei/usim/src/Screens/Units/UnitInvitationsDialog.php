<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Units;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\Enums\Style;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Units\Concerns\InteractsWithUnitsWorkspace;
use Idei\Usim\Services\Units\UnitInvitationService;

/**
 * Vendor-first modal Screen presenting incoming unit invitations with one-click Accept / Reject actions.
 */
class UnitInvitationsDialog extends Screen
{
    use InteractsWithUnitsWorkspace;

    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $layout = null;

    public static bool $showInMenu = false;

    protected NewLabel $lbl_title;

    protected Button $btn_close;

    protected ItemList $lst_incoming_invitations;

    protected NewLabel $lbl_selected_summary;

    protected Button $btn_reject_invitation;

    protected Button $btn_accept_invitation;

    protected Button $btn_done;

    protected string $state_selected_invitation_id = '';

    private readonly UserRepositoryInterface $users;

    private readonly UnitInvitationService $invitations;

    public function __construct(
        ?UserRepositoryInterface $users = null,
        ?UnitInvitationService $invitations = null,
    ) {
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->invitations = $invitations ?? app(UnitInvitationService::class);
        parent::__construct();
    }

    protected function startingUI(): Container
    {
        $this->refreshInvitationsList();

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->refreshInvitationsList();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onInvitationSelected(array $params): void
    {
        $selected = $params['selected'] ?? [];
        $first = is_array($selected) && isset($selected[0]) && is_scalar($selected[0])
            ? trim((string) $selected[0])
            : '';

        $this->state_selected_invitation_id = $first;
        $this->lst_incoming_invitations->select($first !== '' ? [$first] : []);
        $this->syncActionButtons();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onAcceptInvitation(array $params): void
    {
        $invitationId = $this->resolveTargetInvitationId($params);
        $actor = $this->resolveCurrentUserRecord($this->users);

        if ($invitationId === '' || $actor === null) {
            return;
        }

        $result = $this->invitations->accept($actor, $invitationId);
        if (! $result->ok) {
            $this->toast($result->message, 'error');
            $this->refreshInvitationsList();

            return;
        }

        $unitSlug = $result->unit?->slug;
        $this->state_selected_invitation_id = '';
        $this->refreshInvitationsList();

        $this->broadcastWorkspaceMutation('invitation_accepted', $unitSlug);
        event(new UsimEvent('unit_changed', [
            'unit_slug' => $unitSlug,
            'user_id' => $actor->identifier(),
        ]));

        $this->toast($result->message, 'success');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRejectInvitation(array $params): void
    {
        $invitationId = $this->resolveTargetInvitationId($params);
        $actor = $this->resolveCurrentUserRecord($this->users);

        if ($invitationId === '' || $actor === null) {
            return;
        }

        $result = $this->invitations->reject($actor, $invitationId);
        if (! $result->ok) {
            $this->toast($result->message, 'error');
            $this->refreshInvitationsList();

            return;
        }

        $this->state_selected_invitation_id = '';
        $this->refreshInvitationsList();
        $this->broadcastWorkspaceMutation('invitation_rejected', $result->invitation?->unitSlug);
        $this->toast($result->message, 'info');
    }

    public function onCloseDialog(): void
    {
        $this->closeModal();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function resolveTargetInvitationId(array $params): string
    {
        if (isset($params['invitation_id']) && is_scalar($params['invitation_id'])) {
            return trim((string) $params['invitation_id']);
        }

        $rawList = $params['lst_incoming_invitations'] ?? null;
        if (is_array($rawList) && isset($rawList[0]) && is_scalar($rawList[0])) {
            return trim((string) $rawList[0]);
        }

        if ($this->state_selected_invitation_id !== '') {
            return $this->state_selected_invitation_id;
        }

        $selectedIds = $this->lst_incoming_invitations->getSelectedIds();

        return isset($selectedIds[0]) ? trim((string) $selectedIds[0]) : '';
    }

    private function refreshInvitationsList(): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null) {
            $this->lst_incoming_invitations->clearItems();
            $this->syncActionButtons();

            return;
        }

        $incoming = $this->invitations->listIncomingForUser($actor->identifier());
        $items = [];

        foreach ($incoming as $inv) {
            $items[] = ListItemDTO::make(
                id: $inv->id,
                label: $inv->unitName,
                subtitle: "Invita: {$inv->inviterDisplay()} · Expira: {$inv->expiresAtFormatted}",
                badge: implode(', ', $inv->roles),
                badgeStyle: Style::INFO,
                icon: $inv->unitIcon,
            );
        }

        $this->lst_incoming_invitations->items($items);

        if ($this->state_selected_invitation_id === '' && isset($incoming[0])) {
            $this->state_selected_invitation_id = (string) $incoming[0]->id;
        }

        if ($this->state_selected_invitation_id !== '') {
            $this->lst_incoming_invitations->select([$this->state_selected_invitation_id]);
        }

        $this->syncActionButtons();
    }

    private function syncActionButtons(): void
    {
        $hasSelection = $this->state_selected_invitation_id !== ''
            && $this->lst_incoming_invitations->findItem($this->state_selected_invitation_id) !== null;

        $this->btn_accept_invitation->enabled($hasSelection);
        $this->btn_reject_invitation->enabled($hasSelection);
        $this->lbl_selected_summary->text(
            $hasSelection
                ? 'Selecciona Aceptar para incorporarte con los roles indicados o Rechazar para descartarla.'
                : ''
        );
    }
}
