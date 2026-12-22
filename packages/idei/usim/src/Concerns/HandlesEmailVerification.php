<?php

declare(strict_types=1);

namespace Idei\Usim\Concerns;

use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Contracts\EmailVerificationCodeServiceInterface;
use Idei\Usim\Support\UIStateManager;

/**
 * Provides native USIM event handling for `Input` components configured with `verify(true)`.
 *
 * Subclasses automatically inherit:
 * - `onEmailVerificationRequested()`
 * - `onEmailVerificationSubmitted()`
 * - `onEmailVerificationReset()`
 *
 * Subclasses may optionally override:
 * - `beforeEmailVerificationRequest(string $email, Input $input): ?string`
 * - `onEmailVerified(string $inputName, string $email): void`
 * - `onEmailVerificationResetHook(string $inputName): void`
 */
trait HandlesEmailVerification
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function onEmailVerificationRequested(array $params = []): void
    {
        $input = $this->resolveVerifiableEmailInput($params);
        if ($input === null) {
            return;
        }

        $email = $this->extractEmailForVerification($input, $params);
        $service = $this->emailVerificationCodeService();
        $normalized = $service->normalizeEmail($email);

        if ($normalized === '' || ! filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            $message = t('usim.component.input.verification.errors.invalid_email');
            $input->error($message)->verificationError($message);
            $this->toast($message, 'error');

            return;
        }

        $precheckError = $this->beforeEmailVerificationRequest($normalized, $input);
        if ($precheckError !== null && $precheckError !== '') {
            $input->value($normalized)->error($precheckError)->verificationError($precheckError);
            $this->toast($precheckError, 'error');

            return;
        }

        $result = $service->send($normalized, $this->buildEmailVerificationScope($input));

        if (! $result['ok']) {
            $error = $result['error'] ?? t('usim.component.input.verification.errors.send_failed');
            $input->value($normalized)->verificationError($error);
            if (isset($result['resend_available_at'])) {
                $input->markVerificationCodeSent($normalized, $result['resend_available_at']);
                $input->verificationError($error);
            }
            $this->toast($error, 'error');

            return;
        }

        $resendAvailableAt = $result['resend_available_at'] ?? (now()->getTimestamp() + $service->resendCooldownSeconds());
        $expiresMinutes = $result['expires_minutes'] ?? $service->expiresMinutes();

        $input->markVerificationCodeSent($normalized, $resendAvailableAt);

        $toastMessage = t('usim.component.input.verification.code_sent', [
            'email' => $normalized,
            'minutes' => $expiresMinutes,
        ]);

        $toastDuration = 4000;
        if (! app()->isProduction() && isset($result['debug_code']) && $result['debug_code'] !== '') {
            $toastMessage .= ' (OTP: '.$result['debug_code'].')';
            $toastDuration = 20000;
        }

        $this->toast($toastMessage, 'info', duration: $toastDuration);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onEmailVerificationSubmitted(array $params = []): void
    {
        $input = $this->resolveVerifiableEmailInput($params);
        if ($input === null) {
            return;
        }

        $email = $this->extractEmailForVerification($input, $params);
        $code = is_string($params['code'] ?? null) ? $params['code'] : '';

        $service = $this->emailVerificationCodeService();
        $normalized = $service->normalizeEmail($email);

        $result = $service->verify($normalized, $code, $this->buildEmailVerificationScope($input));

        if (! $result['ok']) {
            $error = $result['error'] ?? t('usim.component.input.verification.errors.code_invalid', ['remaining' => 0]);
            $input->verificationError($error);
            $this->toast($error, 'error');

            return;
        }

        $input->markEmailVerified($normalized);
        $this->toast(t('usim.component.input.verification.verified_success'), 'success');
        $this->onEmailVerified((string) $input->getName(), $normalized);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onEmailVerificationReset(array $params = []): void
    {
        $input = $this->resolveVerifiableEmailInput($params);
        if ($input === null) {
            return;
        }

        $previousEmail = $input->getVerifiedEmail() ?? (is_string($input->getValue()) ? $input->getValue() : '');
        if ($previousEmail !== '') {
            $this->emailVerificationCodeService()->clear($previousEmail, $this->buildEmailVerificationScope($input));
        }

        $input->resetVerification();
        $this->onEmailVerificationResetHook((string) $input->getName());
    }

    /**
     * Optional hook executed before sending an OTP code.
     * Return a non-empty error string to abort sending.
     */
    protected function beforeEmailVerificationRequest(string $email, Input $input): ?string
    {
        return null;
    }

    /**
     * Optional hook invoked when an Input's email has been verified.
     */
    protected function onEmailVerified(string $inputName, string $email): void
    {
        // Subclasses may override to enable buttons or react to verification
    }

    /**
     * Optional hook invoked when a verified Input is reset to editable state.
     */
    protected function onEmailVerificationResetHook(string $inputName): void
    {
        // Subclasses may override
    }

    /**
     * Check whether the given Input is verified for the specified email address
     * (validating both component state and server-side cache proof).
     */
    protected function isEmailInputVerified(Input $input, string $email): bool
    {
        if (! $input->isVerifyEnabled()) {
            return true;
        }

        $service = $this->emailVerificationCodeService();
        $normalized = $service->normalizeEmail($email);

        if ($normalized === '') {
            return false;
        }

        return $input->isVerifiedFor($normalized)
            && $service->isVerified($normalized, $this->buildEmailVerificationScope($input));
    }

    /**
     * Validate and atomically consume the server-side email verification proof
     * when submitting a form.
     */
    protected function consumeVerifiedEmail(Input $input, string $email): bool
    {
        if (! $input->isVerifyEnabled()) {
            return true;
        }

        $service = $this->emailVerificationCodeService();
        $normalized = $service->normalizeEmail($email);

        if ($normalized === '' || ! $input->isVerifiedFor($normalized)) {
            return false;
        }

        return $service->consumeVerification($normalized, $this->buildEmailVerificationScope($input));
    }

    protected function emailVerificationCodeService(): EmailVerificationCodeServiceInterface
    {
        return app(EmailVerificationCodeServiceInterface::class);
    }

    protected function buildEmailVerificationScope(Input $input): string
    {
        $clientId = UIStateManager::getOrCreateClientId();
        $componentName = (string) ($input->getName() ?: $input->getId());

        return static::class.'|'.$clientId.'|'.$componentName;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function resolveVerifiableEmailInput(array $params): ?Input
    {
        $triggerId = $this->getCurrentTriggerComponentId();
        if ($triggerId !== null) {
            $component = $this->findRootComponentAs($triggerId, Input::class);
            if ($component instanceof Input && $component->isVerifyEnabled()) {
                return $component;
            }
        }

        $inputName = null;
        if (is_string($params['input_name'] ?? null) && $params['input_name'] !== '') {
            $inputName = $params['input_name'];
        } elseif (is_string($params['name'] ?? null) && $params['name'] !== '') {
            $inputName = $params['name'];
        }

        if ($inputName !== null) {
            $component = $this->ui($inputName);
            if ($component instanceof Input && $component->isVerifyEnabled()) {
                return $component;
            }
        }

        // Fallback: if the screen contains exactly one verifiable Input, resolve it
        $root = $this->getContainer();
        if ($root instanceof Container) {
            $matches = $this->collectVerifiableInputs($root);
            if (count($matches) === 1) {
                return $matches[0];
            }
        }

        return null;
    }

    /**
     * @return list<Input>
     */
    private function collectVerifiableInputs(Container $container): array
    {
        $found = [];

        foreach ($container->getChildren() as $child) {
            if ($child instanceof Input && $child->isVerifyEnabled() && ! $child->isUsernameVerifyEnabled()) {
                $found[] = $child;
            } elseif ($child instanceof Container) {
                $found = array_merge($found, $this->collectVerifiableInputs($child));
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function extractEmailForVerification(Input $input, array $params): string
    {
        if (is_string($params['email'] ?? null) && trim($params['email']) !== '') {
            return $params['email'];
        }

        if (is_string($params['value'] ?? null) && trim($params['value']) !== '') {
            return $params['value'];
        }

        $name = (string) $input->getName();
        if ($name !== '' && is_string($params[$name] ?? null) && trim($params[$name]) !== '') {
            return $params[$name];
        }

        $stored = $input->getValue();

        return is_string($stored) ? $stored : '';
    }
}
