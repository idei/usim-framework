<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Admin;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\Persistence\PermissionRecord;
use Idei\Usim\Enums\Style;
use Illuminate\Support\Collection;

/**
 * ORM-agnostic Listable service providing permissions for multi-selection in RolesManager.
 */
class PermissionItemListService implements Listable
{
    private readonly PermissionRepositoryInterface $repository;

    public function __construct(?PermissionRepositoryInterface $repository = null)
    {
        $this->repository = $repository ?? app(PermissionRepositoryInterface::class);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        $rawGuard = $context['guard_name'] ?? null;
        $guardName = is_string($rawGuard) && trim($rawGuard) !== '' ? trim($rawGuard) : null;
        $term = mb_strtolower(trim($search));
        $items = [];

        foreach ($this->repository->all($guardName) as $permission) {
            if ($term !== '' && ! $this->matchesSearch($permission, $term)) {
                continue;
            }

            $items[] = $this->toListItem($permission);
        }

        return collect($items);
    }

    protected function toListItem(PermissionRecord $permission): ListItemDTO
    {
        $description = $permission->resolvedDescription();

        return ListItemDTO::make(
            id: $permission->identifier(),
            label: $permission->resolvedLabel(),
            subtitle: $description !== '' ? $description : null,
            badge: $permission->name,
            badgeStyle: Style::SECONDARY,
            editable: false,
            deletable: false,
        );
    }

    protected function matchesSearch(PermissionRecord $permission, string $term): bool
    {
        $haystack = mb_strtolower(implode(' ', [
            $permission->resolvedLabel(),
            $permission->resolvedDescription(),
            $permission->name,
            $permission->guardName,
        ]));

        return str_contains($haystack, $term);
    }
}
