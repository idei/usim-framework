<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Requests\Auth;

use Idei\Usim\Http\Requests\UIRequest;

class ForgotPasswordRequest extends UIRequest
{
    public protected(set) string $email = '';

    protected bool $toastFirstError = true;

    protected function prepareForValidation(): void
    {
        $rawEmail = $this->input('email');

        $this->merge([
            'email' => is_string($rawEmail) ? trim($rawEmail) : '',
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => t('screens.auth.forgot_password.validation.email_required'),
        ];
    }
}
