<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

use Idei\Usim\Console\Commands\Support\Screen\LayoutDeclaration;
use Idei\Usim\Console\Commands\Support\Screen\ScreenLangFileRenderer;
use Idei\Usim\Console\Commands\Support\Screen\ScreenLayoutResolver;
use Idei\Usim\Console\Commands\Support\Screen\ScreenScaffoldSpec;
use Idei\Usim\Console\Commands\Support\Screen\ScreenSlotRegistry;
use Idei\Usim\Console\Commands\Support\Screen\ScreenStubRenderer;
use Illuminate\Support\Str;

/**
 * Backwards-compatible facade over the SOLID declarative Screen scaffolding pipeline
 * (`ScreenLayoutResolver`, `ScreenSlotRegistry`, `ScreenStubRenderer`, `ScreenLangFileRenderer`).
 */
class DeclarativeScreenGenerator
{
    /**
     * Canonical Workbench slots supported by `--slots=...`.
     *
     * @var list<string>
     */
    public const SUPPORTED_SLOTS = [
        'top_bar',
        'left_panel',
        'right_panel',
        'bottom_panel',
        'status_bar',
        'status_bar_right',
    ];

    /**
     * Supported visibility values for `--visibility=...` matching `Idei\Usim\Enums\Visibility`.
     *
     * @var array<string, string>
     */
    public const VISIBILITY_ENUM_MAP = ScreenLayoutResolver::VISIBILITY_ENUM_MAP;

    /**
     * Built-in declarative preset types.
     *
     * @var list<string>
     */
    public const DECLARATIVE_TYPES = [
        'basic',
        'workspace',
        'modal',
        'kiosk',
    ];

    private readonly ScreenLayoutResolver $layoutResolver;

    private readonly ScreenSlotRegistry $slotRegistry;

    private readonly ScreenStubRenderer $stubRenderer;

    private readonly ScreenLangFileRenderer $langRenderer;

    public function __construct(
        ?ScreenLayoutResolver $layoutResolver = null,
        ?ScreenSlotRegistry $slotRegistry = null,
        ?ScreenStubRenderer $stubRenderer = null,
        ?ScreenLangFileRenderer $langRenderer = null,
    ) {
        $this->layoutResolver = $layoutResolver ?? new ScreenLayoutResolver;
        $this->slotRegistry = $slotRegistry ?? ScreenSlotRegistry::withDefaults();
        $this->stubRenderer = $stubRenderer ?? ScreenStubRenderer::withDefaults();
        $this->langRenderer = $langRenderer ?? ScreenLangFileRenderer::withDefaults();
    }

    /**
     * Parse and validate a `--slots=...` option string into canonical slot names.
     *
     * @return array{slots: list<string>, invalid: list<string>}
     */
    public function parseSlots(?string $rawSlots): array
    {
        return $this->slotRegistry->parse($rawSlots);
    }

    /**
     * Normalize a `--layout=...` option into its PHP declaration and optional `use` import.
     *
     * @return array{declaration: ?string, import: ?string, normalized: string}
     */
    public function resolveLayoutDeclaration(?string $rawLayout, string $type): array
    {
        return $this->layoutResolver->resolve($rawLayout, $type)->toArray();
    }

    /**
     * Build the PHP source code for a declarative Screen.
     *
     * @param  list<string>  $slots
     */
    public function buildScreenPhp(
        string $namespace,
        string $className,
        string $humanName,
        string $type,
        ?string $layoutDeclaration,
        ?string $layoutImport,
        string $visibilityEnum,
        array $slots,
        bool $i18n,
    ): string {
        $spec = $this->makeSpec(
            namespace: $namespace,
            className: $className,
            humanName: $humanName,
            type: $type,
            layout: new LayoutDeclaration($layoutDeclaration, $layoutImport, 'default'),
            visibilityEnum: $visibilityEnum,
            slots: $slots,
            i18n: $i18n,
        );

        return $this->renderPackageStub(
            'screen.php.stub',
            $this->stubRenderer->buildScreenPhpReplacements($spec),
        );
    }

    /**
     * Build the sibling `.layout.yaml` content.
     *
     * @param  list<string>  $slots
     */
    public function buildLayoutYaml(
        string $className,
        string $humanName,
        string $type,
        array $slots,
        bool $i18n,
    ): string {
        $spec = $this->makeSpec(
            namespace: 'App\\UI\\Screens',
            className: $className,
            humanName: $humanName,
            type: $type,
            layout: new LayoutDeclaration(null, null, 'default'),
            visibilityEnum: 'PUBLIC',
            slots: $slots,
            i18n: $i18n,
        );

        return $this->renderPackageStub(
            'screen.layout.yaml.stub',
            $this->stubRenderer->buildLayoutYamlReplacements($spec),
        );
    }

    /**
     * Build a localized PHP language file matching the generated declarative Screen.
     *
     * @param  list<string>  $slots
     */
    public function buildLangPhp(string $locale, string $humanName, string $type, array $slots): string
    {
        return $this->langRenderer->render($locale, $humanName, $type, $slots);
    }

    /**
     * Build a sibling Pest feature test for the scaffolded Screen.
     *
     * @param  list<string>  $slots
     */
    public function buildFeatureTestPhp(
        string $screenFqcn,
        string $className,
        string $humanName,
        string $normalizedLayout,
        string $visibilityEnum,
        array $slots,
    ): string {
        $lastSlash = strrpos($screenFqcn, '\\');
        $namespace = $lastSlash !== false ? substr($screenFqcn, 0, $lastSlash) : 'App\\UI\\Screens';

        $spec = $this->makeSpec(
            namespace: $namespace,
            className: $className,
            humanName: $humanName,
            type: 'basic',
            layout: new LayoutDeclaration(null, null, $normalizedLayout),
            visibilityEnum: $visibilityEnum,
            slots: $slots,
            i18n: false,
        );

        return $this->renderPackageStub(
            'test.pest.php.stub',
            $this->stubRenderer->buildFeatureTestReplacements($spec),
        );
    }

    /**
     * @param  list<string>  $slots
     */
    private function makeSpec(
        string $namespace,
        string $className,
        string $humanName,
        string $type,
        LayoutDeclaration $layout,
        string $visibilityEnum,
        array $slots,
        bool $i18n,
    ): ScreenScaffoldSpec {
        return new ScreenScaffoldSpec(
            namespace: $namespace,
            className: $className,
            subPath: '',
            filePath: $className.'.php',
            yamlPath: Str::kebab($className).'.layout.yaml',
            humanName: $humanName,
            langKey: 'screens.'.Str::snake($className),
            relativeLangPath: 'screens/'.Str::snake($className).'.php',
            type: $type,
            layout: $layout,
            visibilityEnum: $visibilityEnum,
            slots: $slots,
            i18n: $i18n,
            imperative: false,
            force: false,
            withTest: false,
            withRequest: false,
            runDiscover: false,
        );
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function renderPackageStub(string $stubName, array $replacements): string
    {
        $path = dirname(__DIR__, 4).'/stubs/scaffolding/screen/'.$stubName;
        $template = file_get_contents($path);

        return StubTemplateRenderer::render($template === false ? '' : $template, $replacements);
    }
}
