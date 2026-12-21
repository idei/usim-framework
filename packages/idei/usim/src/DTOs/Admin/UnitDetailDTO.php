<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Admin;

/**
 * Immutable ORM-agnostic Master-Detail DTO for organizational unit administration.
 */
final readonly class UnitDetailDTO
{
    public function __construct(
        public int|string|null $id,
        public string $slug,
        public string $displayName = '',
        public ?string $type = null,
        public ?string $parentSlug = null,
        public bool $isSystem = false,
        public ?string $description = null,
        public ?string $icon = null,
        public bool $isPredefined = false,
    ) {}
}
