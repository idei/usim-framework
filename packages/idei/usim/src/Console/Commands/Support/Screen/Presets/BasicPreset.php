<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen\Presets;

use Idei\Usim\Console\Commands\Support\Screen\LayoutDeclaration;
use Idei\Usim\Console\Commands\Support\Screen\PresetDefinitionInterface;
use Idei\Usim\Console\Commands\Support\Screen\YamlLineHelper;

/**
 * Default declarative card Screen preset (`--type=basic`).
 */
class BasicPreset implements PresetDefinitionInterface
{
    public function name(): string
    {
        return 'basic';
    }

    public function defaultSlots(LayoutDeclaration $layout): array
    {
        if ($layout->normalized === 'workbench') {
            return ['left_panel', 'right_panel', 'status_bar'];
        }

        return [];
    }

    public function icon(): string
    {
        return '📄';
    }

    public function containerAttributeLines(): array
    {
        return [
            'appearance: card',
            'max_width: 960',
            'center_horizontal: true',
        ];
    }

    public function gridBodyLines(string $humanName, array $toggleButtonsYaml, bool $i18n): array
    {
        $hasToggles = $toggleButtonsYaml !== [];
        $lines = [
            $hasToggles ? 'cols: [1fr, 1fr]' : 'cols: [1fr]',
            'gap: m',
            'padding: l',
        ];

        if ($hasToggles) {
            $lines[] = 'default_span: 2';
        }

        $lines[] = '';
        $lines[] = 'children:';
        $lines[] = YamlLineHelper::child('lbl_title', ['size: xl', 'font_weight: bold'], $i18n ? null : $humanName, 'text');
        $lines[] = YamlLineHelper::child('lbl_summary', ['style: secondary', 'width: full'], $i18n ? null : "{$humanName} workspace ready.", 'text');

        if ($hasToggles) {
            return [...$lines, ...$toggleButtonsYaml];
        }

        $lines[] = YamlLineHelper::child('btn_primary_action', ['style: primary', 'action: primary_action'], $i18n ? null : 'Run Action', 'label');

        return $lines;
    }

    public function phpHandlerMethods(bool $hasToggleableSlots, bool $i18n): array
    {
        if ($hasToggleableSlots) {
            return [];
        }

        $doneMsg = $i18n ? "t('.messages.action_done')" : "'Action executed successfully.'";

        return [
            <<<PHP
public function onPrimaryAction(): void
{
    \$this->lbl_summary->text({$doneMsg});
    \$this->toast({$doneMsg}, 'success');
}
PHP,
        ];
    }

    public function baseLangEntries(bool $isEs, string $humanName, bool $hasToggleableSlots): array
    {
        $actions = $hasToggleableSlots
            ? []
            : ['primary_action' => $isEs ? 'Ejecutar acción' : 'Run Action'];

        return [
            'labels' => [
                'title' => $humanName,
                'summary' => $isEs ? "Espacio de trabajo {$humanName} listo." : "{$humanName} workspace ready.",
            ],
            'actions' => $actions,
        ];
    }
}
