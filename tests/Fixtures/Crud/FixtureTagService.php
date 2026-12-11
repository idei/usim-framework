<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\DTOs\ListItemDTO;
use Illuminate\Support\Collection;

final class FixtureTagService implements Listable
{
    public function list(string $search = '', array $context = []): Collection
    {
        return collect([
            ListItemDTO::make(id: 'featured', label: 'Featured'),
            ListItemDTO::make(id: 'fragile', label: 'Fragile'),
            ListItemDTO::make(id: 'clearance', label: 'Clearance'),
        ]);
    }
}
