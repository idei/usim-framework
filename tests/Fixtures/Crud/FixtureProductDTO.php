<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

use Idei\Usim\Attributes\Crud\BelongsTo;
use Idei\Usim\Attributes\Crud\BelongsToMany;
use Idei\Usim\Attributes\Crud\CrudField;

final readonly class FixtureProductDTO
{
    /**
     * @param  list<int|string>  $tagIds
     */
    public function __construct(
        public int|string|null $id,
        public string $sku,
        public string $name,
        public float $price,
        public bool $active = true,
        #[CrudField(type: 'textarea')]
        public ?string $notes = null,
        #[BelongsTo(FixtureBrandService::class)]
        public int|string|null $brandId = null,
        #[BelongsToMany(FixtureTagService::class)]
        public array $tagIds = [],
    ) {}

    public function withId(int|string $id): self
    {
        return new self(
            id: $id,
            sku: $this->sku,
            name: $this->name,
            price: $this->price,
            active: $this->active,
            notes: $this->notes,
            brandId: $this->brandId,
            tagIds: $this->tagIds,
        );
    }
}
