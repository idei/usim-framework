<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\DTOs\ListItemDTO;
use Illuminate\Support\Collection;

/**
 * @implements Detailable<FixtureProductDTO>
 */
final class FixtureReadOnlyCatalogService implements Detailable, Listable
{
    private InMemoryFixtureProductRepository $repository;

    public function __construct()
    {
        $this->repository = new InMemoryFixtureProductRepository;
    }

    public function list(string $search = '', array $context = []): Collection
    {
        return collect($this->repository->all())->map(
            static fn (FixtureProductDTO $p): ListItemDTO => ListItemDTO::make(
                id: $p->id ?? 0,
                label: $p->name,
                subtitle: $p->sku,
            )
        );
    }

    public function findDetail(int|string $id): ?FixtureProductDTO
    {
        return $this->repository->find($id);
    }
}
