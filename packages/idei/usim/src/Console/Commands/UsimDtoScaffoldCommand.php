<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\BaseScaffoldCommand;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\CrudStubRenderer;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;

/**
 * Scaffolds an immutable, PHPStan Level 9-compliant USIM DTO class in the configured DTOs folder.
 *
 * Reuses the same `--fields` DSL parser and DTO stub renderer as `usim:crud`.
 * When `--fields` is omitted, generates a showcase DTO containing all supported USIM field types.
 */
class UsimDtoScaffoldCommand extends BaseScaffoldCommand
{
    protected $signature = 'usim:dto
        {name : The name of the DTO to scaffold (e.g. Catalog/Product or ProductDTO)}
        {--fields= : Comma-separated DTO fields (e.g. sku:string,name:string,price:float,active:bool,notes:text?)}
        {--package-stubs : Ignore published overrides in stubs/usim/ and use built-in package stubs}
        {--force : Overwrite existing file if it exists}';

    protected $description = 'Scaffold an immutable USIM DTO class in the standard DTOs folder.';

    public function __construct(
        UsimConfig $config,
        Filesystem $filesystem,
        protected FieldSpecificationParser $fieldParser = new FieldSpecificationParser,
        protected CrudStubRenderer $renderer = new CrudStubRenderer,
    ) {
        parent::__construct($config, $filesystem);
    }

    public function handle(): int
    {
        $this->usePackageStubsOnly = (bool) $this->option('package-stubs');

        $rawName = $this->argument('name');
        $name = is_string($rawName) ? trim($rawName) : '';
        if (trim(str_replace('\\', '/', $name), '/') === '') {
            $this->error('A valid DTO name is required (e.g. php artisan usim:dto Catalog/Product).');

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $rawFields = $this->option('fields');

        try {
            $fields = is_string($rawFields)
                ? $this->fieldParser->parse($rawFields, defaultWhenNull: null)
                : $this->fieldParser->defaultShowcaseFields();
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $target = $this->resolveTarget(
            $name,
            $this->config->dtosNamespace,
            $this->config->dtosPath,
            forceSuffix: 'DTO',
        );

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

        if (! is_string($rawFields)) {
            $this->line('Tip: generated with all USIM-supported field types. Replace Listable::class on relation attributes with your concrete Services.');
        }

        return self::SUCCESS;
    }
}
