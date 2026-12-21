<?php

declare(strict_types=1);

// @usim: feature="admin", type="screen"

namespace App\UI\Screens\Auth;

use App\Models\User;
use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Mail\EmailChangedNoticeMail;
use Idei\Usim\Screen;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\UsimConfig;
use Idei\Usim\Upload\UploadService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Profile extends Screen
{
    protected NewLabel $lbl_title;

    protected Button $btn_close_modal;

    protected NewLabel $lbl_unauthenticated;

    protected Container $cnt_profile_form;

    protected Input $input_email;

    protected Button $btn_toggle_change_email;

    protected Container $cnt_change_email;

    protected NewLabel $lbl_change_email_title;

    protected Input $input_current_password;

    protected Input $input_new_email;

    protected Button $btn_cancel_email_change;

    protected Button $btn_confirm_email_change;

    protected Input $input_name;

    protected Input $input_username;

    protected Uploader $uploader_profile;

    protected Button $btn_save_profile;

    protected Button $btn_change_password;

    protected Container $cnt_change_password;

    protected NewLabel $lbl_change_password_title;

    protected Input $input_pwd_current;

    protected Input $input_pwd_new;

    protected Input $input_pwd_confirmation;

    protected Button $btn_cancel_password_change;

    protected Button $btn_confirm_password_change;

    protected bool $state_change_email_open = false;

    protected bool $state_change_password_open = false;

    public function __construct(
        protected UserRepositoryInterface $userRepository,
    ) {
        parent::__construct();
    }

    public static function authorize(): bool
    {
        return self::requireAuth();
    }

    public static function getMenuLabel(): string
    {
        return 'Profile';
    }

    public static function getMenuIcon(): ?string
    {
        return '👤';
    }

    protected function startingUI(): Container
    {
        $this->btn_close_modal->visible($this->isOpenedAsModal());
        $this->hydrateFromAuthenticatedUser();

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->btn_close_modal->visible($this->isOpenedAsModal());
        $this->hydrateFromAuthenticatedUser();
    }

    protected function beforeEmailVerificationRequest(string $email, Input $input): ?string
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            return t('screens.auth.profile.toast.unauthenticated');
        }

        return $this->validateCandidateNewEmail($user, $email);
    }

    public function onToggleChangeEmail(): void
    {
        $this->state_change_email_open = ! $this->state_change_email_open;
        $this->cnt_change_email->visible($this->state_change_email_open);

        if ($this->state_change_email_open) {
            $this->closePasswordChangeSection();
        } else {
            $this->resetChangeEmailFields();
        }
    }

    public function onCancelEmailChange(): void
    {
        $this->closeEmailChangeSection();
    }

    public function onToggleChangePassword(): void
    {
        $this->state_change_password_open = ! $this->state_change_password_open;
        $this->cnt_change_password->visible($this->state_change_password_open);

        if ($this->state_change_password_open) {
            $this->closeEmailChangeSection();
        } else {
            $this->resetChangePasswordFields();
        }
    }

    public function onCancelPasswordChange(): void
    {
        $this->closePasswordChangeSection();
    }

    /**
     * Confirm changing the authenticated user's email after verifying:
     * 1. Current password
     * 2. OTP verification on the new email address
     *
     * @param  array<string, mixed>  $params
     */
    public function onConfirmEmailChange(array $params): void
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            $this->toast(t('screens.auth.profile.toast.unauthenticated'), 'error');

            return;
        }

        $this->input_current_password->error(null);
        $this->input_new_email->error(null);

        $currentPassword = is_string($params['input_current_password'] ?? null)
            ? $params['input_current_password']
            : '';
        $newEmail = is_string($params['input_new_email'] ?? null)
            ? mb_strtolower(trim($params['input_new_email']))
            : '';

        if ($currentPassword === '' || ! Hash::check($currentPassword, (string) $user->password)) {
            $message = t('screens.auth.profile.change_email.errors.invalid_password');
            $this->input_current_password->error($message);
            $this->toast($message, 'error');

            return;
        }

        $emailError = $this->validateCandidateNewEmail($user, $newEmail);
        if ($emailError !== null) {
            $this->input_new_email->error($emailError);
            $this->toast($emailError, 'error');

            return;
        }

        if (! $this->consumeVerifiedEmail($this->input_new_email, $newEmail)) {
            $message = t('usim.component.input.verification.errors.not_verified');
            $this->input_new_email->error($message)->verificationError($message);
            $this->toast($message, 'error');

            return;
        }

        $oldEmail = (string) $user->email;
        $user->email = $newEmail;
        $user->email_verified_at = now();
        $user->save();

        $this->sendEmailChangedSecurityNotice($oldEmail, (string) $user->name, $newEmail);

        $this->input_email->value($newEmail)->error(null);
        $this->closeEmailChangeSection();

        event(new UsimEvent('updated_profile', [
            'user' => $user,
        ]));

        $this->notifyTopicChanged(UserMasterDetailService::TOPIC, [
            'operation' => 'email_updated',
            'id' => $user->id,
            'version' => (string) microtime(true),
        ]);

        $this->toast(t('screens.auth.profile.change_email.success'), 'success');
    }

    /**
     * Confirm changing the authenticated user's password via:
     * current_password + new_password + repeat_password.
     *
     * @param  array<string, mixed>  $params
     */
    public function onConfirmPasswordChange(array $params): void
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            $this->toast(t('screens.auth.profile.toast.unauthenticated'), 'error');

            return;
        }

        $this->clearPasswordChangeErrors();

        $currentPassword = is_string($params['input_pwd_current'] ?? null)
            ? $params['input_pwd_current']
            : '';
        $newPassword = is_string($params['input_pwd_new'] ?? null)
            ? $params['input_pwd_new']
            : '';
        $confirmation = is_string($params['input_pwd_confirmation'] ?? null)
            ? $params['input_pwd_confirmation']
            : '';

        if (! $this->validatePasswordChangeInputs($user, $currentPassword, $newPassword, $confirmation)) {
            return;
        }

        $user->forceFill([
            'password' => Hash::make($newPassword),
        ])->setRememberToken(Str::random(60));
        $user->save();

        $this->closePasswordChangeSection();
        $this->toast(t('screens.auth.profile.change_password.success'), 'success');
    }

    /**
     * Save profile changes (name and profile image).
     *
     * @param  array<string, mixed>  $params
     */
    public function onSaveProfile(array $params): void
    {
        try {
            $user = Auth::user();

            if (! $user instanceof User) {
                $this->toast(t('screens.auth.profile.toast.unauthenticated'), 'error');

                return;
            }

            $rawName = $params['input_name'] ?? '';
            $name = is_string($rawName) ? trim($rawName) : '';

            if ($name === '') {
                $this->input_name->error(t('screens.auth.profile.validation.name_required'));

                return;
            }

            $this->input_username->error(null);
            $usernameConfig = UsimConfig::identity()->username;
            if ($usernameConfig->enabled && Schema::hasColumn($user->getTable(), 'username') && array_key_exists('input_username', $params)) {
                $rawUsername = is_string($params['input_username']) ? trim($params['input_username']) : null;
                $usernameError = UsernameNormalizer::validate($rawUsername, $usernameConfig, allowReserved: $user->isRoot());
                if ($usernameError !== null) {
                    $this->input_username->error($usernameError);
                    $this->toast($usernameError, 'error');

                    return;
                }

                $normalizedUsername = UsernameNormalizer::normalize($rawUsername);
                if ($normalizedUsername !== null && $this->userRepository->usernameExists($normalizedUsername, ignoreId: $user->id)) {
                    $takenMessage = $this->translateProfileOrFallback('screens.auth.profile.validation.username_taken', 'This username is already taken.');
                    $this->input_username->error($takenMessage);
                    $this->toast($takenMessage, 'error');

                    return;
                }

                $user->username = $normalizedUsername;
            }

            $user->name = $name;

            $confirmedFile = $this->uploader_profile->confirm($params, 'images', $user->profile_image);
            if (is_string($confirmedFile) && $confirmedFile !== '') {
                $user->profile_image = $confirmedFile;
            } elseif (is_array($confirmedFile) && isset($confirmedFile[0]) && is_string($confirmedFile[0]) && $confirmedFile[0] !== '') {
                $user->profile_image = $confirmedFile[0];
            }

            $user->save();
            $this->input_name->error(null);

            event(new UsimEvent('updated_profile', [
                'user' => $user,
            ]));

            $this->notifyTopicChanged(UserMasterDetailService::TOPIC, [
                'operation' => 'profile_updated',
                'id' => $user->id,
                'version' => (string) microtime(true),
            ]);

            if ($this->isOpenedAsModal()) {
                $this->closeModal();
            }

            $this->toast(t('screens.auth.profile.toast.updated'), 'success');
        } catch (\Throwable $e) {
            Log::error('Error saving profile: '.$e->getMessage()."\n".$e->getTraceAsString());
            $this->toast(t('screens.auth.profile.toast.save_error', ['message' => $e->getMessage()]), 'error');
        }
    }

    private function validateCandidateNewEmail(User $user, string $email): ?string
    {
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return t('usim.component.input.verification.errors.invalid_email');
        }

        if (mb_strtolower(trim((string) $user->email)) === $email) {
            return t('screens.auth.profile.change_email.errors.same_email');
        }

        if ($this->userRepository->emailExists($email, ignoreId: $user->id)) {
            return t('screens.auth.profile.change_email.errors.email_taken');
        }

        return null;
    }

    private function validatePasswordChangeInputs(
        User $user,
        string $currentPassword,
        string $newPassword,
        string $confirmation,
    ): bool {
        if ($currentPassword === '' || ! Hash::check($currentPassword, (string) $user->password)) {
            $message = t('screens.auth.profile.change_password.errors.invalid_current');
            $this->input_pwd_current->error($message);
            $this->toast($message, 'error');

            return false;
        }

        if (strlen($newPassword) < 8) {
            $message = t('screens.auth.profile.change_password.errors.min_length');
            $this->input_pwd_new->error($message);
            $this->toast($message, 'error');

            return false;
        }

        if ($newPassword === $currentPassword) {
            $message = t('screens.auth.profile.change_password.errors.same_password');
            $this->input_pwd_new->error($message);
            $this->toast($message, 'error');

            return false;
        }

        if ($newPassword !== $confirmation) {
            $message = t('screens.auth.profile.change_password.errors.mismatch');
            $this->input_pwd_confirmation->error($message);
            $this->toast($message, 'error');

            return false;
        }

        return true;
    }

    private function sendEmailChangedSecurityNotice(string $oldEmail, string $userName, string $newEmail): void
    {
        try {
            Mail::to($oldEmail)->send(new EmailChangedNoticeMail($userName, $newEmail));
        } catch (\Throwable $e) {
            Log::warning('Failed to send email changed security notice', [
                'old_email' => $oldEmail,
                'new_email' => $newEmail,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    private function hydrateFromAuthenticatedUser(): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            $this->lbl_unauthenticated->visible(true);
            $this->cnt_profile_form->visible(false);

            return;
        }

        $this->lbl_unauthenticated->visible(false);
        $this->cnt_profile_form->visible(true);

        $this->input_email->value((string) $user->email)->error(null);
        $this->input_name->value($user->name ?? '');

        $usernameConfig = UsimConfig::identity()->username;
        $this->input_username
            ->visible($usernameConfig->enabled)
            ->required($usernameConfig->enabled && $usernameConfig->required)
            ->label($this->translateProfileOrFallback('screens.auth.profile.username.label', 'Username'))
            ->placeholder($this->translateProfileOrFallback('screens.auth.profile.username.placeholder', 'e.g. jdoe'))
            ->value($user->getUsername() ?? '')
            ->error(null);

        $profileImage = $user->profile_image;
        $imageUrl = null;
        if (is_string($profileImage) && $profileImage !== '') {
            $imageUrl = UploadService::fileUrl("uploads/images/{$profileImage}").'?t='.time();
        }

        $this->uploader_profile->existingFile($imageUrl);
    }

    private function closeEmailChangeSection(): void
    {
        $this->state_change_email_open = false;
        $this->cnt_change_email->visible(false);
        $this->resetChangeEmailFields();
    }

    private function closePasswordChangeSection(): void
    {
        $this->state_change_password_open = false;
        $this->cnt_change_password->visible(false);
        $this->resetChangePasswordFields();
    }

    private function resetChangeEmailFields(): void
    {
        $this->input_current_password->value('')->error(null);
        $this->input_new_email->value('')->resetVerification();
    }

    private function resetChangePasswordFields(): void
    {
        $this->input_pwd_current->value('')->error(null);
        $this->input_pwd_new->value('')->error(null);
        $this->input_pwd_confirmation->value('')->error(null);
    }

    private function clearPasswordChangeErrors(): void
    {
        $this->input_pwd_current->error(null);
        $this->input_pwd_new->error(null);
        $this->input_pwd_confirmation->error(null);
    }

    private function translateProfileOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
