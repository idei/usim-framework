<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen\Presets;

use Idei\Usim\Console\Commands\Support\Screen\LayoutDeclaration;
use Idei\Usim\Console\Commands\Support\Screen\PresetDefinitionInterface;
use Idei\Usim\Console\Commands\Support\Screen\YamlLineHelper;

/**
 * Standalone declarative modal dialog Screen preset (`--type=modal`).
 */
final class ModalPreset implements PresetDefinitionInterface
{
    public function name(): string
    {
        return 'modal';
    }

    public function defaultSlots(LayoutDeclaration $layout): array
    {
        return [];
    }

    public function icon(): string
    {
        return '🗂️';
    }

    public function containerAttributeLines(): array
    {
        return [
            'appearance: card',
            'max_width: 560',
            'center_horizontal: true',
        ];
    }

    public function gridBodyLines(string $humanName, array $toggleButtonsYaml, bool $i18n): array
    {
        return [
            'cols: [1fr, 1fr]',
            'gap: m',
            'padding: l',
            'default_span: 2',
            '',
            'children:',
            YamlLineHelper::child('lbl_title', ['size: xl', 'font_weight: bold'], $i18n ? null : $humanName, 'text'),
            YamlLineHelper::child('lbl_summary', ['style: secondary', 'width: full'], $i18n ? null : "Configure {$humanName} details below.", 'text'),
            YamlLineHelper::child('btn_cancel', ['span: 1', 'style: secondary', 'action: cancel', 'width: full'], $i18n ? null : 'Cancel', 'label'),
            YamlLineHelper::child('btn_save', ['span: 1', 'style: primary', 'action: save', 'width: full'], $i18n ? null : 'Save', 'label'),
        ];
    }

    public function phpHandlerMethods(bool $hasToggleableSlots, bool $i18n): array
    {
        $savedMsg = $i18n ? "t('.messages.saved')" : "'Changes saved successfully.'";

        return [
            <<<PHP
public function onSave(): void
{
    \$this->toast({$savedMsg}, 'success');
    \$this->closeModal();
}
PHP,
            <<<'PHP'
public function onCancel(): void
{
    $this->closeModal();
}
PHP,
        ];
    }

    public function baseLangEntries(bool $isEs, string $humanName, bool $hasToggleableSlots): array
    {
        return [
            'labels' => [
                'title' => $humanName,
                'summary' => $isEs ? "Completá los datos de {$humanName}." : "Configure {$humanName} details below.",
            ],
            'actions' => [
                'save' => $isEs ? 'Guardar' : 'Save',
                'cancel' => $isEs ? 'Cancelar' : 'Cancel',
            ],
        ];
    }
}
