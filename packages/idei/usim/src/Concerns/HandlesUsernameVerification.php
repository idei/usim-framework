<?php

declare(strict_types=1);

namespace Idei\Usim\Concerns;

use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Contracts\UsernameAvailabilityServiceInterface;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\UIStateManager;

/**
 * Provides native USIM event handling for `Input` components configured for username
 * availability verification and atomic temporary reservation (`verify(true)` on non-email inputs).
 *
 * Subclasses automatically inherit:
 * - `onUsernameVerificationRequested()`
 * - `onUsernameVerificationReset()`
 */
trait HandlesUsernameVerification
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function onUsernameVerificationRequested(array $params = []): void
    {
        $input = $this->resolveVerifiableUsernameInput($params);
        if ($input === null) {
            return;
        }

        $rawUsername = $this->extractUsernameForVerification($input, $params);
        $precheckError = $this->beforeUsernameVerificationRequest($rawUsername, $input);
        if ($precheckError !== null && $precheckError !== '') {
            $input->value($rawUsername)->error($precheckError)->verificationError($precheckError);
            $this->toast($precheckError, 'error');

            return;
        }

        $result = $this->usernameAvailabilityService()->checkAndReserve(
            rawUsername: $rawUsername,
            ownerKey: $this->buildUsernameReservationOwnerKey($input),
            ignoreUserId: $this->usernameVerificationIgnoreUserId(),
            allowReserved: $this->usernameVerificationAllowReserved(),
        );

        if (! $result['ok']) {
            $error = $result['error'] ?? t('usim.component.input.username_verification.errors.taken');
            $input->value($rawUsername)->error($error)->verificationError($error);
            $this->toast($error, 'error');

            return;
        }

        $normalized = $result['username'] ?? (UsernameNormalizer::normalize($rawUsername) ?? mb_strtolower(trim($rawUsername)));
        $input->markUsernameVerified($normalized);
        $this->toast(t('usim.component.input.username_verification.verified_success', ['username' => $normalized]), 'success');
        $this->onUsernameVerified((string) $input->getName(), $normalized);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onUsernameVerificationReset(array $params = []): void
    {
        $input = $this->resolveVerifiableUsernameInput($params);
        if ($input === null) {
            return;
        }

        $this->releaseUsernameReservation($input);
        $input->resetVerification();
        $this->onUsernameVerificationResetHook((string) $input->getName());
    }

    protected function beforeUsernameVerificationRequest(string $rawUsername, Input $input): ?string
    {
        return null;
    }

    protected function onUsernameVerified(string $inputName, string $username): void
    {
        // Subclasses may override to react to username verification
    }

    protected function onUsernameVerificationResetHook(string $inputName): void
    {
        // Subclasses may override
    }

    protected function usernameVerificationIgnoreUserId(): int|string|null
    {
        return null;
    }

    protected function usernameVerificationAllowReserved(): bool
    {
        return false;
    }

    protected function isUsernameInputVerified(Input $input, string $username): bool
    {
        if (! $input->isUsernameVerifyEnabled()) {
            return true;
        }

        $normalized = UsernameNormalizer::normalize($username);
        if ($normalized === null) {
            return false;
        }

        return $input->isUsernameVerifiedFor($normalized)
            && $this->usernameAvailabilityService()->isReservedByOwner(
                $normalized,
                $this->buildUsernameReservationOwnerKey($input),
            );
    }

    protected function consumeVerifiedUsername(Input $input, string $username): bool
    {
        if (! $input->isUsernameVerifyEnabled()) {
            return true;
        }

        $normalized = UsernameNormalizer::normalize($username);
        if ($normalized === null || ! $input->isUsernameVerifiedFor($normalized)) {
            return false;
        }

        return $this->usernameAvailabilityService()->consume(
            $normalized,
            $this->buildUsernameReservationOwnerKey($input),
        );
    }

    protected function releaseUsernameReservation(Input $input): void
    {
        $previous = $input->getVerifiedUsername();
        $this->usernameAvailabilityService()->release(
            $this->buildUsernameReservationOwnerKey($input),
            $previous,
        );
    }

    protected function usernameAvailabilityService(): UsernameAvailabilityServiceInterface
    {
        return app(UsernameAvailabilityServiceInterface::class);
    }

    protected function buildUsernameReservationOwnerKey(Input $input): string
    {
        $clientId = UIStateManager::getOrCreateClientId();
        $componentName = (string) ($input->getName() ?: $input->getId());

        return static::class.'|'.$clientId.'|'.$componentName;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function resolveVerifiableUsernameInput(array $params): ?Input
    {
        $triggerId = $this->getCurrentTriggerComponentId();
        if ($triggerId !== null) {
            $component = $this->findRootComponentAs($triggerId, Input::class);
            if ($component instanceof Input && $component->isUsernameVerifyEnabled()) {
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
            if ($component instanceof Input && $component->isUsernameVerifyEnabled()) {
                return $component;
            }
        }

        $root = $this->getContainer();
        if ($root instanceof Container) {
            $matches = $this->collectVerifiableUsernameInputs($root);
            if (count($matches) === 1) {
                return $matches[0];
            }
        }

        return null;
    }

    /**
     * @return list<Input>
     */
    private function collectVerifiableUsernameInputs(Container $container): array
    {
        $found = [];

        foreach ($container->getChildren() as $child) {
            if ($child instanceof Input && $child->isUsernameVerifyEnabled()) {
                $found[] = $child;
            } elseif ($child instanceof Container) {
                $found = array_merge($found, $this->collectVerifiableUsernameInputs($child));
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function extractUsernameForVerification(Input $input, array $params): string
    {
        if (is_string($params['username'] ?? null)) {
            return $params['username'];
        }

        if (is_string($params['value'] ?? null)) {
            return $params['value'];
        }

        $name = (string) $input->getName();
        if ($name !== '' && is_string($params[$name] ?? null)) {
            return $params[$name];
        }

        $stored = $input->getValue();

        return is_string($stored) ? $stored : '';
    }
}
