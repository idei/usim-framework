<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DevicePairingManager
{
    protected int $ttl = 900;

    /**
     * @return array{pin: string, session_token: string, expires_in: int}
     */
    public function initiate(): array
    {
        $pin = $this->generateUniquePin();
        $sessionToken = Str::uuid()->toString();

        Cache::put("usim_pairing_pin:{$pin}", [
            'session_token' => $sessionToken,
            'status' => 'pending',
            'access_token' => null,
        ], $this->ttl);

        Cache::put("usim_pairing_session:{$sessionToken}", $pin, $this->ttl);

        return [
            'pin' => $pin,
            'session_token' => $sessionToken,
            'expires_in' => $this->ttl,
        ];
    }

    public function pollStatus(string $sessionToken): ?string
    {
        $pin = Cache::get("usim_pairing_session:{$sessionToken}");

        if (! is_string($pin) || $pin === '') {
            return null;
        }

        $data = Cache::get("usim_pairing_pin:{$pin}");

        if (is_array($data) && ($data['status'] ?? null) === 'approved' && ! empty($data['access_token']) && is_string($data['access_token'])) {
            Cache::forget("usim_pairing_pin:{$pin}");
            Cache::forget("usim_pairing_session:{$sessionToken}");

            return $data['access_token'];
        }

        return 'pending';
    }

    public function isValidPin(string $pin): bool
    {
        $data = Cache::get("usim_pairing_pin:{$pin}");

        return is_array($data) && ($data['status'] ?? null) === 'pending';
    }

    /**
     * Approve a pending PIN and return the issued access token (supports both Sanctum models and non-Eloquent tokens).
     */
    public function approveAndIssueToken(string $pin, ?object $device = null, ?string $explicitToken = null): ?string
    {
        $data = Cache::get("usim_pairing_pin:{$pin}");
        if (! is_array($data) || ($data['status'] ?? null) !== 'pending') {
            return null;
        }

        $token = $this->resolveIssuedToken($device, $explicitToken);
        if ($token === null) {
            return null;
        }

        $data['status'] = 'approved';
        $data['access_token'] = $token;
        Cache::put("usim_pairing_pin:{$pin}", $data, $this->ttl);

        return $token;
    }

    public function approve(string $pin, object $device): bool
    {
        if (! method_exists($device, 'createToken') && ! ($device instanceof DeviceRecord)) {
            return false;
        }

        return $this->approveAndIssueToken($pin, $device) !== null;
    }

    protected function resolveIssuedToken(?object $device, ?string $explicitToken): ?string
    {
        if ($explicitToken !== null && trim($explicitToken) !== '') {
            return trim($explicitToken);
        }

        if ($device !== null && method_exists($device, 'createToken')) {
            /** @var object{plainTextToken: string} $tokenResult */
            $tokenResult = $device->createToken('Device Access Token');

            return $tokenResult->plainTextToken;
        }

        if ($device instanceof DeviceRecord) {
            return $device->deviceToken !== null && trim($device->deviceToken) !== ''
                ? trim($device->deviceToken)
                : 'usim_dev_'.Str::random(48);
        }

        return 'usim_dev_'.Str::random(48);
    }

    protected function generateUniquePin(): string
    {
        do {
            $pin = (string) random_int(1000, 9999);
        } while (Cache::has("usim_pairing_pin:{$pin}"));

        return $pin;
    }
}
