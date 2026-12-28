<?php

declare(strict_types=1);

namespace Idei\Usim\Enums;

/**
 * Provisioning mechanism used to authenticate a hardware or personal device.
 */
enum DeviceProvisioningMode: string
{
    case PAIRING = 'pairing';
    case API_KEY = 'api_key';

    public static function fromMixed(mixed $raw): self
    {
        if ($raw instanceof self) {
            return $raw;
        }

        if (! is_string($raw)) {
            return self::PAIRING;
        }

        return match (strtolower(trim($raw))) {
            'api_key', 'apikey', 'api-key', 'key' => self::API_KEY,
            default => self::PAIRING,
        };
    }
}
