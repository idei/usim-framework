<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UsimUserInterface;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\DTOs\RegistrationResult;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Support\Facades\Hash;

/**
 * Built-in ORM-agnostic RegisterActionInterface implementation backed by USIM repositories.
 */
class RepositoryRegisterAction implements RegisterActionInterface
{
    private readonly UserRepositoryInterface $users;

    private readonly UnitRepositoryInterface $units;

    private readonly RoleRepositoryInterface $roles;

    public function __construct(
        ?UserRepositoryInterface $users = null,
        ?UnitRepositoryInterface $units = null,
        ?RoleRepositoryInterface $roles = null,
    ) {
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
    }

    public function execute(RegisterData $data): RegistrationResult
    {
        $errors = $this->validate($data);
        if ($errors !== []) {
            return RegistrationResult::failed(
                message: t('screens.admin.users_manager.messages.validation_error'),
                errors: $errors,
            );
        }

        $assignment = RegistrationOnboardingResolver::resolveTargetAssignment($data->unit, $data->roles);
        $unitSlug = $this->ensureTargetUnit($assignment['unit']);
        $roles = $this->ensureTargetRoles($assignment['roles']);
        $normalizedUsername = UsimConfig::identity()->username->enabled
            ? UsernameNormalizer::normalize($data->username)
            : UsernameNormalizer::normalize($data->username);

        $saved = $this->users->upsert(new UserRecord(
            name: trim($data->name),
            email: trim($data->email),
            passwordHash: Hash::make($data->password),
            profileImage: $data->profileImage !== null && trim($data->profileImage) !== '' ? trim($data->profileImage) : null,
            emailVerifiedAt: $data->emailVerified ? now()->toAtomString() : null,
            termsAcceptedAt: $data->acceptTerms ? now()->toAtomString() : null,
            unitRoles: [$unitSlug => $roles],
            globalRoles: $roles,
            username: $normalizedUsername,
        ));

        $authenticatable = $this->users->findAuthenticatable($saved->identifier());

        return RegistrationResult::success(
            message: t('screens.admin.users_manager.messages.created'),
            user: $authenticatable instanceof UsimUserInterface ? $authenticatable : null,
            data: [
                'active_unit' => $unitSlug,
                'roles' => $roles,
            ],
        );
    }

    /**
     * @return array<string, list<string>>
     */
    private function validate(RegisterData $data): array
    {
        $errors = [];
        $name = trim($data->name);
        $email = trim($data->email);

        if ($name === '' || mb_strlen($name) > 255) {
            $errors['name'] = ['The name field is required.'];
        }

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = ['The email must be a valid email address.'];
        } elseif ($this->users->emailExists($email)) {
            $errors['email'] = ['The email has already been taken.'];
        }

        $usernameConfig = UsimConfig::identity()->username;
        if ($usernameConfig->enabled) {
            $usernameError = UsernameNormalizer::validate($data->username, $usernameConfig);
            if ($usernameError !== null) {
                $errors['username'] = [$usernameError];
            } else {
                $normalized = UsernameNormalizer::normalize($data->username);
                if ($normalized !== null && $this->users->usernameExists($normalized)) {
                    $errors['username'] = ['The username has already been taken.'];
                }
            }
        }

        $passwordError = PasswordPolicyValidator::validate($data->password);
        if ($passwordError !== null) {
            $errors['password'] = [$passwordError];
        } elseif ($data->password !== $data->passwordConfirmation) {
            $errors['password_confirmation'] = ['The password confirmation does not match.'];
        }

        return $errors;
    }

    private function ensureTargetUnit(string $candidate): string
    {
        if ($this->units->findBySlug($candidate) === null) {
            $this->units->upsert(new UnitRecord(
                slug: $candidate,
                type: in_array($candidate, ['main', 'lobby'], true) ? 'system' : null,
            ));
        }

        return $candidate;
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    private function ensureTargetRoles(array $roles): array
    {
        foreach ($roles as $roleName) {
            if ($this->roles->findByName($roleName, 'web') === null) {
                $this->roles->upsert(new RoleRecord(name: $roleName, guardName: 'web'));
            }
        }

        return $roles;
    }
}
