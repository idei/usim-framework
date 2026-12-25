<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Requests\Auth;

use Closure;
use Idei\Usim\Http\Requests\UIRequest;
use Idei\Usim\Services\Auth\PasswordPolicyValidator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class ChangePasswordRequest extends UIRequest
{
    public protected(set) string $current_password = '';

    public protected(set) string $new_password = '';

    public protected(set) string $password_confirmation = '';

    protected bool $toastFirstError = true;

    /**
     * @var array<string, string>
     */
    protected array $map = [
        'current_password' => 'input_pwd_current',
        'new_password' => 'input_pwd_new',
        'password_confirmation' => 'input_pwd_confirmation',
    ];

    protected function prepareForValidation(): void
    {
        $rawCurrent = $this->input('current_password');
        $rawNew = $this->input('new_password');
        $hasConfirmation = array_key_exists('input_pwd_confirmation', $this->rawParameters)
            && is_string($this->rawParameters['input_pwd_confirmation']);

        $current = is_string($rawCurrent) ? $rawCurrent : '';
        $new = is_string($rawNew) ? $rawNew : '';
        $confirmation = $hasConfirmation
            ? (string) $this->rawParameters['input_pwd_confirmation']
            : $new;

        $this->merge([
            'current_password' => $current,
            'new_password' => $new,
            'password_confirmation' => $confirmation,
        ]);
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    public function rules(): array
    {
        $user = Auth::user();

        return [
            'current_password' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                    if (! $user instanceof Model) {
                        $fail($this->translateOrFallback('screens.auth.profile.toast.unauthenticated', 'You must be signed in.'));

                        return;
                    }

                    $storedPassword = $user->getAttribute('password');
                    $currentPassword = is_string($value) ? $value : '';
                    if ($currentPassword === '' || ! is_string($storedPassword) || ! Hash::check($currentPassword, $storedPassword)) {
                        $fail($this->translateOrFallback('screens.auth.profile.change_password.errors.invalid_current', 'The current password is incorrect.'));
                    }
                },
            ],
            'new_password' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $newPassword = is_string($value) ? $value : '';
                    $passwordError = PasswordPolicyValidator::validate($newPassword);
                    if ($passwordError !== null) {
                        $fail($passwordError);

                        return;
                    }

                    $currentPassword = is_string($this->input('current_password')) ? $this->input('current_password') : '';
                    if ($newPassword === $currentPassword) {
                        $fail($this->translateOrFallback('screens.auth.profile.change_password.errors.same_password', 'The new password must be different from your current password.'));

                        return;
                    }

                    $confirmation = is_string($this->input('password_confirmation')) ? $this->input('password_confirmation') : '';
                    if ($newPassword !== $confirmation) {
                        $fail($this->translateOrFallback('screens.auth.profile.change_password.errors.mismatch', 'The new passwords do not match.'));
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
        return [
            'current_password.required' => $this->translateOrFallback('screens.auth.profile.change_password.errors.invalid_current', 'The current password is incorrect.'),
        ];
    }

    private function translateOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
