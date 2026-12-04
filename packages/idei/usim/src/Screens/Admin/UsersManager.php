<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Admin;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Textarea;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\DTOs\Admin\UserDetailDTO;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screens\MasterDetailScreen;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Illuminate\Support\Facades\Auth;

/**
 * Built-in package Master-Detail Screen for ORM-agnostic user administration.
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

    protected int|string|null $state_active_unit_id = null;

    protected bool $state_editing_lobby_user = false;

    protected UserMasterDetailService $service;

    public function __construct(?UserMasterDetailService $service = null)
    {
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

        $this->chk_roles
            ->label($this->resolveRolesLabel($this->service->resolveActiveUnitLabel()))
            ->options($this->service->getRoleOptions())
            ->selectedValues($this->service->defaultCreateRoles());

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
            $authId = Auth::id();
            $isSelf = $authId !== null && (string) $authId === (string) $this->state_selected_id;
            $this->btn_delete->visible(! $isSelf);
        }

        if ($this->state_detail_mode === 'empty') {
            $this->lbl_lobby_banner->visible(false);
            $this->updateStatusSummary(null);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSaveDetail(array $params): void
    {
        $this->clearDetailValidationErrors();

        $name = trim($this->readStringParam($params, ['input_name', 'name']));
        $email = trim($this->readStringParam($params, ['input_email', 'email']));
        $roles = $this->normalizeRoles($params['chk_roles'] ?? $params['roles'] ?? []);

        if ($this->state_detail_mode === 'creating') {
            $this->handleCreateSave($params, $name, $email, $roles);

            return;
        }

        $this->handleUpdateSave($params, $name, $email, $roles);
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
    private function handleCreateSave(array $params, string $name, string $email, array $roles): void
    {
        $password = $this->readStringParam($params, ['input_password', 'password']);
        $confirmation = $this->readStringParam($params, ['input_password_confirmation', 'password_confirmation']);

        if (! $this->validateCreateInputs($name, $email, $roles, $password, $confirmation)) {
            $this->toast($this->t('.messages.validation_error'), 'error');

            return;
        }

        $dto = new UserDetailDTO(
            profileImage: $this->resolveUploadedImage($this->upl_profile_image, $params, null),
            name: $name,
            email: $email,
            password: $password,
            passwordConfirmation: $confirmation,
            roles: $roles,
            sendVerificationEmail: $this->readBoolParam($params, ['chk_send_verification_email', 'send_verification_email'], true),
        );

        $result = $this->service->createWithResult($dto);
        if (! $result->isSuccess() || ! ($result->dto instanceof UserDetailDTO)) {
            $this->applyValidationErrors($result->errors);
            $this->toast($result->message, 'error');

            return;
        }

        $created = $result->dto;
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

        $this->toast($result->message, 'success');
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $roles
     */
    private function handleUpdateSave(array $params, string $name, string $email, array $roles): void
    {
        if ($this->state_selected_id === null) {
            return;
        }

        $current = $this->service->findDetail($this->state_selected_id);
        $hasOtherMemberships = $current !== null
            && ! $current->isInLobby
            && $this->service->formatOtherMemberships($current->unitsWithRoles, $current->activeUnitSlug) !== [];

        if (! $this->validateUpdateInputs($name, $email, $roles, $hasOtherMemberships)) {
            $this->toast($this->t('.messages.validation_error'), 'error');

            return;
        }

        $dto = new UserDetailDTO(
            id: $this->state_selected_id,
            profileImage: $this->resolveUploadedImage($this->upl_profile_image, $params, $current?->profileImage),
            name: $name,
            email: $email,
            roles: $roles,
            activeUnitId: $this->state_active_unit_id,
            sendResetEmail: $this->readBoolParam($params, ['chk_send_reset_email', 'send_reset_email'], false),
            sendVerificationEmail: $this->readBoolParam($params, ['chk_send_verification_email', 'send_verification_email'], false),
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
            $this->state_selected_id = $updated->id;
            $this->lst_items->select([$updated->id]);
            $this->hydrateDetailFields($updated);
            $this->syncMasterDetailVisibility($updated);
            event(new UsimEvent('user_updated', ['user_id' => $updated->id]));
        } else {
            $this->enterEmptyDetailState();
        }

        $this->toast($result->message, 'success');
    }

    /**
     * @param  list<string>  $roles
     */
    private function validateCreateInputs(
        string $name,
        string $email,
        array $roles,
        string $password,
        string $confirmation,
    ): bool {
        $valid = $this->validateIdentityInputs($name, $email);

        if ($roles === []) {
            $this->chk_roles->errorMessage(t('validation.required', ['attribute' => $this->t('.fields.roles.label')]));
            $valid = false;
        }
        if ($password === '') {
            $this->input_password->error(t('validation.required', ['attribute' => $this->t('.fields.password.label')]));
            $valid = false;
        }
        if ($confirmation === '') {
            $this->input_password_confirmation->error(t('validation.required', ['attribute' => $this->t('.fields.password_confirmation.label')]));
            $valid = false;
        }

        return $valid;
    }

    /**
     * @param  list<string>  $roles
     */
    private function validateUpdateInputs(string $name, string $email, array $roles, bool $hasOtherMemberships): bool
    {
        $valid = $this->validateIdentityInputs($name, $email);

        if ($roles === [] && ! $hasOtherMemberships) {
            $this->chk_roles->errorMessage(t('validation.required', ['attribute' => $this->t('.fields.roles.label')]));
            $valid = false;
        }

        return $valid;
    }

    private function validateIdentityInputs(string $name, string $email): bool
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
        $inputs = [
            'name' => $this->input_name,
            'input_name' => $this->input_name,
            'email' => $this->input_email,
            'input_email' => $this->input_email,
            'password' => $this->input_password,
            'input_password' => $this->input_password,
            'password_confirmation' => $this->input_password_confirmation,
            'input_password_confirmation' => $this->input_password_confirmation,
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
}
