<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

interface FixtureProductRepositoryInterface
{
    /** @return list<FixtureProductDTO> */
    public function all(): array;

    public function find(int|string $id): ?FixtureProductDTO;

    public function create(FixtureProductDTO $dto): FixtureProductDTO;

    public function update(int|string $id, FixtureProductDTO $dto): ?FixtureProductDTO;

    public function delete(int|string $id): bool;
}
