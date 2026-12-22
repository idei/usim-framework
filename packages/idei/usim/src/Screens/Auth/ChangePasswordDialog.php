<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Auth;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screen;
use Idei\Usim\Services\Auth\PasswordPolicyValidator;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Focused vendor-first modal Screen for changing the authenticated user's password.
 */
class ChangePasswordDialog extends Screen
{
    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $layout = null;

    public static bool $showInMenu = false;

    protected NewLabel $lbl_change_password_title;

    protected Button $btn_close_dialog;

    protected Input $input_pwd_current;

    protected Input $input_pwd_new;

    protected Button $btn_cancel_password_change;

    protected Button $btn_confirm_password_change;

    public static function authorize(): bool
    {
        return self::requireAuth();
    }

    protected function startingUI(): Container
    {
        $passwordConfig = UsimConfig::identity()->password;
        $this->input_pwd_current->value('')->error(null);
        $this->input_pwd_new
            ->value('')
            ->error(null)
            ->passwordPolicy($passwordConfig);

        return $this->layoutContainer();
    }

    public function onCancelPasswordChange(): void
    {
        $this->closeModal();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onConfirmPasswordChange(array $params): void
    {
        $user = Auth::user();
        if (! $user instanceof Model) {
            $this->toast($this->translateOrFallback('screens.auth.profile.toast.unauthenticated', 'You must be signed in.'), 'error');

            return;
        }

        $this->clearErrors();

        $currentPassword = is_string($params['input_pwd_current'] ?? null)
            ? $params['input_pwd_current']
            : '';
        $newPassword = is_string($params['input_pwd_new'] ?? null)
            ? $params['input_pwd_new']
            : '';
        $confirmation = array_key_exists('input_pwd_confirmation', $params) && is_string($params['input_pwd_confirmation'])
            ? $params['input_pwd_confirmation']
            : $newPassword;

        if (! $this->validatePasswordChangeInputs($user, $currentPassword, $newPassword, $confirmation)) {
            return;
        }

        $user->forceFill([
            'password' => Hash::make($newPassword),
            'remember_token' => Str::random(60),
        ])->save();

        $this->closeModal();
        $this->toast($this->translateOrFallback('screens.auth.profile.change_password.success', 'Password updated successfully.'), 'success');
    }

    private function validatePasswordChangeInputs(
        Model $user,
        string $currentPassword,
        string $newPassword,
        string $confirmation,
    ): bool {
        $storedPassword = $user->getAttribute('password');
        if ($currentPassword === '' || ! is_string($storedPassword) || ! Hash::check($currentPassword, $storedPassword)) {
            $message = $this->translateOrFallback('screens.auth.profile.change_password.errors.invalid_current', 'The current password is incorrect.');
            $this->input_pwd_current->error($message);
            $this->toast($message, 'error');

            return false;
        }

        $passwordError = PasswordPolicyValidator::validate($newPassword);
        if ($passwordError !== null) {
            $this->input_pwd_new->error($passwordError);
            $this->toast($passwordError, 'error');

            return false;
        }

        if ($newPassword === $currentPassword) {
            $message = $this->translateOrFallback('screens.auth.profile.change_password.errors.same_password', 'The new password must be different from your current password.');
            $this->input_pwd_new->error($message);
            $this->toast($message, 'error');

            return false;
        }

        if ($newPassword !== $confirmation) {
            $message = $this->translateOrFallback('screens.auth.profile.change_password.errors.mismatch', 'The new passwords do not match.');
            $this->input_pwd_new->error($message);
            $this->toast($message, 'error');

            return false;
        }

        return true;
    }

    private function clearErrors(): void
    {
        $this->input_pwd_current->error(null);
        $this->input_pwd_new->error(null);
    }

    private function translateOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
