<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Requests\Auth;

use Closure;
use Idei\Usim\DTOs\LoginCredentials;
use Idei\Usim\Http\Requests\UIRequest;

class LoginRequest extends UIRequest
{
    public protected(set) string $email = '';

    public protected(set) string $password = '';

    public protected(set) bool $remember = false;

    /**
     * @var array<string, string>
     */
    protected array $map = [
        'email' => 'login_email',
        'password' => 'login_password',
    ];

    protected function prepareForValidation(): void
    {
        $rawEmail = $this->input('email');
        $rawPassword = $this->input('password');

        $this->merge([
            'email' => is_string($rawEmail) ? trim($rawEmail) : $rawEmail,
            'password' => is_string($rawPassword) ? $rawPassword : '',
            'remember' => filter_var($this->input('remember', false), FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    /**
     * @return array<string, string|list<string|Closure>>
     */
    public function rules(): array
    {
        return [
            'email' => ApiLoginRequest::identifierRules(),
            'password' => 'required|string',
            'remember' => 'boolean',
        ];
    }

    public function errorToastMessage(): ?string
    {
        return t('service.auth.login.validation_errors');
    }

    public function toCredentials(): LoginCredentials
    {
        return new LoginCredentials(
            email: $this->email,
            password: $this->password,
            remember: $this->remember,
        );
    }
}
