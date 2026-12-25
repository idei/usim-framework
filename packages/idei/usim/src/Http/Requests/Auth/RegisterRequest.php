<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Requests\Auth;

use Closure;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UserInvitationServiceInterface;
use Idei\Usim\DTOs\Persistence\UserInvitationRecord;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\Http\Requests\UIRequest;
use Idei\Usim\Screens\Auth\Register;
use Idei\Usim\Services\Auth\PasswordPolicyValidator;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\UsimConfig;

class RegisterRequest extends UIRequest
{
    public protected(set) string $name = '';

    public protected(set) ?string $username = null;

    public protected(set) string $email = '';

    public protected(set) string $password = '';

    public protected(set) string $password_confirmation = '';

    public protected(set) bool $accept_terms = false;

    public protected(set) ?string $invitation_code = null;

    protected bool $toastFirstError = true;

    /**
     * @var array<string, string>
     */
    protected array $map = [
        'invitation_code' => 'input_invitation_code',
    ];

    protected ?string $resolvedNormalizedUsername = null;

    protected ?UserInvitationRecord $resolvedInvitationRecord = null;

    protected function prepareForValidation(): void
    {
        $rawName = $this->input('name');
        $rawUsername = $this->input('username');
        $rawEmail = $this->input('email');
        $rawPassword = $this->input('password');
        $hasConfirmation = array_key_exists('password_confirmation', $this->rawParameters);
        $rawConfirmation = $hasConfirmation && is_string($this->rawParameters['password_confirmation'])
            ? $this->rawParameters['password_confirmation']
            : (is_string($rawPassword) ? $rawPassword : '');

        $typedCode = is_string($this->input('invitation_code')) ? trim($this->input('invitation_code')) : '';
        $appliedCode = '';
        if ($this->screen instanceof Register) {
            $appliedCode = $this->screen->getAppliedInvitationCode();
        }
        $candidateCode = $typedCode !== '' ? $typedCode : $appliedCode;

        $this->merge([
            'name' => is_string($rawName) ? trim($rawName) : '',
            'username' => is_string($rawUsername) ? $rawUsername : null,
            'email' => is_string($rawEmail) ? mb_strtolower(trim($rawEmail)) : '',
            'password' => is_string($rawPassword) ? $rawPassword : '',
            'password_confirmation' => $rawConfirmation,
            'accept_terms' => (bool) $this->input('accept_terms', false),
            'invitation_code' => $candidateCode !== '' ? $candidateCode : null,
        ]);
    }

    /**
     * @return array<string, string|list<string|Closure>>
     */
    public function rules(): array
    {
        $usernameConfig = UsimConfig::identity()->username;
        $userRepository = app(UserRepositoryInterface::class);
        $invitationService = app(UserInvitationServiceInterface::class);

        $rules = [
            'accept_terms' => ['accepted'],
            'name' => ['required', 'string', 'max:100'],
            'password' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $password = is_string($value) ? $value : '';
                    $passwordError = PasswordPolicyValidator::validate($password);
                    if ($passwordError !== null) {
                        $fail($passwordError);

                        return;
                    }

                    $rawConfirmation = $this->input('password_confirmation');
                    $confirmation = is_string($rawConfirmation) ? $rawConfirmation : '';
                    if ($password !== $this->password_confirmation && $password !== $confirmation) {
                        $label = $this->translateKeyOrFallback('screens.auth.register.password.label', 'password');
                        $fail(t('validation.confirmed', ['attribute' => $label]));
                    }
                },
            ],
            'password_confirmation' => ['nullable', 'string'],
        ];

        if ($usernameConfig->enabled) {
            $rules['username'] = [
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail) use ($usernameConfig, $userRepository): void {
                    $rawUsername = is_string($value) ? $value : null;
                    $usernameError = UsernameNormalizer::validate($rawUsername, $usernameConfig);
                    if ($usernameError !== null) {
                        $fail($usernameError);

                        return;
                    }

                    $normalized = UsernameNormalizer::normalize($rawUsername);
                    $this->resolvedNormalizedUsername = $normalized;

                    if ($normalized === null) {
                        return;
                    }

                    if ($this->screen instanceof Register) {
                        $usernameInput = $this->screen->getUsernameInput();
                        if ($usernameInput !== null && ! $this->screen->isUsernameInputVerified($usernameInput, $normalized)) {
                            $fail(t('usim.component.input.username_verification.errors.not_verified'));

                            return;
                        }
                    }

                    if ($userRepository->usernameExists($normalized)) {
                        $fail($this->translateKeyOrFallback('screens.auth.register.username.taken', 'This username is already taken.'));
                    }
                },
            ];
        }

        $rules['email'] = [
            'required',
            'string',
            'email',
            'max:255',
            function (string $attribute, mixed $value, Closure $fail): void {
                $email = is_string($value) ? $value : '';
                if ($this->screen instanceof Register) {
                    $emailInput = $this->screen->getEmailInput();
                    if ($emailInput !== null && ! $this->screen->isEmailInputVerified($emailInput, $email)) {
                        $fail(t('usim.component.input.verification.errors.not_verified'));
                    }
                }
            },
        ];

        if (UsimConfig::invitationsEnabled()) {
            $rules['invitation_code'] = [
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail) use ($invitationService): void {
                    $code = is_string($value) ? trim($value) : '';
                    if ($code === '') {
                        $this->resolvedInvitationRecord = null;

                        return;
                    }

                    $invitation = $invitationService->findActiveByCode($code);
                    if (! $invitation instanceof UserInvitationRecord) {
                        $this->resolvedInvitationRecord = null;
                        $fail(t('screens.auth.register.invitation.invalid'));

                        return;
                    }

                    $this->resolvedInvitationRecord = $invitation;
                },
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'accept_terms.accepted' => t('screens.auth.register.terms_required'),
        ];
    }

    public function normalizedUsername(): ?string
    {
        if ($this->resolvedNormalizedUsername !== null) {
            return $this->resolvedNormalizedUsername;
        }

        if (! UsimConfig::identity()->username->enabled) {
            return null;
        }

        return UsernameNormalizer::normalize($this->username);
    }

    public function resolvedInvitation(): ?UserInvitationRecord
    {
        return $this->resolvedInvitationRecord;
    }

    /**
     * @param  list<string>  $roles
     */
    public function toRegisterData(array $roles, ?string $unit, ?string $profileImage): RegisterData
    {
        return new RegisterData(
            name: $this->name,
            email: $this->email,
            password: $this->password,
            passwordConfirmation: $this->password_confirmation,
            roles: $roles,
            unit: $unit,
            emailVerified: true,
            acceptTerms: $this->accept_terms,
            profileImage: $profileImage,
            username: $this->normalizedUsername(),
        );
    }

    private function translateKeyOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
