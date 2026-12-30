<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

use Idei\Usim\DTOs\ClientContext;

/**
 * Octane-safe request-scoped holder for the active ClientContext.
 *
 * Cleared on every request in both `PrepareUIContext::handle()` and
 * `UsimServiceProvider`'s `RequestReceived` listener (matching `DeviceDelegatedContext`).
 */
final class ClientContextHolder
{
    private static ?ClientContext $current = null;

    public static function set(ClientContext $context): void
    {
        self::$current = $context;
    }

    public static function current(): ClientContext
    {
        return self::$current ?? ClientContext::default();
    }

    public static function hasExplicitContext(): bool
    {
        return self::$current !== null;
    }

    public static function clear(): void
    {
        self::$current = null;
    }
}
