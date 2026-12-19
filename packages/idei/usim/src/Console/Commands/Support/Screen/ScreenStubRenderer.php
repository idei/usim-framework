<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Timer;
use Idei\Usim\Concerns\InteractsWithTrackedJobs;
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
        $hasRefreshButton = $spec->refresh && ! in_array($spec->type, ['kiosk', 'modal'], true);
        $hasTimer = $spec->pollSeconds !== null || $spec->onFocus || $spec->topics !== [];

        $imports = $this->collectPhpImports($spec->layout->import, $slotDefs, $hasRefreshButton, $hasTimer, $spec->jobs);
        $properties = $this->collectPhpProperties($spec->visibilityEnum, $spec->layout->declaration, $slotDefs, $hasRefreshButton, $hasTimer, $spec->jobs);
        $methods = $this->collectPhpHandlerMethods($preset, $slotDefs, $spec->slots, $spec->i18n, $spec->refresh, $spec->jobs);

        $traitPrefix = $spec->jobs ? "use InteractsWithTrackedJobs;\n\n" : '';
        $propertiesBlock = $traitPrefix.implode("\n\n", $properties);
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
        if ($spec->refresh && ! in_array($spec->type, ['kiosk', 'modal'], true)) {
            $gridLines[] = YamlLineHelper::child(
                'btn_refresh',
                ['icon: refresh', 'style: secondary', 'action: refresh'],
                $spec->i18n ? null : 'Refresh',
                'label',
            );
        }
        if ($spec->jobs) {
            $gridLines[] = '  - cnt_job_controls:';
            $gridLines[] = '      appearance: subtle';
            $gridLines[] = '      padding: s';
            $gridLines[] = '      grid:';
            $gridLines[] = '        cols: [1fr, auto, auto]';
            $gridLines[] = '        gap: s';
            $gridLines[] = '        align: center';
            $gridLines[] = '        children:';
            $gridLines[] = '          - lbl_job_status:       { style: secondary, size: small }';
            $gridLines[] = '          - chk_notify_job_email: { variant: switch, on_change: toggle_job_email_opt_in }';
            $gridLines[] = '          - btn_run_job:          { style: info, size: small, action: run_tracked_job }';
        }

        return [
            'wrapper_name' => Str::snake($spec->className).'_main',
            'container_attributes' => implode("\n", $attributes),
            'grid_body' => implode("\n", $gridLines),
            'slots_block' => $this->buildSlotsYamlBlock($slotDefs, $spec->humanName, $spec->i18n),
            'timers_block' => $this->buildRefreshYamlBlock($spec),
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
    private function collectPhpImports(
        ?string $layoutImport,
        array $slotDefs,
        bool $hasRefreshButton = false,
        bool $hasTimer = false,
        bool $hasJobs = false,
    ): array {
        $imports = [
            'Idei\\Usim\\Components\\NewLabel',
            'Idei\\Usim\\Enums\\Visibility',
            'Idei\\Usim\\Screen',
        ];

        if ($hasRefreshButton || $hasJobs) {
            $imports[] = Button::class;
        }

        if ($hasJobs) {
            $imports[] = Checkbox::class;
            $imports[] = InteractsWithTrackedJobs::class;
        }

        if ($hasTimer) {
            $imports[] = Timer::class;
        }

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
    private function collectPhpProperties(
        string $visibilityEnum,
        ?string $layoutDeclaration,
        array $slotDefs,
        bool $hasRefreshButton = false,
        bool $hasTimer = false,
        bool $hasJobs = false,
    ): array {
        $properties = [
            "public static Visibility \$visibility = Visibility::{$visibilityEnum};",
        ];

        if ($layoutDeclaration !== null) {
            $properties[] = $layoutDeclaration;
        }

        $properties[] = 'protected NewLabel $lbl_title;';
        $properties[] = 'protected NewLabel $lbl_summary;';

        if ($hasRefreshButton) {
            $properties[] = 'protected Button $btn_refresh;';
        }

        if ($hasJobs) {
            $properties[] = 'protected NewLabel $lbl_job_status;';
            $properties[] = 'protected Checkbox $chk_notify_job_email;';
            $properties[] = 'protected Button $btn_run_job;';
        }

        if ($hasTimer) {
            $properties[] = 'protected Timer $tmr_auto_refresh;';
        }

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
        bool $refresh = false,
        bool $jobs = false,
    ): array {
        $hasToggleable = $this->slots->hasToggleableSlots($slotNames);
        $methods = $preset->phpHandlerMethods($hasToggleable, $i18n);

        if ($preset->name() !== 'modal' && $preset->name() !== 'kiosk') {
            foreach ($slotDefs as $slot) {
                foreach ($slot->phpHandlerMethods($i18n) as $method) {
                    $methods[] = $method;
                }
            }
        }

        if ($refresh) {
            $refreshedExpr = $i18n
                ? "\$this->t('.messages.refreshed')"
                : "sprintf('Last updated at %s.', now()->format('H:i:s'))";

            $methods[] = <<<'PHP'
protected function updateUI(): void
{
    $this->syncViewData();
}
PHP;
            $methods[] = <<<'PHP'
public function onRefresh(): void
{
    $this->syncViewData();
}
PHP;
            $methods[] = <<<PHP
protected function syncViewData(): void
{
    \$this->lbl_summary->text({$refreshedExpr});
}
PHP;
        }

        if ($jobs) {
            $dispatchedExpr = $i18n
                ? "\$this->t('.messages.job_dispatched')"
                : "(string) __('usim::jobs.messages.dispatched')";

            $methods[] = <<<PHP
/**
 * @param  array<string, mixed>  \$params
 */
public function onRunTrackedJob(array \$params = []): void
{
    // Replace with \$this->dispatchTrackedJob(new YourTrackedJob(...));
    \$this->toast({$dispatchedExpr}, 'info');
}
PHP;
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

    private function buildRefreshYamlBlock(ScreenScaffoldSpec $spec): string
    {
        if ($spec->pollSeconds === null && ! $spec->onFocus && $spec->topics === []) {
            return '';
        }

        $lines = [
            '',
            'refresh:',
            '  action: refresh',
        ];

        if ($spec->onFocus) {
            $lines[] = '  on_focus: true';
        }

        if ($spec->pollSeconds !== null) {
            $intervalMs = $spec->pollSeconds * 1000;
            $lines[] = "  interval: {$intervalMs}";
            $lines[] = '  pause_when_hidden: true';
        }

        if ($spec->topics !== []) {
            $lines[] = '  topics:';
            foreach ($spec->topics as $topic) {
                $lines[] = '    - '.$topic;
            }
        }

        return implode("\n", $lines);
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
