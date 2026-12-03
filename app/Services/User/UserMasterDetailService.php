<?php

declare(strict_types=1);

// @usim: feature="admin", type="service"

namespace App\Services\User;

use App\DTOs\Admin\UserDetailDTO;
use App\Models\User;
use App\Services\Role\RoleService;
use App\Services\Units\UnitContextResolver;
use App\Services\Units\UsimUnitsService;
use App\UI\Screens\Admin\Presenters\UserEditDialogPresenter;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\Contracts\UserListingServiceInterface;
use Idei\Usim\Contracts\UserMutationServiceInterface;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\Enums\Style;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Support\UIStateManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Domain service adapting User administration to USIM Master-Detail contracts.
 *
 * @implements Detailable<UserDetailDTO>
 * @implements CreatableDetail<UserDetailDTO>
 * @implements UpdatableDetail<UserDetailDTO>
 */
class UserMasterDetailService implements CreatableDetail, DeletableDetail, Detailable, Listable, UpdatableDetail
{
    private const SYSTEM_REGISTERED_ROLE = 'registered';

    private const EXCLUDED_MEMBERSHIP_SLUGS = ['lobby', 'main'];

    /** @var UserListingServiceInterface<User> */
    protected UserListingServiceInterface $listingService;

    protected UserMutationServiceInterface $mutationService;

    protected RegisterActionInterface $registerService;

    protected UsimUnitsService $unitsService;

    protected RoleService $roleService;

    protected UserEditDialogPresenter $presenter;

    /**
     * @param  UserListingServiceInterface<User>|null  $listingService
     */
    public function __construct(
        ?UserListingServiceInterface $listingService = null,
        ?UserMutationServiceInterface $mutationService = null,
        ?RegisterActionInterface $registerService = null,
        ?UsimUnitsService $unitsService = null,
        ?RoleService $roleService = null,
        ?UserEditDialogPresenter $presenter = null,
    ) {
        /** @var UserListingServiceInterface<User> $resolvedListing */
        $resolvedListing = $listingService ?? app(UserListingServiceInterface::class);
        $this->listingService = $resolvedListing;
        $this->mutationService = $mutationService ?? app(UserMutationServiceInterface::class);
        $this->registerService = $registerService ?? app(RegisterActionInterface::class);
        $this->unitsService = $unitsService ?? app(UsimUnitsService::class);
        $this->roleService = $roleService ?? app(RoleService::class);
        $this->presenter = $presenter ?? new UserEditDialogPresenter;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        $term = trim($search);
        $users = $term !== ''
            ? $this->listingService->search($term)
            : $this->listingService->sortBy('name', 'asc');

        $hasOperationalUnits = $this->unitsService->hasOperationalUnits();
        $items = [];

        foreach ($users as $user) {
            $items[] = $this->toListItem($user, $hasOperationalUnits);
        }

        return collect($items);
    }

    public function findDetail(int|string $id): ?UserDetailDTO
    {
        $userId = is_numeric($id) ? (int) $id : 0;
        if ($userId <= 0) {
            return null;
        }

        $response = $this->mutationService->getUser($userId);
        if ($response['status'] !== 'success' || empty($response['data'])) {
            return null;
        }

        $activeUnit = $this->resolveActiveUnit();
        $presented = $this->presenter->present($response['data'], $activeUnit);
        if ($presented === null) {
            return null;
        }

        return $this->mapPresentedUserToDto($presented);
    }

    public function createDetail(object $dto): UserDetailDTO
    {
        if (! ($dto instanceof UserDetailDTO)) {
            throw new \InvalidArgumentException('Expected instance of '.UserDetailDTO::class);
        }

        $result = $this->createWithResult($dto);
        if ($result['status'] !== 'success' || ! isset($result['dto'])) {
            throw new \RuntimeException($result['message']);
        }

        return $result['dto'];
    }

    /**
     * Create a new user returning structured validation feedback.
     *
     * @return array{
     *     status: 'success'|'error',
     *     message: string,
     *     dto?: UserDetailDTO,
     *     errors?: array<string, list<string>>
     * }
     */
    public function createWithResult(UserDetailDTO $dto): array
    {
        $roles = $dto->roles !== [] ? $dto->roles : $this->defaultCreateRoles();
        $activeUnit = $this->resolveActiveUnit();
        $unitSlug = ($activeUnit !== null && $activeUnit->slug !== 'lobby')
            ? $activeUnit->slug
            : null;

        $registerData = new RegisterData(
            name: $dto->name,
            email: $dto->email,
            password: $dto->password,
            passwordConfirmation: $dto->passwordConfirmation,
            roles: $roles,
            unit: $unitSlug,
            sendVerificationEmail: $dto->sendVerificationEmail,
        );

        $result = $this->registerService->execute($registerData);

        if (! $result->isSuccess()) {
            return [
                'status' => 'error',
                'message' => $result->message,
                'errors' => $this->normalizeErrorMap($result->errors),
            ];
        }

        $createdDto = null;
        $userId = $result->user?->getAuthIdentifier();
        if (is_int($userId) || (is_string($userId) && ctype_digit($userId))) {
            $numericUserId = (int) $userId;
            if ($dto->profileImage !== null && trim($dto->profileImage) !== '') {
                $createdUser = $this->mutationService->findUser($numericUserId);
                if ($createdUser instanceof User) {
                    $createdUser->profile_image = trim($dto->profileImage);
                    $createdUser->save();
                }
            }

            $createdDto = $this->findDetail($numericUserId);
        }

        if ($createdDto === null) {
            $createdDto = new UserDetailDTO(
                id: is_numeric($userId) ? (int) $userId : null,
                profileImage: $dto->profileImage,
                name: $dto->name,
                email: $dto->email,
                roles: $roles,
            );
        }

        return [
            'status' => 'success',
            'message' => $result->message,
            'dto' => $createdDto,
        ];
    }

    public function updateDetail(int|string $id, object $dto): ?UserDetailDTO
    {
        if (! ($dto instanceof UserDetailDTO)) {
            throw new \InvalidArgumentException('Expected instance of '.UserDetailDTO::class);
        }

        $result = $this->updateWithResult($id, $dto);
        if ($result['status'] !== 'success') {
            return null;
        }

        return $result['dto'] ?? null;
    }

    /**
     * Update an existing user returning structured validation feedback.
     *
     * @return array{
     *     status: 'success'|'error',
     *     message: string,
     *     dto?: UserDetailDTO|null,
     *     errors?: array<string, list<string>>
     * }
     */
    public function updateWithResult(int|string $id, UserDetailDTO $dto): array
    {
        $userId = is_numeric($id) ? (int) $id : 0;
        if ($userId <= 0) {
            return [
                'status' => 'error',
                'message' => t('screens.admin.users_manager.messages.not_found'),
            ];
        }

        $user = $this->mutationService->findUser($userId);
        if ($user === null) {
            return [
                'status' => 'error',
                'message' => t('screens.admin.users_manager.messages.not_found'),
            ];
        }

        /** @var array<string, mixed> $payload */
        $payload = [
            'name' => $dto->name,
            'email' => $dto->email,
            'profile_image' => $dto->profileImage,
            'roles' => $dto->roles,
            'send_reset_email' => $dto->sendResetEmail,
            'send_verification_email' => $dto->sendVerificationEmail,
        ];

        $activeUnit = $this->resolveActiveUnit();
        if ($dto->activeUnitId !== null) {
            $payload['target_unit'] = $dto->activeUnitId;
        } elseif ($activeUnit !== null && ! in_array($activeUnit->slug, ['lobby'], true)) {
            $payload['target_unit'] = $activeUnit->id;
        }

        $response = $this->mutationService->updateUser($user, $payload);

        if ($response['status'] !== 'success') {
            return [
                'status' => 'error',
                'message' => $response['message'],
                'errors' => $this->normalizeErrorMap($response['errors'] ?? []),
            ];
        }

        return [
            'status' => 'success',
            'message' => $response['message'],
            'dto' => $this->findDetail($userId),
        ];
    }

    public function deleteDetail(int|string $id): bool
    {
        $result = $this->deleteWithResult($id);

        return $result['status'] === 'success';
    }

    /**
     * Delete a user returning service status and message (preserving self-delete guard).
     *
     * @return array{status: string, message: string}
     */
    public function deleteWithResult(int|string $id): array
    {
        $userId = is_numeric($id) ? (int) $id : 0;
        if ($userId <= 0) {
            return [
                'status' => 'error',
                'message' => t('screens.admin.users_manager.messages.not_found'),
            ];
        }

        $user = $this->mutationService->findUser($userId);
        if ($user === null) {
            return [
                'status' => 'error',
                'message' => t('screens.admin.users_manager.messages.not_found'),
            ];
        }

        return $this->mutationService->deleteUser($user);
    }

    /**
     * Resolve web-guard role checkbox options for users.
     *
     * @return list<array{value: string, label: string}>
     */
    public function getRoleOptions(): array
    {
        $roles = $this->roleService->getRolesForActor(User::class);

        /** @var list<array{value: string, label: string}> $options */
        $options = array_map(static fn (UsimRole $role): array => [
            'value' => (string) $role->name,
            'label' => t("role.{$role->name}.name"),
        ], $roles);

        if ($options !== []) {
            return $options;
        }

        return [
            ['value' => 'member', 'label' => t('role.member.name')],
            ['value' => 'admin', 'label' => t('role.admin.name')],
        ];
    }

    /**
     * Format memberships outside the currently active unit.
     *
     * @param  array<string, list<string>>  $unitsWithRoles
     * @return list<string>
     */
    public function formatOtherMemberships(array $unitsWithRoles, ?string $activeSlug): array
    {
        $relevantSlugs = [];
        foreach (array_keys($unitsWithRoles) as $slugKey) {
            $slug = (string) $slugKey;
            if ($slug !== $activeSlug && ! in_array($slug, self::EXCLUDED_MEMBERSHIP_SLUGS, true)) {
                $relevantSlugs[] = $slug;
            }
        }

        if ($relevantSlugs === []) {
            return [];
        }

        $unitModels = UsimUnit::whereIn('slug', $relevantSlugs)->get()->keyBy('slug');
        $memberships = [];

        foreach ($relevantSlugs as $slug) {
            $rolesList = $unitsWithRoles[$slug] ?? [];
            $unitModel = $unitModels->get($slug);
            $unit = $unitModel instanceof UsimUnit ? $unitModel : null;
            $unitName = $this->resolveUnitDisplayName($unit, $slug);

            $rolesTranslated = array_map(
                static fn (string $role): string => t("role.{$role}.name"),
                $rolesList
            );

            $rolesText = $rolesTranslated === [] ? t('role.none') : implode(', ', $rolesTranslated);
            $memberships[] = "{$unitName} ({$rolesText})";
        }

        return $memberships;
    }

    public function resolveActiveUnit(): ?UsimUnit
    {
        /** @var Authenticatable|null $user */
        $user = Auth::user();

        $activeSlug = UIStateManager::getActiveUnit();
        if ($activeSlug !== null) {
            $unit = UnitContextResolver::resolve($user, $activeSlug);
            if ($unit !== null) {
                return $unit;
            }
        }

        if (function_exists('getPermissionsTeamId') && getPermissionsTeamId()) {
            $unit = UsimUnit::find(getPermissionsTeamId());
            if ($unit instanceof UsimUnit) {
                return $unit;
            }
        }

        return UnitContextResolver::resolve($user, null) ?? UsimUnit::where('slug', 'main')->first();
    }

    public function resolveActiveUnitLabel(): ?string
    {
        if (! $this->unitsService->hasOperationalUnits()) {
            return null;
        }

        $unit = $this->resolveActiveUnit();
        if ($unit === null) {
            return null;
        }

        return $this->resolveUnitDisplayName($unit, $unit->slug);
    }

    protected function toListItem(User $user, bool $hasOperationalUnits): ListItemDTO
    {
        $isInLobby = $user->usimUnits->contains('slug', 'lobby');
        $rolesCollection = $user->globalRoles->isNotEmpty() ? $user->globalRoles : $user->roles;

        /** @var list<string> $roleNames */
        $roleNames = $rolesCollection
            ->pluck('name')
            ->filter(static fn (mixed $name): bool => is_string($name) && $name !== '')
            ->unique()
            ->values()
            ->all();

        $badge = null;
        $badgeStyle = Style::DEFAULT;

        if ($isInLobby) {
            $badge = t('role.registered.waiting');
            $badgeStyle = Style::WARNING;
        } elseif ($roleNames !== []) {
            $firstRole = t("role.{$roleNames[0]}.name");
            $extra = count($roleNames) - 1;
            $badge = $extra > 0 ? "{$firstRole} (+{$extra})" : $firstRole;
            $badgeStyle = $user->email_verified_at !== null ? Style::INFO : Style::SECONDARY;
        } elseif (! $hasOperationalUnits) {
            $badge = t('role.none');
            $badgeStyle = Style::SECONDARY;
        }

        return ListItemDTO::make(
            id: (int) $user->id,
            label: (string) $user->name,
            subtitle: (string) $user->email,
            badge: $badge,
            badgeStyle: $badgeStyle,
            editable: false,
            deletable: false,
        );
    }

    /**
     * @param  array<string, mixed>  $presented
     */
    protected function mapPresentedUserToDto(array $presented): UserDetailDTO
    {
        $isInLobby = (bool) ($presented['is_in_lobby'] ?? false);
        $hasOperationalUnits = (bool) ($presented['has_operational_units'] ?? false);

        $activeUnit = $this->extractActiveUnit($presented, $hasOperationalUnits);
        $activeSlug = $activeUnit['slug'] ?? null;

        /** @var array<string, list<string>> $unitsWithRoles */
        $unitsWithRoles = is_array($presented['units_with_roles'] ?? null)
            ? $presented['units_with_roles']
            : [];

        $selectedRoles = $this->resolveSelectedRoles($presented, $activeSlug, $isInLobby, $hasOperationalUnits);

        $rawId = $presented['id'] ?? null;
        $id = is_numeric($rawId) ? (int) $rawId : null;

        return new UserDetailDTO(
            id: $id,
            profileImage: is_string($presented['profile_image'] ?? null) && trim($presented['profile_image']) !== ''
                ? trim($presented['profile_image'])
                : null,
            name: is_string($presented['name'] ?? null) ? $presented['name'] : '',
            email: is_string($presented['email'] ?? null) ? $presented['email'] : '',
            roles: $selectedRoles,
            emailVerified: ($presented['email_verified_at'] ?? null) !== null,
            isInLobby: $isInLobby,
            hasOperationalUnits: $hasOperationalUnits,
            activeUnitId: isset($activeUnit['id']) && is_numeric($activeUnit['id']) ? (int) $activeUnit['id'] : null,
            activeUnitSlug: $activeSlug,
            activeUnitName: $activeUnit['name'] ?? null,
            unitsWithRoles: $unitsWithRoles,
        );
    }

    /**
     * @param  array<string, mixed>  $presented
     * @return array{id: int|string, slug: string, name: string}|null
     */
    protected function extractActiveUnit(array $presented, bool $hasOperationalUnits): ?array
    {
        $activeUnit = $presented['active_unit'] ?? null;
        if (is_array($activeUnit) && isset($activeUnit['slug'], $activeUnit['name'])) {
            $rawId = $activeUnit['id'] ?? 0;

            return [
                'id' => (is_int($rawId) || is_string($rawId)) ? $rawId : 0,
                'slug' => is_string($activeUnit['slug']) ? $activeUnit['slug'] : '',
                'name' => is_string($activeUnit['name']) ? $activeUnit['name'] : '',
            ];
        }

        if ($hasOperationalUnits && is_array($presented['operational_units'] ?? null)) {
            $first = $presented['operational_units'][0] ?? null;
            if (is_array($first) && isset($first['slug'], $first['name'])) {
                $rawId = $first['id'] ?? 0;

                return [
                    'id' => (is_int($rawId) || is_string($rawId)) ? $rawId : 0,
                    'slug' => is_string($first['slug']) ? $first['slug'] : '',
                    'name' => is_string($first['name']) ? $first['name'] : '',
                ];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $presented
     * @return list<string>
     */
    protected function resolveSelectedRoles(
        array $presented,
        ?string $activeSlug,
        bool $isInLobby,
        bool $hasOperationalUnits = false,
    ): array {
        /** @var list<string> $selectedRoles */
        $selectedRoles = [];

        $unitsWithRoles = $presented['units_with_roles'] ?? null;
        if ($hasOperationalUnits && $activeSlug !== null) {
            if (is_array($unitsWithRoles) && isset($unitsWithRoles[$activeSlug]) && is_array($unitsWithRoles[$activeSlug])) {
                foreach ($unitsWithRoles[$activeSlug] as $role) {
                    if (is_string($role) && $role !== '') {
                        $selectedRoles[] = $role;
                    }
                }
            }
        } elseif ($activeSlug !== null && is_array($unitsWithRoles) && isset($unitsWithRoles[$activeSlug]) && is_array($unitsWithRoles[$activeSlug])) {
            foreach ($unitsWithRoles[$activeSlug] as $role) {
                if (is_string($role) && $role !== '') {
                    $selectedRoles[] = $role;
                }
            }
        } elseif (! $isInLobby && is_array($presented['roles'] ?? null)) {
            foreach ($presented['roles'] as $role) {
                if (is_string($role) && $role !== '') {
                    $selectedRoles[] = $role;
                } elseif (is_array($role) && is_string($role['name'] ?? null) && $role['name'] !== '') {
                    $selectedRoles[] = $role['name'];
                }
            }
        }

        if ($isInLobby) {
            $selectedRoles = array_values(array_filter(
                $selectedRoles,
                static fn (string $role): bool => $role !== self::SYSTEM_REGISTERED_ROLE
            ));
        }

        return $selectedRoles;
    }

    /**
     * @return list<string>
     */
    protected function defaultCreateRoles(): array
    {
        $options = $this->getRoleOptions();
        if ($options !== []) {
            return [$options[0]['value']];
        }

        return ['member'];
    }

    protected function resolveUnitDisplayName(?UsimUnit $unit, string $slug): string
    {
        if ($unit !== null) {
            $displayName = (string) $unit->display_name;
            $translationKey = (string) $unit->translation_key;

            if ($displayName !== '' && $displayName !== $translationKey) {
                return $displayName;
            }
        }

        return ucfirst($slug);
    }

    /**
     * @param  array<string, mixed>  $errors
     * @return array<string, list<string>>
     */
    protected function normalizeErrorMap(array $errors): array
    {
        $normalized = [];

        foreach ($errors as $field => $messages) {
            if (is_array($messages)) {
                $list = [];
                foreach ($messages as $message) {
                    if (is_scalar($message)) {
                        $list[] = (string) $message;
                    }
                }
                if ($list !== []) {
                    $normalized[(string) $field] = $list;
                }
            } elseif (is_scalar($messages) && (string) $messages !== '') {
                $normalized[(string) $field] = [(string) $messages];
            }
        }

        return $normalized;
    }
}
