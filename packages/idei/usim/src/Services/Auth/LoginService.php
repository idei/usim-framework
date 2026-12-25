<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Contracts\AuthSessionServiceInterface;
use Idei\Usim\Contracts\LoginActionInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\Contracts\UsimUserInterface;
use Idei\Usim\DTOs\AuthResult;
use Idei\Usim\DTOs\LoginCredentials;
use Idei\Usim\Enums\AuthStatus;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screen;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class LoginService implements LoginActionInterface
{
    private readonly AuthSessionServiceInterface $authSessionService;

    private readonly UnitContextResolverInterface $unitContextResolver;

    public function __construct(
        ?AuthSessionServiceInterface $authSessionService = null,
        ?UnitContextResolverInterface $unitContextResolver = null,
    ) {
        $this->authSessionService = $authSessionService ?? app(AuthSessionServiceInterface::class);
        $this->unitContextResolver = $unitContextResolver ?? app(UnitContextResolverInterface::class);
    }

    /**
     * @return array{
     *     status: 'error',
     *     message: string,
     *     errors: array<string, list<string>>
     * }|array{
     *     status: 'success',
     *     message: string,
     *     data: array{
     *         user: array{
     *             id: int|string,
     *             name: string,
     *             username: string|null,
     *             email: string,
     *             roles: list<string>,
     *             permissions: list<string>
     *         }
     *     },
     *     user: Authenticatable,
     *     token: string,
     *     units: array<string, array<mixed>>,
     *     active_unit: string|null,
     *     home_screen: class-string<Screen>,
     *     redirect_to: string
     * }
     */
    public function login(
        string $email,
        string $password,
        bool $remember = false,
        ?string $unit = null,
        bool $startSession = false
    ): array {
        $user = $this->resolveCandidateUser($email);
        $storedPassword = $user?->getAuthPassword() ?? '';

        if (! $user instanceof Authenticatable || ! Hash::check($password, $storedPassword)) {
            $message = t('service.auth.login.invalid_credentials');
            $errors = ['email' => [t('service.auth.login.invalid_credentials_detail')]];

            event(new UsimEvent('login_failed', [
                'email' => $email,
                'message' => $message,
                'errors' => $errors,
            ]));

            return [
                'status' => 'error',
                'message' => $message,
                'errors' => $errors,
            ];
        }

        $token = $this->authSessionService->issueToken($user, $remember);

        /** @var list<string> $permissions */
        $permissions = [];
        if (method_exists($user, 'getAllPermissions')) {
            $rawPerms = $user->getAllPermissions();
            /** @var array<int, mixed> $arr */
            $arr = $rawPerms->pluck('name')->toArray();
            $permissions = array_values(array_filter($arr, 'is_string'));
        }

        /** @var list<string> $roles */
        $roles = [];
        if (method_exists($user, 'getRoleNames')) {
            $rawRoles = $user->getRoleNames();
            /** @var array<int, mixed> $arr */
            $arr = $rawRoles->toArray();
            $roles = array_values(array_filter($arr, 'is_string'));
        }

        $unitsWithRoles = $this->unitContextResolver->userUnitsWithRoles($user);

        $activeUnit = $unit;
        if (config('permission.teams', false)) {
            $resolvedUnit = $this->unitContextResolver->resolveUserUnit($user, $unit);
            $activeUnit = $resolvedUnit?->slug;
        }

        $homeScreen = $this->authSessionService->resolveHomeScreen($user, $activeUnit);
        $redirectTo = $homeScreen::getRoutePath();

        if ($startSession) {
            $this->authSessionService->establishSession($user, $activeUnit, $token, $homeScreen);
        }

        $rawId = $user->getAuthIdentifier();
        $id = is_int($rawId) || is_string($rawId) ? $rawId : '';
        $name = $user instanceof Model && is_string($user->getAttribute('name')) ? $user->getAttribute('name') : '';
        $userEmail = $user instanceof Model && is_string($user->getAttribute('email')) ? $user->getAttribute('email') : '';
        $username = null;
        if (method_exists($user, 'getUsername')) {
            $rawUsername = $user->getUsername();
            $username = is_string($rawUsername) ? $rawUsername : null;
        }

        return [
            'status' => 'success',
            'message' => t('service.auth.login.success'),
            'data' => [
                'user' => [
                    'id' => $id,
                    'name' => $name,
                    'username' => $username,
                    'email' => $userEmail,
                    'roles' => $roles,
                    'permissions' => $permissions,
                ],
            ],
            'user' => $user,
            'token' => $token,
            'units' => $unitsWithRoles,
            'active_unit' => $activeUnit,
            'home_screen' => $homeScreen,
            'redirect_to' => $redirectTo,
        ];
    }

    public function execute(LoginCredentials $credentials, bool $startSession = true): AuthResult
    {
        $response = $this->login(
            $credentials->email,
            $credentials->password,
            $credentials->remember,
            $credentials->unit,
            $startSession
        );

        if ($response['status'] !== 'success') {
            return AuthResult::failed(
                status: AuthStatus::BAD_CREDENTIALS,
                message: $response['message'],
                errors: $response['errors']
            );
        }

        return AuthResult::success(
            redirectTo: $response['redirect_to'],
            token: $response['token'],
            message: $response['message'],
            user: $response['user'] instanceof UsimUserInterface ? $response['user'] : null,
            homeScreen: $response['home_screen'],
            activeUnit: $response['active_unit'],
            data: $response['data'],
        );
    }

    private function resolveCandidateUser(string $identifier): ?Authenticatable
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return null;
        }

        $modelClass = UsimUserModelResolver::resolveClass();
        $byEmail = $modelClass::query()->where('email', $trimmed)->first();
        if ($byEmail instanceof Authenticatable) {
            return $byEmail;
        }

        $usernameConfig = UsimConfig::identity()->username;
        if (! $usernameConfig->enabled || ! $usernameConfig->allowLogin) {
            return null;
        }

        $normalizedHandle = UsernameNormalizer::normalize($trimmed);
        if ($normalizedHandle === null) {
            return null;
        }

        if (! Schema::hasColumn(UsimUserModelResolver::table(), 'username')) {
            return null;
        }

        $byUsername = $modelClass::query()->where('username', $normalizedHandle)->first();

        return $byUsername instanceof Authenticatable ? $byUsername : null;
    }
}
