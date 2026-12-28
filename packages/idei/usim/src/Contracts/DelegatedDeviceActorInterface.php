<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts;

/**
 * Contract for hardware or personal devices that can carry scoped delegated identity
 * on behalf of a human owner user (e.g. VR headsets, accessibility or elder-care devices).
 */
interface DelegatedDeviceActorInterface extends PairableActorInterface
{
    public function getDeviceIdentifier(): int|string;

    public function getDeviceName(): string;

    public function isPersonalDevice(): bool;

    public function getOwnerUserId(): int|string|null;

    /**
     * @return list<string>
     */
    public function getDelegatedScopes(): array;

    public function allowsDelegatedScope(string $permission): bool;
}
