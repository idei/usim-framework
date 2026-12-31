<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Admin;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\Contracts\UserDetailExtensionInterface;
use Idei\Usim\DTOs\Admin\UserDetailDTO;
use Idei\Usim\DTOs\DetailMutationResult;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\Enums\Style;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Services\Access\PermissionChangeNotifier;
use Idei\Usim\Services\Auth\RepositoryRegisterAction;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password as PasswordBroker;

/**
 * Package-distributable ORM-agnostic Master-Detail service for user administration.
 *
 * @implements Detailable<UserDetailDTO>
 * @implements CreatableDetail<UserDetailDTO>
 * @implements UpdatableDetail<UserDetailDTO>
 */
class UserMasterDetailService implements CreatableDetail, DeletableDetail, Detailable, Listable, UpdatableDetail
{
    public const TOPIC = 'admin.users';

    private const DEFAULT_FALLBACK_REGISTERING_ROLE = 'registered';

    private const EXCLUDED_MEMBERSHIP_SLUGS = ['lobby', 'main'];

    /** @var list<string> */
    private const array ROOT_ONLY_ROLES = ['root', 'developer'];

    /** @var list<string> */
    private const array ROOT_ONLY_PERMISSIONS = ['debug', 'manage.roles', 'admin.roles_manager.access'];

    private readonly UserRepositoryInterface $users;

    private readonly UnitRepositoryInterface $units;

    private readonly RoleRepositoryInterface $roles;

    private readonly UnitContextResolverInterface $unitContextResolver;

    private readonly ?RegisterActionInterface $explicitRegisterAction;

    private readonly ?UserDetailExtensionInterface $explicitDetailExtension;

    private readonly ?PermissionChangeNotifier $explicitPermissionNotifier;

    public function __construct(
        ?UserRepositoryInterface $users = null,
        ?UnitRepositoryInterface $units = null,
        ?RoleRepositoryInterface $roles = null,
        ?UnitContextResolverInterface $unitContextResolver = null,
        ?RegisterActionInterface $registerService = null,
        ?UserDetailExtensionInterface $detailExtension = null,
        ?PermissionChangeNotifier $permissionNotifier = null,
    ) {
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
        $this->unitContextResolver = $unitContextResolver ?? app(UnitContextResolverInterface::class);
        $this->explicitRegisterAction = $registerService;
        $this->explicitDetailExtension = $detailExtension;
        $this->explicitPermissionNotifier = $permissionNotifier;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        $hasOperationalUnits = UsimConfig::unitsPolicy()->enabled && $this->units->hasOperationalUnits();
        $trimmed = trim($search);
        $records = $this->users->all(search: $trimmed, sortBy: 'name', sortDirection: 'asc');

        $extension = $trimmed !== '' ? $this->resolveDetailExtension() : null;
        if ($extension !== null) {
            $seen = [];
            foreach ($records as $record) {
                $seen[(string) $record->identifier()] = true;
            }

            $added = false;
            foreach ($extension->searchUserIds($trimmed) as $extraId) {
                $key = (string) $extraId;
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $found = $this->users->find($extraId);
                if ($found !== null) {
                    $records[] = $found;
                    $seen[$key] = true;
                    $added = true;
                }
            }

            if ($added) {
                usort(
                    $records,
                    static fn (UserRecord $a, UserRecord $b): int => strtolower($a->name) <=> strtolower($b->name),
                );
            }
        }

        $items = [];
        foreach ($records as $user) {
            if (! $this->canCurrentUserAccessRecord($user)) {
                continue;
            }
            $items[] = $this->toListItem($user, $hasOperationalUnits);
        }

        return collect($items);
    }

    public function findDetail(int|string $id): ?UserDetailDTO
    {
        if (trim((string) $id) === '') {
            return null;
        }

        $record = $this->users->find($id);
        if ($record === null || ! $this->canCurrentUserAccessRecord($record)) {
            return null;
        }

        return $this->toDetailDto($record);
    }

    public function createDetail(object $dto): UserDetailDTO
    {
        $userDto = $this->assertUserDetailDto($dto);
        $result = $this->createWithResult($userDto);

        if (! $result->isSuccess() || ! ($result->dto instanceof UserDetailDTO)) {
            throw new \RuntimeException($result->message);
        }

        return $result->dto;
    }

    /**
     * @return DetailMutationResult<UserDetailDTO>
     */
    public function createWithResult(UserDetailDTO $dto): DetailMutationResult
    {
        $roles = $dto->roles !== [] ? $dto->roles : $this->defaultCreateRoles();
        if ($this->containsForbiddenRoleForCurrentActor($roles)) {
            $message = 'Only root users can assign privileged roles.';

            return DetailMutationResult::failed($message, ['roles' => [$message]]);
        }
        $activeUnit = $this->resolveActiveUnit();
        $unitSlug = ($activeUnit !== null && $activeUnit->slug !== 'lobby')
            ? (string) $activeUnit->slug
            : null;

        $registerAction = $this->resolveRegisterAction();
        $result = $registerAction->execute(new RegisterData(
            name: $dto->name,
            email: $dto->email,
            password: $dto->password,
            passwordConfirmation: $dto->passwordConfirmation,
            roles: $roles,
            unit: $unitSlug,
            emailVerified: true,
            profileImage: $this->normalizeOptionalString($dto->profileImage),
            username: $this->normalizeOptionalString($dto->username),
        ));

        if (! $result->isSuccess()) {
            return DetailMutationResult::failed($result->message, $result->errors);
        }

        return DetailMutationResult::success(
            message: $result->message,
            dto: $this->resolveCreatedDto($result->user?->getAuthIdentifier(), $dto, $roles),
        );
    }

    public function updateDetail(int|string $id, object $dto): ?UserDetailDTO
    {
        $userDto = $this->assertUserDetailDto($dto);
        $result = $this->updateWithResult($id, $userDto);

        if ($result->notFound) {
            return null;
        }

        if (! $result->isSuccess()) {
            throw new \RuntimeException($result->message);
        }

        return $result->dto instanceof UserDetailDTO ? $result->dto : null;
    }

    /**
     * @return DetailMutationResult<UserDetailDTO>
     */
    public function updateWithResult(int|string $id, UserDetailDTO $dto): DetailMutationResult
    {
        $existing = $this->users->find($id);
        if ($existing === null || ! $this->canCurrentUserAccessRecord($existing)) {
            return DetailMutationResult::notFound(t('screens.admin.users_manager.messages.not_found'));
        }

        if ($existing->isRoot()) {
            return DetailMutationResult::failed('Root user roles cannot be modified from UsersManager.');
        }

        $targetUnitSlug = $this->resolveUpdateTargetUnitSlug($existing, $dto);
        $previousRoles = $targetUnitSlug !== null
            ? $existing->rolesForUnit($targetUnitSlug)
            : $existing->globalRoles;

        $effectiveRoles = $dto->roles;
        if (! $this->isCurrentActorRoot()) {
            foreach ($dto->roles as $requestedRole) {
                $trimmedRole = trim($requestedRole);
                if ($trimmedRole !== '' && ! in_array($trimmedRole, $previousRoles, true) && $this->isRootOnlyRole($trimmedRole)) {
                    $message = 'Only root users can assign privileged roles.';

                    return DetailMutationResult::failed($message, ['roles' => [$message]]);
                }
            }

            $preserved = [];
            foreach ($previousRoles as $prevRole) {
                if ($this->isRootOnlyRole($prevRole) && ! in_array($prevRole, $effectiveRoles, true)) {
                    $preserved[] = $prevRole;
                }
            }
            if ($preserved !== []) {
                $effectiveRoles = array_values(array_unique(array_merge($effectiveRoles, $preserved)));
            }
        }

        $effectiveDto = $effectiveRoles === $dto->roles
            ? $dto
            : new UserDetailDTO(
                id: $dto->id,
                profileImage: $dto->profileImage,
                name: $dto->name,
                email: $dto->email,
                password: $dto->password,
                passwordConfirmation: $dto->passwordConfirmation,
                roles: $effectiveRoles,
                isInLobby: $dto->isInLobby,
                hasOperationalUnits: $dto->hasOperationalUnits,
                activeUnitId: $dto->activeUnitId,
                activeUnitSlug: $dto->activeUnitSlug,
                activeUnitName: $dto->activeUnitName,
                unitsWithRoles: $dto->unitsWithRoles,
                sendResetEmail: $dto->sendResetEmail,
                username: $dto->username,
                profile: $dto->profile,
                isRoot: $dto->isRoot,
            );

        $errors = $this->validateUpdate($existing, $effectiveDto, $targetUnitSlug);
        if ($errors !== []) {
            $firstField = array_key_first($errors);
            $firstMessage = $errors[$firstField][0] ?? t('screens.admin.users_manager.messages.validation_error');

            return DetailMutationResult::failed($firstMessage, $errors);
        }

        $nextUnitRoles = $this->computeNextUnitRoles($existing, $effectiveDto->roles, $targetUnitSlug);
        $nextGlobalRoles = $this->computeNextGlobalRoles($nextUnitRoles, $effectiveDto->roles);
        $verifiedAt = $existing->emailVerifiedAt;
        $nextUsername = UsimConfig::identity()->username->enabled && $effectiveDto->username !== null
            ? UsernameNormalizer::normalize($effectiveDto->username)
            : $existing->username;

        $saved = $this->users->upsert(new UserRecord(
            name: trim($effectiveDto->name),
            email: trim($effectiveDto->email),
            passwordHash: $existing->passwordHash,
            profileImage: $this->normalizeOptionalString($effectiveDto->profileImage),
            emailVerifiedAt: $verifiedAt,
            termsAcceptedAt: $existing->termsAcceptedAt,
            unitRoles: $nextUnitRoles,
            globalRoles: $nextGlobalRoles,
            attributes: $existing->attributes,
            id: $existing->id,
            username: $nextUsername,
            unitJoinedAt: $existing->unitJoinedAt,
        ));

        $currentRoles = $targetUnitSlug !== null
            ? $saved->rolesForUnit($targetUnitSlug)
            : $saved->globalRoles;

        $this->dispatchPostUpdateSideEffects($saved, $effectiveDto);
        $this->resolvePermissionNotifier()->notifyUserRolesChanged(
            user: $saved,
            previousRoles: $previousRoles,
            currentRoles: $currentRoles,
            reason: 'user_roles_updated',
            unitSlug: $targetUnitSlug,
        );

        return DetailMutationResult::success(
            message: t('screens.admin.users_manager.messages.updated'),
            dto: $this->toDetailDto($saved),
        );
    }

    public function deleteDetail(int|string $id): bool
    {
        return $this->deleteWithResult($id)->isSuccess();
    }

    /**
     * @return DetailMutationResult<never>
     */
    public function deleteWithResult(int|string $id): DetailMutationResult
    {
        $existing = $this->users->find($id);
        if ($existing === null || ! $this->canCurrentUserAccessRecord($existing)) {
            return DetailMutationResult::notFound(t('screens.admin.users_manager.messages.not_found'));
        }

        if ($existing->isRoot()) {
            return DetailMutationResult::failed('Root users cannot be deleted.');
        }

        if ($this->isAuthenticatedUser($existing)) {
            return DetailMutationResult::failed('No se puede eliminar el usuario autenticado actualmente');
        }

        if (! $this->users->delete($existing->identifier())) {
            return DetailMutationResult::failed(t('screens.admin.users_manager.messages.not_found'));
        }

        return DetailMutationResult::ok(t('screens.admin.users_manager.messages.deleted'));
    }

    /**
     * @return non-empty-list<array{value: string, label: string}>
     */
    public function getRoleOptions(): array
    {
        $excludedRegisteringRole = UsimConfig::unitsPolicy()->usesLobby()
            ? $this->defaultRegisteringRole()
            : null;
        $options = [];

        foreach ($this->roles->all('web') as $role) {
            if ($role->isSystemRole($excludedRegisteringRole)) {
                continue;
            }
            if (! $this->isCurrentActorRoot() && $this->isRootOnlyRole($role)) {
                continue;
            }
            $options[] = [
                'value' => $role->name,
                'label' => t("role.{$role->name}.name"),
            ];
        }

        if ($options !== []) {
            return $options;
        }

        if (UsimConfig::unitsPolicy()->usesLobby()) {
            return [
                ['value' => 'member', 'label' => t('role.member.name')],
                ['value' => 'admin', 'label' => t('role.admin.name')],
            ];
        }

        $fallbackRole = $this->defaultRegisteringRole();

        return [
            ['value' => $fallbackRole, 'label' => t("role.{$fallbackRole}.name")],
        ];
    }

    /**
     * @return list<string>
     */
    public function defaultCreateRoles(): array
    {
        $options = $this->getRoleOptions();

        return [$options[0]['value']];
    }

    /**
     * @param  array<string, list<string>>  $unitsWithRoles
     * @return list<string>
     */
    public function formatOtherMemberships(array $unitsWithRoles, ?string $activeSlug): array
    {
        $relevantSlugs = $this->relevantMembershipSlugs($unitsWithRoles, $activeSlug);
        if ($relevantSlugs === []) {
            return [];
        }

        $unitsBySlug = $this->units->findBySlugs($relevantSlugs);
        $memberships = [];

        foreach ($relevantSlugs as $slug) {
            $unit = $unitsBySlug[$slug] ?? null;
            $unitName = $unit !== null ? $unit->resolvedDisplayName() : ucfirst($slug);
            $rolesText = $this->formatTranslatedRoles($unitsWithRoles[$slug] ?? []);
            $memberships[] = "{$unitName} ({$rolesText})";
        }

        return $memberships;
    }

    public function resolveActiveUnit(): UsimUnit|UnitRecord|null
    {
        if (! UsimConfig::unitsPolicy()->enabled) {
            return $this->units->findBySlug('main');
        }

        /** @var Authenticatable|null $user */
        $user = Auth::user();
        $resolved = $this->unitContextResolver->resolveUserUnit($user, UIStateManager::getActiveUnit());

        return $resolved ?? $this->units->findBySlug('main');
    }

    public function resolveActiveUnitLabel(): ?string
    {
        if (! UsimConfig::unitsPolicy()->enabled || ! $this->units->hasOperationalUnits()) {
            return null;
        }

        return $this->resolveActiveUnit()?->resolvedDisplayName();
    }

    protected function toListItem(UserRecord $user, bool $hasOperationalUnits): ListItemDTO
    {
        $roleNames = $user->allRoleNames();
        [$badge, $badgeStyle] = $this->resolveListBadge($user, $roleNames, $hasOperationalUnits);
        $handle = UsimConfig::identity()->username->enabled ? $user->formattedUsername() : null;
        $subtitle = $handle !== null ? "{$handle} · {$user->email}" : $user->email;

        return ListItemDTO::make(
            id: $user->identifier(),
            label: $user->name,
            subtitle: $subtitle,
            badge: $badge,
            badgeStyle: $badgeStyle,
            editable: false,
            deletable: false,
        );
    }

    /**
     * @param  list<string>  $roleNames
     * @return array{0: ?string, 1: Style}
     */
    protected function resolveListBadge(
        UserRecord $user,
        array $roleNames,
        bool $hasOperationalUnits,
    ): array {
        if ($user->isInLobby()) {
            return [t('role.registered.waiting'), Style::WARNING];
        }

        if ($roleNames !== []) {
            $firstRole = t("role.{$roleNames[0]}.name");
            $extra = count($roleNames) - 1;
            $badge = $extra > 0 ? "{$firstRole} (+{$extra})" : $firstRole;

            return [$badge, Style::INFO];
        }

        if (! $hasOperationalUnits) {
            return [t('role.none'), Style::SECONDARY];
        }

        return [null, Style::DEFAULT];
    }

    protected function toDetailDto(UserRecord $user): UserDetailDTO
    {
        $isInLobby = $user->isInLobby();
        $hasOperationalUnits = UsimConfig::unitsPolicy()->enabled && $this->units->hasOperationalUnits();
        $detailUnit = $this->resolveDetailUnit($hasOperationalUnits);
        $activeSlug = $detailUnit !== null ? (string) $detailUnit->slug : null;

        $extension = $this->resolveDetailExtension();
        $userId = $user->id ?? $user->identifier();
        $profile = ($extension !== null && $userId !== '') ? $extension->detailFieldsFor($userId) : [];

        return new UserDetailDTO(
            id: $userId,
            profileImage: $user->profileImage,
            name: $user->name,
            email: $user->email,
            roles: $this->resolveSelectedRoles(
                unitsWithRoles: $user->unitRoles,
                fallbackRoles: $user->globalRoles,
                activeSlug: $activeSlug,
                isInLobby: $isInLobby,
                hasOperationalUnits: $hasOperationalUnits,
            ),
            isInLobby: $isInLobby,
            hasOperationalUnits: $hasOperationalUnits,
            activeUnitId: $detailUnit?->id,
            activeUnitSlug: $activeSlug,
            activeUnitName: $detailUnit?->resolvedDisplayName(),
            unitsWithRoles: $user->unitRoles,
            username: $user->username,
            profile: $profile,
            isRoot: $user->isRoot(),
        );
    }

    protected function resolveDetailUnit(bool $hasOperationalUnits): UsimUnit|UnitRecord|null
    {
        $activeUnit = $this->resolveActiveUnit();
        if ($activeUnit !== null) {
            return $activeUnit;
        }

        return $hasOperationalUnits ? $this->units->firstOperational() : null;
    }

    /**
     * @param  array<string, list<string>>  $unitsWithRoles
     * @param  list<string>  $fallbackRoles
     * @return list<string>
     */
    protected function resolveSelectedRoles(
        array $unitsWithRoles,
        array $fallbackRoles,
        ?string $activeSlug,
        bool $isInLobby,
        bool $hasOperationalUnits,
    ): array {
        if ($activeSlug !== null && ($hasOperationalUnits || isset($unitsWithRoles[$activeSlug]))) {
            $roles = $unitsWithRoles[$activeSlug] ?? [];
        } else {
            $roles = $isInLobby ? [] : $fallbackRoles;
        }

        if (! $isInLobby) {
            return $roles;
        }

        $registeredRole = $this->defaultRegisteringRole();

        return array_values(array_filter(
            $roles,
            static fn (string $role): bool => $role !== $registeredRole
        ));
    }

    /**
     * @return array<string, list<string>>
     */
    private function validateUpdate(UserRecord $existing, UserDetailDTO $dto, ?string $targetUnitSlug): array
    {
        $errors = [];
        $name = trim($dto->name);
        $email = trim($dto->email);

        if ($name === '' || mb_strlen($name) > 255) {
            $errors['name'] = ['The name field cannot be empty.'];
        }

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = ['The email must be a valid email address.'];
        } elseif ($this->users->emailExists($email, $existing->identifier())) {
            $errors['email'] = ['The email has already been taken.'];
        }

        $usernameConfig = UsimConfig::identity()->username;
        if ($usernameConfig->enabled && $dto->username !== null) {
            $usernameError = UsernameNormalizer::validate($dto->username, $usernameConfig, allowReserved: $existing->isRoot());
            if ($usernameError !== null) {
                $errors['username'] = [$usernameError];
            } else {
                $normalizedUsername = UsernameNormalizer::normalize($dto->username);
                if ($normalizedUsername !== null && $this->users->usernameExists($normalizedUsername, $existing->identifier())) {
                    $errors['username'] = ['The username has already been taken.'];
                }
            }
        }

        $roleError = $this->validateUpdatedRoles($existing, $dto->roles, $targetUnitSlug);
        if ($roleError !== null) {
            $errors['roles'] = [$roleError];
        }

        return $errors;
    }

    /**
     * @param  list<string>  $roles
     */
    private function validateUpdatedRoles(UserRecord $existing, array $roles, ?string $targetUnitSlug): ?string
    {
        if ($roles === [] && ! $this->canClearRoles($existing, $targetUnitSlug)) {
            return 'The roles field must be a non-empty array.';
        }

        if ($this->isAuthenticatedUser($existing)
            && in_array('admin', $existing->allRoleNames(), true)
            && ! in_array('admin', $roles, true)
        ) {
            return 'No puedes quitarte tu propio rol de administrador.';
        }

        foreach ($roles as $roleName) {
            $roleExists = $targetUnitSlug !== null
                ? $this->roles->findByNameForUnit($roleName, $targetUnitSlug, 'web', fallbackToGlobal: true) !== null
                : $this->roles->findByName($roleName, 'web') !== null;
            if (! $roleExists) {
                return "The role {$roleName} does not exist.";
            }
        }

        return null;
    }

    private function canClearRoles(UserRecord $existing, ?string $targetUnitSlug): bool
    {
        if (! (bool) config('permission.teams', false) || $targetUnitSlug === null || $existing->isInLobby()) {
            return false;
        }

        return $this->relevantMembershipSlugs($existing->unitRoles, $targetUnitSlug) !== [];
    }

    private function resolveUpdateTargetUnitSlug(UserRecord $existing, UserDetailDTO $dto): ?string
    {
        if (! (bool) config('permission.teams', false)) {
            return null;
        }

        return $this->resolveExplicitTargetUnitSlug($dto)
            ?? $this->resolveFallbackTargetUnitSlug($existing);
    }

    private function resolveExplicitTargetUnitSlug(UserDetailDTO $dto): ?string
    {
        if ($dto->activeUnitSlug !== null && trim($dto->activeUnitSlug) !== '') {
            return trim($dto->activeUnitSlug);
        }

        if ($dto->activeUnitId === null) {
            return null;
        }

        $byId = $this->units->findById($dto->activeUnitId);

        return ($byId !== null && $byId->slug !== 'lobby') ? $byId->slug : null;
    }

    private function resolveFallbackTargetUnitSlug(UserRecord $existing): string
    {
        $active = $this->resolveActiveUnit();
        if ($active !== null && $active->slug !== 'lobby') {
            return (string) $active->slug;
        }

        if ($existing->isInLobby()) {
            $firstOperational = $this->units->firstOperational();

            return $firstOperational !== null ? $firstOperational->slug : 'main';
        }

        return $this->firstNonLobbyMembershipSlug($existing->unitRoles);
    }

    /**
     * @param  array<string, list<string>>  $unitRoles
     */
    private function firstNonLobbyMembershipSlug(array $unitRoles): string
    {
        foreach (array_keys($unitRoles) as $slug) {
            if ($slug !== 'lobby') {
                return $slug;
            }
        }

        return 'main';
    }

    /**
     * @param  list<string>  $roles
     * @return array<string, list<string>>
     */
    private function computeNextUnitRoles(UserRecord $existing, array $roles, ?string $targetUnitSlug): array
    {
        $map = $existing->unitRoles;
        unset($map['lobby']);

        if ($targetUnitSlug === null) {
            return $map;
        }

        if ($roles === [] && ! $existing->isInLobby()) {
            unset($map[$targetUnitSlug]);
        } else {
            $map[$targetUnitSlug] = $roles;
        }

        return $map;
    }

    /**
     * @param  array<string, list<string>>  $unitRoles
     * @param  list<string>  $roles
     * @return list<string>
     */
    private function computeNextGlobalRoles(array $unitRoles, array $roles): array
    {
        if (! (bool) config('permission.teams', false)) {
            return $roles;
        }

        $unique = [];
        foreach ($unitRoles as $unitRoleList) {
            foreach ($unitRoleList as $r) {
                $unique[$r] = true;
            }
        }

        return array_keys($unique);
    }

    private function dispatchPostUpdateSideEffects(UserRecord $saved, UserDetailDTO $dto): void
    {
        $actor = $this->users->findAuthenticatable($saved->identifier());

        if ($dto->sendResetEmail && $actor instanceof CanResetPassword) {
            $token = PasswordBroker::createToken($actor);
            $actor->sendPasswordResetNotification($token);
        }

        if ($this->isAuthenticatedUser($saved) && $actor !== null) {
            event(new UsimEvent('updated_profile', ['user' => $actor]));
        }
    }

    public function isCurrentActorRoot(): bool
    {
        $user = Auth::user();

        return is_object($user) && method_exists($user, 'isRoot') && (bool) $user->isRoot();
    }

    public function isRootOnlyRole(RoleRecord|string $role): bool
    {
        $roleName = $role instanceof RoleRecord ? $role->name : trim($role);
        if (in_array($roleName, self::ROOT_ONLY_ROLES, true)) {
            return true;
        }

        $record = $role instanceof RoleRecord
            ? $role
            : ($roleName !== '' ? $this->roles->findByName($roleName, 'web') : null);

        if ($record === null) {
            return false;
        }

        foreach ($record->permissionNames as $permission) {
            if (in_array($permission, self::ROOT_ONLY_PERMISSIONS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $roles
     */
    public function containsForbiddenRoleForCurrentActor(array $roles): bool
    {
        if ($this->isCurrentActorRoot()) {
            return false;
        }

        foreach ($roles as $role) {
            if ($this->isRootOnlyRole($role)) {
                return true;
            }
        }

        return false;
    }

    private function canCurrentUserAccessRecord(UserRecord $user): bool
    {
        if (! $user->isRoot()) {
            return true;
        }

        return $this->isAuthenticatedUser($user);
    }

    private function isAuthenticatedUser(UserRecord $user): bool
    {
        $authId = Auth::id();

        return $authId !== null && (string) $authId === (string) $user->identifier();
    }

    private function resolvePermissionNotifier(): PermissionChangeNotifier
    {
        if ($this->explicitPermissionNotifier !== null) {
            return $this->explicitPermissionNotifier;
        }

        if (app()->bound(PermissionChangeNotifier::class)) {
            $candidate = app(PermissionChangeNotifier::class);
            if ($candidate instanceof PermissionChangeNotifier) {
                return $candidate;
            }
        }

        return new PermissionChangeNotifier($this->users, $this->units);
    }

    private function resolveDetailExtension(): ?UserDetailExtensionInterface
    {
        if ($this->explicitDetailExtension !== null) {
            return $this->explicitDetailExtension;
        }

        if (app()->bound(UserDetailExtensionInterface::class)) {
            $candidate = app(UserDetailExtensionInterface::class);
            if ($candidate instanceof UserDetailExtensionInterface) {
                return $candidate;
            }
        }

        return null;
    }

    private function resolveRegisterAction(): RegisterActionInterface
    {
        if ($this->explicitRegisterAction !== null) {
            return $this->explicitRegisterAction;
        }

        if (app()->bound(RegisterActionInterface::class)) {
            return app(RegisterActionInterface::class);
        }

        return new RepositoryRegisterAction($this->users, $this->units, $this->roles);
    }

    /**
     * @param  list<string>  $roles
     */
    protected function resolveCreatedDto(mixed $rawId, UserDetailDTO $input, array $roles): UserDetailDTO
    {
        $id = is_int($rawId) || is_string($rawId) ? $rawId : null;
        $record = ($id !== null ? $this->users->find($id) : null)
            ?? $this->users->findByEmail($input->email);

        if ($record !== null) {
            return $this->toDetailDto($record);
        }

        return new UserDetailDTO(
            id: $id,
            profileImage: $this->normalizeOptionalString($input->profileImage),
            name: $input->name,
            email: $input->email,
            roles: $roles,
        );
    }

    /**
     * @param  array<string, list<string>>  $unitsWithRoles
     * @return list<string>
     */
    protected function relevantMembershipSlugs(array $unitsWithRoles, ?string $activeSlug): array
    {
        $slugs = [];
        foreach (array_keys($unitsWithRoles) as $rawSlug) {
            $slug = (string) $rawSlug;
            if ($slug !== $activeSlug && ! in_array($slug, self::EXCLUDED_MEMBERSHIP_SLUGS, true)) {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    /**
     * @param  list<string>  $roles
     */
    protected function formatTranslatedRoles(array $roles): string
    {
        if ($roles === []) {
            return t('role.none');
        }

        return implode(', ', array_map(
            static fn (string $role): string => t("role.{$role}.name"),
            $roles
        ));
    }

    protected function defaultRegisteringRole(): string
    {
        $configured = config('usim.default_registering_role', self::DEFAULT_FALLBACK_REGISTERING_ROLE);

        return is_string($configured) && $configured !== ''
            ? $configured
            : self::DEFAULT_FALLBACK_REGISTERING_ROLE;
    }

    protected function normalizeOptionalString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    protected function assertUserDetailDto(object $dto): UserDetailDTO
    {
        if (! ($dto instanceof UserDetailDTO)) {
            throw new \InvalidArgumentException('Expected instance of '.UserDetailDTO::class);
        }

        return $dto;
    }
}
