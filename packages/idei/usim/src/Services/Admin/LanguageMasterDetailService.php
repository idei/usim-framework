<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Admin;

use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\DTOs\Admin\LanguageDetailDTO;
use Idei\Usim\DTOs\DetailMutationResult;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\Enums\Style;
use Illuminate\Support\Collection;

/**
 * Package-distributable ORM-agnostic Master-Detail service for language administration.
 *
 * @implements Detailable<LanguageDetailDTO>
 * @implements CreatableDetail<LanguageDetailDTO>
 * @implements UpdatableDetail<LanguageDetailDTO>
 */
class LanguageMasterDetailService implements CreatableDetail, DeletableDetail, Detailable, Listable, UpdatableDetail
{
    private const CODE_PATTERN = '/^[a-zA-Z]{2,8}([_-][a-zA-Z0-9]{2,8})?$/';

    public function __construct(
        protected LanguageRepositoryInterface $repository,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        $term = mb_strtolower(trim($search));
        $languages = [];

        foreach ($this->repository->all(activeOnly: false) as $language) {
            if ($term !== '' && ! $this->matchesSearch($language, $term)) {
                continue;
            }

            $languages[] = $language;
        }

        usort($languages, fn (LanguageRecord $a, LanguageRecord $b): int => $this->compareLanguages($a, $b));

        return collect(array_map(
            fn (LanguageRecord $language): ListItemDTO => $this->toListItem($language),
            $languages,
        ));
    }

    public function findDetail(int|string $id): ?LanguageDetailDTO
    {
        $code = trim((string) $id);
        if ($code === '') {
            return null;
        }

        $record = $this->repository->findByCode($code);

        return $record !== null ? $this->toDetailDto($record) : null;
    }

    public function createDetail(object $dto): LanguageDetailDTO
    {
        $langDto = $this->assertLanguageDto($dto);
        $result = $this->createWithResult($langDto);

        if (! $result->isSuccess() || ! ($result->dto instanceof LanguageDetailDTO)) {
            throw new \RuntimeException($result->message);
        }

        return $result->dto;
    }

    /**
     * @return DetailMutationResult<LanguageDetailDTO>
     */
    public function createWithResult(LanguageDetailDTO $dto): DetailMutationResult
    {
        $code = $this->normalizeCode($dto->code);
        $errors = $this->validate($code, $dto->name, isCreating: true);
        if ($errors !== []) {
            return DetailMutationResult::failed(
                t('screens.admin.languages_manager.messages.validation_error'),
                $errors
            );
        }

        $hasFallback = $this->repository->findFallback() !== null;
        $isFallback = $dto->isFallback || ! $hasFallback;
        $isActive = $isFallback ? true : $dto->isActive;

        $saved = $this->repository->upsert(new LanguageRecord(
            code: $code,
            name: trim($dto->name),
            nativeName: $this->normalizeNativeName($dto->nativeName),
            isActive: $isActive,
            isFallback: $isFallback,
        ));

        return DetailMutationResult::success(
            message: t('screens.admin.languages_manager.messages.created'),
            dto: $this->toDetailDto($saved),
        );
    }

    public function updateDetail(int|string $id, object $dto): ?LanguageDetailDTO
    {
        $langDto = $this->assertLanguageDto($dto);
        $result = $this->updateWithResult($id, $langDto);

        if ($result->notFound) {
            return null;
        }

        if (! $result->isSuccess()) {
            throw new \RuntimeException($result->message);
        }

        return $result->dto instanceof LanguageDetailDTO ? $result->dto : null;
    }

    /**
     * @return DetailMutationResult<LanguageDetailDTO>
     */
    public function updateWithResult(int|string $id, LanguageDetailDTO $dto): DetailMutationResult
    {
        $targetCode = $this->normalizeCode((string) $id);
        $existing = $this->repository->findByCode($targetCode);
        if ($existing === null) {
            return DetailMutationResult::notFound(t('screens.admin.languages_manager.messages.not_found'));
        }

        $errors = $this->validate($targetCode, $dto->name, isCreating: false);
        if ($errors !== []) {
            return DetailMutationResult::failed(
                t('screens.admin.languages_manager.messages.validation_error'),
                $errors
            );
        }

        // Current fallback cannot be demoted directly unless another language is promoted
        $isFallback = $existing->isFallback ? true : $dto->isFallback;
        $isActive = $isFallback ? true : $dto->isActive;

        $saved = $this->repository->upsert(new LanguageRecord(
            code: $existing->code,
            name: trim($dto->name),
            nativeName: $this->normalizeNativeName($dto->nativeName),
            isActive: $isActive,
            isFallback: $isFallback,
            id: $existing->id,
        ));

        return DetailMutationResult::success(
            message: t('screens.admin.languages_manager.messages.updated'),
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
        $code = $this->normalizeCode((string) $id);
        $existing = $this->repository->findByCode($code);

        if ($existing === null) {
            return DetailMutationResult::notFound(t('screens.admin.languages_manager.messages.not_found'));
        }

        if ($existing->isFallback) {
            return DetailMutationResult::failed(t('screens.admin.languages_manager.messages.cannot_delete_fallback'));
        }

        if (! $this->repository->delete($code)) {
            return DetailMutationResult::failed(t('screens.admin.languages_manager.messages.not_found'));
        }

        return DetailMutationResult::ok(t('screens.admin.languages_manager.messages.deleted'));
    }

    protected function toListItem(LanguageRecord $language): ListItemDTO
    {
        [$badge, $style] = $this->resolveBadge($language);
        $nativeSuffix = $language->nativeName !== null && $language->nativeName !== $language->name
            ? " · {$language->nativeName}"
            : '';

        return ListItemDTO::make(
            id: $language->code,
            label: $language->name,
            subtitle: strtoupper($language->code).$nativeSuffix,
            badge: $badge,
            badgeStyle: $style,
            editable: false,
            deletable: false,
        );
    }

    /**
     * @return array{0: string, 1: Style}
     */
    protected function resolveBadge(LanguageRecord $language): array
    {
        if ($language->isFallback) {
            return [t('screens.admin.languages_manager.badges.fallback'), Style::INFO];
        }

        if ($language->isActive) {
            return [t('screens.admin.languages_manager.badges.active'), Style::SUCCESS];
        }

        return [t('screens.admin.languages_manager.badges.inactive'), Style::SECONDARY];
    }

    protected function toDetailDto(LanguageRecord $record): LanguageDetailDTO
    {
        return new LanguageDetailDTO(
            id: $record->code,
            code: $record->code,
            name: $record->name,
            nativeName: $record->nativeName,
            isActive: $record->isActive,
            isFallback: $record->isFallback,
        );
    }

    /**
     * @return array<string, list<string>>
     */
    protected function validate(string $code, string $name, bool $isCreating): array
    {
        $errors = [];

        if ($code === '' || preg_match(self::CODE_PATTERN, $code) !== 1) {
            $errors['code'] = [t('screens.admin.languages_manager.validation.invalid_code')];
        } elseif ($isCreating && $this->repository->findByCode($code) !== null) {
            $errors['code'] = [t('screens.admin.languages_manager.validation.duplicate_code')];
        }

        if (trim($name) === '') {
            $errors['name'] = [t('screens.admin.languages_manager.validation.required_name')];
        }

        return $errors;
    }

    protected function compareLanguages(LanguageRecord $a, LanguageRecord $b): int
    {
        $rankA = $a->isFallback ? 0 : ($a->isActive ? 1 : 2);
        $rankB = $b->isFallback ? 0 : ($b->isActive ? 1 : 2);

        if ($rankA !== $rankB) {
            return $rankA <=> $rankB;
        }

        $nameComparison = strcmp(mb_strtolower($a->name), mb_strtolower($b->name));
        if ($nameComparison !== 0) {
            return $nameComparison;
        }

        return strcmp(mb_strtolower($a->code), mb_strtolower($b->code));
    }

    protected function matchesSearch(LanguageRecord $language, string $term): bool
    {
        $haystack = mb_strtolower("{$language->code} {$language->name} ".($language->nativeName ?? ''));

        return str_contains($haystack, $term);
    }

    protected function normalizeCode(string $code): string
    {
        return str_replace('-', '_', trim($code));
    }

    protected function normalizeNativeName(?string $nativeName): ?string
    {
        if ($nativeName === null) {
            return null;
        }

        $trimmed = trim($nativeName);

        return $trimmed !== '' ? $trimmed : null;
    }

    protected function assertLanguageDto(object $dto): LanguageDetailDTO
    {
        if (! ($dto instanceof LanguageDetailDTO)) {
            throw new \InvalidArgumentException('Expected instance of '.LanguageDetailDTO::class);
        }

        return $dto;
    }
}
