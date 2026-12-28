<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Auth;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Contracts\UpdateProfileActionInterface;
use Idei\Usim\DTOs\ProfileUpdateResult;
use Idei\Usim\DTOs\UpdateProfileData;
use Idei\Usim\Http\Requests\Auth\UpdateProfileRequest;
use Idei\Usim\Screen;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Idei\Usim\Support\ScreenRootRegistry;
use Idei\Usim\Support\UsimConfig;
use Idei\Usim\Upload\UploadService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class Profile extends Screen
{
    protected NewLabel $lbl_title;

    protected Button $btn_close_modal;

    protected NewLabel $lbl_unauthenticated;

    protected Container $cnt_profile_form;

    protected Input $input_name;

    protected Uploader $uploader_profile;

    protected Input $input_username;

    protected Input $input_email;

    protected Button $btn_toggle_change_email;

    protected Button $btn_save_profile;

    protected Button $btn_change_password;

    protected Button $btn_personal_devices;

    public function __construct(
        protected UpdateProfileActionInterface $profileUpdateAction,
    ) {
        parent::__construct();
    }

    public static function authorize(): bool
    {
        return self::requireAuth();
    }

    public static function getMenuLabel(): string
    {
        return 'Profile';
    }

    public static function getMenuIcon(): ?string
    {
        return '👤';
    }

    public function getUsernameInput(): ?Input
    {
        return $this->input_username ?? null;
    }

    protected function startingUI(): Container
    {
        $this->btn_close_modal->visible($this->isOpenedAsModal());
        if (isset($this->btn_personal_devices)) {
            $this->btn_personal_devices->visible(PersonalDevicesDialog::isFeatureEnabled());
        }
        $this->hydrateFromAuthenticatedUser();

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->btn_close_modal->visible($this->isOpenedAsModal());
        if (isset($this->btn_personal_devices)) {
            $this->btn_personal_devices->visible(PersonalDevicesDialog::isFeatureEnabled());
        }
        $this->hydrateFromAuthenticatedUser();
    }

    protected function usernameVerificationIgnoreUserId(): int|string|null
    {
        $id = Auth::id();

        return is_int($id) || is_string($id) ? $id : null;
    }

    protected function usernameVerificationAllowReserved(): bool
    {
        $user = Auth::user();

        return $user instanceof Authenticatable && method_exists($user, 'isRoot') && (bool) $user->isRoot();
    }

    public function onToggleChangeEmail(): void
    {
        $dialogClass = ScreenRootRegistry::resolveScreenClass('auth/change-email-dialog') ?? ChangeEmailDialog::class;
        $this->openModal($dialogClass);
    }

    public function onToggleChangePassword(): void
    {
        $dialogClass = ScreenRootRegistry::resolveScreenClass('auth/change-password-dialog') ?? ChangePasswordDialog::class;
        $this->openModal($dialogClass);
    }

    public function onTogglePersonalDevices(): void
    {
        if (! PersonalDevicesDialog::isFeatureEnabled()) {
            return;
        }

        $dialogClass = ScreenRootRegistry::resolveScreenClass('auth/personal-devices-dialog') ?? PersonalDevicesDialog::class;
        $this->openModal($dialogClass);
    }

    /**
     * Keep email field synchronized when ChangeEmailDialog updates the authenticated user.
     */
    public function onUpdatedProfile(?string $email = null): void
    {
        $user = Auth::user();
        if ($user instanceof Model) {
            $user->refresh();
            $currentEmail = $user->getAttribute('email');
            $this->input_email->value(is_string($currentEmail) ? $currentEmail : '')->error(null);
        } elseif (is_string($email) && trim($email) !== '') {
            $this->input_email->value(trim($email))->error(null);
        }
    }

    /**
     * Release any pending temporary username reservation when closing the profile modal.
     *
     * @param  array<string, mixed>  $params
     */
    public function onCloseModal(array $params = []): void
    {
        if (isset($this->input_username) && $this->input_username->isUsernameVerifyEnabled()) {
            $this->releaseUsernameReservation($this->input_username);
        }

        $this->closeModal();
    }

    /**
     * Save profile changes (name, verified username, and profile image).
     */
    public function onSaveProfile(UpdateProfileRequest $request): void
    {
        try {
            $user = Auth::user();
            if (! $user instanceof Model) {
                $this->toast(t('screens.auth.profile.toast.unauthenticated'), 'error');

                return;
            }

            $oldProfileImage = $user->getAttribute('profile_image');
            $oldFiles = is_string($oldProfileImage) ? $oldProfileImage : null;
            $confirmedFile = $this->uploader_profile->confirm($request, 'images', $oldFiles);
            $profileImage = null;
            if (is_string($confirmedFile) && $confirmedFile !== '') {
                $profileImage = $confirmedFile;
            } elseif (is_array($confirmedFile) && isset($confirmedFile[0]) && is_string($confirmedFile[0]) && $confirmedFile[0] !== '') {
                $profileImage = $confirmedFile[0];
            }

            $data = $this->buildProfileUpdateData($request, $profileImage);
            $result = $this->profileUpdateAction->execute($user, $data);

            if (! $result->isSuccess()) {
                if (isset($result->errors['username'][0])) {
                    $this->input_username->error($result->errors['username'][0])->verificationError($result->errors['username'][0]);
                }
                if (isset($result->errors['name'][0])) {
                    $this->input_name->error($result->errors['name'][0]);
                }
                $this->toast($result->message, 'error');

                return;
            }

            $this->input_name->error(null);

            if ($result->usernameChanged && $result->normalizedUsername !== null) {
                $this->consumeVerifiedUsername($this->input_username, $result->normalizedUsername);
                $this->input_username->markUsernameVerified($result->normalizedUsername);
            }

            $this->afterProfileSaved($request, $result);

            $this->notifyTopicChanged(UserMasterDetailService::TOPIC, [
                'operation' => 'profile_updated',
                'id' => $user->getKey(),
                'version' => (string) microtime(true),
            ]);

            if ($this->isOpenedAsModal()) {
                $this->closeModal();
            }

            $this->toast($result->message, 'success');
        } catch (\Throwable $e) {
            Log::error('Error saving profile: '.$e->getMessage()."\n".$e->getTraceAsString());
            $this->toast(t('screens.auth.profile.toast.save_error', ['message' => $e->getMessage()]), 'error');
        }
    }

    /**
     * Hook for extended subclasses to hydrate extra profile fields.
     */
    protected function hydrateProfileFields(Authenticatable $user): void
    {
        // Subclasses may override
    }

    /**
     * Hook for extended subclasses to customize the UpdateProfileData DTO.
     */
    protected function buildProfileUpdateData(UpdateProfileRequest $request, ?string $profileImage): UpdateProfileData
    {
        return $request->toProfileData($profileImage);
    }

    /**
     * Hook for extended subclasses to persist extra domain fields after saving the profile.
     */
    protected function afterProfileSaved(UpdateProfileRequest $request, ProfileUpdateResult $result): void
    {
        // Subclasses may override
    }

    private function hydrateFromAuthenticatedUser(): void
    {
        $user = Auth::user();

        if (! $user instanceof Model) {
            $this->lbl_unauthenticated->visible(true);
            $this->cnt_profile_form->visible(false);

            return;
        }

        $this->lbl_unauthenticated->visible(false);
        $this->cnt_profile_form->visible(true);

        $email = $user->getAttribute('email');
        $name = $user->getAttribute('name');
        $this->input_email->value(is_string($email) ? $email : '')->error(null);
        $this->input_name->value(is_string($name) ? $name : '');

        $usernameConfig = UsimConfig::identity()->username;
        $rawUsername = method_exists($user, 'getUsername') ? $user->getUsername() : $user->getAttribute('username');
        $currentUsername = is_string($rawUsername) ? $rawUsername : null;
        $this->input_username
            ->visible($usernameConfig->enabled)
            ->required($usernameConfig->enabled && $usernameConfig->required)
            ->verifyUsername($usernameConfig->enabled)
            ->minlength($usernameConfig->minLength)
            ->maxlength($usernameConfig->maxLength)
            ->label($this->translateProfileOrFallback('screens.auth.profile.username.label', 'Username'))
            ->placeholder($this->translateProfileOrFallback('screens.auth.profile.username.placeholder', 'e.g. john_smith'))
            ->error(null);

        if ($usernameConfig->enabled && is_string($currentUsername) && trim($currentUsername) !== '') {
            $this->input_username->markUsernameVerified($currentUsername);
        } else {
            $this->input_username->value('')->resetVerification();
        }

        $profileImage = $user->getAttribute('profile_image');
        $imageUrl = null;
        if (is_string($profileImage) && $profileImage !== '') {
            $imageUrl = UploadService::fileUrl("uploads/images/{$profileImage}").'?t='.time();
        }

        $this->uploader_profile->existingFile($imageUrl);

        if ($user instanceof Authenticatable) {
            $this->hydrateProfileFields($user);
        }
    }

    private function translateProfileOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
