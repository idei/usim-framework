<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

/**
 * Contract for a declarative screen preset (`basic`, `workspace`, `modal`, `kiosk`, or custom).
 */
interface PresetDefinitionInterface
{
    public function name(): string;

    /**
     * Default Workbench slots projected when `--slots` is omitted for this preset.
     *
     * @return list<string>
     */
    public function defaultSlots(LayoutDeclaration $layout): array;

    public function icon(): string;

    /**
     * Root `.layout.yaml` box attributes (excluding `name:` and `i18n:`).
     *
     * @return list<string>
     */
    public function containerAttributeLines(): array;

    /**
     * Lines inside the root `grid:` section (relative to 0-indent; indented by stub).
     *
     * @param  list<string>  $toggleButtonsYaml
     * @return list<string>
     */
    public function gridBodyLines(string $humanName, array $toggleButtonsYaml, bool $i18n): array;

    /**
     * Preset-level PHP handler methods for the Screen class.
     *
     * @return list<string>
     */
    public function phpHandlerMethods(bool $hasToggleableSlots, bool $i18n): array;

    /**
     * Preset-level translation entries for `lang/{locale}/screens/...`.
     *
     * @return array{labels: array<string, string>, actions: array<string, string>}
     */
    public function baseLangEntries(bool $isEs, string $humanName, bool $hasToggleableSlots): array;
}
