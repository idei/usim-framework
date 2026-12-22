<?php

declare(strict_types=1);

// @usim: feature="admin", type="screen"

namespace App\UI\Screens\Auth;

use App\Models\User;
use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Auth\ChangeEmailDialog;
use Idei\Usim\Screens\Auth\ChangePasswordDialog;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\UsimConfig;
use Idei\Usim\Upload\UploadService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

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

    public function __construct(
        protected UserRepositoryInterface $userRepository,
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

    protected function startingUI(): Container
    {
        $this->btn_close_modal->visible($this->isOpenedAsModal());
        $this->hydrateFromAuthenticatedUser();

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->btn_close_modal->visible($this->isOpenedAsModal());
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

        return $user instanceof User && $user->isRoot();
    }

    public function onToggleChangeEmail(): void
    {
        $this->openModal(ChangeEmailDialog::class);
    }

    public function onToggleChangePassword(): void
    {
        $this->openModal(ChangePasswordDialog::class);
    }

    /**
     * Keep email field synchronized when ChangeEmailDialog updates the authenticated user.
     *
     * @param  array<string, mixed>  $params
     */
    public function onUpdatedProfile(array $params = []): void
    {
        $user = Auth::user();
        if ($user instanceof User) {
            $user->refresh();
            $this->input_email->value((string) $user->email)->error(null);
        } elseif (is_string($params['email'] ?? null) && trim($params['email']) !== '') {
            $this->input_email->value(trim($params['email']))->error(null);
        }
    }

    /**
     * Release any pending temporary username reservation when closing the profile modal.
     *
     * @param  array<string, mixed>  $params
     */
    public function onCloseModal(array $params): void
    {
        if (isset($this->input_username) && $this->input_username->isUsernameVerifyEnabled()) {
            $this->releaseUsernameReservation($this->input_username);
        }

        $this->closeModal();
    }

    /**
     * Save profile changes (name, verified username, and profile image).
     *
     * @param  array<string, mixed>  $params
     */
    public function onSaveProfile(array $params): void
    {
        try {
            $user = Auth::user();

            if (! $user instanceof User) {
                $this->toast(t('screens.auth.profile.toast.unauthenticated'), 'error');

                return;
            }

            $rawName = $params['input_name'] ?? '';
            $name = is_string($rawName) ? trim($rawName) : '';

            if ($name === '') {
                $this->input_name->error(t('screens.auth.profile.validation.name_required'));

                return;
            }

            $this->input_username->error(null);
            $usernameConfig = UsimConfig::identity()->username;
            $usernameChanged = false;
            $normalizedUsername = null;

            if ($usernameConfig->enabled && Schema::hasColumn($user->getTable(), 'username') && array_key_exists('input_username', $params)) {
                $rawUsername = is_string($params['input_username']) ? $params['input_username'] : null;
                $usernameError = UsernameNormalizer::validate($rawUsername, $usernameConfig, allowReserved: $user->isRoot());
                if ($usernameError !== null) {
                    $this->input_username->error($usernameError)->verificationError($usernameError);
                    $this->toast($usernameError, 'error');

                    return;
                }

                $normalizedUsername = UsernameNormalizer::normalize($rawUsername);
                $currentNormalized = UsernameNormalizer::normalize($user->getUsername());
                $usernameChanged = $normalizedUsername !== $currentNormalized;

                if ($normalizedUsername !== null && $usernameChanged) {
                    if ($this->input_username->isUsernameVerifyEnabled() && ! $this->isUsernameInputVerified($this->input_username, $normalizedUsername)) {
                        $notVerified = t('usim.component.input.username_verification.errors.not_verified');
                        $this->input_username->error($notVerified)->verificationError($notVerified);
                        $this->toast($notVerified, 'error');

                        return;
                    }

                    if ($this->userRepository->usernameExists($normalizedUsername, ignoreId: $user->id)) {
                        $takenMessage = $this->translateProfileOrFallback('screens.auth.profile.validation.username_taken', 'This username is already taken.');
                        $this->input_username->error($takenMessage)->verificationError($takenMessage);
                        $this->toast($takenMessage, 'error');

                        return;
                    }
                }

                $user->username = $normalizedUsername;
            }

            $user->name = $name;

            $confirmedFile = $this->uploader_profile->confirm($params, 'images', $user->profile_image);
            if (is_string($confirmedFile) && $confirmedFile !== '') {
                $user->profile_image = $confirmedFile;
            } elseif (is_array($confirmedFile) && isset($confirmedFile[0]) && is_string($confirmedFile[0]) && $confirmedFile[0] !== '') {
                $user->profile_image = $confirmedFile[0];
            }

            $user->save();
            $this->input_name->error(null);

            if ($usernameChanged && $normalizedUsername !== null) {
                $this->consumeVerifiedUsername($this->input_username, $normalizedUsername);
                $this->input_username->markUsernameVerified($normalizedUsername);
            }

            event(new UsimEvent('updated_profile', [
                'user' => $user,
            ]));

            $this->notifyTopicChanged(UserMasterDetailService::TOPIC, [
                'operation' => 'profile_updated',
                'id' => $user->id,
                'version' => (string) microtime(true),
            ]);

            if ($this->isOpenedAsModal()) {
                $this->closeModal();
            }

            $this->toast(t('screens.auth.profile.toast.updated'), 'success');
        } catch (\Throwable $e) {
            Log::error('Error saving profile: '.$e->getMessage()."\n".$e->getTraceAsString());
            $this->toast(t('screens.auth.profile.toast.save_error', ['message' => $e->getMessage()]), 'error');
        }
    }

    private function hydrateFromAuthenticatedUser(): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            $this->lbl_unauthenticated->visible(true);
            $this->cnt_profile_form->visible(false);

            return;
        }

        $this->lbl_unauthenticated->visible(false);
        $this->cnt_profile_form->visible(true);

        $this->input_email->value((string) $user->email)->error(null);
        $this->input_name->value($user->name ?? '');

        $usernameConfig = UsimConfig::identity()->username;
        $currentUsername = $user->getUsername();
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

        $profileImage = $user->profile_image;
        $imageUrl = null;
        if (is_string($profileImage) && $profileImage !== '') {
            $imageUrl = UploadService::fileUrl("uploads/images/{$profileImage}").'?t='.time();
        }

        $this->uploader_profile->existingFile($imageUrl);
    }

    private function translateProfileOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
