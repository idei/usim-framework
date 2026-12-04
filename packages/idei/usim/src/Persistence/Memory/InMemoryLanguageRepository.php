<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\Persistence\Support\TranslationCollectionEvaluator;

/**
 * In-memory implementation of LanguageRepositoryInterface for fast isolated testing and non-persistent runtimes.
 */
class InMemoryLanguageRepository implements LanguageRepositoryInterface
{
    /** @var array<string, LanguageRecord> */
    private array $languages = [];

    private int $nextId = 1;

    /**
     * @param  list<LanguageRecord>  $seed
     */
    public function __construct(array $seed = [])
    {
        foreach ($seed as $language) {
            $this->upsert($language);
        }
    }

    public function all(bool $activeOnly = false): array
    {
        return TranslationCollectionEvaluator::sortLanguages($this->languages, $activeOnly);
    }

    public function findByCode(string $code): ?LanguageRecord
    {
        $normalized = trim($code);

        return $normalized !== '' ? ($this->languages[$normalized] ?? null) : null;
    }

    public function findFallback(): ?LanguageRecord
    {
        foreach ($this->languages as $language) {
            if ($language->isFallback) {
                return $language;
            }
        }

        return null;
    }

    public function upsert(LanguageRecord $language): LanguageRecord
    {
        $code = trim($language->code);
        if ($code === '') {
            throw new \InvalidArgumentException('Language code cannot be empty.');
        }

        if ($language->isFallback) {
            $this->demoteOtherFallbacks($code);
        }

        $existing = $this->languages[$code] ?? null;
        $assignedId = $existing->id ?? $language->id ?? $this->nextId++;
        $name = trim($language->name) !== '' ? trim($language->name) : strtoupper($code);
        $nativeName = $language->nativeName !== null && trim($language->nativeName) !== ''
            ? trim($language->nativeName)
            : null;

        $stored = new LanguageRecord(
            code: $code,
            name: $name,
            nativeName: $nativeName,
            isActive: $language->isActive,
            isFallback: $language->isFallback,
            id: $assignedId,
        );

        $this->languages[$code] = $stored;

        return $stored;
    }

    public function delete(string $code): bool
    {
        $normalized = trim($code);
        $existing = $this->languages[$normalized] ?? null;

        if ($existing === null || $existing->isFallback) {
            return false;
        }

        unset($this->languages[$normalized]);

        return true;
    }

    private function demoteOtherFallbacks(string $exceptCode): void
    {
        foreach ($this->languages as $code => $existing) {
            if ($code !== $exceptCode && $existing->isFallback) {
                $this->languages[$code] = new LanguageRecord(
                    code: $existing->code,
                    name: $existing->name,
                    nativeName: $existing->nativeName,
                    isActive: $existing->isActive,
                    isFallback: false,
                    id: $existing->id,
                );
            }
        }
    }
}
