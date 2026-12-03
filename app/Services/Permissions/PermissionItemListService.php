<?php

declare(strict_types=1);

// @usim: feature="admin", type="service"

namespace App\Services\Permissions;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\Enums\Style;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

/**
 * Listable service providing permissions for multi-selection ItemList in RolesManager.
 */
class PermissionItemListService implements Listable
{
    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        $query = Permission::query()->orderBy('name', 'asc');

        $guardName = $context['guard_name'] ?? null;
        if (is_string($guardName) && trim($guardName) !== '') {
            $query->where('guard_name', trim($guardName));
        }

        $term = mb_strtolower(trim($search));
        $items = [];

        /** @var Permission $permission */
        foreach ($query->get() as $permission) {
            $nameKey = "permission.{$permission->name}.name";
            $descKey = "permission.{$permission->name}.description";

            $translatedName = t($nameKey);
            $label = $translatedName !== $nameKey ? $translatedName : (string) $permission->name;

            $translatedDesc = t($descKey);
            $description = $translatedDesc !== $descKey ? $translatedDesc : '';

            if ($term !== '') {
                $haystack = mb_strtolower("{$label} {$description} {$permission->name} {$permission->guard_name}");
                if (! str_contains($haystack, $term)) {
                    continue;
                }
            }

            $items[] = ListItemDTO::make(
                id: (int) $permission->id,
                label: $label,
                subtitle: $description !== '' ? $description : null,
                badge: (string) $permission->name,
                badgeStyle: Style::SECONDARY,
                editable: false,
                deletable: false,
            );
        }

        return collect($items);
    }
}
