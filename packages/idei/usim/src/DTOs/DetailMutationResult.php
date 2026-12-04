<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs;

/**
 * Immutable result envelope for Master-Detail create, update, and delete mutations.
 *
 * @template-covariant TDetail of object
 */
final readonly class DetailMutationResult
{
    /**
     * @param  TDetail|null  $dto
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public bool $succeeded,
        public string $message,
        public ?object $dto = null,
        public array $errors = [],
        public bool $notFound = false,
    ) {}

    public function isSuccess(): bool
    {
        return $this->succeeded;
    }

    /**
     * @template T of object
     *
     * @param  T|null  $dto
     * @return self<T>
     */
    public static function success(string $message, ?object $dto = null): self
    {
        return new self(
            succeeded: true,
            message: $message,
            dto: $dto,
        );
    }

    /**
     * @return self<never>
     */
    public static function ok(string $message): self
    {
        /** @var self<never> $result */
        $result = new self(
            succeeded: true,
            message: $message,
        );

        return $result;
    }

    /**
     * @param  array<string, mixed>  $rawErrors
     * @return self<never>
     */
    public static function failed(string $message, array $rawErrors = [], bool $notFound = false): self
    {
        /** @var self<never> $result */
        $result = new self(
            succeeded: false,
            message: $message,
            errors: self::normalizeErrors($rawErrors),
            notFound: $notFound,
        );

        return $result;
    }

    /**
     * @return self<never>
     */
    public static function notFound(string $message): self
    {
        /** @var self<never> $result */
        $result = new self(
            succeeded: false,
            message: $message,
            notFound: true,
        );

        return $result;
    }

    /**
     * @param  array<string, mixed>  $errors
     * @return array<string, list<string>>
     */
    public static function normalizeErrors(array $errors): array
    {
        $normalized = [];

        foreach ($errors as $field => $messages) {
            $list = self::extractMessages($messages);
            if ($list !== []) {
                $normalized[(string) $field] = $list;
            }
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    private static function extractMessages(mixed $messages): array
    {
        if (is_scalar($messages)) {
            $text = (string) $messages;

            return $text !== '' ? [$text] : [];
        }

        if (! is_array($messages)) {
            return [];
        }

        $list = [];
        foreach ($messages as $message) {
            if (is_scalar($message) && (string) $message !== '') {
                $list[] = (string) $message;
            }
        }

        return $list;
    }
}
