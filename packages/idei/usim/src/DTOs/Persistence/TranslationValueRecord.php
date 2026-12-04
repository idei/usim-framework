<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

/**
 * Immutable ORM-agnostic localized value belonging to a translation key.
 */
final readonly class TranslationValueRecord
{
    /**
     * @param  array<string, mixed>|null  $mediaMeta
     */
    public function __construct(
        public string $key,
        public string $languageCode,
        public ?string $text = null,
        public bool $needsReview = false,
        public ?string $mediaUrl = null,
        public ?array $mediaMeta = null,
    ) {}

    public function hasText(): bool
    {
        return $this->text !== null && trim($this->text) !== '';
    }

    /**
     * @return array{
     *     text: string|null,
     *     needs_review: bool,
     *     media_url: string|null,
     *     media_meta: array<string, mixed>|null,
     *     language_code: string,
     *     key: string
     * }
     */
    public function toEntryArray(): array
    {
        return [
            'text' => $this->text,
            'needs_review' => $this->needsReview,
            'media_url' => $this->mediaUrl,
            'media_meta' => $this->mediaMeta,
            'language_code' => $this->languageCode,
            'key' => $this->key,
        ];
    }
}
