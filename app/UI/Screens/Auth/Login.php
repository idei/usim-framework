<?php

declare(strict_types=1);

// @usim: feature="admin", type="screen"

namespace App\UI\Screens\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\UI\Screens\Home;
use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\Label;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Contracts\LoginActionInterface;
use Idei\Usim\DTOs\LoginCredentials;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screen;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Validation\ValidationException;
use Idei\Usim\Components\Image;

class Login extends Screen
{
    public static Visibility $visibility = Visibility::GUEST;

    protected NewLabel $lbl_title;

    protected Input $login_email;

    protected Input $login_password;

    protected Label $lbl_login_result;

    protected Button $btn_cancel_login;

    protected Button $btn_submit_login;

    protected Button $btn_forgot_password;

    protected string $state_email = '';

    protected string $store_token = '';

    protected Image $img_1;

    public function __construct(
        protected LoginActionInterface $loginAction
    ) {
        parent::__construct();
    }

    protected function startingUI(): Container
    {
        $this->configureIdentifierInput();

        if (config('app.env') === 'local') {
            $rawDefaultEmail = config('usim.users.root.email', '');
            $defaultEmail = is_string($rawDefaultEmail) ? $rawDefaultEmail : '';
            $rawDefaultPassword = config('usim.users.root.password', '');
            $password = is_string($rawDefaultPassword) ? $rawDefaultPassword : '';

            $email = $this->state_email !== '' ? $this->state_email : $defaultEmail;

            $this->login_email->value($email);
            $this->login_password->value($password);
        }

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->configureIdentifierInput();

        if (isset($this->lbl_login_result)) {
            $this->lbl_login_result->text('')->style('');
        }
    }

    /** @param array<string, mixed> $params */
    public function onNavigateForgotPassword(array $params = []): void
    {
        if ($this->isOpenedAsModal()) {
            $this->closeModalAndNavigate(ForgotPassword::class);

            return;
        }

        $this->redirect('/auth/forgot-password');
    }

    /** @param array<string, mixed> $params */
    public function onSubmitLogin(array $params): void
    {
        try {
            $credentials = LoginRequest::validateData($params);
        } catch (ValidationException $e) {
            $message = t('service.auth.login.validation_errors');
            event(new UsimEvent('login_failed', [
                'email' => is_string($params['login_email'] ?? ($params['email'] ?? null)) ? ($params['login_email'] ?? $params['email']) : '',
                'message' => $message,
                'errors' => $e->errors(),
            ]));

            return;
        }

        $this->state_email = $credentials['email'];

        $loginCredentials = new LoginCredentials(
            email: $credentials['email'],
            password: $credentials['password'],
            remember: $credentials['remember'],
        );

        $this->loginAction->execute($loginCredentials, startSession: true);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onLoggedUser(array $params): void
    {
        $token = $params['token'] ?? null;
        if (\is_string($token) && $token !== '') {
            $this->store_token = $token;
        }

        $message = \is_string($params['message'] ?? null)
            ? $params['message']
            : t('service.auth.login.success');

        $this->toast(
            message: $message,
            type: 'success'
        );

        if (isset($this->lbl_login_result)) {
            $this->lbl_login_result->text($message)->style('success');
        }

        /** @var class-string<Screen>|string|null $homeScreen */
        $homeScreen = $params['home_screen'] ?? null;

        if ($this->isOpenedAsModal()) {
            if (\is_string($homeScreen) && class_exists($homeScreen) && is_subclass_of($homeScreen, Screen::class)) {
                $this->closeModalAndNavigate($homeScreen);
            } else {
                $this->closeModal();
            }

            return;
        }

        $rawRedirect = $this->query('redirect');
        if (! is_string($rawRedirect) && session()->isStarted()) {
            $rawRedirect = session()->pull('url.intended');
        }

        if (is_string($rawRedirect) && $rawRedirect !== '' && ! static::isNonIntendedAuthRoute($rawRedirect)) {
            if (str_starts_with($rawRedirect, '/') && ! str_starts_with($rawRedirect, '//')) {
                $this->redirect($rawRedirect);

                return;
            }
        }

        if (\is_string($homeScreen) && class_exists($homeScreen) && is_subclass_of($homeScreen, Screen::class)) {
            $this->showInto($homeScreen, force: true, updateBrowserUrl: true);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onLoginFailed(array $params): void
    {
        $message = \is_string($params['message'] ?? null)
            ? $params['message']
            : t('service.auth.login.invalid_credentials');

        $this->toast(
            message: $message,
            type: 'error'
        );

        if (isset($this->lbl_login_result)) {
            $this->lbl_login_result->text($message)->style('error');
        }
    }

    public function onCloseLoginDialog(): void
    {
        if ($this->isOpenedAsModal()) {
            $this->closeModal();

            return;
        }

        $this->showInto(Home::class, force: true, updateBrowserUrl: true);
    }

    private function configureIdentifierInput(): void
    {
        $usernameConfig = UsimConfig::identity()->username;
        if ($usernameConfig->enabled && $usernameConfig->allowLogin) {
            $label = $this->translateKeyOrFallback('screens.auth.login.identifier.label', 'Email or username');
            $placeholder = $this->translateKeyOrFallback('screens.auth.login.identifier.placeholder', 'user@example.com or @username');
            $this->login_email
                ->type('text')
                ->autocomplete('username')
                ->label($label)
                ->placeholder($placeholder);

            return;
        }

        $this->login_email
            ->type('email')
            ->autocomplete('email')
            ->label(t('screens.auth.login.email.label'))
            ->placeholder(t('screens.auth.login.email.placeholder'));
    }

    private function translateKeyOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
