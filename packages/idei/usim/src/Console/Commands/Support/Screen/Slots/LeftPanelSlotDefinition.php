<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen\Slots;

use Idei\Usim\Console\Commands\Support\Screen\SlotDefinitionInterface;
use Idei\Usim\Console\Commands\Support\Screen\YamlLineHelper;

/**
 * Workbench `left_panel` slot projection definition.
 */
final class LeftPanelSlotDefinition implements SlotDefinitionInterface
{
    public function name(): string
    {
        return 'left_panel';
    }

    public function aliases(): array
    {
        return ['left', 'explorer'];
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
        return ['protected Input $input_filter;'];
    }

    public function phpHandlerMethods(bool $i18n): array
    {
        $appliedExpr = $i18n
            ? "t('.filters.applied', ['query' => \$query])"
            : "'Filter applied: \"'.\$query.'\"'";
        $clearedExpr = $i18n
            ? "t('.filters.cleared')"
            : "'Filter cleared.'";

        return [
            <<<'PHP'
public function onToggleLeftPanel(): void
{
    $this->toggleSlot('left_panel');
}
PHP,
            <<<'PHP'
public function onCloseLeftPanel(): void
{
    $this->closeSlot('left_panel');
}
PHP,
            <<<PHP
public function onApplyFilter(string \$input_filter = ''): void
{
    \$raw = \$input_filter !== '' ? \$input_filter : \$this->input_filter->get('value', '');
    \$query = is_string(\$raw) ? trim(\$raw) : '';
    \$this->lbl_summary->text(\$query !== '' ? {$appliedExpr} : {$clearedExpr});
}
PHP,
        ];
    }

    public function toggleButtonYaml(bool $i18n): string
    {
        return YamlLineHelper::child(
            'btn_toggle_left',
            ['span: 1', 'style: secondary', 'action: toggle_left_panel', 'width: full'],
            $i18n ? null : 'Toggle Left Panel',
            'label',
        );
    }

    public function yamlLines(string $humanName, bool $i18n): array
    {
        $placeholder = $i18n ? '.filters.placeholder' : '"Search or filter..."';

        return [
            '  left_panel:',
            '    open: true',
            '    size: 270px',
            '    fallback: inline_top',
            '    appearance: subtle',
            '    padding: m',
            '    grid:',
            '      cols: [1fr]',
            '      gap: s',
            '      children:',
            '        '.YamlLineHelper::child('lbl_left_title', ['font_weight: bold'], $i18n ? null : 'Filters', 'text', 0),
            "        - input_filter: { width: full, placeholder: {$placeholder} }",
            '        '.YamlLineHelper::child('btn_apply_filter', ['style: primary', 'size: small', 'action: apply_filter', 'width: full'], $i18n ? null : 'Apply Filter', 'label', 0),
            '        '.YamlLineHelper::child('btn_close_left', ['style: secondary', 'size: small', 'action: close_left_panel', 'width: full'], $i18n ? null : 'Hide Panel', 'label', 0),
            '',
        ];
    }

    public function langEntries(bool $isEs, string $humanName): array
    {
        return [
            'labels' => [
                'left_title' => $isEs ? 'Filtros' : 'Filters',
            ],
            'actions' => [
                'toggle_left' => $isEs ? 'Alternar Panel Izquierdo' : 'Toggle Left Panel',
                'apply_filter' => $isEs ? 'Aplicar filtro' : 'Apply Filter',
                'close_left' => $isEs ? 'Ocultar panel' : 'Hide Panel',
            ],
            'sections' => [
                'filters' => [
                    'placeholder' => $isEs ? 'Buscar o filtrar...' : 'Search or filter...',
                    'applied' => $isEs ? 'Filtro aplicado: ":query"' : 'Filter applied: ":query"',
                    'cleared' => $isEs ? 'Filtro limpiado.' : 'Filter cleared.',
                ],
            ],
        ];
    }
}
