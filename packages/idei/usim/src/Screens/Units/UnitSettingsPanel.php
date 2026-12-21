<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Units;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Select;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Enums\DialogType;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Modals\ConfirmDialog;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Units\Concerns\InteractsWithUnitsWorkspace;
use Idei\Usim\Services\Units\UnitWorkspaceService;

/**
 * Embedded sub-screen for editing unit metadata (name, description, icon) and deleting the unit.
 */
class UnitSettingsPanel extends Screen
{
    use InteractsWithUnitsWorkspace;

    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $layout = null;

    public static bool $showInMenu = false;

    protected NewLabel $lbl_settings_heading;

    protected Input $input_unit_name;

    protected Select $sel_unit_icon;

    protected Input $input_unit_description;

    protected Button $btn_delete_unit;

    protected Button $btn_save_settings;

    protected string $state_unit_slug = '';

    private readonly UserRepositoryInterface $users;

    private readonly UnitWorkspaceService $workspace;

    public function __construct(
        ?UserRepositoryInterface $users = null,
        ?UnitWorkspaceService $workspace = null,
    ) {
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->workspace = $workspace ?? app(UnitWorkspaceService::class);
        parent::__construct();
    }

    protected function startingUI(string $unit_slug = ''): Container
    {
        if (trim($unit_slug) !== '') {
            $this->state_unit_slug = trim($unit_slug);
        }
        $this->sel_unit_icon->options($this->buildUnitIconOptions());
        $this->hydrateFields();

        return $this->layoutContainer();
    }

    protected function postLoadUI(string $unit_slug = ''): void
    {
        if (trim($unit_slug) !== '' && trim($unit_slug) !== $this->state_unit_slug) {
            $this->state_unit_slug = trim($unit_slug);
        }
        $this->sel_unit_icon->options($this->buildUnitIconOptions());
        $this->hydrateFields();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSaveSettings(array $params): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '') {
            return;
        }

        $this->input_unit_name->error(null);

        $name = $this->readStringInput($params, ['input_unit_name', 'name']);
        $description = $this->readStringInput($params, ['input_unit_description', 'description']);
        $icon = $this->readStringInput($params, ['sel_unit_icon', 'icon']);

        $result = $this->workspace->updateMetadata(
            actor: $actor,
            unitSlug: $this->state_unit_slug,
            name: $name,
            description: $description !== '' ? $description : null,
            icon: $icon !== '' ? $icon : null,
        );

        if (! $result->ok) {
            if (isset($result->errors['name'][0])) {
                $this->input_unit_name->error($result->errors['name'][0]);
            }
            $this->toast($result->message, 'error');

            return;
        }

        $this->hydrateFields();
        $this->broadcastWorkspaceMutation('unit_updated', $this->state_unit_slug);
        event(new UsimEvent('unit_changed', ['unit_slug' => $this->state_unit_slug]));
        $this->toast($result->message, 'success');
    }

    public function onRequestDeleteUnit(): void
    {
        ConfirmDialog::open(
            caller: $this,
            type: DialogType::CONFIRM,
            title: 'Eliminar unidad',
            message: '¿Estás seguro de que deseas eliminar permanentemente esta unidad, sus invitaciones pendientes y sus roles personalizados?',
            confirmAction: 'confirm_delete_unit',
        );
    }

    public function onConfirmDeleteUnit(): void
    {
        $this->closeModal();

        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '') {
            return;
        }

        $deletedSlug = $this->state_unit_slug;
        $result = $this->workspace->deleteUnit($actor, $deletedSlug);
        if (! $result->ok) {
            $this->toast($result->message, 'error');

            return;
        }

        $this->broadcastWorkspaceMutation('unit_deleted', $deletedSlug);
        event(new UsimEvent('unit_workspace_removed', ['unit_slug' => $deletedSlug]));
        event(new UsimEvent('unit_changed', ['user_id' => $actor->identifier()]));
        $this->toast($result->message, 'success');
    }

    private function hydrateFields(): void
    {
        $actor = $this->resolveCurrentUserRecord($this->users);
        if ($actor === null || $this->state_unit_slug === '') {
            return;
        }

        $summary = $this->workspace->findUnitSummary($actor, $this->state_unit_slug);
        if ($summary === null) {
            return;
        }

        $this->input_unit_name->value($summary->name)->error(null);
        $this->input_unit_description->value($summary->description);
        $this->sel_unit_icon->value($summary->icon);
    }
}
