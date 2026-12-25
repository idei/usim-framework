<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Contracts\AuthSessionServiceInterface;
use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\Contracts\UsimUserInterface;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\DTOs\RegistrationResult;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class RegisterService implements RegisterActionInterface
{
    private readonly AuthSessionServiceInterface $authSessionService;

    public function __construct(
        ?AuthSessionServiceInterface $authSessionService = null,
    ) {
        $this->authSessionService = $authSessionService ?? app(AuthSessionServiceInterface::class);
    }

    /**
     * @param  array<string>  $roles
     * @return array{
     *  status: string,
     *  message: string,
     *  user?: Model,
     *  data?: array<string, mixed>,
     *  errors?: array<string, list<string>>}
     */
    public function register(
        string $name,
        string $email,
        string $password,
        string $passwordConfirmation,
        array $roles = [],
        ?string $unit = null,
        ?string $profileImage = null,
        bool $emailVerified = true,
        ?string $username = null,
    ): array {
        $modelClass = UsimUserModelResolver::resolveClass();
        $usersTable = UsimUserModelResolver::table();

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => 'required|string|max:100',
            'email' => "required|string|email|max:255|unique:{$usersTable}",
            'password' => PasswordPolicyValidator::laravelRules(confirmed: true),
        ]);

        /** @var array<string, list<string>> $errors */
        $errors = $validator->fails()
            ? array_map(static fn (array $messages): array => array_values(array_map('strval', $messages)), $validator->errors()->toArray())
            : [];

        $normalizedUsername = UsernameNormalizer::normalize($username);
        $usernameConfig = UsimConfig::identity()->username;
        $hasUsernameColumn = Schema::hasColumn($usersTable, 'username');

        if ($usernameConfig->enabled) {
            $usernameError = UsernameNormalizer::validate($username, $usernameConfig);
            if ($usernameError !== null) {
                $errors['username'] = [$usernameError];
            } elseif ($normalizedUsername !== null && $hasUsernameColumn && $modelClass::query()->where('username', $normalizedUsername)->exists()) {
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

        /** @var Model $user */
        $user = DB::transaction(function () use (
            $modelClass,
            $name,
            $email,
            $password,
            $effectiveRoles,
            $effectiveUnitSlug,
            $normalizedProfileImage,
            $emailVerified,
            $normalizedUsername,
            $hasUsernameColumn
        ): Model {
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

            /** @var Model $user */
            $user = $modelClass::query()->create($attributes);

            if (config('permission.teams') && method_exists($user, 'usimUnits')) {
                $modelUnit = UsimUnit::firstOrCreate(['slug' => $effectiveUnitSlug]);
                $unitsRel = $user->usimUnits();
                if (is_object($unitsRel) && method_exists($unitsRel, 'syncWithoutDetaching')) {
                    $unitsRel->syncWithoutDetaching([$modelUnit->id]);
                }
                setPermissionsTeamId($modelUnit->id);
            }

            if (method_exists($user, 'assignRole')) {
                foreach ($effectiveRoles as $role) {
                    $user->assignRole($role);
                }
            }

            return $user;
        });

        if ($user instanceof Authenticatable) {
            event(new Registered($user));
        }

        $token = $user instanceof Authenticatable
            ? $this->authSessionService->issueToken($user)
            : '';

        $rawRoles = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->toArray() : [];
        $rawPerms = method_exists($user, 'getAllPermissions') ? $user->getAllPermissions()->pluck('name')->toArray() : [];
        $rawUsername = method_exists($user, 'getUsername') ? $user->getUsername() : null;

        return [
            'status' => 'success',
            'message' => t('service.auth.register.success'),
            'data' => [
                'user' => [
                    'id' => $user->getKey(),
                    'name' => $user->getAttribute('name'),
                    'username' => $rawUsername,
                    'email' => $user->getAttribute('email'),
                    'roles' => $rawRoles,
                    'permissions' => $rawPerms,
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
        $user = $response['user'] ?? null;

        return RegistrationResult::success(
            message: $response['message'],
            user: $user instanceof UsimUserInterface ? $user : null,
            token: is_string($rawToken) ? $rawToken : null,
            data: $response['data'] ?? [],
        );
    }
}
