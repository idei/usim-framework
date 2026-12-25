<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Auth;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\Label;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Contracts\PasswordResetActionInterface;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Http\Requests\Auth\ResetPasswordRequest;
use Idei\Usim\Http\Requests\UIRequest;
use Idei\Usim\Screen;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Contracts\Validation\Validator;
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

    public function onResetPassword(ResetPasswordRequest $request): void
    {
        $data = $request->toResetPasswordData();

        try {
            $result = $this->passwordResetAction->resetPassword(
                token: $data->token,
                email: $data->email,
                password: $data->password,
                passwordConfirmation: $data->passwordConfirmation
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

    public function onValidationFailed(UIRequest $request, Validator $validator): void
    {
        $message = $validator->errors()->first();
        if ($message !== '' && isset($this->lbl_result)) {
            $this->lbl_result->text($message)->style('error')->visible(true);
        }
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

    private function showError(string $message): void
    {
        $this->lbl_result->text($message)->style('error')->visible(true);
        $this->toast($message, 'error');
    }
}
