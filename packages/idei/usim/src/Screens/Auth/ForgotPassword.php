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
use Idei\Usim\Http\Requests\Auth\ForgotPasswordRequest;
use Idei\Usim\Http\Requests\UIRequest;
use Idei\Usim\Screen;
use Idei\Usim\Support\ScreenRootRegistry;
use Illuminate\Contracts\Validation\Validator;

class ForgotPassword extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public static bool $showInMenu = false;

    protected NewLabel $lbl_title;

    protected NewLabel $card_title;

    protected NewLabel $lbl_instruction;

    protected Input $email;

    protected Label $lbl_result;

    protected Button $btn_back;

    protected Button $btn_send;

    public function __construct(
        protected PasswordResetActionInterface $passwordResetAction
    ) {
        parent::__construct();
    }

    protected function startingUI(): Container
    {
        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->lbl_result->text('')->visible(false);
    }

    public function onNavigateToLogin(): void
    {
        $loginClass = ScreenRootRegistry::resolveScreenClass('auth/login') ?? Login::class;
        $this->showInto($loginClass, force: true, updateBrowserUrl: true);
    }

    public function onSendLink(ForgotPasswordRequest $request): void
    {
        $this->email->error(null);

        try {
            $result = $this->passwordResetAction->sendResetLink($request->email);

            if ($result->isSuccess()) {
                $this->lbl_result->text(t('screens.auth.forgot_password.success'))->style('success')->visible(true);
                $this->toast(t('screens.auth.forgot_password.toast.sent'), 'success');
                $this->email->value('');
            } else {
                $this->lbl_result->text($result->message)->style('error')->visible(true);
                $this->toast($result->message, 'error');
            }
        } catch (\Throwable $e) {
            $message = t('screens.auth.forgot_password.errors.connection', ['message' => $e->getMessage()]);
            $this->lbl_result->text($message)->style('error')->visible(true);
            $this->toast($message, 'error');
        }
    }

    public function onValidationFailed(UIRequest $request, Validator $validator): void
    {
        $message = $validator->errors()->first();
        if ($message !== '' && isset($this->lbl_result)) {
            $this->lbl_result->text($message)->style('error')->visible(true);
        }
    }
}
