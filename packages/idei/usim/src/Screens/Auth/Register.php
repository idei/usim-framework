<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Auth;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\Label;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Contracts\AuthSessionServiceInterface;
use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UserInvitationServiceInterface;
use Idei\Usim\DTOs\Persistence\UserInvitationRecord;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\DTOs\RegistrationResult;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Http\Requests\Auth\RegisterRequest;
use Idei\Usim\Screen;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Idei\Usim\Services\Auth\RegistrationOnboardingResolver;
use Idei\Usim\Support\FakeDataHelper;
use Idei\Usim\Support\ScreenRootRegistry;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

class Register extends Screen
{
    public static Visibility $visibility = Visibility::GUEST;

    protected NewLabel $lbl_title;

    protected Button $btn_close_modal;

    protected Button $btn_toggle_invitation;

    protected Container $cnt_invitation_box;

    protected Input $input_invitation_code;

    protected Button $btn_apply_invitation;

    protected NewLabel $lbl_invitation_status;

    protected Input $name;

    protected Uploader $uploader_profile;

    protected Input $username;

    protected Input $email;

    protected Input $password;

    protected Checkbox $accept_terms;

    protected Button $btn_terms;

    protected Label $lbl_register_result;

    protected Button $btn_cancel_register;

    protected Button $btn_submit_register;

    protected string $store_token = '';

    protected string $state_invitation_code = '';

    protected bool $state_invitation_open = false;

    public function __construct(
        protected RegisterActionInterface $registerAction,
        protected AuthSessionServiceInterface $authSessionService,
        protected UserInvitationServiceInterface $invitationService,
        protected UserRepositoryInterface $userRepository,
    ) {
        parent::__construct();
    }

    public function getAppliedInvitationCode(): string
    {
        return $this->state_invitation_code;
    }

    public function getUsernameInput(): ?Input
    {
        return $this->username ?? null;
    }

    public function getEmailInput(): ?Input
    {
        return $this->email ?? null;
    }

    protected function startingUI(): Container
    {
        $this->configureUsernameField();
        $this->configurePasswordField();
        $this->configureInvitationField();

        $fakeData = config('app.env') === 'local';
        if ($fakeData) {
            $userData = FakeDataHelper::userData(['registered']);
            $this->name->value($userData['name']);
            if (UsimConfig::identity()->username->enabled) {
                $this->username->value($userData['username']);
            }
            $this->email->value($userData['email']);
            $this->password->value($userData['password']);
        }

        $this->accept_terms->checked($fakeData);
        $this->btn_close_modal->visible($this->isOpenedAsModal());

        $queryCode = $this->query('invitation');
        if (UsimConfig::invitationsEnabled() && is_string($queryCode) && trim($queryCode) !== '') {
            $this->state_invitation_open = true;
            $this->cnt_invitation_box->visible(true);
            $this->input_invitation_code->value(trim($queryCode));
            $this->tryApplyInvitationCode(trim($queryCode), silentToast: true);
        }

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->configureUsernameField();
        $this->configurePasswordField();
        $this->configureInvitationField();

        if (isset($this->lbl_register_result)) {
            $this->lbl_register_result->text('')->style('')->visible(false);
        }
    }

    protected function beforeEmailVerificationRequest(string $email, Input $input): ?string
    {
        if ($this->userRepository->emailExists($email)) {
            return t('screens.auth.register.email_already_registered');
        }

        return null;
    }

    public function onToggleInvitation(): void
    {
        if (! UsimConfig::invitationsEnabled()) {
            return;
        }

        $this->state_invitation_open = ! $this->state_invitation_open;
        $this->cnt_invitation_box->visible($this->state_invitation_open);
    }

    public function onApplyInvitation(?string $input_invitation_code = null): void
    {
        if (! UsimConfig::invitationsEnabled()) {
            return;
        }

        $code = is_string($input_invitation_code) ? trim($input_invitation_code) : '';
        $this->tryApplyInvitationCode($code, silentToast: false);
    }

    public function onSubmitRegister(RegisterRequest $request): void
    {
        $invitation = $request->resolvedInvitation();
        $onboarding = RegistrationOnboardingResolver::resolveForSelfRegistration($invitation);
        $profileImage = $this->resolveOptionalProfileImage($request);

        $registerData = $this->buildRegisterData($request, $onboarding, $profileImage);
        $result = $this->registerAction->execute($registerData);

        if (! $result->isSuccess()) {
            if (isset($result->errors['username'][0])) {
                $this->username->error($result->errors['username'][0]);
            }
            $message = $this->flattenErrorsMessage($result->message, $result->errors);
            $this->toast($message, type: 'error');
            $this->lbl_register_result->text($message)->style('error')->visible(true);

            return;
        }

        $this->consumeVerifiedEmail($this->email, $request->email);
        $normalizedUsername = $request->normalizedUsername();
        if ($normalizedUsername !== null) {
            $this->consumeVerifiedUsername($this->username, $normalizedUsername);
        }

        $user = $result->user;
        if ($invitation instanceof UserInvitationRecord) {
            $userId = $user instanceof Model ? $user->getKey() : null;
            $this->invitationService->markUsed($invitation, is_int($userId) || is_string($userId) ? $userId : null);
            $this->state_invitation_code = '';
        }

        $this->toast($result->message, type: 'success');
        $this->lbl_register_result->text($result->message)->style('success')->visible(true);

        $this->afterRegistrationSucceeded($request, $result, $onboarding);

        if ($user instanceof Authenticatable) {
            if ($result->token !== null) {
                $this->store_token = $result->token;
            }

            $this->notifyTopicChanged(UserMasterDetailService::TOPIC, [
                'operation' => 'registered',
                'email' => $request->email,
                'version' => (string) microtime(true),
            ]);

            $activeUnit = is_string($result->data['active_unit'] ?? null)
                ? $result->data['active_unit']
                : $onboarding['unit'];

            $this->authSessionService->establishSession($user, $activeUnit, $result->token);

            if ($this->isOpenedAsModal()) {
                $this->closeModal();
            }
        }
    }

    public function onOpenTermsAndConditions(): void
    {
        $termsClass = ScreenRootRegistry::resolveScreenClass('auth/legal-terms') ?? LegalTerms::class;
        $this->openModal($termsClass);
    }

    public function onCloseRegisterDialog(): void
    {
        if (isset($this->username) && $this->username->isUsernameVerifyEnabled()) {
            $this->releaseUsernameReservation($this->username);
        }

        if ($this->isOpenedAsModal()) {
            $this->closeModal();

            return;
        }

        $homeClass = ScreenRootRegistry::resolveScreenClass('home');
        if ($homeClass !== null) {
            $this->showInto($homeClass, force: true, updateBrowserUrl: true);

            return;
        }

        $this->redirect('/');
    }

    /**
     * Hook for extended subclasses to customize the RegisterData DTO before executing registration.
     *
     * @param  array{roles: list<string>, unit: string}  $onboarding
     */
    protected function buildRegisterData(RegisterRequest $request, array $onboarding, ?string $profileImage): RegisterData
    {
        return $request->toRegisterData(
            roles: $onboarding['roles'],
            unit: $onboarding['unit'],
            profileImage: $profileImage,
        );
    }

    /**
     * Hook for extended subclasses to persist extra domain fields (e.g. UserProfile) after registration.
     *
     * @param  array{roles: list<string>, unit: string}  $onboarding
     */
    protected function afterRegistrationSucceeded(RegisterRequest $request, RegistrationResult $result, array $onboarding): void
    {
        // Subclasses may override
    }

    protected function configurePasswordField(): void
    {
        $passwordConfig = UsimConfig::identity()->password;
        $this->password->passwordPolicy($passwordConfig);
    }

    protected function configureUsernameField(): void
    {
        $usernameConfig = UsimConfig::identity()->username;
        $this->username
            ->visible($usernameConfig->enabled)
            ->required($usernameConfig->enabled && $usernameConfig->required)
            ->verifyUsername($usernameConfig->enabled)
            ->minlength($usernameConfig->minLength)
            ->maxlength($usernameConfig->maxLength)
            ->label($this->translateKeyOrFallback('screens.auth.register.username.label', 'Username'))
            ->placeholder($this->translateKeyOrFallback('screens.auth.register.username.placeholder', 'e.g. john_smith'));
    }

    private function translateKeyOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }

    private function resolveOptionalProfileImage(RegisterRequest $request): ?string
    {
        $confirmed = $this->uploader_profile->confirm($request, 'images');

        if (is_string($confirmed) && trim($confirmed) !== '') {
            return trim($confirmed);
        }

        if (is_array($confirmed) && isset($confirmed[0]) && is_string($confirmed[0]) && trim($confirmed[0]) !== '') {
            return trim($confirmed[0]);
        }

        return null;
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function flattenErrorsMessage(string $fallback, array $errors): string
    {
        $messages = [];
        foreach ($errors as $fieldErrors) {
            foreach ($fieldErrors as $err) {
                $messages[] = $err;
            }
        }

        return $messages !== [] ? implode(' ', $messages) : $fallback;
    }

    private function configureInvitationField(): void
    {
        $enabled = UsimConfig::invitationsEnabled();
        $this->btn_toggle_invitation->visible($enabled);

        if (! $enabled) {
            $this->state_invitation_open = false;
            $this->state_invitation_code = '';
            $this->cnt_invitation_box->visible(false);
            $this->lbl_invitation_status->text('')->visible(false);
        }
    }

    private function tryApplyInvitationCode(string $code, bool $silentToast): void
    {
        $this->input_invitation_code->error(null);

        if ($code === '') {
            $this->state_invitation_code = '';
            $this->lbl_invitation_status->text('')->visible(false);

            return;
        }

        $invitation = $this->invitationService->findActiveByCode($code);
        if (! $invitation instanceof UserInvitationRecord) {
            $this->state_invitation_code = '';
            $this->lbl_invitation_status->text('')->visible(false);
            $error = t('screens.auth.register.invitation.invalid');
            $this->input_invitation_code->error($error);
            if (! $silentToast) {
                $this->toast($error, type: 'error');
            }

            return;
        }

        $this->state_invitation_code = $invitation->code;
        $this->input_invitation_code->value($invitation->code);
        $statusText = t('screens.auth.register.invitation.applied', [
            'roles' => implode(', ', $invitation->roles),
            'unit' => $invitation->unitSlug,
        ]);
        $this->lbl_invitation_status->text($statusText)->visible(true);

        if (! $silentToast) {
            $this->toast($statusText, type: 'success');
        }
    }
}
