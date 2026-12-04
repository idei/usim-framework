<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Events\UsimEvent;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\MustVerifyEmail;

/**
 * Verifies user email addresses through UserRepositoryInterface while firing Laravel/USIM verification events.
 */
class EmailVerificationService
{
    private readonly UserRepositoryInterface $users;

    public function __construct(?UserRepositoryInterface $users = null)
    {
        $this->users = $users ?? app(UserRepositoryInterface::class);
    }

    /**
     * @return array{success: bool, status: string, message: string}
     */
    public function verify(int|string $id, string $hash): array
    {
        $record = $this->users->find($id);
        if ($record === null) {
            return [
                'success' => false,
                'status' => 'error',
                'message' => 'Usuario no encontrado.',
            ];
        }

        $eloquentActor = $this->resolveMustVerifyEmailActor($id);
        $emailToVerify = $eloquentActor !== null
            ? $eloquentActor->getEmailForVerification()
            : $record->email;

        if (! hash_equals(sha1($emailToVerify), $hash)) {
            return [
                'success' => false,
                'status' => 'invalid',
                'message' => 'Enlace de verificación inválido.',
            ];
        }

        if ($this->isAlreadyVerified($record, $eloquentActor)) {
            return [
                'success' => true,
                'status' => 'already_verified',
                'message' => 'Su email ya ha sido verificado anteriormente.',
            ];
        }

        $this->markVerified($record, $eloquentActor);

        return [
            'success' => true,
            'status' => 'verified',
            'message' => 'Su email ha sido verificado satisfactoriamente.',
        ];
    }

    private function resolveMustVerifyEmailActor(int|string $id): ?MustVerifyEmail
    {
        $actor = $this->users->findAuthenticatable($id);

        return $actor instanceof MustVerifyEmail ? $actor : null;
    }

    private function isAlreadyVerified(UserRecord $record, ?MustVerifyEmail $eloquentActor): bool
    {
        if ($eloquentActor !== null) {
            return $eloquentActor->hasVerifiedEmail();
        }

        return $record->isEmailVerified();
    }

    private function markVerified(UserRecord $record, ?MustVerifyEmail $eloquentActor): void
    {
        if ($eloquentActor !== null) {
            $eloquentActor->markEmailAsVerified();
            event(new Verified($eloquentActor));
            event(new UsimEvent('email_verified', ['user' => $eloquentActor]));

            return;
        }

        $updated = $this->users->upsert(new UserRecord(
            name: $record->name,
            email: $record->email,
            passwordHash: $record->passwordHash,
            profileImage: $record->profileImage,
            emailVerifiedAt: now()->toDateTimeString(),
            termsAcceptedAt: $record->termsAcceptedAt,
            unitRoles: $record->unitRoles,
            globalRoles: $record->globalRoles,
            attributes: $record->attributes,
            id: $record->id,
        ));

        event(new UsimEvent('email_verified', ['user' => $updated]));
    }
}
