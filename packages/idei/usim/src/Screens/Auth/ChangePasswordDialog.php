<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Auth;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Http\Requests\Auth\ChangePasswordRequest;
use Idei\Usim\Screen;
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

    public function onConfirmPasswordChange(ChangePasswordRequest $request): void
    {
        $user = Auth::user();
        if (! $user instanceof Model) {
            $this->toast($this->translateOrFallback('screens.auth.profile.toast.unauthenticated', 'You must be signed in.'), 'error');

            return;
        }

        $this->clearErrors();

        $user->forceFill([
            'password' => Hash::make($request->new_password),
            'remember_token' => Str::random(60),
        ])->save();

        $this->closeModal();
        $this->toast($this->translateOrFallback('screens.auth.profile.change_password.success', 'Password updated successfully.'), 'success');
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
