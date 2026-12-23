<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Optional relative insertion anchor (`--after=<field>` or `--before=<field>`) for `usim:field add`.
 */
final readonly class FieldInsertionPosition
{
    public function __construct(
        public ?string $after = null,
        public ?string $before = null,
    ) {
        if ($this->after !== null && $this->before !== null) {
            throw new InvalidArgumentException('Cannot combine --after and --before in the same usim:field invocation.');
        }
    }

    public static function fromOptions(?string $after, ?string $before): self
    {
        $cleanAfter = is_string($after) && trim($after) !== '' ? trim($after) : null;
        $cleanBefore = is_string($before) && trim($before) !== '' ? trim($before) : null;

        return new self(after: $cleanAfter, before: $cleanBefore);
    }

    public function isTargeted(): bool
    {
        return $this->after !== null || $this->before !== null;
    }

    public function anchor(): ?string
    {
        return $this->after ?? $this->before;
    }

    public function isBefore(): bool
    {
        return $this->before !== null;
    }

    /**
     * Match an anchor (`sku`, `birthDate`, `birth_date`, or `input_birth_date`) against a property or component name.
     */
    public function matchesCandidate(string $candidate): bool
    {
        $anchor = $this->anchor();
        if ($anchor === null) {
            return false;
        }

        $cleanCandidate = ltrim(trim($candidate), '$');
        $cleanAnchor = ltrim($anchor, '$');

        if (strcasecmp($cleanCandidate, $cleanAnchor) === 0) {
            return true;
        }

        $strippedCandidate = self::stripComponentPrefix($cleanCandidate);
        $strippedAnchor = self::stripComponentPrefix($cleanAnchor);

        return strcasecmp(Str::snake($strippedCandidate), Str::snake($strippedAnchor)) === 0;
    }

    public static function stripComponentPrefix(string $name): string
    {
        $prefixes = ['input_', 'txt_', 'rte_', 'sel_', 'chk_', 'lbl_', 'img_', 'upl_', 'lst_'];
        foreach ($prefixes as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return substr($name, strlen($prefix));
            }
        }

        return $name;
    }
}
