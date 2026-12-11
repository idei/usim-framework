<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\DTOs\ListItemDTO;
use Illuminate\Support\Collection;

final class FixtureBrandService implements Listable
{
    public function list(string $search = '', array $context = []): Collection
    {
        return collect([
            ListItemDTO::make(id: 'acme', label: 'Acme Corp'),
            ListItemDTO::make(id: 'globex', label: 'Globex Inc'),
        ]);
    }
}
