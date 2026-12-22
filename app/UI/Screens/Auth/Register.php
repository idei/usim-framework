<?php

declare(strict_types=1);

// @usim: feature="admin", type="screen"

namespace App\UI\Screens\Auth;

use App\Models\User;
use App\Services\Auth\AuthSessionService;
use App\UI\Screens\Home;
use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\Label;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UserInvitationServiceInterface;
use Idei\Usim\DTOs\Persistence\UserInvitationRecord;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screen;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Idei\Usim\Services\Auth\PasswordPolicyValidator;
use Idei\Usim\Services\Auth\RegistrationOnboardingResolver;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\FakeDataHelper;
use Idei\Usim\Support\UsimConfig;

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
        protected AuthSessionService $authSessionService,
        protected UserInvitationServiceInterface $invitationService,
        protected UserRepositoryInterface $userRepository,
    ) {
        parent::__construct();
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

    /**
     * @param  array<string, mixed>  $params
     */
    public function onApplyInvitation(array $params = []): void
    {
        if (! UsimConfig::invitationsEnabled()) {
            return;
        }

        $code = is_string($params['input_invitation_code'] ?? null)
            ? trim($params['input_invitation_code'])
            : '';

        $this->tryApplyInvitationCode($code, silentToast: false);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSubmitRegister(array $params): void
    {
        if (! (bool) ($params['accept_terms'] ?? false)) {
            $this->toast(t('screens.auth.register.terms_required'), type: 'error');

            return;
        }

        $this->username->error(null);
        $this->password->error(null);

        $name = is_string($params['name'] ?? null) ? trim($params['name']) : '';
        $rawUsername = is_string($params['username'] ?? null) ? $params['username'] : null;
        $email = is_string($params['email'] ?? null) ? mb_strtolower(trim($params['email'])) : '';
        $password = is_string($params['password'] ?? null) ? $params['password'] : '';
        $passwordConfirmation = array_key_exists('password_confirmation', $params) && is_string($params['password_confirmation'])
            ? $params['password_confirmation']
            : $password;

        $passwordError = PasswordPolicyValidator::validate($password);
        if ($passwordError !== null) {
            $this->password->error($passwordError);
            $this->toast($passwordError, type: 'error');

            return;
        }

        if ($password !== $passwordConfirmation) {
            $mismatchMessage = t('validation.confirmed', ['attribute' => $this->translateKeyOrFallback('screens.auth.register.password.label', 'password')]);
            $this->password->error($mismatchMessage);
            $this->toast($mismatchMessage, type: 'error');

            return;
        }

        $usernameConfig = UsimConfig::identity()->username;
        $normalizedUsername = null;
        if ($usernameConfig->enabled) {
            $usernameError = UsernameNormalizer::validate($rawUsername, $usernameConfig);
            if ($usernameError !== null) {
                $this->username->error($usernameError)->verificationError($usernameError);
                $this->toast($usernameError, type: 'error');

                return;
            }

            $normalizedUsername = UsernameNormalizer::normalize($rawUsername);
            if ($normalizedUsername !== null) {
                if (! $this->isUsernameInputVerified($this->username, $normalizedUsername)) {
                    $notVerifiedMsg = t('usim.component.input.username_verification.errors.not_verified');
                    $this->username->error($notVerifiedMsg)->verificationError($notVerifiedMsg);
                    $this->toast($notVerifiedMsg, type: 'error');

                    return;
                }

                if ($this->userRepository->usernameExists($normalizedUsername)) {
                    $takenMessage = $this->translateKeyOrFallback('screens.auth.register.username.taken', 'This username is already taken.');
                    $this->username->error($takenMessage)->verificationError($takenMessage);
                    $this->toast($takenMessage, type: 'error');

                    return;
                }
            }
        }

        if (! $this->isEmailInputVerified($this->email, $email)) {
            $message = t('usim.component.input.verification.errors.not_verified');
            $this->email->error($message)->verificationError($message);
            $this->toast($message, type: 'error');

            return;
        }

        $invitation = $this->resolveSubmittedInvitation($params);
        if ($invitation === false) {
            return;
        }

        $onboarding = RegistrationOnboardingResolver::resolveForSelfRegistration($invitation);
        $profileImage = $this->resolveOptionalProfileImage($params);

        $result = $this->registerAction->execute(new RegisterData(
            name: $name,
            email: $email,
            password: $password,
            passwordConfirmation: $passwordConfirmation,
            roles: $onboarding['roles'],
            unit: $onboarding['unit'],
            emailVerified: true,
            profileImage: $profileImage,
            username: $normalizedUsername,
        ));

        if (! $result->isSuccess()) {
            if (isset($result->errors['username'][0])) {
                $this->username->error($result->errors['username'][0]);
            }
            $message = $this->flattenErrorsMessage($result->message, $result->errors);
            $this->toast($message, type: 'error');
            $this->lbl_register_result->text($message)->style('error')->visible(true);

            return;
        }

        $this->consumeVerifiedEmail($this->email, $email);
        if ($normalizedUsername !== null) {
            $this->consumeVerifiedUsername($this->username, $normalizedUsername);
        }

        $user = $result->user;
        if ($invitation instanceof UserInvitationRecord) {
            $this->invitationService->markUsed($invitation, $user instanceof User ? $user->id : null);
            $this->state_invitation_code = '';
        }

        $this->toast($result->message, type: 'success');
        $this->lbl_register_result->text($result->message)->style('success')->visible(true);

        if ($user instanceof User) {
            if ($result->token !== null) {
                $this->store_token = $result->token;
            }

            $this->notifyTopicChanged(UserMasterDetailService::TOPIC, [
                'operation' => 'registered',
                'email' => $email,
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

    /**
     * @param  array<string, mixed>  $params
     */
    public function onOpenTermsAndConditions(array $params = []): void
    {
        $this->openModal(LegalTerms::class);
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

        $this->showInto(Home::class, force: true, updateBrowserUrl: true);
    }

    private function configurePasswordField(): void
    {
        $passwordConfig = UsimConfig::identity()->password;
        $this->password->passwordPolicy($passwordConfig);
    }

    private function configureUsernameField(): void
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

    /**
     * @param  array<string, mixed>  $params
     */
    private function resolveOptionalProfileImage(array $params): ?string
    {
        $confirmed = $this->uploader_profile->confirm($params, 'images');

        if (is_string($confirmed) && trim($confirmed) !== '') {
            return trim($confirmed);
        }

        if (is_array($confirmed) && isset($confirmed[0]) && is_string($confirmed[0]) && trim($confirmed[0]) !== '') {
            return trim($confirmed[0]);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return UserInvitationRecord|null|false
     */
    private function resolveSubmittedInvitation(array $params): UserInvitationRecord|null|false
    {
        if (! UsimConfig::invitationsEnabled()) {
            return null;
        }

        $typedCode = is_string($params['input_invitation_code'] ?? null)
            ? trim($params['input_invitation_code'])
            : '';
        $candidateCode = $typedCode !== '' ? $typedCode : $this->state_invitation_code;

        if ($candidateCode === '') {
            return null;
        }

        $invitation = $this->invitationService->findActiveByCode($candidateCode);
        if (! $invitation instanceof UserInvitationRecord) {
            $message = t('screens.auth.register.invitation.invalid');
            $this->input_invitation_code->error($message);
            $this->toast($message, type: 'error');

            return false;
        }

        return $invitation;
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
