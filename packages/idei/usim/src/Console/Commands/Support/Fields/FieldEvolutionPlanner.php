<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Illuminate\Filesystem\Filesystem;

/**
 * Coordinates field evolution patchers cleanly across Layout YAML, Screen PHP,
 * DTO, UIRequest, Repository, Model, Migrations, and EN/ES language dictionaries.
 */
final class FieldEvolutionPlanner
{
    private readonly LayoutYamlFieldPatcher $yamlPatcher;

    private readonly LangFieldPatcher $langPatcher;

    private readonly ScreenPhpFieldPatcher $screenPatcher;

    private readonly DtoPhpFieldPatcher $dtoPatcher;

    private readonly RequestPhpFieldPatcher $requestPatcher;

    private readonly ModelAndMigrationFieldPatcher $modelPatcher;

    public function __construct(
        Filesystem $filesystem,
        private readonly FieldSpecificationParser $parser,
    ) {
        /** @var CrudWidgetRegistry $widgets */
        $widgets = $this->parser->registry();
        $this->yamlPatcher = new LayoutYamlFieldPatcher($filesystem, $widgets);
        $this->langPatcher = new LangFieldPatcher($filesystem, $widgets);
        $this->screenPatcher = new ScreenPhpFieldPatcher($filesystem, $widgets);
        $this->dtoPatcher = new DtoPhpFieldPatcher($filesystem, $widgets);
        $this->requestPatcher = new RequestPhpFieldPatcher($filesystem, $widgets);
        $this->modelPatcher = new ModelAndMigrationFieldPatcher($filesystem);
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     * @return list<FieldPatchOutcome>
     */
    public function planAdd(
        FieldTargetContext $context,
        array $fields,
        FieldInsertionPosition $position,
        bool $includeI18n = true,
        bool $includeMigration = false,
    ): array {
        $outcomes = [];

        $yaml = $this->yamlPatcher->add($context, $fields, $position);
        if ($yaml !== null) {
            $outcomes[] = $yaml;
        }

        $outcomes[] = $this->screenPatcher->add($context, $fields, $position);

        $dto = $this->dtoPatcher->add($context, $fields, $position);
        if ($dto !== null) {
            $outcomes[] = $dto;
        }

        $request = $this->requestPatcher->add($context, $fields);
        if ($request !== null) {
            $outcomes[] = $request;
        }

        foreach ($this->modelPatcher->add($context, $fields, $position, $includeMigration) as $item) {
            $outcomes[] = $item;
        }

        if ($includeI18n) {
            foreach ($this->langPatcher->add($context, $fields) as $item) {
                $outcomes[] = $item;
            }
        }

        return $outcomes;
    }

    /**
     * @param  list<string>  $fieldNames
     * @return list<FieldPatchOutcome>
     */
    public function planRemove(
        FieldTargetContext $context,
        array $fieldNames,
        bool $includeI18n = true,
        bool $includeMigration = false,
    ): array {
        $outcomes = [];

        $yaml = $this->yamlPatcher->remove($context, $fieldNames);
        if ($yaml !== null) {
            $outcomes[] = $yaml;
        }

        $outcomes[] = $this->screenPatcher->remove($context, $fieldNames);

        $dto = $this->dtoPatcher->remove($context, $fieldNames);
        if ($dto !== null) {
            $outcomes[] = $dto;
        }

        $request = $this->requestPatcher->remove($context, $fieldNames);
        if ($request !== null) {
            $outcomes[] = $request;
        }

        foreach ($this->modelPatcher->remove($context, $fieldNames, $includeMigration) as $item) {
            $outcomes[] = $item;
        }

        if ($includeI18n) {
            foreach ($this->langPatcher->remove($context, $fieldNames) as $item) {
                $outcomes[] = $item;
            }
        }

        return $outcomes;
    }
}
