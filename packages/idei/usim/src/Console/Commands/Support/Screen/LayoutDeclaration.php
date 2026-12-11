<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

/**
 * Immutable representation of a resolved page layout declaration for a scaffolded Screen.
 */
readonly class LayoutDeclaration
{
    public function __construct(
        public ?string $declaration,
        public ?string $import,
        public string $normalized,
    ) {}

    /**
     * @return array{declaration: ?string, import: ?string, normalized: string}
     */
    public function toArray(): array
    {
        return [
            'declaration' => $this->declaration,
            'import' => $this->import,
            'normalized' => $this->normalized,
        ];
    }
}
