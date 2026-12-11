<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen\Slots;

use Idei\Usim\Console\Commands\Support\Screen\SlotDefinitionInterface;
use Idei\Usim\Console\Commands\Support\Screen\YamlLineHelper;

/**
 * Workbench `bottom_panel` slot projection definition.
 */
final class BottomPanelSlotDefinition implements SlotDefinitionInterface
{
    public function name(): string
    {
        return 'bottom_panel';
    }

    public function aliases(): array
    {
        return ['bottom', 'panel', 'console', 'terminal'];
    }

    public function isToggleable(): bool
    {
        return true;
    }

    public function phpImports(): array
    {
        return ['Idei\\Usim\\Components\\Input'];
    }

    public function phpProperties(): array
    {
        return [
            'protected NewLabel $lbl_console_output;',
            'protected Input $input_command;',
        ];
    }

    public function phpHandlerMethods(bool $i18n): array
    {
        $executedExpr = $i18n
            ? "t('.console.executed', ['command' => \$command])"
            : "'Executed command: '.\$command";

        return [
            <<<'PHP'
public function onToggleBottomPanel(): void
{
    $this->toggleSlot('bottom_panel');
}
PHP,
            <<<'PHP'
public function onCloseBottomPanel(): void
{
    $this->closeSlot('bottom_panel');
}
PHP,
            <<<PHP
public function onRunCommand(string \$input_command = ''): void
{
    \$raw = \$input_command !== '' ? \$input_command : \$this->input_command->get('value', '');
    \$command = is_string(\$raw) ? trim(\$raw) : '';
    if (\$command === '') {
        return;
    }

    \$this->lbl_console_output->text({$executedExpr});
    \$this->input_command->value('');
}
PHP,
        ];
    }

    public function toggleButtonYaml(bool $i18n): string
    {
        return YamlLineHelper::child(
            'btn_toggle_bottom',
            ['span: 1', 'style: secondary', 'action: toggle_bottom_panel', 'width: full'],
            $i18n ? null : 'Toggle Bottom Panel',
            'label',
        );
    }

    public function yamlLines(string $humanName, bool $i18n): array
    {
        $placeholder = $i18n ? '.console.placeholder' : '"Type a command..."';

        return [
            '  bottom_panel:',
            '    open: false',
            '    size: 220px',
            '    fallback: ignore',
            '    appearance: subtle',
            '    padding: m',
            '    grid:',
            '      cols: [1fr]',
            '      rows: [auto, 1fr, auto]',
            '      gap: s',
            '      children:',
            '        - cnt_console_header:',
            '            at: [1, 1]',
            '            grid:',
            '              cols: [1fr, auto]',
            '              align: center',
            '              children:',
            '                '.YamlLineHelper::child('lbl_console_title', ['font_weight: bold'], $i18n ? null : 'Console', 'text', 0),
            '                - btn_close_bottom: { label: "✕", size: xs, style: secondary, action: close_bottom_panel }',
            '        '.YamlLineHelper::child('lbl_console_output', ['at: [2, 1]', 'style: secondary', 'width: full'], $i18n ? null : 'Console ready.', 'text', 0),
            '        - cnt_console_prompt:',
            '            at: [3, 1]',
            '            width: full',
            '            grid:',
            '              cols: [1fr, auto]',
            '              gap: s',
            '              align: center',
            '              children:',
            "                - input_command: { width: full, placeholder: {$placeholder} }",
            '                '.YamlLineHelper::child('btn_run_command', ['style: primary', 'size: small', 'action: run_command'], $i18n ? null : 'Run', 'label', 0),
            '',
        ];
    }

    public function langEntries(bool $isEs, string $humanName): array
    {
        return [
            'labels' => [
                'console_title' => $isEs ? 'Consola' : 'Console',
                'console_output' => $isEs ? 'Consola lista.' : 'Console ready.',
            ],
            'actions' => [
                'toggle_bottom' => $isEs ? 'Alternar Panel Inferior' : 'Toggle Bottom Panel',
                'run_command' => $isEs ? 'Ejecutar' : 'Run',
            ],
            'sections' => [
                'console' => [
                    'placeholder' => $isEs ? 'Escribí un comando...' : 'Type a command...',
                    'executed' => $isEs ? 'Comando ejecutado: :command' : 'Executed command: :command',
                ],
            ],
        ];
    }
}
