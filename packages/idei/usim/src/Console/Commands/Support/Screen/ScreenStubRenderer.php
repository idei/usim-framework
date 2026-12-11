<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

use Illuminate\Support\Str;

/**
 * Builds replacement payloads for declarative USIM Screen vendor-first stubs
 * (`screen.php.stub`, `screen.layout.yaml.stub`, `test.pest.php.stub`).
 */
class ScreenStubRenderer
{
    private readonly ScreenPresetRegistry $presets;

    private readonly ScreenSlotRegistry $slots;

    public function __construct(
        ?ScreenPresetRegistry $presets = null,
        ?ScreenSlotRegistry $slots = null,
    ) {
        $this->presets = $presets ?? ScreenPresetRegistry::withDefaults();
        $this->slots = $slots ?? ScreenSlotRegistry::withDefaults();
    }

    public static function withDefaults(): self
    {
        return new self(
            presets: ScreenPresetRegistry::withDefaults(),
            slots: ScreenSlotRegistry::withDefaults(),
        );
    }

    /**
     * Build placeholder replacements for `scaffolding/screen/screen.php.stub`.
     *
     * @return array<string, string>
     */
    public function buildScreenPhpReplacements(ScreenScaffoldSpec $spec): array
    {
        $slotDefs = $this->slots->resolveDefinitions($spec->slots);
        $preset = $this->presets->get($spec->type);

        $imports = $this->collectPhpImports($spec->layout->import, $slotDefs);
        $properties = $this->collectPhpProperties($spec->visibilityEnum, $spec->layout->declaration, $slotDefs);
        $methods = $this->collectPhpHandlerMethods($preset, $slotDefs, $spec->slots, $spec->i18n);

        $propertiesBlock = implode("\n\n", $properties);
        $body = $methods !== []
            ? $propertiesBlock."\n\n".implode("\n\n", $methods)
            : $propertiesBlock;

        return [
            'namespace' => $spec->namespace,
            'imports' => $this->formatImports($imports),
            'human_name' => $spec->humanName,
            'yaml_file_name' => $spec->yamlFileName(),
            'class' => $spec->className,
            'body' => $body,
        ];
    }

    /**
     * Build placeholder replacements for `scaffolding/screen/screen.layout.yaml.stub`.
     *
     * @return array<string, string>
     */
    public function buildLayoutYamlReplacements(ScreenScaffoldSpec $spec): array
    {
        $preset = $this->presets->get($spec->type);
        $slotDefs = $this->slots->resolveDefinitions($spec->slots);

        $attributes = $preset->containerAttributeLines();
        if ($spec->i18n) {
            $attributes[] = 'i18n: auto';
        }

        $toggleButtons = $this->collectToggleButtons($slotDefs, $spec->i18n);
        $gridLines = $preset->gridBodyLines($spec->humanName, $toggleButtons, $spec->i18n);

        return [
            'wrapper_name' => Str::snake($spec->className).'_main',
            'container_attributes' => implode("\n", $attributes),
            'grid_body' => implode("\n", $gridLines),
            'slots_block' => $this->buildSlotsYamlBlock($slotDefs, $spec->humanName, $spec->i18n),
        ];
    }

    /**
     * Build placeholder replacements for `scaffolding/screen/test.pest.php.stub`.
     *
     * @return array<string, string>
     */
    public function buildFeatureTestReplacements(ScreenScaffoldSpec $spec): array
    {
        $imports = [$spec->fqcn()];
        $layoutAssertion = $this->resolveLayoutAssertion($spec->className, $spec->layout->normalized);

        if (in_array($spec->layout->normalized, ['workbench', 'main'], true)) {
            $imports[] = 'Idei\\Usim\\Screen';
        }

        $authSetup = '';
        if ($spec->visibilityEnum === 'AUTHENTICATED') {
            $imports[] = 'Idei\\Usim\\Support\\RoleAndPermissionSyncService';
            $authSetup = "app(RoleAndPermissionSyncService::class)->sync();\n\$this->loginAs('root');";
        }

        return [
            'imports' => $this->formatImports($imports),
            'human_name' => $spec->humanName,
            'class' => $spec->className,
            'auth_setup' => $authSetup,
            'layout_assertion' => $layoutAssertion,
            'slot_test_block' => $this->buildSlotTestBlock($spec, $authSetup),
        ];
    }

    /**
     * @param  list<SlotDefinitionInterface>  $slotDefs
     * @return list<string>
     */
    private function collectPhpImports(?string $layoutImport, array $slotDefs): array
    {
        $imports = [
            'Idei\\Usim\\Components\\NewLabel',
            'Idei\\Usim\\Enums\\Visibility',
            'Idei\\Usim\\Screen',
        ];

        if ($layoutImport !== null) {
            $imports[] = $layoutImport;
        }

        foreach ($slotDefs as $slot) {
            foreach ($slot->phpImports() as $import) {
                $imports[] = $import;
            }
        }

        return array_values(array_unique($imports));
    }

    /**
     * @param  list<SlotDefinitionInterface>  $slotDefs
     * @return list<string>
     */
    private function collectPhpProperties(string $visibilityEnum, ?string $layoutDeclaration, array $slotDefs): array
    {
        $properties = [
            "public static Visibility \$visibility = Visibility::{$visibilityEnum};",
        ];

        if ($layoutDeclaration !== null) {
            $properties[] = $layoutDeclaration;
        }

        $properties[] = 'protected NewLabel $lbl_title;';
        $properties[] = 'protected NewLabel $lbl_summary;';

        foreach ($slotDefs as $slot) {
            foreach ($slot->phpProperties() as $property) {
                $properties[] = $property;
            }
        }

        return $properties;
    }

    /**
     * @param  list<SlotDefinitionInterface>  $slotDefs
     * @param  list<string>  $slotNames
     * @return list<string>
     */
    private function collectPhpHandlerMethods(
        PresetDefinitionInterface $preset,
        array $slotDefs,
        array $slotNames,
        bool $i18n,
    ): array {
        $hasToggleable = $this->slots->hasToggleableSlots($slotNames);
        $methods = $preset->phpHandlerMethods($hasToggleable, $i18n);

        if ($preset->name() === 'modal' || $preset->name() === 'kiosk') {
            return $methods;
        }

        foreach ($slotDefs as $slot) {
            foreach ($slot->phpHandlerMethods($i18n) as $method) {
                $methods[] = $method;
            }
        }

        return $methods;
    }

    /**
     * @param  list<SlotDefinitionInterface>  $slotDefs
     * @return list<string>
     */
    private function collectToggleButtons(array $slotDefs, bool $i18n): array
    {
        $buttons = [];

        foreach ($slotDefs as $slot) {
            $button = $slot->toggleButtonYaml($i18n);
            if ($button !== null) {
                $buttons[] = $button;
            }
        }

        return $buttons;
    }

    /**
     * @param  list<SlotDefinitionInterface>  $slotDefs
     */
    private function buildSlotsYamlBlock(array $slotDefs, string $humanName, bool $i18n): string
    {
        if ($slotDefs === []) {
            return '';
        }

        $lines = ['', 'slots:'];

        foreach ($slotDefs as $slot) {
            foreach ($slot->yamlLines($humanName, $i18n) as $line) {
                $lines[] = $line;
            }
        }

        return rtrim(implode("\n", $lines));
    }

    private function resolveLayoutAssertion(string $className, string $normalizedLayout): string
    {
        return match ($normalizedLayout) {
            'none' => "expect({$className}::getLayoutClass())->toBeNull();",
            'workbench' => "expect({$className}::getLayoutClass())->toBe(Screen::resolveLayoutClass('workbench'));",
            'main' => "expect({$className}::getLayoutClass())->toBe(Screen::resolveLayoutClass('main'));",
            default => "expect({$className}::getLayoutClass())->not->toBeEmpty();",
        };
    }

    private function buildSlotTestBlock(ScreenScaffoldSpec $spec, string $authSetup): string
    {
        if (! in_array('right_panel', $spec->slots, true)) {
            return '';
        }

        $indentedAuth = $authSetup !== ''
            ? '    '.str_replace("\n", "\n    ", $authSetup)."\n"
            : '';

        return <<<PHP

it('toggles projected Workbench slots on {$spec->humanName}', function () {
    /** @var \\Tests\\TestCase \$this */
{$indentedAuth}    \$ui = uiScenario(\$this, {$spec->className}::class, ['reset' => true]);
    \$response = \$ui->click('btn_toggle_right');
    \$response->assertOk();
});
PHP;
    }

    /**
     * @param  list<string>  $imports
     */
    private function formatImports(array $imports): string
    {
        sort($imports);

        return implode("\n", array_map(static fn (string $fqcn): string => "use {$fqcn};", $imports));
    }
}
