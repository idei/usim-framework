<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\Enums\Style;
use Illuminate\Support\Collection;

/**
 * @implements Detailable<FixtureProductDTO>
 * @implements CreatableDetail<FixtureProductDTO>
 * @implements UpdatableDetail<FixtureProductDTO>
 */
final class FixtureProductService implements CreatableDetail, DeletableDetail, Detailable, Listable, UpdatableDetail
{
    private FixtureProductRepositoryInterface $repository;

    public function __construct(?FixtureProductRepositoryInterface $repository = null)
    {
        $this->repository = $repository ?? (
            app()->bound(FixtureProductRepositoryInterface::class)
                ? app(FixtureProductRepositoryInterface::class)
                : new InMemoryFixtureProductRepository
        );
    }

    public function list(string $search = '', array $context = []): Collection
    {
        $items = collect($this->repository->all())->map(
            static fn (FixtureProductDTO $p): ListItemDTO => ListItemDTO::make(
                id: $p->id ?? 0,
                label: "{$p->name} ({$p->sku})",
                subtitle: '$'.number_format($p->price, 2),
                badge: $p->active ? 'Active' : 'Archived',
                badgeStyle: $p->active ? Style::SUCCESS : Style::SECONDARY,
            )
        );

        $term = mb_strtolower(trim($search));
        if ($term === '') {
            return $items->values();
        }

        return $items->filter(
            static fn (ListItemDTO $item): bool => str_contains(mb_strtolower($item->label), $term)
        )->values();
    }

    public function findDetail(int|string $id): ?FixtureProductDTO
    {
        return $this->repository->find($id);
    }

    public function createDetail(object $dto): FixtureProductDTO
    {
        assert($dto instanceof FixtureProductDTO);

        return $this->repository->create($dto);
    }

    public function updateDetail(int|string $id, object $dto): ?FixtureProductDTO
    {
        assert($dto instanceof FixtureProductDTO);

        return $this->repository->update($id, $dto);
    }

    public function deleteDetail(int|string $id): bool
    {
        return $this->repository->delete($id);
    }
}
