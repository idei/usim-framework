<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Admin;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Image;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Textarea;
use Idei\Usim\Components\Timer;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\UserInvitationServiceInterface;
use Idei\Usim\DTOs\Admin\UserDetailDTO;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screens\MasterDetailScreen;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Idei\Usim\Support\UsimConfig;
use Idei\Usim\ValueObjects\Size;
use Illuminate\Support\Facades\Auth;

/**
 * Built-in package Master-Detail Screen for ORM-agnostic user administration
 * and invitation-code onboarding.
 */
class UsersManager extends MasterDetailScreen
{
    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $menuIcon = 'users';

    public static ?int $menuOrder = 10;

    protected NewLabel $lbl_lobby_banner;

    protected Textarea $txt_other_units;

    protected Textarea $txt_pending_invitations;

    protected Container $cnt_identity_row;

    protected Container $cnt_extended_profile;

    protected Container $cnt_profile_image;

    protected Image $img_profile_image;

    protected Input $input_name;

    protected Input $input_email;

    protected Input $input_username;

    protected Input $input_invitation_label;

    protected Container $cnt_invitation_result;

    protected Input $input_invitation_code;

    protected Button $btn_revoke_invitation;

    protected NewLabel $lbl_invitation_hint;

    protected Checkbox $chk_roles;

    protected Button $btn_new;

    protected Button $btn_refresh;

    protected Timer $tmr_auto_refresh;

    protected Button $btn_empty_create;

    protected Button $btn_cancel;

    protected Button $btn_save;

    protected Button $btn_delete;

    protected NewLabel $lbl_status_summary;

    protected int|string|null $state_active_unit_id = null;

    protected bool $state_editing_lobby_user = false;

    protected string $state_last_invitation_code = '';

    protected bool $state_selected_is_root = false;

    protected UserMasterDetailService $service;

    protected UserInvitationServiceInterface $invitationService;

    public function __construct(
        ?UserMasterDetailService $service = null,
        ?UserInvitationServiceInterface $invitationService = null,
    ) {
        $this->service = $service ?? app(UserMasterDetailService::class);
        $this->invitationService = $invitationService ?? app(UserInvitationServiceInterface::class);
        parent::__construct();
    }

    public static function getMenuLabel(): string
    {
        return t('screens.admin.users_manager.menu_label');
    }

    protected function detailService(): Detailable
    {
        return $this->service;
    }

    protected function crudMutationTopic(): string
    {
        return UserMasterDetailService::TOPIC;
    }

    protected function initializeDetailRelations(): void
    {
        $this->chk_roles->options($this->service->getRoleOptions());
    }

    protected function hydrateDetailFields(object $dto): void
    {
        if (! ($dto instanceof UserDetailDTO)) {
            return;
        }

        $this->state_active_unit_id = $dto->activeUnitId;
        $this->state_editing_lobby_user = $dto->isInLobby;
        $this->state_last_invitation_code = '';
        $this->state_selected_is_root = $dto->isRoot || in_array('root', $dto->roles, true);

        $usernameConfig = UsimConfig::identity()->username;
        $this->cnt_identity_row
            ->visible(true)
            ->gridTemplateColumns($usernameConfig->enabled ? '1fr 1fr 1fr auto' : '1fr 1fr auto');
        $this->cnt_profile_image->visible(true);
        $this->img_profile_image->src($dto->profileImage ?? '')->alt($dto->name);

        $this->input_name->visible(true)->readonly(true)->required(false)->value($dto->name);
        $this->input_email->visible(true)->readonly(true)->value($dto->email);

        $this->input_username
            ->visible($usernameConfig->enabled)
            ->readonly(true)
            ->required(false)
            ->label($this->resolveUsernameLabel())
            ->placeholder('@username')
            ->value($dto->username ?? '');

        $this->input_invitation_label->visible(false)->value('');
        $this->cnt_invitation_result->visible(false);
        $this->txt_pending_invitations->visible(false)->value('');

        $rolesUnitName = $dto->hasOperationalUnits ? $dto->activeUnitName : null;
        $this->chk_roles
            ->options($this->service->getRoleOptions())
            ->label($this->resolveRolesLabel($rolesUnitName))
            ->selectedValues($dto->roles);

        $this->lbl_lobby_banner->visible($dto->isInLobby);

        $unitsEnabled = UsimConfig::unitsPolicy()->enabled;
        $otherMemberships = $unitsEnabled
            ? $this->service->formatOtherMemberships($dto->unitsWithRoles, $dto->activeUnitSlug)
            : [];
        $this->txt_other_units
            ->visible($unitsEnabled)
            ->value($otherMemberships !== [] ? implode("\n", $otherMemberships) : '');

        $this->btn_save->label($this->resolveSaveButtonLabel($dto));
        if (isset($this->cnt_extended_profile)) {
            $this->renderExtendedProfileFields($dto->profile);
        }
        $this->afterHydrateDetail($dto);
        $this->state_detail_fingerprint = $this->computeDetailFingerprint($dto);
        $this->updateStatusSummary($dto);
    }

    protected function resetDetailFields(): void
    {
        $this->state_active_unit_id = null;
        $this->state_editing_lobby_user = false;
        $this->state_last_invitation_code = '';
        $this->state_selected_is_root = false;

        $this->cnt_identity_row->visible(false);
        $this->cnt_profile_image->visible(false);
        if (isset($this->cnt_extended_profile)) {
            $hasDeclarativeChild = false;
            foreach ($this->cnt_extended_profile->getChildren() as $child) {
                $childName = $child->getName();
                if ($childName === null || ! str_starts_with($childName, 'input_ext_')) {
                    $hasDeclarativeChild = true;
                    break;
                }
            }
            if (! $hasDeclarativeChild) {
                $this->cnt_extended_profile->clear();
            }
            $this->cnt_extended_profile->visible(false);
        }

        $this->input_name->visible(false)->required(false)->value('');
        $this->input_email->visible(false)->value('');
        $this->input_username->visible(false)->required(false)->value('');

        $this->input_invitation_label->visible(true)->value('');
        $this->cnt_invitation_result->visible(false);
        $this->input_invitation_code->value('');
        $this->lbl_invitation_hint->text('');

        $this->chk_roles
            ->label($this->resolveRolesLabel($this->service->resolveActiveUnitLabel()))
            ->options($this->service->getRoleOptions())
            ->selectedValues($this->service->defaultCreateRoles());

        $this->lbl_lobby_banner->visible(false);
        $this->txt_other_units->visible(false)->value('');

        $this->refreshPendingInvitationsSummary();

        $this->btn_save->label($this->t('.actions.generate_invitation'));
        $this->afterResetDetail();
        $this->updateStatusSummary(null);
    }

    protected function clearDetailValidationErrors(): void
    {
        $this->input_name->error(null);
        $this->input_email->error(null);
        $this->input_username->error(null);
        $this->input_invitation_label->error(null);
        $this->chk_roles->errorMessage(null);
    }

    protected function syncMasterDetailVisibility(?object $dto = null): void
    {
        parent::syncMasterDetailVisibility($dto);

        $invitationsEnabled = UsimConfig::invitationsEnabled();
        $this->btn_new->visible($invitationsEnabled);
        $this->btn_empty_create->visible($invitationsEnabled);

        if ($this->state_detail_mode === 'editing' && $this->state_selected_id !== null) {
            $authId = Auth::id();
            $isSelf = $authId !== null && (string) $authId === (string) $this->state_selected_id;
            $isRootTarget = $dto instanceof UserDetailDTO
                ? ($dto->isRoot || in_array('root', $dto->roles, true))
                : $this->state_selected_is_root;
            $this->btn_delete->visible(! $isSelf && ! $isRootTarget);
            $this->btn_save->visible(! $isRootTarget);
        }

        if ($this->state_detail_mode === 'empty') {
            $this->state_selected_is_root = false;
            $this->lbl_lobby_banner->visible(false);
            if (isset($this->cnt_extended_profile)) {
                $this->cnt_extended_profile->visible(false);
            }
            $this->updateStatusSummary(null);
        }
    }

    public function onStartCreate(): void
    {
        if (! UsimConfig::invitationsEnabled()) {
            return;
        }

        parent::onStartCreate();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSaveDetail(array $params): void
    {
        $this->clearDetailValidationErrors();

        $roles = $this->normalizeRoles($params['chk_roles'] ?? $params['roles'] ?? []);

        if ($this->state_detail_mode === 'creating') {
            $this->handleCreateInvitation($params, $roles);

            return;
        }

        $this->handleUpdateSave($roles, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRevokeInvitation(array $params = []): void
    {
        if (! UsimConfig::invitationsEnabled()) {
            return;
        }

        $code = trim($this->readStringParam($params, ['code', 'input_invitation_code']));
        if ($code === '') {
            $code = $this->state_last_invitation_code;
        }

        if ($code === '') {
            return;
        }

        $revoked = $this->invitationService->revokeByCode($code);
        if (! $revoked) {
            $this->toast($this->t('.messages.invitation_not_found'), 'error');

            return;
        }

        if ($this->state_last_invitation_code === $this->invitationService->normalizeCode($code)) {
            $this->state_last_invitation_code = '';
            $this->input_invitation_code->value('');
            $this->lbl_invitation_hint->text('');
            $this->cnt_invitation_result->visible(false);
        }

        $this->refreshPendingInvitationsSummary();
        $this->notifyCrudMutation('invitation_revoked', $code);
        $this->toast($this->t('.messages.invitation_revoked'), 'success');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRefresh(array $params = []): void
    {
        parent::onRefresh($params);

        if ($this->state_detail_mode === 'creating') {
            $this->refreshPendingInvitationsSummary();
        }
    }

    /**
     * Sync list and active detail when a user updates their own profile (e.g. name, photo, or email).
     *
     * @param  array<string, mixed>  $params
     */
    public function onUpdatedProfile(array $params = []): void
    {
        $updatedUser = $params['user'] ?? null;
        $updatedId = is_object($updatedUser) && method_exists($updatedUser, 'getAuthIdentifier')
            ? $updatedUser->getAuthIdentifier()
            : ($params['id'] ?? null);

        $isSelectedUser = $updatedId !== null
            && $this->state_selected_id !== null
            && (string) $this->state_selected_id === (string) $updatedId;

        $this->refreshView(
            forceHydrateDetail: $isSelectedUser,
            notifyOnManual: false,
        );
    }

    public function onRequestDelete(): void
    {
        if ($this->state_selected_id === null || $this->state_selected_is_root) {
            return;
        }

        $authId = Auth::id();
        if ($authId !== null && (string) $authId === (string) $this->state_selected_id) {
            return;
        }

        $dto = $this->service->findDetail($this->state_selected_id);
        if (! $dto instanceof UserDetailDTO || $dto->isRoot || in_array('root', $dto->roles, true)) {
            return;
        }

        parent::onRequestDelete();
    }

    public function onConfirmDelete(): void
    {
        $this->closeModal();

        $targetId = $this->state_selected_id;
        if ($targetId === null) {
            return;
        }

        $result = $this->service->deleteWithResult($targetId);
        $this->lst_items->refreshFromService();

        if (! $result->isSuccess()) {
            $this->toast($result->message, 'error');

            return;
        }

        event(new UsimEvent('user_deleted', ['user_id' => $targetId]));
        $this->notifyCrudMutation('deleted', $targetId);
        $this->enterEmptyDetailState();
        $this->toast($result->message, 'success');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onUnitChanged(array $params = []): void
    {
        $this->lst_items->refreshFromService();

        if ($this->state_selected_id !== null && $this->state_detail_mode === 'editing') {
            $dto = $this->service->findDetail($this->state_selected_id);
            if ($dto !== null) {
                $this->hydrateDetailFields($dto);
                $this->syncMasterDetailVisibility($dto);

                return;
            }

            $this->enterEmptyDetailState();
        } elseif ($this->state_detail_mode === 'creating') {
            $this->chk_roles->label($this->resolveRolesLabel($this->service->resolveActiveUnitLabel()));
            $this->refreshPendingInvitationsSummary();
            $this->updateStatusSummary(null);
        } else {
            $this->updateStatusSummary(null);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onUserUpdated(array $params = []): void
    {
        $this->lst_items->refreshFromService();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onUserDeleted(array $params = []): void
    {
        $this->lst_items->refreshFromService();
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $roles
     */
    private function handleCreateInvitation(array $params, array $roles): void
    {
        if (! UsimConfig::invitationsEnabled()) {
            return;
        }

        if ($roles === []) {
            $this->chk_roles->errorMessage(t('validation.required', ['attribute' => $this->t('.fields.roles.label')]));
            $this->toast($this->t('.messages.validation_error'), 'error');

            return;
        }

        if ($this->service->containsForbiddenRoleForCurrentActor($roles)) {
            $message = 'Only root users can assign privileged roles.';
            $this->chk_roles->errorMessage($message);
            $this->toast($message, 'error');

            return;
        }

        $label = trim($this->readStringParam($params, ['input_invitation_label', 'label']));
        $activeUnit = $this->service->resolveActiveUnit();
        $unitSlug = ($activeUnit !== null && $activeUnit->slug !== 'lobby')
            ? (string) $activeUnit->slug
            : 'main';

        $authId = Auth::id();
        $createdBy = is_numeric($authId) ? (int) $authId : null;

        $invitation = $this->invitationService->create(
            roles: $roles,
            unitSlug: $unitSlug,
            label: $label !== '' ? $label : null,
            createdBy: $createdBy,
        );

        $this->state_last_invitation_code = $invitation->code;
        $this->input_invitation_code->value($invitation->code);
        $this->lbl_invitation_hint->text($this->t('.invitation.hint', [
            'roles' => implode(', ', $invitation->roles),
            'unit' => $invitation->unitSlug,
            'expires' => $invitation->formattedExpiresAt(),
        ]));
        $this->cnt_invitation_result->visible(true);
        $this->input_invitation_label->value('');

        $this->refreshPendingInvitationsSummary();
        $this->notifyCrudMutation('invitation_created', $invitation->code);
        $this->toast($this->t('.messages.invitation_created', ['code' => $invitation->code]), 'success');
    }

    private function refreshPendingInvitationsSummary(): void
    {
        $activeUnit = $this->service->resolveActiveUnit();
        $unitSlug = ($activeUnit !== null && $activeUnit->slug !== 'lobby')
            ? (string) $activeUnit->slug
            : null;

        $pending = $this->invitationService->listActive($unitSlug);
        $lines = [];

        foreach ($pending as $invitation) {
            $roleText = implode(', ', $invitation->roles);
            $labelPart = $invitation->label !== null && $invitation->label !== ''
                ? " ({$invitation->label})"
                : '';
            $lines[] = "{$invitation->code}{$labelPart} · {$roleText} · {$invitation->formattedExpiresAt()}";
        }

        $this->txt_pending_invitations
            ->visible(true)
            ->value($lines !== [] ? implode("\n", $lines) : '');
    }

    /**
     * @param  list<string>  $roles
     * @param  array<string, mixed>  $params
     */
    private function handleUpdateSave(array $roles, array $params = []): void
    {
        if ($this->state_selected_id === null) {
            return;
        }

        $current = $this->service->findDetail($this->state_selected_id);
        if (! $current instanceof UserDetailDTO) {
            $this->toast($this->t('.messages.not_found'), 'error');

            return;
        }

        $effectiveName = $current->name;
        $effectiveEmail = $current->email;
        $hasOtherMemberships = UsimConfig::unitsPolicy()->enabled
            && ! $current->isInLobby
            && $this->service->formatOtherMemberships($current->unitsWithRoles, $current->activeUnitSlug) !== [];

        if (! $this->validateUpdateInputs($effectiveName, $effectiveEmail, $roles, $hasOtherMemberships)) {
            $this->toast($this->t('.messages.validation_error'), 'error');

            return;
        }

        $dto = new UserDetailDTO(
            id: $this->state_selected_id,
            profileImage: $current->profileImage,
            name: $effectiveName,
            email: $effectiveEmail,
            roles: $roles,
            activeUnitId: $this->state_active_unit_id,
            sendResetEmail: false,
            username: $current->username,
        );

        $result = $this->service->updateWithResult($this->state_selected_id, $dto);
        if (! $result->isSuccess()) {
            $this->applyValidationErrors($result->errors);
            $this->toast($result->message, 'error');

            return;
        }

        $updated = $result->dto;
        $this->lst_items->refreshFromService();

        if ($updated instanceof UserDetailDTO && $updated->id !== null) {
            $this->afterSaveDetail($updated, $params);
            $hydrated = $this->service->findDetail($updated->id) ?? $updated;
            $this->state_selected_id = $hydrated->id ?? $updated->id;
            $this->lst_items->select([$this->state_selected_id]);
            $this->hydrateDetailFields($hydrated);
            $this->syncMasterDetailVisibility($hydrated);
            event(new UsimEvent('user_updated', ['user_id' => $this->state_selected_id]));
            $this->notifyCrudMutation('updated', $this->state_selected_id, $hydrated);
        } else {
            $this->enterEmptyDetailState();
        }

        $this->toast($result->message, 'success');
    }

    /**
     * @param  list<string>  $roles
     */
    private function validateUpdateInputs(string $name, string $email, array $roles, bool $hasOtherMemberships): bool
    {
        $valid = true;
        if ($name === '') {
            $this->input_name->error(t('validation.required', ['attribute' => $this->t('.fields.name.label')]));
            $valid = false;
        }
        if ($email === '') {
            $this->input_email->error(t('validation.required', ['attribute' => $this->t('.fields.email.label')]));
            $valid = false;
        }
        if ($roles === [] && ! $hasOtherMemberships) {
            $this->chk_roles->errorMessage(t('validation.required', ['attribute' => $this->t('.fields.roles.label')]));
            $valid = false;
        }

        return $valid;
    }

    protected function resolveSaveButtonLabel(UserDetailDTO $dto): string
    {
        if (! $dto->isInLobby) {
            return $this->t('.actions.save');
        }

        if ($dto->hasOperationalUnits && $dto->activeUnitName !== null && $dto->activeUnitName !== '') {
            return $this->t('.actions.approve_in_unit', ['unit' => $dto->activeUnitName]);
        }

        return $this->t('.actions.approve_simple');
    }

    protected function updateStatusSummary(?UserDetailDTO $dto): void
    {
        $unitLabel = $this->service->resolveActiveUnitLabel();

        if ($this->state_detail_mode === 'creating') {
            $text = $this->t('.status.creating');
        } elseif ($dto instanceof UserDetailDTO) {
            $text = $this->t('.status.selected', [
                'name' => $dto->name,
                'email' => $dto->email,
            ]);
        } else {
            $text = $this->t('.status.ready');
        }

        if ($unitLabel !== null) {
            $text .= ' · '.$this->t('.status.unit', ['unit' => $unitLabel]);
        }

        $this->lbl_status_summary->text($text);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    protected function applyValidationErrors(array $errors): void
    {
        $inputs = [
            'name' => $this->input_name,
            'input_name' => $this->input_name,
            'email' => $this->input_email,
            'input_email' => $this->input_email,
            'username' => $this->input_username,
            'input_username' => $this->input_username,
        ];

        foreach ($errors as $field => $messages) {
            $text = implode(' ', $messages);
            if (isset($inputs[$field])) {
                $inputs[$field]->error($text);
            } elseif ($field === 'roles' || $field === 'chk_roles') {
                $this->chk_roles->errorMessage($text);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $keys
     */
    protected function readStringParam(array $params, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($params[$key]) && is_scalar($params[$key])) {
                return (string) $params[$key];
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $keys
     */
    protected function readBoolParam(array $params, array $keys, bool $default): bool
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $params)) {
                continue;
            }

            $value = $params[$key];
            if (is_bool($value)) {
                return $value;
            }
            if (is_int($value)) {
                return $value === 1;
            }
            if (is_string($value)) {
                return in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes'], true);
            }
        }

        return $default;
    }

    /**
     * @return list<string>
     */
    protected function normalizeRoles(mixed $rawRoles): array
    {
        if (is_string($rawRoles)) {
            $trimmed = trim($rawRoles);

            return $trimmed !== '' ? [$trimmed] : [];
        }

        if (! is_array($rawRoles)) {
            return [];
        }

        $roles = [];
        foreach ($rawRoles as $role) {
            if (is_string($role) && trim($role) !== '') {
                $roles[] = trim($role);
            }
        }

        return array_values(array_unique($roles));
    }

    protected function resolveRolesLabel(?string $unitName): string
    {
        if ($unitName !== null && trim($unitName) !== '') {
            return $this->t('.fields.roles.label_in_unit', ['unit' => trim($unitName)]);
        }

        return $this->t('.fields.roles.label');
    }

    /**
     * Hook for extended subclasses to hydrate custom profile fields after core fields load.
     */
    protected function afterHydrateDetail(UserDetailDTO $dto): void
    {
        // Subclasses may override
    }

    /**
     * Hook for extended subclasses to reset custom profile fields when clearing/creating.
     */
    protected function afterResetDetail(): void
    {
        // Subclasses may override
    }

    /**
     * Hook for extended subclasses to persist custom profile fields after core user updates save.
     *
     * @param  array<string, mixed>  $params
     */
    protected function afterSaveDetail(UserDetailDTO $dto, array $params): void
    {
        // Subclasses may override
    }

    /**
     * Render dynamic read-only extended profile fields inside `cnt_extended_profile`
     * when a `UserDetailExtensionInterface` implementation supplies metadata.
     *
     * @param  array<string, array{label: string, value: string, type?: string}>  $profile
     */
    protected function renderExtendedProfileFields(array $profile): void
    {
        $hasDynamicChildren = false;
        foreach ($this->cnt_extended_profile->getChildren() as $child) {
            $name = $child->getName();
            if ($name === null || ! str_starts_with($name, 'input_ext_')) {
                // Declarative YAML override owns cnt_extended_profile; do not clear or duplicate fields.
                $this->cnt_extended_profile->visible(true);

                return;
            }
            $hasDynamicChildren = true;
        }

        if ($hasDynamicChildren) {
            $this->cnt_extended_profile->clear();
        }

        if ($profile === []) {
            $this->cnt_extended_profile->visible(false);

            return;
        }

        $this->cnt_extended_profile->visible(true);
        foreach ($profile as $key => $meta) {
            $input = new Input('input_ext_'.$key);
            $input
                ->label($meta['label'])
                ->type($meta['type'] ?? 'text')
                ->readonly(true)
                ->width(Size::full())
                ->value($meta['value']);
            $this->cnt_extended_profile->add($input);
        }
    }

    protected function resolveUsernameLabel(): string
    {
        $translated = $this->t('.fields.username.label');

        return $translated !== '' && ! str_ends_with($translated, '.fields.username.label')
            ? $translated
            : 'Username';
    }
}
