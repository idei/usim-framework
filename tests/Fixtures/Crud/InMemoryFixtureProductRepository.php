<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

final class InMemoryFixtureProductRepository implements FixtureProductRepositoryInterface
{
    /** @var array<string, FixtureProductDTO> */
    private array $items;

    public function __construct()
    {
        $this->items = [
            '1' => new FixtureProductDTO(
                id: 1,
                sku: 'SKU-100',
                name: 'Industrial Sensor',
                price: 149.90,
                active: true,
                notes: 'Calibrated unit',
                brandId: 'acme',
                tagIds: ['featured', 'fragile'],
            ),
            '2' => new FixtureProductDTO(
                id: 2,
                sku: 'SKU-200',
                name: 'Control Valve',
                price: 89.50,
                active: false,
                notes: null,
                brandId: 'globex',
                tagIds: [],
            ),
        ];
    }

    public function all(): array
    {
        return array_values($this->items);
    }

    public function find(int|string $id): ?FixtureProductDTO
    {
        return $this->items[(string) $id] ?? null;
    }

    public function create(FixtureProductDTO $dto): FixtureProductDTO
    {
        $nextId = count($this->items) + 10;
        $stored = $dto->withId($nextId);
        $this->items[(string) $nextId] = $stored;

        return $stored;
    }

    public function update(int|string $id, FixtureProductDTO $dto): ?FixtureProductDTO
    {
        $key = (string) $id;
        if (! isset($this->items[$key])) {
            return null;
        }

        $updated = $dto->withId($id);
        $this->items[$key] = $updated;

        return $updated;
    }

    public function delete(int|string $id): bool
    {
        $key = (string) $id;
        if (! isset($this->items[$key])) {
            return false;
        }

        unset($this->items[$key]);

        return true;
    }
}
