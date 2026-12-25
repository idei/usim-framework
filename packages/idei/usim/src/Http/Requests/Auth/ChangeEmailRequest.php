<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Requests\Auth;

use Closure;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Http\Requests\UIRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class ChangeEmailRequest extends UIRequest
{
    public protected(set) string $current_password = '';

    public protected(set) string $new_email = '';

    protected bool $toastFirstError = true;

    /**
     * @var array<string, string>
     */
    protected array $map = [
        'current_password' => 'input_current_password',
        'new_email' => 'input_new_email',
    ];

    protected function prepareForValidation(): void
    {
        $rawPassword = $this->input('current_password');
        $rawEmail = $this->input('new_email');

        $this->merge([
            'current_password' => is_string($rawPassword) ? $rawPassword : '',
            'new_email' => is_string($rawEmail) ? mb_strtolower(trim($rawEmail)) : '',
        ]);
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    public function rules(): array
    {
        $user = Auth::user();
        $userRepository = app(UserRepositoryInterface::class);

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
                        $fail($this->translateOrFallback('screens.auth.profile.change_email.errors.invalid_password', 'The current password is incorrect.'));
                    }
                },
            ],
            'new_email' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail) use ($user, $userRepository): void {
                    if (! $user instanceof Model) {
                        $fail($this->translateOrFallback('screens.auth.profile.toast.unauthenticated', 'You must be signed in.'));

                        return;
                    }

                    $email = is_string($value) ? $value : '';
                    if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $fail(t('usim.component.input.verification.errors.invalid_email'));

                        return;
                    }

                    $rawCurrentEmail = $user->getAttribute('email');
                    $currentEmail = is_string($rawCurrentEmail) ? mb_strtolower(trim($rawCurrentEmail)) : '';
                    if ($currentEmail === $email) {
                        $fail($this->translateOrFallback('screens.auth.profile.change_email.errors.same_email', 'The new email must be different from your current email.'));

                        return;
                    }

                    $key = $user->getKey();
                    $ignoreId = is_int($key) || is_string($key) ? $key : null;
                    if ($userRepository->emailExists($email, ignoreId: $ignoreId)) {
                        $fail($this->translateOrFallback('screens.auth.profile.change_email.errors.email_taken', 'This email address is already in use by another account.'));
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => $this->translateOrFallback('screens.auth.profile.change_email.errors.invalid_password', 'The current password is incorrect.'),
            'new_email.required' => t('usim.component.input.verification.errors.invalid_email'),
        ];
    }

    private function translateOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
