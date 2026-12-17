<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

/**
 * Resolves safe public client configuration for Laravel Echo without exposing backend secrets.
 */
final class UsimBroadcastClientConfig
{
    /**
     * @return array{
     *     enabled: bool,
     *     broadcaster: 'reverb'|'pusher',
     *     key: string,
     *     wsHost: ?string,
     *     wsPort: ?int,
     *     wssPort: ?int,
     *     forceTLS: ?bool,
     *     cluster: string,
     *     channel_prefix: string,
     *     channel_type: 'private'|'public',
     *     authEndpoint: string
     * }
     */
    public static function resolve(): array
    {
        $enabled = (bool) config('usim.broadcasting.enabled', false);

        $rawBroadcaster = config(
            'usim.broadcasting.client.broadcaster',
            config('broadcasting.default', 'reverb')
        );
        $broadcaster = is_string($rawBroadcaster) && strtolower(trim($rawBroadcaster)) === 'pusher'
            ? 'pusher'
            : 'reverb';

        $key = self::nonEmptyString(config('usim.broadcasting.client.key'))
            ?? self::nonEmptyString(config("broadcasting.connections.{$broadcaster}.key"))
            ?? '';

        $wsHost = self::nonEmptyString(config('usim.broadcasting.client.host'));

        $rawPort = config('usim.broadcasting.client.port');
        $wsPort = is_numeric($rawPort) && (int) $rawPort > 0 ? (int) $rawPort : null;
        $wssPort = $wsPort;

        $rawScheme = self::nonEmptyString(config('usim.broadcasting.client.scheme'));
        $forceTLS = null;
        if ($rawScheme !== null) {
            $normalizedScheme = strtolower($rawScheme);
            if (in_array($normalizedScheme, ['https', 'wss'], true)) {
                $forceTLS = true;
            } elseif (in_array($normalizedScheme, ['http', 'ws'], true)) {
                $forceTLS = false;
            }
        }

        $cluster = self::nonEmptyString(config('usim.broadcasting.client.cluster')) ?? 'mt1';

        $rawPrefix = self::nonEmptyString(config('usim.broadcasting.channel_prefix'));
        $channelPrefix = $rawPrefix !== null ? trim($rawPrefix, " .\t\n\r\0\x0B") : 'usim.topics';
        if ($channelPrefix === '') {
            $channelPrefix = 'usim.topics';
        }

        $rawType = self::nonEmptyString(config('usim.broadcasting.channel_type'));
        $channelType = $rawType !== null && strtolower($rawType) === 'public' ? 'public' : 'private';

        $authEndpoint = self::nonEmptyString(config('usim.broadcasting.client.auth_endpoint')) ?? '/broadcasting/auth';

        return [
            'enabled' => $enabled && $key !== '',
            'broadcaster' => $broadcaster,
            'key' => $key,
            'wsHost' => $wsHost,
            'wsPort' => $wsPort,
            'wssPort' => $wssPort,
            'forceTLS' => $forceTLS,
            'cluster' => $cluster,
            'channel_prefix' => $channelPrefix,
            'channel_type' => $channelType,
            'authEndpoint' => $authEndpoint,
        ];
    }

    private static function nonEmptyString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
