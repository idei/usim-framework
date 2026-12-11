<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen\Slots;

use Idei\Usim\Console\Commands\Support\Screen\SlotDefinitionInterface;
use Idei\Usim\Console\Commands\Support\Screen\YamlLineHelper;

/**
 * Workbench `right_panel` slot projection definition.
 */
final class RightPanelSlotDefinition implements SlotDefinitionInterface
{
    public function name(): string
    {
        return 'right_panel';
    }

    public function aliases(): array
    {
        return ['right', 'inspector'];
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
        return ['protected NewLabel $lbl_inspector_body;'];
    }

    public function phpHandlerMethods(bool $i18n): array
    {
        return [
            <<<'PHP'
public function onToggleRightPanel(): void
{
    $this->toggleSlot('right_panel');
}
PHP,
            <<<'PHP'
public function onCloseRightPanel(): void
{
    $this->closeSlot('right_panel');
}
PHP,
        ];
    }

    public function toggleButtonYaml(bool $i18n): string
    {
        return YamlLineHelper::child(
            'btn_toggle_right',
            ['span: 1', 'style: primary', 'action: toggle_right_panel', 'width: full'],
            $i18n ? null : 'Toggle Inspector',
            'label',
        );
    }

    public function yamlLines(string $humanName, bool $i18n): array
    {
        return [
            '  right_panel:',
            '    open: false',
            '    size: 340px',
            '    fallback: ignore',
            '    appearance: subtle',
            '    padding: m',
            '    grid:',
            '      cols: [1fr]',
            '      gap: s',
            '      children:',
            '        - cnt_inspector_header:',
            '            grid:',
            '              cols: [1fr, auto]',
            '              align: center',
            '              children:',
            '                '.YamlLineHelper::child('lbl_inspector_title', ['font_weight: bold'], $i18n ? null : 'Inspector', 'text', 0),
            '                - btn_close_right: { label: "✕", size: xs, style: secondary, action: close_right_panel }',
            '        '.YamlLineHelper::child('lbl_inspector_body', ['style: info', 'width: full'], $i18n ? null : 'Contextual inspector synchronized with the main screen.', 'text', 0),
            '',
        ];
    }

    public function langEntries(bool $isEs, string $humanName): array
    {
        return [
            'labels' => [
                'inspector_title' => 'Inspector',
                'inspector_body' => $isEs
                    ? 'Panel contextual sincronizado con la pantalla principal.'
                    : 'Contextual inspector synchronized with the main screen.',
            ],
            'actions' => [
                'toggle_right' => $isEs ? 'Alternar Inspector' : 'Toggle Inspector',
            ],
        ];
    }
}
