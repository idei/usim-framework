<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen\Presets;

use Idei\Usim\Console\Commands\Support\Screen\LayoutDeclaration;
use Idei\Usim\Console\Commands\Support\Screen\PresetDefinitionInterface;
use Idei\Usim\Console\Commands\Support\Screen\YamlLineHelper;

/**
 * Full-viewport standalone kiosk Screen preset (`--type=kiosk`).
 */
final class KioskPreset implements PresetDefinitionInterface
{
    public function name(): string
    {
        return 'kiosk';
    }

    public function defaultSlots(LayoutDeclaration $layout): array
    {
        return [];
    }

    public function icon(): string
    {
        return '📺';
    }

    public function containerAttributeLines(): array
    {
        return [
            'appearance: plain',
            'width: 100%',
            'height: 100vh',
        ];
    }

    public function gridBodyLines(string $humanName, array $toggleButtonsYaml, bool $i18n): array
    {
        return [
            'cols: [1fr]',
            'gap: l',
            'padding: xl',
            '',
            'children:',
            YamlLineHelper::child('lbl_title', ['size: xl', 'font_weight: bold'], $i18n ? null : $humanName, 'text'),
            YamlLineHelper::child('lbl_summary', ['style: info', 'width: full'], $i18n ? null : 'Standalone full-viewport display ready.', 'text'),
        ];
    }

    public function phpHandlerMethods(bool $hasToggleableSlots, bool $i18n): array
    {
        return [];
    }

    public function baseLangEntries(bool $isEs, string $humanName, bool $hasToggleableSlots): array
    {
        return [
            'labels' => [
                'title' => $humanName,
                'summary' => $isEs ? 'Pantalla en modo kiosco lista.' : 'Standalone full-viewport display ready.',
            ],
            'actions' => [],
        ];
    }
}
