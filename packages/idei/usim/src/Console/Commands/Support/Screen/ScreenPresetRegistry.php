<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

use Idei\Usim\Console\Commands\Support\Screen\Presets\BasicPreset;
use Idei\Usim\Console\Commands\Support\Screen\Presets\KioskPreset;
use Idei\Usim\Console\Commands\Support\Screen\Presets\ModalPreset;
use Idei\Usim\Console\Commands\Support\Screen\Presets\WorkspacePreset;
use InvalidArgumentException;

/**
 * Open/Closed registry of declarative Screen presets for `usim:screen`.
 */
class ScreenPresetRegistry
{
    /**
     * @var array<string, PresetDefinitionInterface>
     */
    private array $presets = [];

    public static function withDefaults(): self
    {
        return (new self)
            ->register(new BasicPreset)
            ->register(new WorkspacePreset)
            ->register(new ModalPreset)
            ->register(new KioskPreset);
    }

    public function register(PresetDefinitionInterface $preset): self
    {
        $this->presets[$preset->name()] = $preset;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function supportedTypes(): array
    {
        return array_keys($this->presets);
    }

    public function has(string $type): bool
    {
        return isset($this->presets[$type]);
    }

    public function get(string $type): PresetDefinitionInterface
    {
        if (! isset($this->presets[$type])) {
            throw new InvalidArgumentException(
                "Template preset '{$type}' does not exist. Available presets: ".implode(', ', $this->supportedTypes()).'.'
            );
        }

        return $this->presets[$type];
    }
}
