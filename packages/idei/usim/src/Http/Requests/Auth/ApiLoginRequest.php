<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Requests\Auth;

use Closure;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ApiLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string|list<string|Closure>>
     */
    public function rules(): array
    {
        return [
            'email' => self::identifierRules(),
            'password' => 'required|string',
            'remember' => 'boolean',
        ];
    }

    /**
     * Shared identifier validation rules supporting email or optional @username login.
     *
     * @return string|list<string|Closure>
     */
    public static function identifierRules(): string|array
    {
        $usernameConfig = UsimConfig::identity()->username;
        if (! $usernameConfig->enabled || ! $usernameConfig->allowLogin) {
            return 'required|email';
        }

        return [
            'required',
            'string',
            'max:255',
            static function (string $attribute, mixed $value, Closure $fail) use ($usernameConfig): void {
                if (! is_string($value)) {
                    $fail(t('validation.required', ['attribute' => $attribute]));

                    return;
                }

                $trimmed = trim($value);
                $withoutLeadingAt = ltrim($trimmed, '@');
                if (str_contains($withoutLeadingAt, '@')) {
                    if (! filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
                        $fail(t('validation.email', ['attribute' => $attribute]));
                    }

                    return;
                }

                $usernameError = UsernameNormalizer::validate($trimmed, $usernameConfig, allowReserved: true);
                if ($usernameError !== null) {
                    $fail($usernameError);
                }
            },
        ];
    }

    /**
     * Normalize credentials from screen parameters or HTTP request data.
     *
     * @param  array<string, mixed>  $data
     * @return array{email: mixed, password: mixed, remember: bool}
     */
    public static function normalize(array $data): array
    {
        return [
            'email' => $data['email'] ?? $data['login_email'] ?? null,
            'password' => $data['password'] ?? $data['login_password'] ?? null,
            'remember' => filter_var($data['remember'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * Validate an arbitrary array against login rules.
     *
     * @param  array<string, mixed>  $data
     * @return array{email: string, password: string, remember: bool}
     *
     * @throws ValidationException
     */
    public static function validateData(array $data): array
    {
        $normalized = self::normalize($data);

        /** @var array{email: string, password: string, remember: bool} */
        return Validator::make($normalized, (new self)->rules())->validate();
    }
}
