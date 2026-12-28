<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts;

use Idei\Usim\DTOs\Persistence\DeviceRecord;

/**
 * Service contract for issuing, rotating, revoking, and verifying hashed IoT device API keys.
 */
interface DeviceApiKeyServiceInterface
{
    /**
     * @return array{plain_text_key: string, prefix: string, expires_at: ?string, device: DeviceRecord}
     */
    public function issue(int|string $deviceId, ?int $expiresInDays = null): array;

    /**
     * @return array{plain_text_key: string, prefix: string, expires_at: ?string, device: DeviceRecord}
     */
    public function rotate(int|string $deviceId, ?int $expiresInDays = null): array;

    public function revoke(int|string $deviceId): bool;

    public function authenticate(string $plainTextKey): ?PairableActorInterface;
}
