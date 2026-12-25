<?php
// @usim: feature="admin", type="controller"
namespace App\Http\Controllers\Api;

use App\Models\User;
use Idei\Usim\Http\Requests\Auth\ApiLoginRequest as LoginRequest;
use Idei\Usim\Services\Auth\LoginService;
use Idei\Usim\Services\Auth\PasswordService;
use Idei\Usim\Services\Auth\RegisterService;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(
        protected PasswordService $passwordService
    ) {
    }
    public function register(Request $request, RegisterService $registerService): JsonResponse
    {
        $response = $registerService->register(
            name: $request->string('name')->toString(),
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
            passwordConfirmation: $request->string('password_confirmation')->toString(),
            roles: $this->normalizeRoles($request->input('roles', ['user'])),
        );

        $httpStatus = $response['status'] === 'success' ? 201 : 422;

        // Remove the Eloquent user model from the API response
        unset($response['user']);

        return response()->json($response, $httpStatus);
    }

    public function login(LoginRequest $request, LoginService $loginService): JsonResponse
    {
        $response = $loginService->login(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->boolean('remember')
        );

        $httpStatus = $response['status'] === 'success' ? 200 : 401;

        unset($response['user']);

        return response()->json($response, $httpStatus);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var PersonalAccessToken|null $accessToken */
        $accessToken = $user->currentAccessToken();
        $accessToken?->delete();

        return response()->json([
            'status' => 'success',
            'data' => null,
            'message' => 'Sesión cerrada exitosamente'
        ]);
    }

    /**
     * Obtener usuario autenticado
     */
    public function user(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Obtener permisos usando Spatie
        $permissions = $user->getAllPermissions()->pluck('name')->toArray();
        $roles = $user->getRoleNames()->toArray();

        return response()->json([
            'status' => 'success',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $roles,
                    'permissions' => $permissions,
                ],
            ]
        ]);
    }

    /**
     * Enviar enlace de reset de contraseña
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $response = $this->passwordService->sendResetLink(
            $request->string('email')->toString()
        );

        $httpStatus = $response['status'] === 'success' ? 200 : 400;
        return response()->json($response, $httpStatus);
    }

    /**
     * Resetear la contraseña
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $response = $this->passwordService->resetPassword(
            token: $request->string('token')->toString(),
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
            passwordConfirmation: $request->string('password_confirmation')->toString()
        );

        $httpStatus = $response['status'] === 'success' ? 200 : 422;
        return response()->json($response, $httpStatus);
    }

    /**
     * @param mixed $roles
     * @return list<string>
     */
    private function normalizeRoles(mixed $roles): array
    {
        if (is_string($roles)) {
            return [$roles];
        }

        if (!is_array($roles)) {
            return ['user'];
        }

        $normalized = [];
        foreach ($roles as $role) {
            if (is_string($role)) {
                $normalized[] = $role;
            }
        }

        return $normalized !== [] ? $normalized : ['user'];
    }
}
