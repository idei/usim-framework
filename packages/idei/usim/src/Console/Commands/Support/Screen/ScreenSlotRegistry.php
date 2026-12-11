<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

use Idei\Usim\Console\Commands\Support\Screen\Slots\BottomPanelSlotDefinition;
use Idei\Usim\Console\Commands\Support\Screen\Slots\LeftPanelSlotDefinition;
use Idei\Usim\Console\Commands\Support\Screen\Slots\RightPanelSlotDefinition;
use Idei\Usim\Console\Commands\Support\Screen\Slots\StatusBarRightSlotDefinition;
use Idei\Usim\Console\Commands\Support\Screen\Slots\StatusBarSlotDefinition;
use Idei\Usim\Console\Commands\Support\Screen\Slots\TopBarSlotDefinition;

/**
 * Open/Closed registry of Workbench slot projections for `usim:screen`.
 */
class ScreenSlotRegistry
{
    /**
     * @var array<string, SlotDefinitionInterface>
     */
    private array $definitions = [];

    /**
     * @var array<string, string>
     */
    private array $aliasMap = [];

    public static function withDefaults(): self
    {
        return (new self)
            ->register(new TopBarSlotDefinition)
            ->register(new LeftPanelSlotDefinition)
            ->register(new RightPanelSlotDefinition)
            ->register(new BottomPanelSlotDefinition)
            ->register(new StatusBarSlotDefinition)
            ->register(new StatusBarRightSlotDefinition);
    }

    public function register(SlotDefinitionInterface $definition): self
    {
        $canonical = $definition->name();
        $this->definitions[$canonical] = $definition;
        $this->aliasMap[$canonical] = $canonical;

        foreach ($definition->aliases() as $alias) {
            $this->aliasMap[strtolower($alias)] = $canonical;
        }

        return $this;
    }

    /**
     * @return list<string>
     */
    public function supportedSlotNames(): array
    {
        return array_keys($this->definitions);
    }

    /**
     * Parse and validate a comma-separated `--slots=...` option string into canonical slot names.
     *
     * @return array{slots: list<string>, invalid: list<string>}
     */
    public function parse(?string $rawSlots): array
    {
        if ($rawSlots === null || trim($rawSlots) === '') {
            return ['slots' => [], 'invalid' => []];
        }

        $trimmed = strtolower(trim($rawSlots));
        if ($trimmed === 'none') {
            return ['slots' => [], 'invalid' => []];
        }

        if ($trimmed === 'all') {
            return ['slots' => $this->supportedSlotNames(), 'invalid' => []];
        }

        return $this->parseTokenList($rawSlots);
    }

    /**
     * @param  list<string>  $slotNames
     * @return list<SlotDefinitionInterface>
     */
    public function resolveDefinitions(array $slotNames): array
    {
        $resolved = [];

        foreach ($slotNames as $name) {
            if (isset($this->definitions[$name])) {
                $resolved[] = $this->definitions[$name];
            }
        }

        return $resolved;
    }

    /**
     * @param  list<string>  $slotNames
     */
    public function hasToggleableSlots(array $slotNames): bool
    {
        foreach ($this->resolveDefinitions($slotNames) as $definition) {
            if ($definition->isToggleable()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{slots: list<string>, invalid: list<string>}
     */
    private function parseTokenList(string $rawSlots): array
    {
        $slots = [];
        $invalid = [];

        foreach ($this->tokenize($rawSlots) as $token) {
            $canonical = $this->aliasMap[$token] ?? null;

            if ($canonical === null) {
                $invalid[] = $token;

                continue;
            }

            $slots[$canonical] = $canonical;
        }

        return ['slots' => array_values($slots), 'invalid' => $invalid];
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $rawSlots): array
    {
        $tokens = [];

        foreach (explode(',', $rawSlots) as $segment) {
            $token = strtolower(trim($segment));
            if ($token !== '') {
                $tokens[] = $token;
            }
        }

        return $tokens;
    }
}
