<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen\Slots;

use Idei\Usim\Console\Commands\Support\Screen\SlotDefinitionInterface;

/**
 * Workbench `status_bar` (center) slot projection definition.
 */
final class StatusBarSlotDefinition implements SlotDefinitionInterface
{
    public function name(): string
    {
        return 'status_bar';
    }

    public function aliases(): array
    {
        return ['statusbar', 'status_bar_center'];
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
        return ['protected NewLabel $lbl_status_text;'];
    }

    public function phpHandlerMethods(bool $i18n): array
    {
        return [];
    }

    public function toggleButtonYaml(bool $i18n): ?string
    {
        return null;
    }

    public function yamlLines(string $humanName, bool $i18n): array
    {
        $textExpr = $i18n ? '.status.ready' : '"'.addslashes($humanName).' ready"';

        return [
            '  status_bar:',
            '    children:',
            "      - lbl_status_text: { text: {$textExpr} }",
            '',
        ];
    }

    public function langEntries(bool $isEs, string $humanName): array
    {
        return [
            'sections' => [
                'status' => [
                    'ready' => $isEs ? "{$humanName} activo" : "{$humanName} ready",
                ],
            ],
        ];
    }
}
