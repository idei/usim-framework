<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Auth;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Mail\EmailChangedNoticeMail;
use Idei\Usim\Screen;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Focused vendor-first modal Screen for changing the authenticated user's email
 * requiring current password confirmation, inline OTP verification on the new email,
 * and a security alert sent to the previous email address.
 */
class ChangeEmailDialog extends Screen
{
    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $layout = null;

    public static bool $showInMenu = false;

    protected NewLabel $lbl_change_email_title;

    protected Button $btn_close_dialog;

    protected Input $input_current_password;

    protected Input $input_new_email;

    protected Button $btn_cancel_email_change;

    protected Button $btn_confirm_email_change;

    private readonly UserRepositoryInterface $userRepository;

    public function __construct(?UserRepositoryInterface $userRepository = null)
    {
        $this->userRepository = $userRepository ?? app(UserRepositoryInterface::class);
        parent::__construct();
    }

    public static function authorize(): bool
    {
        return self::requireAuth();
    }

    protected function startingUI(): Container
    {
        $this->input_current_password->value('')->error(null);
        $this->input_new_email->value('')->resetVerification();

        return $this->layoutContainer();
    }

    protected function beforeEmailVerificationRequest(string $email, Input $input): ?string
    {
        $user = Auth::user();
        if (! $user instanceof Model) {
            return $this->translateOrFallback('screens.auth.profile.toast.unauthenticated', 'You must be signed in.');
        }

        return $this->validateCandidateNewEmail($user, $email);
    }

    public function onCancelEmailChange(): void
    {
        $this->closeModal();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onConfirmEmailChange(array $params): void
    {
        $user = Auth::user();
        if (! $user instanceof Model) {
            $this->toast($this->translateOrFallback('screens.auth.profile.toast.unauthenticated', 'You must be signed in.'), 'error');

            return;
        }

        $this->input_current_password->error(null);
        $this->input_new_email->error(null);

        $currentPassword = is_string($params['input_current_password'] ?? null)
            ? $params['input_current_password']
            : '';
        $newEmail = is_string($params['input_new_email'] ?? null)
            ? mb_strtolower(trim($params['input_new_email']))
            : '';

        $storedPassword = $user->getAttribute('password');
        if ($currentPassword === '' || ! is_string($storedPassword) || ! Hash::check($currentPassword, $storedPassword)) {
            $message = $this->translateOrFallback('screens.auth.profile.change_email.errors.invalid_password', 'The current password is incorrect.');
            $this->input_current_password->error($message);
            $this->toast($message, 'error');

            return;
        }

        $emailError = $this->validateCandidateNewEmail($user, $newEmail);
        if ($emailError !== null) {
            $this->input_new_email->error($emailError);
            $this->toast($emailError, 'error');

            return;
        }

        if (! $this->consumeVerifiedEmail($this->input_new_email, $newEmail)) {
            $message = t('usim.component.input.verification.errors.not_verified');
            $this->input_new_email->error($message)->verificationError($message);
            $this->toast($message, 'error');

            return;
        }

        $rawOldEmail = $user->getAttribute('email');
        $oldEmail = is_string($rawOldEmail) ? $rawOldEmail : '';
        $rawName = $user->getAttribute('name');
        $userName = is_string($rawName) ? $rawName : '';

        $user->setAttribute('email', $newEmail);
        $user->setAttribute('email_verified_at', now());
        $user->save();

        if ($oldEmail !== '') {
            $this->sendEmailChangedSecurityNotice($oldEmail, $userName, $newEmail);
        }

        event(new UsimEvent('updated_profile', [
            'user' => $user,
            'email' => $newEmail,
        ]));

        $this->notifyTopicChanged(UserMasterDetailService::TOPIC, [
            'operation' => 'email_updated',
            'id' => $user->getKey(),
            'version' => (string) microtime(true),
        ]);

        $this->closeModal();
        $this->toast($this->translateOrFallback('screens.auth.profile.change_email.success', 'Email address updated successfully.'), 'success');
    }

    private function validateCandidateNewEmail(Model $user, string $email): ?string
    {
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return t('usim.component.input.verification.errors.invalid_email');
        }

        $rawCurrentEmail = $user->getAttribute('email');
        $currentEmail = is_string($rawCurrentEmail) ? mb_strtolower(trim($rawCurrentEmail)) : '';
        if ($currentEmail === $email) {
            return $this->translateOrFallback('screens.auth.profile.change_email.errors.same_email', 'The new email must be different from your current email.');
        }

        $key = $user->getKey();
        $ignoreId = is_int($key) || is_string($key) ? $key : null;
        if ($this->userRepository->emailExists($email, ignoreId: $ignoreId)) {
            return $this->translateOrFallback('screens.auth.profile.change_email.errors.email_taken', 'This email address is already in use by another account.');
        }

        return null;
    }

    private function sendEmailChangedSecurityNotice(string $oldEmail, string $userName, string $newEmail): void
    {
        try {
            Mail::to($oldEmail)->send(new EmailChangedNoticeMail($userName, $newEmail));
        } catch (\Throwable $e) {
            Log::warning('Failed to send email changed security notice', [
                'old_email' => $oldEmail,
                'new_email' => $newEmail,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    private function translateOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
