<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Admin;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\DTOs\Admin\UnitDetailDTO;
use Idei\Usim\DTOs\DetailMutationResult;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Enums\Style;
use Illuminate\Support\Collection;

/**
 * Package-distributable ORM-agnostic Master-Detail service for organizational unit administration.
 *
 * @implements Detailable<UnitDetailDTO>
 * @implements CreatableDetail<UnitDetailDTO>
 * @implements UpdatableDetail<UnitDetailDTO>
 */
class UnitMasterDetailService implements CreatableDetail, DeletableDetail, Detailable, Listable, UpdatableDetail
{
    private const SLUG_PATTERN = '/^[\p{L}\p{N}][\p{L}\p{N}_-]{1,63}$/u';

    private readonly UnitRepositoryInterface $repository;

    public function __construct(?UnitRepositoryInterface $repository = null)
    {
        $this->repository = $repository ?? app(UnitRepositoryInterface::class);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        $term = mb_strtolower(trim($search));
        $items = [];

        foreach ($this->repository->all(operationalOnly: false) as $unit) {
            if ($term !== '' && ! $this->matchesSearch($unit, $term)) {
                continue;
            }

            $items[] = $this->toListItem($unit);
        }

        return collect($items);
    }

    public function findDetail(int|string $id): ?UnitDetailDTO
    {
        $record = $this->repository->findBySlug(trim((string) $id)) ?? $this->repository->findById($id);

        return $record !== null ? $this->toDetailDto($record) : null;
    }

    /**
     * Build selectable parent options excluding the edited unit and its descendants.
     *
     * @return list<array{value: string, label: string}>
     */
    public function parentOptions(?string $excludeSlug = null): array
    {
        $normalizedExclude = $excludeSlug !== null ? trim($excludeSlug) : '';
        $options = [];

        foreach ($this->repository->all(operationalOnly: false) as $unit) {
            if ($unit->isSystem()) {
                continue;
            }

            if ($normalizedExclude !== '' && ($unit->slug === $normalizedExclude || $this->createsCycle($normalizedExclude, $unit->slug))) {
                continue;
            }

            $options[] = [
                'value' => $unit->slug,
                'label' => "{$unit->resolvedDisplayName()} ({$unit->slug})",
            ];
        }

        return $options;
    }

    public function createDetail(object $dto): UnitDetailDTO
    {
        $unitDto = $this->assertUnitDto($dto);
        $result = $this->createWithResult($unitDto);

        if (! $result->isSuccess() || ! ($result->dto instanceof UnitDetailDTO)) {
            throw new \RuntimeException($result->message);
        }

        return $result->dto;
    }

    /**
     * @return DetailMutationResult<UnitDetailDTO>
     */
    public function createWithResult(UnitDetailDTO $dto): DetailMutationResult
    {
        $slug = mb_strtolower(trim($dto->slug));
        $parentSlug = $this->normalizeOptional($dto->parentSlug);
        $errors = $this->validate($slug, $parentSlug, isCreating: true);

        if ($errors !== []) {
            return DetailMutationResult::failed(
                t('screens.admin.units_manager.messages.validation_error'),
                $errors
            );
        }

        $saved = $this->repository->upsert(new UnitRecord(
            slug: $slug,
            type: $this->normalizeOptional($dto->type),
            parentSlug: $parentSlug,
        ));

        return DetailMutationResult::success(
            message: t('screens.admin.units_manager.messages.created'),
            dto: $this->toDetailDto($saved),
        );
    }

    public function updateDetail(int|string $id, object $dto): ?UnitDetailDTO
    {
        $unitDto = $this->assertUnitDto($dto);
        $result = $this->updateWithResult($id, $unitDto);

        if ($result->notFound) {
            return null;
        }

        if (! $result->isSuccess()) {
            throw new \RuntimeException($result->message);
        }

        return $result->dto instanceof UnitDetailDTO ? $result->dto : null;
    }

    /**
     * @return DetailMutationResult<UnitDetailDTO>
     */
    public function updateWithResult(int|string $id, UnitDetailDTO $dto): DetailMutationResult
    {
        $existing = $this->repository->findBySlug(trim((string) $id)) ?? $this->repository->findById($id);
        if ($existing === null) {
            return DetailMutationResult::notFound(t('screens.admin.units_manager.messages.not_found'));
        }

        $parentSlug = $existing->isSystem() ? null : $this->normalizeOptional($dto->parentSlug);
        $errors = $this->validate($existing->slug, $parentSlug, isCreating: false);

        if ($errors !== []) {
            return DetailMutationResult::failed(
                t('screens.admin.units_manager.messages.validation_error'),
                $errors
            );
        }

        $type = $existing->isSystem() ? 'system' : $this->normalizeOptional($dto->type);

        $saved = $this->repository->upsert(new UnitRecord(
            slug: $existing->slug,
            type: $type,
            parentSlug: $parentSlug,
            id: $existing->id,
            parentId: $existing->parentId,
            name: $existing->name,
            description: $dto->description ?? $existing->description,
            icon: $dto->icon ?? $existing->icon,
            createdBy: $existing->createdBy,
            isPredefined: $existing->isPredefined,
        ));

        return DetailMutationResult::success(
            message: t('screens.admin.units_manager.messages.updated'),
            dto: $this->toDetailDto($saved),
        );
    }

    public function deleteDetail(int|string $id): bool
    {
        return $this->deleteWithResult($id)->isSuccess();
    }

    /**
     * @return DetailMutationResult<never>
     */
    public function deleteWithResult(int|string $id): DetailMutationResult
    {
        $existing = $this->repository->findBySlug(trim((string) $id)) ?? $this->repository->findById($id);
        if ($existing === null) {
            return DetailMutationResult::notFound(t('screens.admin.units_manager.messages.not_found'));
        }

        if ($existing->isSystem()) {
            return DetailMutationResult::failed(t('screens.admin.units_manager.messages.cannot_delete_system'));
        }

        if (! $this->repository->delete($existing->slug)) {
            return DetailMutationResult::failed(t('screens.admin.units_manager.messages.not_found'));
        }

        return DetailMutationResult::ok(t('screens.admin.units_manager.messages.deleted'));
    }

    protected function toListItem(UnitRecord $unit): ListItemDTO
    {
        $subtitleParts = [$unit->slug];
        if ($unit->parentSlug !== null && $unit->parentSlug !== '') {
            $subtitleParts[] = "↳ {$unit->parentSlug}";
        }

        $badge = $unit->isSystem()
            ? t('screens.admin.units_manager.badges.system')
            : ($unit->type ?? t('screens.admin.units_manager.badges.operational'));

        return ListItemDTO::make(
            id: $unit->slug,
            label: $unit->resolvedDisplayName(),
            subtitle: implode(' · ', $subtitleParts),
            badge: $badge,
            badgeStyle: $unit->isSystem() ? Style::SECONDARY : Style::INFO,
            editable: false,
            deletable: false,
        );
    }

    protected function toDetailDto(UnitRecord $unit): UnitDetailDTO
    {
        return new UnitDetailDTO(
            id: $unit->slug,
            slug: $unit->slug,
            displayName: $unit->resolvedDisplayName(),
            type: $unit->type,
            parentSlug: $unit->parentSlug,
            isSystem: $unit->isSystem(),
            description: $unit->description,
            icon: $unit->icon,
            isPredefined: $unit->isPredefined,
        );
    }

    /**
     * @return array<string, list<string>>
     */
    protected function validate(string $slug, ?string $parentSlug, bool $isCreating): array
    {
        $errors = [];

        if ($slug === '' || preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            $errors['slug'] = [t('screens.admin.units_manager.validation.invalid_slug')];
        } elseif ($isCreating && $this->repository->findBySlug($slug) !== null) {
            $errors['slug'] = [t('screens.admin.units_manager.validation.duplicate_slug')];
        }

        if ($parentSlug !== null && ! $this->isValidParent($slug, $parentSlug)) {
            $errors['parent'] = [t('screens.admin.units_manager.validation.invalid_parent')];
        }

        return $errors;
    }

    protected function isValidParent(string $slug, string $parentSlug): bool
    {
        if ($parentSlug === $slug) {
            return false;
        }

        $parent = $this->repository->findBySlug($parentSlug);
        if ($parent === null || $parent->isSystem()) {
            return false;
        }

        return ! $this->createsCycle($slug, $parentSlug);
    }

    protected function createsCycle(string $slug, string $candidateParentSlug): bool
    {
        $visited = [$slug => true];
        $cursor = $candidateParentSlug;

        while ($cursor !== '') {
            if (isset($visited[$cursor])) {
                return true;
            }

            $visited[$cursor] = true;
            $record = $this->repository->findBySlug($cursor);
            $cursor = $record !== null && $record->parentSlug !== null ? $record->parentSlug : '';
        }

        return false;
    }

    protected function matchesSearch(UnitRecord $unit, string $term): bool
    {
        $haystack = mb_strtolower(implode(' ', [
            $unit->resolvedDisplayName(),
            $unit->slug,
            $unit->type ?? '',
            $unit->parentSlug ?? '',
        ]));

        return str_contains($haystack, $term);
    }

    protected function normalizeOptional(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    protected function assertUnitDto(object $dto): UnitDetailDTO
    {
        if (! ($dto instanceof UnitDetailDTO)) {
            throw new \InvalidArgumentException('Expected instance of '.UnitDetailDTO::class);
        }

        return $dto;
    }
}
