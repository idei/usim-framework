<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\DTOs\Persistence\LanguageRecord;

/**
 * ORM-agnostic repository port for managing system languages.
 */
interface LanguageRepositoryInterface
{
    /**
     * List languages ordered with fallback first, then alphabetically by name.
     *
     * @return list<LanguageRecord>
     */
    public function all(bool $activeOnly = false): array;

    public function findByCode(string $code): ?LanguageRecord;

    public function findFallback(): ?LanguageRecord;

    /**
     * Create or update a language by code.
     * When $language->isFallback is true, any previous fallback language is demoted.
     */
    public function upsert(LanguageRecord $language): LanguageRecord;

    /**
     * Delete a non-fallback language by code.
     * Returns false when the language does not exist or is the current fallback.
     */
    public function delete(string $code): bool;
}
