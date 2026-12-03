<?php

declare(strict_types=1);

// @usim: feature="admin", type="screen"

namespace App\UI\Screens\Admin;

use App\DTOs\Admin\UserDetailDTO;
use App\Services\User\UserMasterDetailService;
use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Textarea;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screens\MasterDetailScreen;
use Illuminate\Support\Facades\Auth;

/**
 * Master-Detail Screen for user administration (create, edit, approve lobby, assign roles, delete).
 */
class UsersManager extends MasterDetailScreen
{
    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $menuIcon = 'users';

    public static ?int $menuOrder = 10;

    protected NewLabel $lbl_lobby_banner;

    protected Textarea $txt_other_units;

    protected Uploader $upl_profile_image;

    protected Input $input_name;

    protected Input $input_email;

    protected Input $input_password;

    protected Input $input_password_confirmation;

    protected Checkbox $chk_roles;

    protected Checkbox $chk_send_reset_email;

    protected Checkbox $chk_send_verification_email;

    protected Button $btn_new;

    protected Button $btn_empty_create;

    protected Button $btn_cancel;

    protected Button $btn_save;

    protected Button $btn_delete;

    protected NewLabel $lbl_status_summary;

    protected ?int $state_active_unit_id = null;

    protected bool $state_editing_lobby_user = false;

    protected UserMasterDetailService $service;

    public function __construct(
        ?UserMasterDetailService $service = null,
    ) {
        $this->service = $service ?? app(UserMasterDetailService::class);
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

        $this->upl_profile_image->clear()->existingFile($dto->profileImage);

        $this->input_name->value($dto->name);
        $this->input_email->value($dto->email);
        $this->input_password->value('')->visible(false)->required(false);
        $this->input_password_confirmation->value('')->visible(false)->required(false);

        $rolesUnitName = $dto->hasOperationalUnits ? $dto->activeUnitName : null;
        $this->chk_roles
            ->label($this->resolveRolesLabel($rolesUnitName))
            ->selectedValues($dto->roles);

        $this->lbl_lobby_banner->visible($dto->isInLobby);

        $otherMemberships = $this->service->formatOtherMemberships($dto->unitsWithRoles, $dto->activeUnitSlug);
        $this->txt_other_units->value($otherMemberships !== [] ? implode("\n", $otherMemberships) : '');

        $this->chk_send_reset_email->checked(false)->visible(true);
        $this->chk_send_verification_email->checked(false)->visible(! $dto->emailVerified);

        $this->btn_save->label($this->resolveSaveButtonLabel($dto));
        $this->updateStatusSummary($dto);
    }

    protected function resetDetailFields(): void
    {
        $this->state_active_unit_id = null;
        $this->state_editing_lobby_user = false;

        $this->upl_profile_image->clear();

        $this->input_name->value('');
        $this->input_email->value('');
        $this->input_password->value('')->visible(true)->required(true);
        $this->input_password_confirmation->value('')->visible(true)->required(true);

        $options = $this->service->getRoleOptions();
        $defaultRoles = $options !== [] ? [$options[0]['value']] : [];
        $this->chk_roles
            ->label($this->resolveRolesLabel($this->service->resolveActiveUnitLabel()))
            ->options($options)
            ->selectedValues($defaultRoles);

        $this->lbl_lobby_banner->visible(false);
        $this->txt_other_units->value('');

        $this->chk_send_reset_email->checked(false)->visible(false);
        $this->chk_send_verification_email->checked(true)->visible(true);

        $this->btn_save->label($this->t('.actions.create'));
        $this->updateStatusSummary(null);
    }

    protected function clearDetailValidationErrors(): void
    {
        $this->input_name->error(null);
        $this->input_email->error(null);
        $this->input_password->error(null);
        $this->input_password_confirmation->error(null);
        $this->chk_roles->errorMessage(null);
    }

    protected function syncMasterDetailVisibility(?object $dto = null): void
    {
        parent::syncMasterDetailVisibility($dto);

        if ($this->state_detail_mode === 'editing' && $this->state_selected_id !== null) {
            $isSelf = Auth::id() !== null && (int) Auth::id() === (int) $this->state_selected_id;
            $this->btn_delete->visible(! $isSelf);
        }

        if ($this->state_detail_mode === 'empty') {
            $this->lbl_lobby_banner->visible(false);
            $this->updateStatusSummary(null);
        }
    }

    /**
     * Save changes for the active user or create a new user in create mode.
     *
     * @param  array<string, mixed>  $params
     */
    public function onSaveDetail(array $params): void
    {
        $this->clearDetailValidationErrors();

        $name = trim($this->readStringParam($params, ['input_name', 'name']));
        $email = trim($this->readStringParam($params, ['input_email', 'email']));
        $roles = $this->normalizeRoles($params['chk_roles'] ?? $params['roles'] ?? []);

        $hasClientErrors = false;
        if ($name === '') {
            $this->input_name->error(t('validation.required', ['attribute' => $this->t('.fields.name.label')]));
            $hasClientErrors = true;
        }
        if ($email === '') {
            $this->input_email->error(t('validation.required', ['attribute' => $this->t('.fields.email.label')]));
            $hasClientErrors = true;
        }
        if ($this->state_detail_mode === 'creating') {
            if ($roles === []) {
                $this->chk_roles->errorMessage(t('validation.required', ['attribute' => $this->t('.fields.roles.label')]));
                $hasClientErrors = true;
            }

            $password = $this->readStringParam($params, ['input_password', 'password']);
            $passwordConfirmation = $this->readStringParam($params, ['input_password_confirmation', 'password_confirmation']);

            if ($password === '') {
                $this->input_password->error(t('validation.required', ['attribute' => $this->t('.fields.password.label')]));
                $hasClientErrors = true;
            }
            if ($passwordConfirmation === '') {
                $this->input_password_confirmation->error(t('validation.required', ['attribute' => $this->t('.fields.password_confirmation.label')]));
                $hasClientErrors = true;
            }

            if ($hasClientErrors) {
                $this->toast($this->t('.messages.validation_error'), 'error');

                return;
            }

            $resolvedProfileImage = $this->resolveUploadedImage($this->upl_profile_image, $params, null);

            $dto = new UserDetailDTO(
                profileImage: $resolvedProfileImage,
                name: $name,
                email: $email,
                password: $password,
                passwordConfirmation: $passwordConfirmation,
                roles: $roles,
                sendVerificationEmail: $this->readBoolParam($params, ['chk_send_verification_email', 'send_verification_email'], true),
            );

            $result = $this->service->createWithResult($dto);
            if ($result['status'] !== 'success' || ! isset($result['dto'])) {
                $this->applyValidationErrors($result['errors'] ?? []);
                $this->toast($result['message'], 'error');

                return;
            }

            $created = $result['dto'];
            $this->lst_items->refreshFromService();
            if ($created->id !== null) {
                $this->state_selected_id = $created->id;
                $this->state_detail_mode = 'editing';
                $this->lst_items->select([$created->id]);
                $this->hydrateDetailFields($created);
                $this->syncMasterDetailVisibility($created);
            } else {
                $this->enterEmptyDetailState();
            }

            $this->toast($result['message'], 'success');

            return;
        }

        if ($this->state_selected_id === null) {
            return;
        }

        $current = $this->service->findDetail($this->state_selected_id);
        $hasOtherMemberships = $current !== null
            && ! $current->isInLobby
            && $this->service->formatOtherMemberships($current->unitsWithRoles, $current->activeUnitSlug) !== [];

        if ($roles === [] && ! $hasOtherMemberships) {
            $this->chk_roles->errorMessage(t('validation.required', ['attribute' => $this->t('.fields.roles.label')]));
            $hasClientErrors = true;
        }

        if ($hasClientErrors) {
            $this->toast($this->t('.messages.validation_error'), 'error');

            return;
        }

        $resolvedProfileImage = $this->resolveUploadedImage($this->upl_profile_image, $params, $current?->profileImage);

        $dto = new UserDetailDTO(
            id: (int) $this->state_selected_id,
            profileImage: $resolvedProfileImage,
            name: $name,
            email: $email,
            roles: $roles,
            activeUnitId: $this->state_active_unit_id,
            sendResetEmail: $this->readBoolParam($params, ['chk_send_reset_email', 'send_reset_email'], false),
            sendVerificationEmail: $this->readBoolParam($params, ['chk_send_verification_email', 'send_verification_email'], false),
        );

        $result = $this->service->updateWithResult($this->state_selected_id, $dto);
        if ($result['status'] !== 'success') {
            $this->applyValidationErrors($result['errors'] ?? []);
            $this->toast($result['message'], 'error');

            return;
        }

        $updated = $result['dto'] ?? null;
        $this->lst_items->refreshFromService();

        if ($updated instanceof UserDetailDTO && $updated->id !== null) {
            $this->state_selected_id = $updated->id;
            $this->lst_items->select([$updated->id]);
            $this->hydrateDetailFields($updated);
            $this->syncMasterDetailVisibility($updated);

            event(new UsimEvent('user_updated', [
                'user_id' => $updated->id,
            ]));
        } else {
            $this->enterEmptyDetailState();
        }

        $this->toast($result['message'], 'success');
    }

    /**
     * Override deletion confirmation to surface domain error messages (e.g. self-deletion).
     */
    public function onConfirmDelete(): void
    {
        $this->closeModal();

        $targetId = $this->state_selected_id;
        if ($targetId === null) {
            return;
        }

        $result = $this->service->deleteWithResult($targetId);
        $this->lst_items->refreshFromService();

        if ($result['status'] !== 'success') {
            $this->toast($result['message'], 'error');

            return;
        }

        event(new UsimEvent('user_deleted', [
            'user_id' => $targetId,
        ]));

        $this->enterEmptyDetailState();
        $this->toast($result['message'], 'success');
    }

    /**
     * Refresh users list and unit context when the active unit changes in StatusBar.
     *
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
            $verifiedLabel = $dto->emailVerified
                ? $this->t('.status.verified')
                : $this->t('.status.unverified');
            $text = $this->t('.status.selected', [
                'name' => $dto->name,
                'status' => $verifiedLabel,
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
        foreach ($errors as $field => $messages) {
            $text = implode(' ', $messages);
            match ($field) {
                'name', 'input_name' => $this->input_name->error($text),
                'email', 'input_email' => $this->input_email->error($text),
                'password', 'input_password' => $this->input_password->error($text),
                'password_confirmation', 'input_password_confirmation' => $this->input_password_confirmation->error($text),
                'roles', 'chk_roles' => $this->chk_roles->errorMessage($text),
                default => null,
            };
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
}
