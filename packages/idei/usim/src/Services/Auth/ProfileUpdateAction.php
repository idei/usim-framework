<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UpdateProfileActionInterface;
use Idei\Usim\DTOs\ProfileUpdateResult;
use Idei\Usim\DTOs\UpdateProfileData;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class ProfileUpdateAction implements UpdateProfileActionInterface
{
    public function __construct(
        protected UserRepositoryInterface $userRepository,
    ) {}

    public function execute(Authenticatable $user, UpdateProfileData $data): ProfileUpdateResult
    {
        if (! $user instanceof Model) {
            return ProfileUpdateResult::failed(
                t('screens.auth.profile.toast.unauthenticated'),
            );
        }

        $name = trim($data->name);
        if ($name === '') {
            $message = t('screens.auth.profile.validation.name_required');

            return ProfileUpdateResult::failed($message, ['name' => [$message]]);
        }

        $usernameConfig = UsimConfig::identity()->username;
        $usernameChanged = false;
        $normalizedUsername = null;
        $isRoot = method_exists($user, 'isRoot') && (bool) $user->isRoot();

        if ($usernameConfig->enabled && Schema::hasColumn($user->getTable(), 'username') && $data->hasUsername) {
            $usernameError = UsernameNormalizer::validate($data->username, $usernameConfig, allowReserved: $isRoot);
            if ($usernameError !== null) {
                return ProfileUpdateResult::failed($usernameError, ['username' => [$usernameError]]);
            }

            $normalizedUsername = UsernameNormalizer::normalize($data->username);
            $rawCurrent = method_exists($user, 'getUsername') ? $user->getUsername() : $user->getAttribute('username');
            $currentNormalized = UsernameNormalizer::normalize(is_string($rawCurrent) ? $rawCurrent : null);
            $usernameChanged = $normalizedUsername !== $currentNormalized;

            if ($normalizedUsername !== null && $usernameChanged) {
                $key = $user->getKey();
                $ignoreId = is_int($key) || is_string($key) ? $key : null;
                if ($this->userRepository->usernameExists($normalizedUsername, ignoreId: $ignoreId)) {
                    $translated = t('screens.auth.profile.validation.username_taken');
                    $takenMessage = $translated !== '' && $translated !== 'screens.auth.profile.validation.username_taken'
                        ? $translated
                        : 'This username is already taken.';

                    return ProfileUpdateResult::failed($takenMessage, ['username' => [$takenMessage]]);
                }
            }

            $user->setAttribute('username', $normalizedUsername);
        }

        $user->setAttribute('name', $name);

        if (is_string($data->profileImage) && trim($data->profileImage) !== '') {
            $user->setAttribute('profile_image', trim($data->profileImage));
        }

        $user->save();

        event(new UsimEvent('updated_profile', [
            'user' => $user,
        ]));

        return ProfileUpdateResult::success(
            message: t('screens.auth.profile.toast.updated'),
            user: $user,
            usernameChanged: $usernameChanged,
            normalizedUsername: $normalizedUsername,
        );
    }
}
