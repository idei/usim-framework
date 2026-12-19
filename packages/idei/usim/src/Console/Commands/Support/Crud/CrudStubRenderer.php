<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\CardGrid;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Table;
use Idei\Usim\Components\Timer;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Concerns\InteractsWithTrackedJobs;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Idei\Usim\Screen;
use Idei\Usim\Services\Jobs\UsimJobTracker;
use Illuminate\Support\Str;

/**
 * Builds clean, strongly-typed replacement maps for all USIM CRUD & Mock-Stack `.stub` templates.
 *
 * Delegates per-widget YAML, hydration, reset, error clearing, DTO attributes,
 * validation expressions, translations, and seed values to `CrudWidgetRegistry`.
 */
final class CrudStubRenderer
{
    private readonly CrudWidgetRegistry $widgets;

    public function __construct(?CrudWidgetRegistry $widgets = null)
    {
        $this->widgets = $widgets ?? CrudWidgetRegistry::withDefaults();
    }

    /**
     * Build placeholder replacements for `screen.php.stub` or `screen_readonly.php.stub`.
     *
     * @param  array{declaration: ?string, import: ?string, normalized: string}  $layoutInfo
     * @return array<string, string>
     */
    public function buildScreenReplacements(
        string $namespace,
        string $className,
        string $visibilityEnum,
        array $layoutInfo,
        CrudServiceMetadata $meta,
        ?string $requestFqcn,
        string $listMode = 'panel',
        bool $withRefreshButton = true,
        ?int $pollSeconds = null,
        bool $withJobs = false,
    ): array {
        $serviceShort = class_basename($meta->serviceFqcn);
        $dtoShort = class_basename($meta->dtoFqcn);
        $requestShort = $requestFqcn !== null ? class_basename($requestFqcn) : '';

        $imports = [
            'Idei\\Usim\\Concerns\\InteractsWithMasterDetail',
            'Idei\\Usim\\Contracts\\MasterDetail\\Detailable',
            'Idei\\Usim\\Enums\\Visibility',
            'Idei\\Usim\\Screen',
            $meta->dtoFqcn,
            $meta->serviceFqcn,
        ];

        if ($layoutInfo['import'] !== null) {
            $imports[] = $layoutInfo['import'];
        }

        if ($requestFqcn !== null && $meta->isMutable()) {
            $imports[] = $requestFqcn;
        }

        if ($listMode === 'grid') {
            $imports[] = CardGrid::class;
        } elseif ($listMode === 'table') {
            $imports[] = Container::class;
            $imports[] = Table::class;
        } else {
            $imports[] = Container::class;
            $imports[] = ItemList::class;
        }

        if ($withRefreshButton || $withJobs || $listMode !== 'panel' || $meta->isCreatable || $meta->isDeletable || $meta->isMutable()) {
            $imports[] = Button::class;
        }
        if ($withJobs) {
            $imports[] = Checkbox::class;
            $imports[] = NewLabel::class;
            $imports[] = InteractsWithTrackedJobs::class;
        }
        $imports[] = Timer::class;

        foreach ($meta->fields as $field) {
            if ($field->isImage() && $meta->isMutable() && ! $field->readonly) {
                $imports[] = Uploader::class;
            } else {
                $imports[] = $field->componentClass;
            }
            if ($field->widget === 'belongs_to' && $field->relatedServiceFqcn !== null) {
                $imports[] = $field->relatedServiceFqcn;
            }
            if ($field->isEnum() && $field->enumFqcn !== null) {
                $imports[] = $field->enumFqcn;
            }
        }

        $imports = array_values(array_unique($imports));
        sort($imports);
        $importsBlock = implode("\n", array_map(static fn (string $fqcn): string => "use {$fqcn};", $imports));

        $properties = $this->buildScreenProperties($meta, $listMode, $withRefreshButton, $pollSeconds, $withJobs);
        [$constructorLines, $relationLines] = $this->buildConstructorAndRelations($meta, $serviceShort);

        $hydrateLines = [];
        $resetLines = [];
        $clearErrorLines = [];

        foreach ($meta->fields as $field) {
            $widget = $this->widgets->get($field->widget);
            $hydrateLines[] = $widget->buildHydrateStatement($field, $meta->isReadOnly());
            if ($meta->isMutable()) {
                $resetLines[] = $widget->buildResetStatement($field);
                $clearStmt = $widget->buildClearErrorStatement($field);
                if ($clearStmt !== '') {
                    $clearErrorLines[] = $clearStmt;
                }
            }
        }

        $relationsMethod = '';
        if ($relationLines !== []) {
            $relBody = implode("\n    ", $relationLines);
            $relationsMethod = <<<PHP
protected function initializeDetailRelations(): void
{
    {$relBody}
}
PHP;
        }

        $relatedTopics = $this->collectRelatedBelongsToTopics($meta);
        if ($relatedTopics !== []) {
            $topicExports = implode(', ', array_map(static fn (string $topic): string => var_export($topic, true), $relatedTopics));
            $relatedTopicsMethod = <<<PHP
/**
 * @return list<string>
 */
protected function relatedCrudTopics(): array
{
    return [{$topicExports}];
}
PHP;
            $relationsMethod = $relationsMethod !== ''
                ? $relationsMethod."\n\n".$relatedTopicsMethod
                : $relatedTopicsMethod;
        }

        $saveMethod = $this->buildSaveMethod($meta, $requestShort);
        if ($withJobs) {
            $runJobMethod = <<<'PHP'
/**
 * @param  array<string, mixed>  $params
 */
public function onRunTrackedJob(array $params = []): void
{
    $subjectId = $this->resolveActiveTrackedSubjectId();
    if ($subjectId === null) {
        return;
    }

    // Replace with $this->dispatchTrackedJob(new YourTrackedJob(subjectId: $subjectId));
    $this->toast($this->t('.messages.job_dispatched'), 'info');
}
PHP;
            $saveMethod = $saveMethod !== '' ? $saveMethod."\n\n".$runJobMethod : $runJobMethod;
        }

        return [
            'namespace' => $namespace,
            'class' => $className,
            'extra_traits' => $withJobs ? 'use InteractsWithTrackedJobs;' : '',
            'visibility_enum' => $visibilityEnum,
            'layout_declaration' => $layoutInfo['declaration'] ?? "public static ?string \$layout = 'workbench';",
            'imports' => $importsBlock,
            'component_properties' => implode("\n", $properties),
            'service_class' => $serviceShort,
            'constructor_params' => implode("\n", $constructorLines),
            'dto_class' => $dtoShort,
            'request_class' => $requestShort,
            'hydrate_body' => $hydrateLines !== [] ? implode("\n", $hydrateLines) : '// No detail fields declared.',
            'reset_body' => $resetLines !== [] ? implode("\n", $resetLines) : '// No mutable fields declared.',
            'clear_errors_body' => $clearErrorLines !== [] ? implode("\n", $clearErrorLines) : '// No mutable fields declared.',
            'relations_method' => $relationsMethod,
            'save_method' => $saveMethod,
        ];
    }

    /**
     * Build placeholder replacements for `screen.layout.yaml.stub` or `screen_grid.layout.yaml.stub`.
     *
     * @param  list<string>  $extraTopics
     * @return array<string, string>
     */
    public function buildLayoutYamlReplacements(
        string $className,
        CrudServiceMetadata $meta,
        string $listMode = 'panel',
        bool $withRefreshButton = true,
        ?int $pollSeconds = null,
        array $extraTopics = [],
        bool $withJobs = false,
    ): array {
        $wrapperName = Str::snake($className).'_wrapper';

        $emptyActions = $meta->isCreatable
            ? '- btn_empty_create: { style: primary, justify: center, action: start_create }'
            : '';

        $fieldYamlLines = [];
        foreach ($meta->fields as $field) {
            $fieldYamlLines[] = $this->widgets->get($field->widget)->buildYamlBlock($field, $meta->isReadOnly());
        }

        $detailActions = '';
        if ($meta->isMutable()) {
            $detailActions = <<<'YAML'
- cnt_form_actions:
    span: 2
    grid:
      cols: [auto, auto]
      gap: s
      justify: end
      children:
        - btn_cancel: { style: secondary, action: cancel_detail }
        - btn_save:   { style: primary, action: save_detail }
YAML;
        }

        if ($listMode === 'grid' || $listMode === 'table') {
            $topBarCols = '[1fr, auto]';
            $topBarActions = $this->buildDrillDownTopBarActions($meta, $withRefreshButton);
            $gridImageAspectYaml = $listMode === 'grid' ? $this->resolveGridImageAspectYaml($meta) : '';
        } else {
            $topBarCols = $meta->isDeletable ? '[1fr, auto]' : '[1fr]';
            $topBarActions = $meta->isDeletable
                ? '- btn_delete: { style: danger, size: small, action: request_delete, visible: false }'
                : '';
            $gridImageAspectYaml = '';
        }

        $masterHeaderActionLines = [];
        if ($withRefreshButton) {
            $masterHeaderActionLines[] = '- btn_refresh: { icon: refresh, style: secondary, size: xs, action: refresh }';
        }
        if ($meta->isCreatable) {
            $masterHeaderActionLines[] = '- btn_new: { style: primary, size: xs, action: start_create }';
        }
        $masterHeaderColCount = count($masterHeaderActionLines);
        $masterHeaderCols = $masterHeaderColCount > 0
            ? '[1fr, '.implode(', ', array_fill(0, $masterHeaderColCount, 'auto')).']'
            : '[1fr]';
        $masterHeaderActions = implode("\n", $masterHeaderActionLines);

        $entityTopic = Screen::resolveServiceTopic($meta->serviceFqcn);
        $topics = $this->collectAllCrudTopics($meta, $extraTopics);
        if ($withJobs) {
            $jobTopic = UsimJobTracker::topicForSubject($entityTopic);
            if (! in_array($jobTopic, $topics, true)) {
                $topics[] = $jobTopic;
            }
        }

        $jobControlsYaml = '';
        if ($withJobs) {
            $jobControlsYaml = <<<'YAML'
- cnt_job_controls:
    span: 2
    appearance: subtle
    padding: s
    grid:
      cols: [1fr, auto, auto]
      gap: s
      align: center
      children:
        - lbl_job_status:       { style: secondary, size: small }
        - chk_notify_job_email: { variant: switch, on_change: toggle_job_email_opt_in }
        - btn_run_job:          { style: info, size: small, action: run_tracked_job }
YAML;
        }

        return [
            'wrapper_name' => $wrapperName,
            'service_fqcn' => ltrim($meta->serviceFqcn, '\\'),
            'master_job_subject_yaml' => $withJobs ? "job_subject: {$entityTopic}" : '',
            'empty_state_actions_yaml' => $emptyActions,
            'detail_fields_yaml' => implode("\n", $fieldYamlLines),
            'job_controls_yaml' => $jobControlsYaml,
            'detail_actions_yaml' => $detailActions,
            'top_bar_cols' => $topBarCols,
            'top_bar_actions_yaml' => $topBarActions,
            'master_header_cols' => $masterHeaderCols,
            'master_header_actions_yaml' => $masterHeaderActions,
            'grid_image_aspect_yaml' => $gridImageAspectYaml,
            'timers_block' => $this->buildRefreshYamlBlock($pollSeconds, $topics),
        ];
    }

    /**
     * Build placeholder replacements for `request.php.stub`.
     *
     * @return array<string, string>
     */
    public function buildRequestReplacements(
        string $namespace,
        string $requestClassName,
        CrudServiceMetadata $meta,
        bool $i18n,
    ): array {
        $dtoShort = class_basename($meta->dtoFqcn);

        $imports = [$meta->dtoFqcn];
        $phpdocLines = [];
        $typedProps = [];
        $mapLines = [];
        $prepareEntries = [];
        $rulesLines = [];
        $attrLines = [];
        $dtoArgs = ['id: $id,'];

        foreach ($meta->fields as $field) {
            if ($field->isDisplayOnly() || $field->isImage()) {
                continue;
            }

            $widget = $this->widgets->get($field->widget);
            $ruleMeta = $widget->buildRequestRuleExpression($field);
            foreach ($ruleMeta['imports'] as $extraImport) {
                $imports[] = $extraImport;
            }

            $phpTypeHint = $this->resolveRequestPropertyType($field);
            $defaultExpr = $this->resolveRequestPropertyDefault($field);
            $phpdocType = $field->widget === 'belongs_to_many' ? 'list<int|string>' : $phpTypeHint;

            $phpdocLines[] = " * @property {$phpdocType} \${$field->property}";
            $propDeclaration = "public protected(set) {$phpTypeHint} \${$field->property} = {$defaultExpr};";
            if ($phpTypeHint === 'array') {
                $propDeclaration = "/** @var list<int|string> */\npublic protected(set) array \${$field->property} = [];";
            }
            $typedProps[] = $propDeclaration;
            $mapLines[] = "'{$field->property}' => '{$field->componentName}',";
            $prepareEntries[] = $this->buildPrepareMergeEntry($field);
            $rulesLines[] = "'{$field->property}' => {$ruleMeta['rule']},";

            $attrLines[] = $i18n
                ? "'{$field->property}' => \$this->t('.attributes.{$field->snakeName}'),"
                : "'{$field->property}' => '{$field->humanLabel()}',";
        }

        foreach ($meta->fields as $field) {
            if ($field->isBackedEnumProperty && $field->enumFqcn !== null) {
                $imports[] = $field->enumFqcn;
            }
            $dtoArgs[] = $this->buildDtoConstructorArgument($field);
        }

        $imports = array_values(array_unique($imports));
        sort($imports);
        $dtoImportsBlock = implode("\n", array_map(static fn (string $fqcn): string => "use {$fqcn};", $imports));

        $prepareBody = '// No input normalization needed.';
        if ($prepareEntries !== []) {
            $entriesBlock = implode("\n    ", $prepareEntries);
            $prepareBody = <<<PHP
\$this->merge([
    {$entriesBlock}
]);
PHP;
        }

        $dtoArgsBlock = implode("\n    ", $dtoArgs);
        $toDtoBody = <<<PHP
\$validated = array_merge(\$this->validatedData, \$overrides);

return new {$dtoShort}(
    {$dtoArgsBlock}
);
PHP;

        return [
            'namespace' => $namespace,
            'class' => $requestClassName,
            'dto_import' => $dtoImportsBlock,
            'dto_class' => $dtoShort,
            'phpdoc_properties' => $phpdocLines !== [] ? implode("\n", $phpdocLines) : ' * Validated Master-Detail request.',
            'typed_properties' => implode("\n\n", $typedProps),
            'component_map' => implode("\n", $mapLines),
            'prepare_body' => $prepareBody,
            'rules_body' => implode("\n", $rulesLines),
            'attributes_body' => implode("\n", $attrLines),
            'error_toast_body' => $i18n ? "\$this->t('.toast.fix_errors')" : "'Please review the highlighted fields before saving.'",
            'to_dto_body' => $toDtoBody,
        ];
    }

    /**
     * Build placeholder replacements for `lang_screen_{es,en}.php.stub` and `lang_request_{es,en}.php.stub`.
     *
     * @return array<string, string>
     */
    public function buildLangReplacements(string $humanName, CrudServiceMetadata $meta, bool $withJobs = false): array
    {
        $fieldsEs = [];
        $fieldsEn = [];
        $listsEs = [];
        $listsEn = [];
        $labelsEs = [];
        $labelsEn = [];
        $reqAttrsEs = [];
        $reqAttrsEn = [];

        foreach ($meta->fields as $field) {
            $label = $field->humanLabel();
            if (! $field->isDisplayOnly() && ! $field->isImage()) {
                $reqAttrsEs[] = "'{$field->snakeName}' => '{$label}',";
                $reqAttrsEn[] = "'{$field->snakeName}' => '{$label}',";
            }

            $entry = $this->widgets->get($field->widget)->buildLangEntry($field);
            if ($entry['group'] === 'lists') {
                $listsEs[] = $entry['es'];
                $listsEn[] = $entry['en'];
            } elseif ($entry['group'] === 'labels') {
                $labelsEs[] = $entry['es'];
                $labelsEn[] = $entry['en'];
            } elseif ($entry['group'] === 'fields') {
                $fieldsEs[] = $entry['es'];
                $fieldsEn[] = $entry['en'];
            }
        }

        if ($withJobs) {
            $labelsEs[] = "'job_status' => 'Sin tareas activas',";
            $labelsEn[] = "'job_status' => 'Idle',";
            $fieldsEs[] = "'notify_job_email' => ['label' => 'Notificarme por email al finalizar'],";
            $fieldsEn[] = "'notify_job_email' => ['label' => 'Notify me by email when finished'],";
        }

        return [
            'human_name' => $humanName,
            'fields_lang_es' => implode("\n", $fieldsEs),
            'fields_lang_en' => implode("\n", $fieldsEn),
            'lists_lang_es' => implode("\n", $listsEs),
            'lists_lang_en' => implode("\n", $listsEn),
            'labels_lang_es' => implode("\n", $labelsEs),
            'labels_lang_en' => implode("\n", $labelsEn),
            'jobs_actions_lang_es' => $withJobs ? "'run_job' => 'Ejecutar tarea asíncrona'," : '',
            'jobs_actions_lang_en' => $withJobs ? "'run_job' => 'Run async task'," : '',
            'jobs_messages_lang_es' => $withJobs ? "'job_dispatched' => 'Tarea en segundo plano encolada.'," : '',
            'jobs_messages_lang_en' => $withJobs ? "'job_dispatched' => 'Background task queued.'," : '',
            'request_attributes_es' => implode("\n", $reqAttrsEs),
            'request_attributes_en' => implode("\n", $reqAttrsEn),
        ];
    }

    /**
     * Build placeholder replacements for `test.pest.php.stub`.
     *
     * @return array<string, string>
     */
    public function buildTestReplacements(
        string $screenFqcn,
        string $screenClassName,
        string $visibilityEnum,
        CrudServiceMetadata $meta,
        string $listMode = 'panel',
    ): array {
        $extraCases = [];

        if ($listMode === 'table') {
            $extraCases[] = <<<PHP
it('drills down into detail form when clicking a table row and returns to Table in {$screenClassName}', function (): void {
    \$harness = ScreenTestHarness::for({$screenClassName}::class)->render();
    \$table = \$harness->getComponent('tbl_items');
    \$model = \$table instanceof \Idei\Usim\Components\Table ? \$table->getModel() : null;
    \$rows = \$model !== null ? \$model->getPageData() : [];

    if (isset(\$rows[0]['_model_id'])) {
        \$firstId = \$rows[0]['_model_id'];
        \$harness->call('item_selected', ['model_id' => \$firstId]);

        \$harness->assertComponentHidden('tbl_items');
        \$harness->assertComponentVisible('cnt_detail_form');
        \$harness->assertComponentVisible('btn_back');

        \$harness->click('btn_back');

        \$harness->assertComponentVisible('tbl_items');
        \$harness->assertComponentHidden('cnt_detail_form');
        \$harness->assertComponentHidden('btn_back');
    } else {
        expect(\$rows)->toBeArray();
    }
});
PHP;

            if ($meta->isCreatable) {
                $extraCases[] = <<<PHP
it('switches {$screenClassName} to creation mode when clicking new button', function (): void {
    \$harness = ScreenTestHarness::for({$screenClassName}::class)->render();

    \$harness->click('btn_new');

    \$harness->assertComponentHidden('tbl_items');
    \$harness->assertComponentVisible('cnt_detail_form');
    \$harness->assertComponentVisible('btn_back');
});
PHP;
            }
        } elseif ($listMode === 'grid') {
            $extraCases[] = <<<PHP
it('drills down into detail form when selecting a card and returns to CardGrid in {$screenClassName}', function (): void {
    \$harness = ScreenTestHarness::for({$screenClassName}::class)->render();
    \$grid = \$harness->getComponent('grd_items');
    \$cards = \$grid instanceof \Idei\Usim\Components\CardGrid ? \$grid->getCards() : [];

    if (\$cards !== []) {
        \$firstId = \$cards[0]->getItemKey();
        \$harness->call('item_selected', ['id' => \$firstId]);

        \$harness->assertComponentHidden('grd_items');
        \$harness->assertComponentVisible('cnt_detail_form');
        \$harness->assertComponentVisible('btn_back');

        \$harness->click('btn_back');

        \$harness->assertComponentVisible('grd_items');
        \$harness->assertComponentHidden('cnt_detail_form');
        \$harness->assertComponentHidden('btn_back');
    } else {
        expect(\$cards)->toBeArray();
    }
});
PHP;

            if ($meta->isCreatable) {
                $extraCases[] = <<<PHP
it('switches {$screenClassName} to creation mode when clicking new button', function (): void {
    \$harness = ScreenTestHarness::for({$screenClassName}::class)->render();

    \$harness->click('btn_new');

    \$harness->assertComponentHidden('grd_items');
    \$harness->assertComponentVisible('cnt_detail_form');
    \$harness->assertComponentVisible('btn_back');
});
PHP;
            }
        } else {
            $extraCases[] = <<<PHP
it('hydrates detail panel when selecting an item in {$screenClassName}', function (): void {
    \$harness = ScreenTestHarness::for({$screenClassName}::class)->render();
    \$list = \$harness->getComponent('lst_items');
    \$items = method_exists(\$list, 'get') ? \$list->get('items') : [];

    if (is_array(\$items) && isset(\$items[0]['id'])) {
        \$firstId = \$items[0]['id'];
        \$harness->call('item_selected', ['selected' => [\$firstId]]);

        \$harness->assertComponentHidden('cnt_empty_state');
        \$harness->assertComponentVisible('cnt_detail_form');
    } else {
        expect(\$items)->toBeArray();
    }
});
PHP;

            if ($meta->isCreatable) {
                $extraCases[] = <<<PHP
it('switches {$screenClassName} to creation mode when clicking new button', function (): void {
    \$harness = ScreenTestHarness::for({$screenClassName}::class)->render();

    \$harness->click('btn_new');

    \$harness->assertComponentHidden('cnt_empty_state');
    \$harness->assertComponentVisible('cnt_detail_form');
});
PHP;
            }
        }

        return [
            'screen_fqcn' => ltrim($screenFqcn, '\\'),
            'screen_class' => $screenClassName,
            'visibility_enum' => $visibilityEnum,
            'test_extra_cases' => implode("\n\n", $extraCases),
        ];
    }

    /**
     * Build placeholder replacements for `dto.php.stub` when `--with-stack` or `usim:dto` is requested.
     *
     * @param  list<CrudFieldDescriptor>  $fields
     * @return array<string, string>
     */
    public function buildDtoReplacements(string $namespace, string $dtoClass, array $fields): array
    {
        $imports = [];
        $docLines = [];
        $ctorParams = ['public int|string|null $id = null,'];
        $fromArrayArgs = [
            "id: isset(\$data['id']) && (is_int(\$data['id']) || is_string(\$data['id'])) ? \$data['id'] : null,",
        ];
        $withIdArgs = ['id: $id,'];
        $toArrayEntries = ["'id' => \$this->id,"];

        foreach ($fields as $field) {
            $attrMeta = $this->widgets->get($field->widget)->buildDtoAttributeMeta($field);
            foreach ($attrMeta['imports'] as $import) {
                $imports[] = $import;
            }
            if ($attrMeta['docblock'] !== null) {
                $docLines[] = $attrMeta['docblock'];
            }

            $paramLines = $attrMeta['attributes'];
            $phpType = $this->resolveDtoConstructorType($field);
            $defaultSuffix = $this->resolveDtoDefaultSuffix($field);
            $paramLines[] = "public {$phpType} \${$field->property}{$defaultSuffix},";

            $ctorParams[] = implode("\n", $paramLines);
            $fromArrayArgs[] = $this->buildDtoFromArrayArgument($field);
            $withIdArgs[] = "{$field->property}: \$this->{$field->property},";
            $toArrayEntries[] = "'{$field->property}' => \$this->{$field->property},";
        }

        $imports = array_values(array_unique($imports));
        sort($imports);
        $importsBlock = $imports !== []
            ? implode("\n", array_map(static fn (string $fqcn): string => "use {$fqcn};", $imports))
            : '';

        $docblock = '';
        if ($docLines !== []) {
            $joined = implode("\n", $docLines);
            $docblock = "/**\n{$joined}\n */";
        }

        $fromBody = "return new self(\n    ".implode("\n    ", $fromArrayArgs)."\n);";
        $withIdBody = "return new self(\n    ".implode("\n    ", $withIdArgs)."\n);";

        return [
            'namespace' => $namespace,
            'class' => $dtoClass,
            'imports' => $importsBlock,
            'constructor_docblock' => $docblock,
            'constructor_params' => implode("\n", $ctorParams),
            'from_array_body' => $fromBody,
            'with_id_body' => $withIdBody,
            'to_array_body' => implode("\n", $toArrayEntries),
        ];
    }

    /**
     * Build placeholder replacements for `repository_{json|session|memory}.php.stub`.
     *
     * @param  list<CrudFieldDescriptor>  $fields
     * @return array<string, string>
     */
    public function buildRepositoryMockReplacements(
        string $namespace,
        string $repoClass,
        string $interfaceFqcn,
        string $dtoFqcn,
        string $entitySlug,
        array $fields,
    ): array {
        $seedItems = [];
        for ($index = 1; $index <= 3; $index++) {
            $entries = ["'id' => {$index}"];
            foreach ($fields as $field) {
                $expr = $this->widgets->get($field->widget)->buildSampleSeedValueExpr($field, $index);
                $entries[] = "'{$field->property}' => {$expr}";
            }
            $seedItems[] = '['.implode(', ', $entries).'],';
        }

        return [
            'namespace' => $namespace,
            'class' => $repoClass,
            'interface_import' => "use {$interfaceFqcn};",
            'interface_class' => class_basename($interfaceFqcn),
            'dto_import' => "use {$dtoFqcn};",
            'dto_class' => class_basename($dtoFqcn),
            'storage_file' => $entitySlug,
            'session_key' => $entitySlug,
            'seed_items_body' => implode("\n", $seedItems),
        ];
    }

    /**
     * Build placeholder replacements for `service.php.stub`.
     *
     * @param  list<CrudFieldDescriptor>  $fields
     * @param  list<string>|null  $listFields
     * @return array<string, string>
     */
    public function buildServiceReplacements(
        string $namespace,
        string $serviceClass,
        string $dtoFqcn,
        string $repoInterfaceFqcn,
        string $defaultRepoFqcn,
        array $fields,
        ?array $listFields = null,
    ): array {
        $eligibleFields = $this->resolveListEligibleFields($fields, $listFields);

        $stringFields = [];
        $boolField = null;
        $imageField = null;

        foreach ($eligibleFields as $field) {
            if ($field->isImage() && $imageField === null) {
                $imageField = $field;
            } elseif (
                $field->phpType === 'string'
                && ! $field->isRelation()
                && ! $field->isImage()
                && ! $field->isEnum()
                && $field->widget !== 'richtext'
                && $field->widget !== 'label'
            ) {
                $stringFields[] = $field;
            } elseif ($field->phpType === 'bool' && $boolField === null) {
                $boolField = $field;
            }
        }

        $labelField = null;
        $subtitleField = null;
        foreach ($stringFields as $candidate) {
            if (in_array($candidate->snakeName, ['name', 'title', 'label', 'subject', 'company_name'], true)) {
                $labelField = $candidate;
                break;
            }
        }
        $labelField ??= ($stringFields[0] ?? null);

        foreach ($stringFields as $candidate) {
            if ($candidate !== $labelField) {
                $subtitleField = $candidate;
                break;
            }
        }

        if ($labelField !== null) {
            $lp = $labelField->property;
            $labelExpr = $labelField->nullable
                ? "((\$dto->{$lp} !== null && \$dto->{$lp} !== '') ? \$dto->{$lp} : ('#'.(\$dto->id ?? '')))"
                : "(\$dto->{$lp} !== '' ? \$dto->{$lp} : ('#'.(\$dto->id ?? '')))";
        } else {
            $labelExpr = "'#'.(\$dto->id ?? '')";
        }

        if ($subtitleField !== null) {
            $sp = $subtitleField->property;
            $subtitleExpr = $subtitleField->nullable
                ? "((\$dto->{$sp} !== null && \$dto->{$sp} !== '') ? \$dto->{$sp} : null)"
                : "(\$dto->{$sp} !== '' ? \$dto->{$sp} : null)";
        } else {
            $subtitleExpr = 'null';
        }

        $badgeLines = '';
        if ($boolField !== null) {
            $badgeLines = <<<PHP
    badge: \$dto->{$boolField->property} ? 'Active' : 'Inactive',
    badgeStyle: \$dto->{$boolField->property} ? Style::SUCCESS : Style::SECONDARY,
PHP;
        }

        $toListItemBody = <<<PHP
return ListItemDTO::make(
    id: \$dto->id ?? 0,
    label: {$labelExpr},
    subtitle: {$subtitleExpr},
{$badgeLines}
);
PHP;

        $cardImageLines = '';
        if ($imageField !== null) {
            $ip = $imageField->property;
            $storageEscaped = var_export($imageField->storage, true);
            $cardImageLines = <<<PHP
    image: \$dto->{$ip},
    imageStorage: {$storageEscaped},
PHP;
        }

        $toCardItemBody = <<<PHP
return CardItemDTO::make(
    id: \$dto->id ?? 0,
    title: {$labelExpr},
    subtitle: {$subtitleExpr},
{$cardImageLines}
{$badgeLines}
);
PHP;

        [$tableColumnsBody, $toTableRowBody] = $this->buildTableServiceBodies($eligibleFields, $listFields !== null);

        return [
            'namespace' => $namespace,
            'class' => $serviceClass,
            'dto_import' => "use {$dtoFqcn};",
            'dto_class' => class_basename($dtoFqcn),
            'repo_import' => "use {$repoInterfaceFqcn};",
            'repo_interface' => class_basename($repoInterfaceFqcn),
            'default_repo_import' => "use {$defaultRepoFqcn};",
            'default_repo_class' => class_basename($defaultRepoFqcn),
            'to_list_item_body' => $toListItemBody,
            'to_card_item_body' => $toCardItemBody,
            'table_columns_body' => $tableColumnsBody,
            'to_table_row_body' => $toTableRowBody,
        ];
    }

    /**
     * @return list<string>
     */
    private function buildScreenProperties(
        CrudServiceMetadata $meta,
        string $listMode = 'panel',
        bool $withRefreshButton = true,
        ?int $pollSeconds = null,
        bool $withJobs = false,
    ): array {
        $properties = match ($listMode) {
            'grid' => [
                'protected CardGrid $grd_items;',
                '',
                'protected Button $btn_back;',
            ],
            'table' => [
                'protected Container $cnt_table_toolbar;',
                '',
                'protected Table $tbl_items;',
                '',
                'protected Button $btn_back;',
            ],
            default => [
                'protected ItemList $lst_items;',
                '',
                'protected Container $cnt_empty_state;',
            ],
        };

        if ($withRefreshButton) {
            $properties[] = '';
            $properties[] = 'protected Button $btn_refresh;';
        }
        $properties[] = '';
        $properties[] = 'protected Timer $tmr_auto_refresh;';

        if ($withJobs) {
            $properties[] = '';
            $properties[] = 'protected NewLabel $lbl_job_status;';
            $properties[] = '';
            $properties[] = 'protected Checkbox $chk_notify_job_email;';
            $properties[] = '';
            $properties[] = 'protected Button $btn_run_job;';
        }

        if ($meta->isCreatable) {
            $properties[] = '';
            $properties[] = 'protected Button $btn_new;';
            if ($listMode === 'panel') {
                $properties[] = '';
                $properties[] = 'protected Button $btn_empty_create;';
            }
        }
        if ($meta->isDeletable) {
            $properties[] = '';
            $properties[] = 'protected Button $btn_delete;';
        }
        if ($meta->isMutable()) {
            $properties[] = '';
            $properties[] = 'protected Button $btn_save;';
            $properties[] = '';
            $properties[] = 'protected Button $btn_cancel;';
        }

        foreach ($meta->fields as $field) {
            $properties[] = '';
            if ($field->isImage() && $meta->isMutable() && ! $field->readonly) {
                $properties[] = "protected Uploader \${$field->uploaderComponentName()};";
            } else {
                $compShort = class_basename($field->componentClass);
                $properties[] = "protected {$compShort} \${$field->componentName};";
            }
        }

        return $properties;
    }

    /**
     * @return array{0: list<string>, 1: list<string>}
     */
    private function buildConstructorAndRelations(CrudServiceMetadata $meta, string $serviceShort): array
    {
        $constructorLines = ["protected {$serviceShort} \$service,"];
        $relationLines = [];

        foreach ($meta->belongsToFields() as $relField) {
            if ($relField->relatedServiceFqcn === null) {
                continue;
            }
            $relServiceShort = class_basename($relField->relatedServiceFqcn);
            $relPropName = Str::camel($relField->snakeName).'OptionsService';
            $constructorLines[] = "protected {$relServiceShort} \${$relPropName},";
            $relationLines[] = "\$this->loadSelectOptionsFromService(\$this->{$relField->componentName}, \$this->{$relPropName});";
        }

        foreach ($meta->enumFields() as $enumField) {
            if ($enumField->enumFqcn === null) {
                continue;
            }
            $enumShort = class_basename($enumField->enumFqcn);
            $relationLines[] = "\$this->loadSelectOptionsFromEnum(\$this->{$enumField->componentName}, {$enumShort}::class);";
        }

        return [$constructorLines, $relationLines];
    }

    private function buildSaveMethod(CrudServiceMetadata $meta, string $requestShort): string
    {
        if (! $meta->isMutable() || $requestShort === '') {
            return '';
        }

        $imageFields = $meta->imageFields();
        $preservedFields = $meta->preservedOnSaveFields();

        if ($imageFields === [] && $preservedFields === []) {
            return <<<PHP
public function onSaveDetail({$requestShort} \$request): void
{
    \$this->persistDetailDto(\$request->toDetailDto(\$this->state_selected_id));
}
PHP;
        }

        $resolveLines = [];
        $overrideEntries = [];

        foreach ($imageFields as $imgField) {
            $varName = 'resolved_'.$imgField->snakeName;
            $uplProp = $imgField->uploaderComponentName();
            $category = str_starts_with($imgField->storage, 'uploads/')
                ? substr($imgField->storage, strlen('uploads/'))
                : $imgField->storage;
            $categoryArg = $category !== 'images'
                ? ', '.var_export($category, true)
                : '';
            $resolveLines[] = "\${$varName} = \$this->resolveUploadedImage(\$this->{$uplProp}, \$request->all(), \$current?->{$imgField->property}{$categoryArg});";
            $overrideEntries[] = "'{$imgField->property}' => \${$varName},";
        }

        foreach ($preservedFields as $preserved) {
            $overrideEntries[] = "'{$preserved->property}' => \$current?->{$preserved->property},";
        }

        $resolveBlock = $resolveLines !== [] ? "\n    ".implode("\n    ", $resolveLines) : '';
        $overridesBlock = implode(' ', $overrideEntries);

        return <<<PHP
public function onSaveDetail({$requestShort} \$request): void
{
    \$current = \$this->state_selected_id !== null
        ? \$this->service->findDetail(\$this->state_selected_id)
        : null;{$resolveBlock}

    \$this->persistDetailDto(\$request->toDetailDto(\$this->state_selected_id, [{$overridesBlock}]));
}
PHP;
    }

    private function resolveRequestPropertyType(CrudFieldDescriptor $field): string
    {
        if ($field->widget === 'belongs_to_many' || $field->phpType === 'array') {
            return 'array';
        }

        if ($field->phpType === 'bool') {
            return 'bool';
        }

        $base = match ($field->phpType) {
            'int' => 'int',
            'float' => 'float',
            default => 'string',
        };

        return $field->nullable ? '?'.$base : $base;
    }

    private function resolveRequestPropertyDefault(CrudFieldDescriptor $field): string
    {
        if ($field->widget === 'belongs_to_many' || $field->phpType === 'array') {
            return '[]';
        }

        if ($field->nullable) {
            return 'null';
        }

        return match ($field->phpType) {
            'bool' => is_bool($field->defaultValue) && $field->defaultValue ? 'true' : 'false',
            'int' => '0',
            'float' => '0.0',
            default => "''",
        };
    }

    private function buildPrepareMergeEntry(CrudFieldDescriptor $field): string
    {
        $prop = $field->property;

        if ($field->widget === 'belongs_to_many' || $field->phpType === 'array') {
            return "'{$prop}' => is_array(\$this->input('{$prop}')) ? array_values(array_filter(\$this->input('{$prop}'), static fn (mixed \$v): bool => is_int(\$v) || (is_string(\$v) && \$v !== ''))) : [],";
        }

        if ($field->phpType === 'bool') {
            return "'{$prop}' => filter_var(\$this->input('{$prop}', false), FILTER_VALIDATE_BOOLEAN),";
        }

        if ($field->nullable) {
            return "'{$prop}' => (\$raw = \$this->input('{$prop}')) === null || (is_string(\$raw) && trim(\$raw) === '') ? null : (is_string(\$raw) ? trim(\$raw) : \$raw),";
        }

        if ($field->phpType === 'int' || $field->phpType === 'float') {
            return "'{$prop}' => \$this->input('{$prop}'),";
        }

        return "'{$prop}' => is_scalar(\$raw = \$this->input('{$prop}')) ? trim((string) \$raw) : '',";
    }

    private function buildDtoConstructorArgument(CrudFieldDescriptor $field): string
    {
        $prop = $field->property;

        if ($field->isBackedEnumProperty && $field->enumFqcn !== null) {
            $enumShort = class_basename($field->enumFqcn);
            if ($field->nullable) {
                return "{$prop}: isset(\$validated['{$prop}']) && (is_string(\$validated['{$prop}']) || is_int(\$validated['{$prop}'])) ? {$enumShort}::tryFrom(\$validated['{$prop}']) : null,";
            }

            return "{$prop}: {$enumShort}::from(is_int(\$validated['{$prop}'] ?? null) ? \$validated['{$prop}'] : (string) (\$validated['{$prop}'] ?? '')),";
        }

        if ($field->widget === 'belongs_to_many' || $field->phpType === 'array') {
            return "{$prop}: is_array(\$validated['{$prop}'] ?? null) ? array_values(array_filter(\$validated['{$prop}'], static fn (mixed \$v): bool => is_int(\$v) || is_string(\$v))) : [],";
        }

        if ($field->phpType === 'bool') {
            return "{$prop}: (bool) (\$validated['{$prop}'] ?? false),";
        }

        if ($field->phpType === 'int') {
            if ($field->nullable) {
                return "{$prop}: isset(\$validated['{$prop}']) && is_numeric(\$validated['{$prop}']) ? (int) \$validated['{$prop}'] : null,";
            }

            return "{$prop}: isset(\$validated['{$prop}']) && is_numeric(\$validated['{$prop}']) ? (int) \$validated['{$prop}'] : 0,";
        }

        if ($field->phpType === 'float') {
            if ($field->nullable) {
                return "{$prop}: isset(\$validated['{$prop}']) && is_numeric(\$validated['{$prop}']) ? (float) \$validated['{$prop}'] : null,";
            }

            return "{$prop}: isset(\$validated['{$prop}']) && is_numeric(\$validated['{$prop}']) ? (float) \$validated['{$prop}'] : 0.0,";
        }

        if ($field->nullable) {
            return "{$prop}: isset(\$validated['{$prop}']) && is_scalar(\$validated['{$prop}']) && (string) \$validated['{$prop}'] !== '' ? (string) \$validated['{$prop}'] : null,";
        }

        return "{$prop}: isset(\$validated['{$prop}']) && is_scalar(\$validated['{$prop}']) ? (string) \$validated['{$prop}'] : '',";
    }

    private function resolveDtoConstructorType(CrudFieldDescriptor $field): string
    {
        if ($field->widget === 'belongs_to') {
            return 'int|string|null';
        }

        if ($field->widget === 'belongs_to_many' || $field->phpType === 'array') {
            return 'array';
        }

        $base = match ($field->phpType) {
            'int' => 'int',
            'float' => 'float',
            'bool' => 'bool',
            default => 'string',
        };

        return $field->nullable ? '?'.$base : $base;
    }

    private function resolveDtoDefaultSuffix(CrudFieldDescriptor $field): string
    {
        if ($field->widget === 'belongs_to' || $field->isImage() || $field->nullable) {
            return ' = null';
        }

        if ($field->widget === 'belongs_to_many' || $field->phpType === 'array') {
            return ' = []';
        }

        return match ($field->phpType) {
            'bool' => ' = '.(is_bool($field->defaultValue) && ! $field->defaultValue ? 'false' : 'true'),
            'int' => ' = 0',
            'float' => ' = 0.0',
            default => " = ''",
        };
    }

    private function buildDtoFromArrayArgument(CrudFieldDescriptor $field): string
    {
        $prop = $field->property;

        if ($field->widget === 'belongs_to') {
            return "{$prop}: isset(\$data['{$prop}']) && (is_int(\$data['{$prop}']) || is_string(\$data['{$prop}'])) && (string) \$data['{$prop}'] !== '' ? \$data['{$prop}'] : null,";
        }

        if ($field->widget === 'belongs_to_many' || $field->phpType === 'array') {
            return "{$prop}: isset(\$data['{$prop}']) && is_array(\$data['{$prop}']) ? array_values(array_filter(\$data['{$prop}'], static fn (mixed \$v): bool => is_int(\$v) || is_string(\$v))) : [],";
        }

        if ($field->phpType === 'bool') {
            return "{$prop}: (bool) (\$data['{$prop}'] ?? true),";
        }

        if ($field->phpType === 'int') {
            return $field->nullable
                ? "{$prop}: isset(\$data['{$prop}']) && is_numeric(\$data['{$prop}']) ? (int) \$data['{$prop}'] : null,"
                : "{$prop}: isset(\$data['{$prop}']) && is_numeric(\$data['{$prop}']) ? (int) \$data['{$prop}'] : 0,";
        }

        if ($field->phpType === 'float') {
            return $field->nullable
                ? "{$prop}: isset(\$data['{$prop}']) && is_numeric(\$data['{$prop}']) ? (float) \$data['{$prop}'] : null,"
                : "{$prop}: isset(\$data['{$prop}']) && is_numeric(\$data['{$prop}']) ? (float) \$data['{$prop}'] : 0.0,";
        }

        return $field->nullable
            ? "{$prop}: isset(\$data['{$prop}']) && is_scalar(\$data['{$prop}']) && (string) \$data['{$prop}'] !== '' ? (string) \$data['{$prop}'] : null,"
            : "{$prop}: isset(\$data['{$prop}']) && is_scalar(\$data['{$prop}']) ? (string) \$data['{$prop}'] : '',";
    }

    private function buildDrillDownTopBarActions(CrudServiceMetadata $meta, bool $withRefreshButton = true): string
    {
        $lines = [];
        if ($withRefreshButton) {
            $lines[] = '- btn_refresh: { icon: refresh, style: secondary, size: small, action: refresh }';
        }
        if ($meta->isCreatable) {
            $lines[] = '- btn_new: { style: primary, size: small, action: start_create }';
        }
        if ($meta->isDeletable) {
            $lines[] = '- btn_delete: { style: danger, size: small, action: request_delete, visible: false }';
        }

        if ($lines === []) {
            return '';
        }

        $actionCols = '['.implode(', ', array_fill(0, count($lines), 'auto')).']';
        $indentedActions = implode("\n        ", $lines);

        return <<<YAML
- cnt_top_bar_actions:
    appearance: plain
    padding: none
    grid:
      cols: {$actionCols}
      gap: s
      align: center
      justify: end
      children:
        {$indentedActions}
YAML;
    }

    /**
     * @param  list<string>  $topics
     */
    private function buildRefreshYamlBlock(?int $pollSeconds, array $topics): string
    {
        $lines = [
            '',
            'refresh:',
            '  action: refresh',
            '  on_focus: true',
        ];

        if ($pollSeconds !== null) {
            $intervalMs = $pollSeconds * 1000;
            $lines[] = "  interval: {$intervalMs}";
            $lines[] = '  pause_when_hidden: true';
        }

        if ($topics !== []) {
            $lines[] = '  topics:';
            foreach ($topics as $topic) {
                $lines[] = '    - '.$topic;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<string>
     */
    private function collectRelatedBelongsToTopics(CrudServiceMetadata $meta): array
    {
        $topics = [];
        foreach ($meta->belongsToFields() as $relField) {
            if ($relField->relatedServiceFqcn === null) {
                continue;
            }

            $topic = Screen::resolveServiceTopic($relField->relatedServiceFqcn);
            if ($topic !== '' && ! in_array($topic, $topics, true)) {
                $topics[] = $topic;
            }
        }

        return $topics;
    }

    /**
     * @param  list<string>  $extraTopics
     * @return list<string>
     */
    private function collectAllCrudTopics(CrudServiceMetadata $meta, array $extraTopics = []): array
    {
        $candidates = [
            Screen::resolveServiceTopic($meta->serviceFqcn),
            ...$this->collectRelatedBelongsToTopics($meta),
            ...$extraTopics,
        ];

        $topics = [];
        foreach ($candidates as $candidate) {
            $trimmed = trim($candidate);
            if ($trimmed !== '' && ! in_array($trimmed, $topics, true)) {
                $topics[] = $trimmed;
            }
        }

        return $topics;
    }

    private function resolveGridImageAspectYaml(CrudServiceMetadata $meta): string
    {
        $imageFields = $meta->imageFields();
        if ($imageFields === []) {
            return '';
        }

        $firstImage = $imageFields[0];
        $aspect = $firstImage->aspect !== null && $firstImage->aspect !== ''
            ? str_replace(':', '/', $firstImage->aspect)
            : '16/9';

        return "image_aspect_ratio: \"{$aspect}\"";
    }

    /**
     * Resolve fields eligible for master listings (`panel`, `grid`, `table`), honoring
     * explicit `--list-fields` order or `#[CrudField(inList: false)]` exclusions.
     *
     * @param  list<CrudFieldDescriptor>  $fields
     * @param  list<string>|null  $listFields
     * @return list<CrudFieldDescriptor>
     */
    private function resolveListEligibleFields(array $fields, ?array $listFields): array
    {
        if ($listFields !== null) {
            $byName = [];
            foreach ($fields as $field) {
                $byName[$field->property] = $field;
                $byName[$field->snakeName] = $field;
            }

            $ordered = [];
            $seen = [];
            foreach ($listFields as $name) {
                $match = $byName[$name] ?? null;
                if ($match !== null && ! isset($seen[$match->property])) {
                    $seen[$match->property] = true;
                    $ordered[] = $match;
                }
            }

            return $ordered;
        }

        return array_values(array_filter(
            $fields,
            static fn (CrudFieldDescriptor $field): bool => $field->inList !== false
        ));
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     * @return array{0: string, 1: string}
     */
    private function buildTableServiceBodies(array $fields, bool $explicitSelection = false): array
    {
        $selected = $explicitSelection ? $fields : $this->selectTableColumns($fields);

        $columnLines = [];
        $rowLines = ["'_model_id' => \$dto->id ?? 0,"];

        if ($selected === []) {
            $columnLines[] = "'id' => ['label' => 'ID', 'sort_by' => 'id', 'width' => 100],";
            $rowLines[] = "'id' => \$dto->id ?? 0,";

            return [implode("\n", $columnLines), implode("\n", $rowLines)];
        }

        foreach ($selected as $field) {
            $key = $field->snakeName;
            $label = var_export($field->humanLabel(), true);
            $columnLines[] = "'{$key}' => ['label' => {$label}, 'sort_by' => '{$key}'],";
            $rowLines[] = "'{$key}' => {$this->buildTableRowValueExpr($field)},";
        }

        return [implode("\n", $columnLines), implode("\n", $rowLines)];
    }

    /**
     * Pick up to 5 clean, scannable scalar/enum/badge/bool columns for tabular display,
     * always honoring explicit `#[CrudField(inList: true)]` opt-ins.
     *
     * @param  list<CrudFieldDescriptor>  $fields
     * @return list<CrudFieldDescriptor>
     */
    private function selectTableColumns(array $fields): array
    {
        $excludedWidgets = ['password', 'textarea', 'richtext', 'image', 'belongs_to_many'];
        $selected = [];

        foreach ($fields as $field) {
            if ($field->inList !== true && in_array($field->widget, $excludedWidgets, true)) {
                continue;
            }
            $selected[] = $field;
            if (count($selected) >= 5) {
                break;
            }
        }

        return $selected;
    }

    private function buildTableRowValueExpr(CrudFieldDescriptor $field): string
    {
        $prop = $field->property;

        if ($field->phpType === 'bool') {
            return "\$dto->{$prop} ? 'Active' : 'Inactive'";
        }

        if ($field->isBackedEnumProperty) {
            return $field->nullable
                ? "(\$dto->{$prop}?->value ?? '—')"
                : "\$dto->{$prop}->value";
        }

        if ($field->nullable) {
            return "(\$dto->{$prop} !== null && \$dto->{$prop} !== '' ? (string) \$dto->{$prop} : '—')";
        }

        return "(string) \$dto->{$prop}";
    }
}
