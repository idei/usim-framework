<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

/**
 * Immutable ORM-agnostic representation of a system language.
 */
final readonly class LanguageRecord
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $nativeName = null,
        public bool $isActive = true,
        public bool $isFallback = false,
        public int|string|null $id = null,
    ) {}

    public function displayLabel(): string
    {
        if ($this->nativeName !== null && trim($this->nativeName) !== '') {
            return trim($this->nativeName);
        }

        if (trim($this->name) !== '') {
            return trim($this->name);
        }

        return strtoupper($this->code);
    }

    /**
     * @return array{
     *     id: int|string|null,
     *     code: string,
     *     name: string,
     *     native_name: ?string,
     *     is_active: bool,
     *     is_fallback: bool
     * }
     */
    public function toDatasetItem(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'native_name' => $this->nativeName,
            'is_active' => $this->isActive,
            'is_fallback' => $this->isFallback,
        ];
    }
}
