<?php

// @usim: feature="admin", type="service"

namespace App\Services\Auth;

use App\Models\User;
use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\DTOs\RegistrationResult;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Services\Auth\PasswordPolicyValidator;
use Idei\Usim\Services\Auth\RegistrationOnboardingResolver;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class RegisterService implements RegisterActionInterface
{
    public function __construct(
        protected AuthSessionService $authSessionService
    ) {}

    /**
     * @param  array<string>  $roles
     * @return array{
     *  status: string,
     *  message: string,
     *  user?: User,
     *  data?: array<string, mixed>,
     *  errors?: array<string, array<string>>}
     */
    public function register(
        string $name,
        string $email,
        string $password,
        string $passwordConfirmation,
        array $roles = ['registered'],
        ?string $unit = null,
        ?string $profileImage = null,
        bool $emailVerified = true,
        ?string $username = null,
    ): array {
        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => 'required|string|max:100',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => PasswordPolicyValidator::laravelRules(confirmed: true),
        ]);

        /** @var array<string, list<string>> $errors */
        $errors = $validator->fails() ? $validator->errors()->toArray() : [];

        $normalizedUsername = UsernameNormalizer::normalize($username);
        $usernameConfig = UsimConfig::identity()->username;
        $usersTable = (new User)->getTable();
        $hasUsernameColumn = Schema::hasColumn($usersTable, 'username');

        if ($usernameConfig->enabled) {
            $usernameError = UsernameNormalizer::validate($username, $usernameConfig);
            if ($usernameError !== null) {
                $errors['username'] = [$usernameError];
            } elseif ($normalizedUsername !== null && $hasUsernameColumn && User::where('username', $normalizedUsername)->exists()) {
                $errors['username'] = [t('validation.unique', ['attribute' => 'username'])];
            }
        }

        if ($errors !== []) {
            return [
                'status' => 'error',
                'message' => t('service.auth.register.validation_errors'),
                'errors' => $errors,
            ];
        }

        $normalizedProfileImage = is_string($profileImage) && trim($profileImage) !== ''
            ? trim($profileImage)
            : null;

        $assignment = RegistrationOnboardingResolver::resolveTargetAssignment($unit, array_values($roles));
        $effectiveUnitSlug = $assignment['unit'];
        $effectiveRoles = $assignment['roles'];

        $user = DB::transaction(function () use (
            $name,
            $email,
            $password,
            $effectiveRoles,
            $effectiveUnitSlug,
            $normalizedProfileImage,
            $emailVerified,
            $normalizedUsername,
            $hasUsernameColumn
        ): User {
            $attributes = [
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'terms_accepted_at' => now(),
                'email_verified_at' => $emailVerified ? now() : null,
            ];

            if ($normalizedUsername !== null && $hasUsernameColumn) {
                $attributes['username'] = $normalizedUsername;
            }

            if ($normalizedProfileImage !== null) {
                $attributes['profile_image'] = $normalizedProfileImage;
            }

            $user = User::create($attributes);

            if (config('permission.teams')) {
                $modelUnit = UsimUnit::firstOrCreate(['slug' => $effectiveUnitSlug]);
                $user->usimUnits()->syncWithoutDetaching([$modelUnit->id]);
                setPermissionsTeamId($modelUnit->id);
            }

            foreach ($effectiveRoles as $role) {
                $user->assignRole($role);
            }

            return $user;
        });

        event(new Registered($user));

        $token = $this->authSessionService->issueToken($user);

        return [
            'status' => 'success',
            'message' => t('service.auth.register.success'),
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->getUsername(),
                    'email' => $user->email,
                    'roles' => $user->getRoleNames()->toArray(),
                    'permissions' => $user->getAllPermissions()->pluck('name')->toArray(),
                ],
                'active_unit' => $effectiveUnitSlug,
                'token' => $token,
            ],
            'user' => $user,
        ];
    }

    public function execute(RegisterData $data): RegistrationResult
    {
        $response = $this->register(
            name: $data->name,
            email: $data->email,
            password: $data->password,
            passwordConfirmation: $data->passwordConfirmation,
            roles: $data->roles,
            unit: $data->unit,
            profileImage: $data->profileImage,
            emailVerified: $data->emailVerified,
            username: $data->username,
        );

        if ($response['status'] !== 'success') {
            /** @var array<string, list<string>> $errors */
            $errors = $response['errors'] ?? [];

            return RegistrationResult::failed(
                message: $response['message'],
                errors: $errors
            );
        }

        $rawToken = data_get($response, 'data.token');

        return RegistrationResult::success(
            message: $response['message'],
            user: $response['user'] ?? null,
            token: is_string($rawToken) ? $rawToken : null,
            data: $response['data'] ?? [],
        );
    }
}
