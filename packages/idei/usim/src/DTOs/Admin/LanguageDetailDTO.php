<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Admin;

/**
 * Immutable Master-Detail DTO representing a configurable USIM language.
 */
final readonly class LanguageDetailDTO
{
    public function __construct(
        public ?string $id = null,
        public string $code = '',
        public string $name = '',
        public ?string $nativeName = null,
        public bool $isActive = true,
        public bool $isFallback = false,
    ) {}
}
