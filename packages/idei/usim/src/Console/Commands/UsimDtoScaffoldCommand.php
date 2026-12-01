<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\BaseScaffoldCommand;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\CrudStubRenderer;
use Idei\Usim\Console\Commands\Support\Crud\Eloquent\EloquentModelInspector;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;

/**
 * Scaffolds an immutable, PHPStan Level 9-compliant USIM DTO class in the configured DTOs folder.
 *
 * Supports three modes:
 * 1. `--model=<Model>` (+ optional `--fields` partial overrides and `--except` exclusions)
 * 2. `--fields="..."` standalone specification
 * 3. No `--fields`/`--model`: generates a showcase DTO containing all supported USIM field types
 */
class UsimDtoScaffoldCommand extends BaseScaffoldCommand
{
    protected $signature = 'usim:dto
        {name? : The name of the DTO to scaffold (e.g. Catalog/Product or ProductDTO; inferred from --model if omitted)}
        {--model= : Eloquent Model class (e.g. Product, Catalog/Product, or App\\Models\\Product) to infer DTO fields from}
        {--fields= : Comma-separated DTO fields (or partial widget overrides when combined with --model)}
        {--except= : Comma-separated model columns/fields to exclude when using --model}
        {--package-stubs : Ignore published overrides in stubs/usim/ and use built-in package stubs}
        {--force : Overwrite existing file if it exists}';

    protected $description = 'Scaffold an immutable USIM DTO class in the standard DTOs folder.';

    public function __construct(
        UsimConfig $config,
        Filesystem $filesystem,
        protected FieldSpecificationParser $fieldParser = new FieldSpecificationParser,
        protected CrudStubRenderer $renderer = new CrudStubRenderer,
        protected EloquentModelInspector $modelInspector = new EloquentModelInspector,
    ) {
        parent::__construct($config, $filesystem);
    }

    public function handle(): int
    {
        $this->usePackageStubsOnly = (bool) $this->option('package-stubs');

        $rawModel = $this->option('model');
        $modelOption = is_string($rawModel) && trim($rawModel) !== '' ? trim($rawModel) : null;

        $rawName = $this->argument('name');
        $name = is_string($rawName) ? trim($rawName) : '';
        if ($name === '' && $modelOption !== null) {
            $name = $this->inferNameFromModel($modelOption);
        }

        if (trim(str_replace('\\', '/', $name), '/') === '') {
            $this->error('A valid DTO name is required (e.g. php artisan usim:dto Catalog/Product or --model=Product).');

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $rawFields = $this->option('fields');
        $rawExcept = $this->option('except');
        $exceptOption = is_string($rawExcept) && trim($rawExcept) !== '' ? trim($rawExcept) : null;

        $target = $this->resolveTarget(
            $name,
            $this->config->dtosNamespace,
            $this->config->dtosPath,
            forceSuffix: 'DTO',
        );

        try {
            if ($modelOption !== null) {
                $subNamespace = str_replace('/', '\\', $target['subPath']);
                $inspection = $this->modelInspector->inspect(
                    rawModel: $modelOption,
                    servicesSubNamespace: $subNamespace,
                    overrideFieldsSpec: is_string($rawFields) ? $rawFields : null,
                    exceptSpec: $exceptOption,
                );
                $fields = $inspection->fields;
            } elseif (is_string($rawFields)) {
                $fields = $this->fieldParser->parse($rawFields, defaultWhenNull: null);
            } else {
                $fields = $this->fieldParser->defaultShowcaseFields();
            }
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $replacements = $this->renderer->buildDtoReplacements(
            namespace: $target['fullNamespace'],
            dtoClass: $target['className'],
            fields: $fields,
        );

        $stubRelativePath = 'scaffolding/crud/dto.php.stub';
        if ($this->hasPublishedStubOverride($stubRelativePath)) {
            $this->line('  <fg=cyan>↺</> Using custom stub: '.$this->stubsPath($stubRelativePath));
        }

        $success = $this->generateFromStub(
            $stubRelativePath,
            $target['filePath'],
            $replacements,
            $force,
        );

        if (! $success) {
            return self::FAILURE;
        }

        $fqcn = $target['fullNamespace'].'\\'.$target['className'];
        $fieldSummary = implode(', ', array_map(
            static fn (CrudFieldDescriptor $field): string => "{$field->property}:{$field->widget}",
            $fields,
        ));

        $this->info("DTO '{$fqcn}' created: '{$target['filePath']}'");
        $this->line("Fields: {$fieldSummary}");

        if ($modelOption === null && ! is_string($rawFields)) {
            $this->line('Tip: generated with all USIM-supported field types. Replace Listable::class on relation attributes with your concrete Services.');
        }

        return self::SUCCESS;
    }

    private function inferNameFromModel(string $rawModel): string
    {
        $normalized = str_replace('\\', '/', ltrim(trim($rawModel), '\\'));
        if (str_starts_with($normalized, 'App/Models/')) {
            return substr($normalized, strlen('App/Models/'));
        }

        $parts = array_values(array_filter(explode('/', $normalized)));
        if (count($parts) > 1 && in_array($parts[0], ['App', 'Tests', 'Idei'], true)) {
            return (string) end($parts);
        }

        return implode('/', $parts);
    }
}
