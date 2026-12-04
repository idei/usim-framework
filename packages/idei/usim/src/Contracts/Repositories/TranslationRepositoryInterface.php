<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\DTOs\Persistence\RepositoryPageResult;
use Idei\Usim\DTOs\Persistence\TranslationKeyRecord;
use Idei\Usim\DTOs\Persistence\TranslationQueryCriteria;
use Idei\Usim\DTOs\Persistence\TranslationValueRecord;

/**
 * ORM-agnostic repository port for managing translation keys and localized values.
 */
interface TranslationRepositoryInterface
{
    /**
     * @return RepositoryPageResult<TranslationKeyRecord>
     */
    public function paginate(TranslationQueryCriteria $criteria): RepositoryPageResult;

    /**
     * @return list<string>
     */
    public function listGroups(bool $activeOnly = true): array;

    /**
     * Retrieve keys matching a dot-prefix (e.g. "screens.admin.users_manager").
     *
     * @param  list<string>  $languageCodes
     * @return list<TranslationKeyRecord>
     */
    public function findByPrefix(string $prefix, array $languageCodes = [], bool $activeOnly = true): array;

    public function findKey(string $key): ?TranslationKeyRecord;

    public function findValue(string $key, string $languageCode, bool $activeOnly = true): ?TranslationValueRecord;

    public function upsertKey(string $key, ?string $group = null, ?bool $isActive = null): TranslationKeyRecord;

    public function upsertValue(TranslationValueRecord $value, ?string $group = null): TranslationValueRecord;

    public function deleteKey(string $key): bool;

    public function deleteValue(string $key, string $languageCode): bool;
}
