<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PasswordService
{
    /**
     * Send password reset link.
     *
     * @return array{
     *     status: 'error',
     *     message: string,
     *     errors: array<string, list<string>>
     * }|array{
     *     status: 'success',
     *     data: null,
     *     message: string
     * }
     */
    public function sendResetLink(string $email): array
    {
        $validator = Validator::make(['email' => $email], [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return [
                'status' => 'error',
                'message' => t('service.auth.password.validation_errors'),
                'errors' => array_map(static fn (array $m): array => array_values(array_map('strval', $m)), $validator->errors()->toArray()),
            ];
        }

        $modelClass = UsimUserModelResolver::resolveClass();
        $user = $modelClass::query()->where('email', $email)->first();

        if (! $user instanceof Model) {
            return [
                'status' => 'error',
                'message' => t('service.auth.password.user_not_found'),
                'errors' => ['email' => [t('service.auth.password.user_not_found')]],
            ];
        }

        $status = PasswordBroker::sendResetLink(['email' => $email]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return [
                'status' => 'success',
                'data' => null,
                'message' => t('service.auth.password.reset_link_sent'),
            ];
        }

        return [
            'status' => 'error',
            'message' => t('service.auth.password.reset_link_failed'),
            'errors' => ['email' => [t('service.auth.password.reset_link_failed')]],
        ];
    }

    /**
     * Reset password.
     *
     * @return array{
     *     status: 'error',
     *     message: string,
     *     errors: array<string, list<string>>
     * }|array{
     *     status: 'success',
     *     data: null,
     *     message: string
     * }
     */
    public function resetPassword(
        string $token,
        string $email,
        string $password,
        string $passwordConfirmation
    ): array {
        $validator = Validator::make([
            'token' => $token,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'token' => 'required',
            'email' => 'required|email',
            'password' => PasswordPolicyValidator::laravelRules(confirmed: true),
        ]);

        if ($validator->fails()) {
            return [
                'status' => 'error',
                'message' => t('service.auth.password.validation_errors'),
                'errors' => array_map(static fn (array $m): array => array_values(array_map('strval', $m)), $validator->errors()->toArray()),
            ];
        }

        $status = PasswordBroker::reset(
            [
                'email' => $email,
                'password' => $password,
                'password_confirmation' => $passwordConfirmation,
                'token' => $token,
            ],
            function (CanResetPassword $user, string $password): void {
                if ($user instanceof Model) {
                    $user->forceFill([
                        'password' => Hash::make($password),
                    ]);
                    if (method_exists($user, 'setRememberToken')) {
                        $user->setRememberToken(Str::random(60));
                    }
                    $user->save();
                }

                if ($user instanceof Authenticatable) {
                    event(new PasswordReset($user));
                }
            }
        );

        if ($status === PasswordBroker::PASSWORD_RESET) {
            return [
                'status' => 'success',
                'data' => null,
                'message' => t('service.auth.password.reset_success'),
            ];
        }

        return [
            'status' => 'error',
            'message' => t('service.auth.password.reset_failed'),
            'errors' => ['email' => [__(is_string($status) ? $status : null)]],
        ];
    }
}
