<?php

declare(strict_types=1);

// @usim: feature="admin", type="screen"

namespace App\UI\Screens\Auth;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\Label;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Contracts\PasswordResetActionInterface;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screen;
use Idei\Usim\Services\Auth\PasswordPolicyValidator;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Support\Facades\Auth;

class ResetPassword extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public static bool $showInMenu = false;

    protected NewLabel $lbl_title;

    protected NewLabel $card_title;

    protected NewLabel $lbl_subtitle_card;

    protected Input $reset_token;

    protected Input $reset_email;

    protected Input $password;

    protected Label $lbl_result;

    protected Button $btn_reset;

    public function __construct(
        protected PasswordResetActionInterface $passwordResetAction
    ) {
        parent::__construct();
    }

    protected function startingUI(): Container
    {
        $this->hydrateResetQueryParams();
        $this->configurePasswordFields();

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->hydrateResetQueryParams();
        $this->configurePasswordFields();
        $this->password->value('');
        $this->lbl_result->text('')->visible(false);
    }

    private function configurePasswordFields(): void
    {
        $passwordConfig = UsimConfig::identity()->password;
        $this->password->passwordPolicy($passwordConfig);
    }

    private function hydrateResetQueryParams(): void
    {
        $rawToken = request()->query('token', '');
        $rawEmail = request()->query('email', '');

        $this->reset_token->value(is_string($rawToken) ? $rawToken : '');
        $this->reset_email->value(is_string($rawEmail) ? $rawEmail : '');
    }

    /** @param array<string, mixed> $params */
    public function onResetPassword(array $params): void
    {
        $tokenRaw = $params['reset_token'] ?? $params['token'] ?? '';
        $token = is_scalar($tokenRaw) ? (string) $tokenRaw : '';
        $emailRaw = $params['reset_email'] ?? $params['email'] ?? '';
        $email = is_scalar($emailRaw) ? (string) $emailRaw : '';
        $expiresRaw = $params['expires'] ?? request()->query('expires', 0);
        $expires = is_numeric($expiresRaw) ? (int) $expiresRaw : 0;
        $passwordRaw = $params['password'] ?? '';
        $password = is_scalar($passwordRaw) ? (string) $passwordRaw : '';
        $passwordConfirmation = array_key_exists('password_confirmation', $params) && is_scalar($params['password_confirmation'])
            ? (string) $params['password_confirmation']
            : $password;

        if ($token === '' || $email === '') {
            $this->showError(t('screens.auth.reset_password.errors.invalid_link'));

            return;
        }

        if ($expires > 0 && now()->timestamp > $expires) {
            $this->showError(t('screens.auth.reset_password.errors.link_expired'));

            return;
        }

        $passwordError = PasswordPolicyValidator::validate($password);
        if ($passwordError !== null) {
            $this->showError($passwordError);

            return;
        }

        if ($password !== $passwordConfirmation) {
            $this->showError(t('screens.auth.reset_password.validation.mismatch'));

            return;
        }

        try {
            $result = $this->passwordResetAction->resetPassword(
                token: $token,
                email: $email,
                password: $password,
                passwordConfirmation: $passwordConfirmation
            );

            if ($result->isSuccess()) {
                if (Auth::check()) {
                    Auth::logout();
                    UIStateManager::setAuthToken(null);
                    if (session()->isStarted()) {
                        session()->invalidate();
                        session()->regenerateToken();
                    }
                }

                if (session()->isStarted()) {
                    session()->forget('url.intended');
                }

                $this->lbl_result
                    ->text(t('screens.auth.reset_password.success.label'))
                    ->style('success')
                    ->visible(true);

                $this->toast(t('screens.auth.reset_password.toast.success'), 'success');
                $this->redirect('/auth/login');
            } else {
                $errors = $result->errors;
                $firstErrorGroup = reset($errors);
                $firstError = is_array($firstErrorGroup) ? ($firstErrorGroup[0] ?? $result->message) : $result->message;
                $this->showError($firstError);
            }
        } catch (\Throwable $e) {
            $this->showError(t('screens.auth.reset_password.errors.connection', ['message' => $e->getMessage()]));
        }
    }

    private function showError(string $message): void
    {
        $this->lbl_result->text($message)->style('error')->visible(true);
        $this->toast($message, 'error');
    }
}
