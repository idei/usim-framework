<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Requests\Auth;

use Closure;
use Idei\Usim\DTOs\ResetPasswordData;
use Idei\Usim\Http\Requests\UIRequest;
use Idei\Usim\Services\Auth\PasswordPolicyValidator;

class ResetPasswordRequest extends UIRequest
{
    public protected(set) string $token = '';

    public protected(set) string $email = '';

    public protected(set) string $password = '';

    public protected(set) string $password_confirmation = '';

    public protected(set) int $expires = 0;

    protected bool $toastFirstError = true;

    /**
     * @var array<string, string>
     */
    protected array $map = [
        'token' => 'reset_token',
        'email' => 'reset_email',
    ];

    protected function prepareForValidation(): void
    {
        $tokenRaw = $this->rawParameters['reset_token'] ?? $this->rawParameters['token'] ?? '';
        $token = is_scalar($tokenRaw) ? (string) $tokenRaw : '';

        $emailRaw = $this->rawParameters['reset_email'] ?? $this->rawParameters['email'] ?? '';
        $email = is_scalar($emailRaw) ? (string) $emailRaw : '';

        $expiresRaw = $this->rawParameters['expires'] ?? $this->query('expires', request()->query('expires', 0));
        $expires = is_numeric($expiresRaw) ? (int) $expiresRaw : 0;

        $passwordRaw = $this->rawParameters['password'] ?? '';
        $password = is_scalar($passwordRaw) ? (string) $passwordRaw : '';

        $hasConfirmation = array_key_exists('password_confirmation', $this->rawParameters)
            && is_scalar($this->rawParameters['password_confirmation']);
        $passwordConfirmation = $hasConfirmation
            ? (string) $this->rawParameters['password_confirmation']
            : $password;

        $this->merge([
            'token' => $token,
            'email' => $email,
            'expires' => $expires,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ]);
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string'],
            'expires' => [
                'integer',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    $expires = is_numeric($value) ? (int) $value : 0;
                    if ($expires > 0 && now()->timestamp > $expires) {
                        $fail(t('screens.auth.reset_password.errors.link_expired'));
                    }
                },
            ],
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

                    $confirmation = is_string($this->input('password_confirmation')) ? $this->input('password_confirmation') : '';
                    if ($password !== $confirmation) {
                        $fail(t('screens.auth.reset_password.validation.mismatch'));
                    }
                },
            ],
            'password_confirmation' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $invalid = t('screens.auth.reset_password.errors.invalid_link');

        return [
            'token.required' => $invalid,
            'email.required' => $invalid,
        ];
    }

    public function toResetPasswordData(): ResetPasswordData
    {
        return new ResetPasswordData(
            token: $this->token,
            email: $this->email,
            password: $this->password,
            passwordConfirmation: $this->password_confirmation,
            expires: $this->expires,
        );
    }
}
