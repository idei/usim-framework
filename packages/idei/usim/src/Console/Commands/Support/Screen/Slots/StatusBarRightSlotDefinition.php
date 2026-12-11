<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen\Slots;

use Idei\Usim\Console\Commands\Support\Screen\SlotDefinitionInterface;
use Idei\Usim\Console\Commands\Support\Screen\YamlLineHelper;

/**
 * Workbench `status_bar_right` slot projection definition.
 */
final class StatusBarRightSlotDefinition implements SlotDefinitionInterface
{
    public function name(): string
    {
        return 'status_bar_right';
    }

    public function aliases(): array
    {
        return [];
    }

    public function isToggleable(): bool
    {
        return false;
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
        $doneMsg = $i18n ? "t('.messages.action_done')" : "'Action executed successfully.'";

        return [
            <<<PHP
public function onStatusAction(): void
{
    \$this->toast({$doneMsg}, 'info');
}
PHP,
        ];
    }

    public function toggleButtonYaml(bool $i18n): ?string
    {
        return null;
    }

    public function yamlLines(string $humanName, bool $i18n): array
    {
        return [
            '  status_bar_right:',
            '    children:',
            '      '.YamlLineHelper::child('btn_status_action', ['size: xs', 'style: secondary', 'action: status_action'], $i18n ? null : 'Quick Action', 'label', 0),
            '',
        ];
    }

    public function langEntries(bool $isEs, string $humanName): array
    {
        return [
            'actions' => [
                'status_action' => $isEs ? 'Acción rápida' : 'Quick Action',
            ],
        ];
    }
}
