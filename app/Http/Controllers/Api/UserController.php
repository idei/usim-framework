<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\RegisterService;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Admin\UserDetailDTO;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function __construct(
        protected UserRepositoryInterface $userRepository,
        protected UserMasterDetailService $userMasterDetailService,
    ) {}

    /**
     * Display a listing of users.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var array{per_page?: int, page?: int, search?: string, sort_by?: string, sort_direction?: string} $validated */
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'string', 'max:255'],
            'sort_by' => ['sometimes', 'in:name,email,roles,email_verified_at,updated_at'],
            'sort_direction' => ['sometimes', 'in:asc,desc'],
        ]);

        $perPage = $validated['per_page'] ?? 15;
        $page = $validated['page'] ?? 1;
        $offset = max(0, ($page - 1) * $perPage);

        $allMatching = $this->userRepository->all(
            search: $validated['search'] ?? '',
            sortBy: $validated['sort_by'] ?? 'name',
            sortDirection: $validated['sort_direction'] ?? 'desc',
        );
        $totalItems = count($allMatching);
        $pageItems = array_slice($allMatching, $offset, $perPage);

        $users = array_map(fn (UserRecord $record): array => $this->formatUserPayload($record), $pageItems);
        $totalPages = $perPage > 0 ? (int) ceil($totalItems / $perPage) : 1;

        return response()->json([
            'status' => 'success',
            'message' => 'Usuarios recuperados exitosamente',
            'data' => [
                'users' => $users,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total_pages' => max(1, $totalPages),
                    'total_items' => $totalItems,
                ],
            ],
        ]);
    }

    public function count(Request $request): JsonResponse
    {
        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';
        $totalUsers = count($this->userRepository->all(search: $search));

        return response()->json([
            'status' => 'success',
            'message' => 'Conteo de usuarios recuperado exitosamente',
            'data' => [
                'count' => $totalUsers,
            ],
        ]);
    }

    /**
     * Store a newly created user.
     */
    public function store(Request $request, RegisterService $registerService): JsonResponse
    {
        /** @var array{name: string, email: string, password: string, password_confirmation: string, roles?: list<string>, send_verification_email?: bool} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'roles' => ['sometimes', 'array'],
            'roles.*' => ['exists:roles,name'],
            'send_verification_email' => ['sometimes', 'boolean'],
        ]);

        $response = $registerService->register(
            name: $validated['name'],
            email: $validated['email'],
            password: $validated['password'],
            passwordConfirmation: $validated['password_confirmation'],
            roles: $validated['roles'] ?? ['user'],
            sendVerificationEmail: $validated['send_verification_email'] ?? true,
        );

        $httpStatus = $response['status'] === 'success' ? 201 : 422;
        unset($response['user']);

        if ($response['status'] === 'success') {
            $response['message'] = 'Usuario creado exitosamente';
        }

        return response()->json($response, $httpStatus);
    }

    /**
     * Display the specified user.
     */
    public function show(User $user): JsonResponse
    {
        $record = $this->userRepository->find($user->id);
        if ($record === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Usuario no encontrado',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Usuario recuperado exitosamente',
            'data' => [
                'user' => $this->formatUserPayload($record),
            ],
        ]);
    }

    /**
     * Update the specified user.
     */
    public function update(Request $request, User $user): JsonResponse
    {
        /** @var array{name?: string, email?: string, password?: string, password_confirmation?: string, roles?: list<string>, send_reset_email?: bool, send_verification_email?: bool} $validated */
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'password' => ['sometimes', 'confirmed', Password::defaults()],
            'roles' => ['sometimes', 'array'],
            'roles.*' => ['exists:roles,name'],
            'send_reset_email' => ['sometimes', 'boolean'],
            'send_verification_email' => ['sometimes', 'boolean'],
        ]);

        $current = $this->userMasterDetailService->findDetail($user->id);
        $dto = new UserDetailDTO(
            id: $user->id,
            profileImage: $user->profile_image,
            name: $validated['name'] ?? $user->name,
            email: $validated['email'] ?? $user->email,
            password: $validated['password'] ?? '',
            passwordConfirmation: $validated['password_confirmation'] ?? '',
            roles: $validated['roles'] ?? ($current->roles ?? []),
            sendResetEmail: (bool) ($validated['send_reset_email'] ?? false),
            sendVerificationEmail: (bool) ($validated['send_verification_email'] ?? false),
        );

        $result = $this->userMasterDetailService->updateWithResult($user->id, $dto);
        $httpStatus = $result->isSuccess() ? 200 : 422;

        return response()->json([
            'status' => $result->isSuccess() ? 'success' : 'error',
            'message' => $result->message,
            'errors' => $result->errors,
        ], $httpStatus);
    }

    /**
     * Remove the specified user.
     */
    public function destroy(User $user): JsonResponse
    {
        $result = $this->userMasterDetailService->deleteWithResult($user->id);
        $httpStatus = $result->isSuccess() ? 200 : 403;

        return response()->json([
            'status' => $result->isSuccess() ? 'success' : 'error',
            'message' => $result->message,
        ], $httpStatus);
    }

    /**
     * @return array{id: int|string|null, name: string, email: string, email_verified_at: string|null, roles: list<string>, units: array<string, list<string>>}
     */
    private function formatUserPayload(UserRecord $record): array
    {
        $flatRoles = $record->globalRoles;
        foreach ($record->unitRoles as $roles) {
            $flatRoles = [...$flatRoles, ...$roles];
        }

        return [
            'id' => $record->id,
            'name' => $record->name,
            'email' => $record->email,
            'email_verified_at' => $record->emailVerifiedAt,
            'roles' => array_values(array_unique($flatRoles)),
            'units' => $record->unitRoles,
        ];
    }
}
