<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

/**
 * Resolves i18n keys safely at runtime without leaking untranslated keys.
 */
final readonly class MenuTextResolver
{
    public function translateKey(string $key): ?string
    {
        $trimmed = trim($key);
        if ($trimmed === '') {
            return null;
        }

        try {
            $translated = trim(t($trimmed));
        } catch (\Throwable) {
            return null;
        }

        if ($translated === '' || $translated === $trimmed) {
            return null;
        }

        return $translated;
    }

    public function resolveLabel(?string $configured, string $conventionKey, string $fallback): string
    {
        if ($configured !== null && trim($configured) !== '') {
            $trimmed = trim($configured);

            return $this->translateKey($trimmed) ?? $trimmed;
        }

        return $this->translateKey($conventionKey) ?? $fallback;
    }
}
