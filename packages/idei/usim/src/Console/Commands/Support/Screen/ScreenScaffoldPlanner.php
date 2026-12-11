<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Validates CLI options and builds an immutable `ScreenScaffoldSpec`.
 */
class ScreenScaffoldPlanner
{
    private readonly ScreenLayoutResolver $layoutResolver;

    private readonly ScreenPresetRegistry $presets;

    private readonly ScreenSlotRegistry $slots;

    public function __construct(
        ?ScreenLayoutResolver $layoutResolver = null,
        ?ScreenPresetRegistry $presets = null,
        ?ScreenSlotRegistry $slots = null,
    ) {
        $this->layoutResolver = $layoutResolver ?? new ScreenLayoutResolver;
        $this->presets = $presets ?? ScreenPresetRegistry::withDefaults();
        $this->slots = $slots ?? ScreenSlotRegistry::withDefaults();
    }

    public static function withDefaults(): self
    {
        return new self(
            layoutResolver: new ScreenLayoutResolver,
            presets: ScreenPresetRegistry::withDefaults(),
            slots: ScreenSlotRegistry::withDefaults(),
        );
    }

    /**
     * @param  array{className: string, fullNamespace: string, subPath: string, filePath: string}  $target
     * @param  array{langKey: string, relativePath: string, humanName: string}  $langTarget
     */
    public function plan(ScreenScaffoldOptions $options, array $target, array $langTarget): ScreenScaffoldSpec
    {
        $visibilityEnum = $this->validateVisibility($options->visibility);
        $layout = $this->layoutResolver->resolve($options->layoutOption, $options->type);
        $slots = $options->isDeclarative()
            ? $this->resolveDeclarativeSlots($options, $layout)
            : [];

        $yamlPath = dirname($target['filePath']).'/'.Str::kebab($target['className']).'.layout.yaml';

        return new ScreenScaffoldSpec(
            namespace: $target['fullNamespace'],
            className: $target['className'],
            subPath: $target['subPath'],
            filePath: $target['filePath'],
            yamlPath: $yamlPath,
            humanName: $langTarget['humanName'],
            langKey: $langTarget['langKey'],
            relativeLangPath: $langTarget['relativePath'],
            type: $options->type,
            layout: $layout,
            visibilityEnum: $visibilityEnum,
            slots: $slots,
            i18n: $options->i18n,
            imperative: $options->imperative,
            force: $options->force,
            withTest: $options->withTest,
            withRequest: $options->withRequest,
            runDiscover: $options->runDiscover,
        );
    }

    private function validateVisibility(string $visibility): string
    {
        $enum = $this->layoutResolver->resolveVisibilityEnum($visibility);
        if ($enum === null) {
            throw new InvalidArgumentException(
                "Invalid visibility '{$visibility}'. Allowed values: public, authenticated, guest."
            );
        }

        return $enum;
    }

    /**
     * @return list<string>
     */
    private function resolveDeclarativeSlots(ScreenScaffoldOptions $options, LayoutDeclaration $layout): array
    {
        $preset = $this->presets->get($options->type);

        if ($options->slotsOption === null) {
            return $preset->defaultSlots($layout);
        }

        $parsed = $this->slots->parse($options->slotsOption);
        if ($parsed['invalid'] !== []) {
            throw new InvalidArgumentException(
                'Unknown Workbench slot(s): '.implode(', ', $parsed['invalid'])
                .'. Allowed: '.implode(', ', $this->slots->supportedSlotNames()).', all, none.'
            );
        }

        return $parsed['slots'];
    }
}
