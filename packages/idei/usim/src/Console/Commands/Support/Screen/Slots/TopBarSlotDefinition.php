<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen\Slots;

use Idei\Usim\Console\Commands\Support\Screen\SlotDefinitionInterface;
use Idei\Usim\Console\Commands\Support\Screen\YamlLineHelper;

/**
 * Workbench `top_bar` slot projection definition.
 */
final class TopBarSlotDefinition implements SlotDefinitionInterface
{
    public function name(): string
    {
        return 'top_bar';
    }

    public function aliases(): array
    {
        return ['header', 'toolbar'];
    }

    public function isToggleable(): bool
    {
        return true;
    }

    public function phpImports(): array
    {
        return [];
    }

    public function phpProperties(): array
    {
        return [];
    }

    public function phpHandlerMethods(bool $i18n): array
    {
        return [
            <<<'PHP'
public function onToggleTopBar(): void
{
    $this->toggleSlot('top_bar');
}
PHP,
            <<<'PHP'
public function onCloseTopBar(): void
{
    $this->closeSlot('top_bar');
}
PHP,
        ];
    }

    public function toggleButtonYaml(bool $i18n): string
    {
        return YamlLineHelper::child(
            'btn_toggle_top_bar',
            ['span: 1', 'style: secondary', 'action: toggle_top_bar', 'width: full'],
            $i18n ? null : 'Toggle Top Bar',
            'label',
        );
    }

    public function yamlLines(string $humanName, bool $i18n): array
    {
        return [
            '  top_bar:',
            '    open: true',
            '    fallback: ignore',
            '    appearance: plain',
            '    padding: s',
            '    grid:',
            '      cols: [1fr, auto]',
            '      gap: s',
            '      align: center',
            '      children:',
            '        '.YamlLineHelper::child('lbl_top_bar_title', ['font_weight: bold'], $i18n ? null : $humanName, 'text', 0),
            '        - btn_close_top_bar: { label: "✕", size: xs, style: secondary, action: close_top_bar }',
            '',
        ];
    }

    public function langEntries(bool $isEs, string $humanName): array
    {
        return [
            'labels' => [
                'top_bar_title' => $humanName,
            ],
            'actions' => [
                'toggle_top_bar' => $isEs ? 'Alternar Barra Superior' : 'Toggle Top Bar',
            ],
        ];
    }
}
