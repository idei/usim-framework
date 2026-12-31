<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\BaseScaffoldCommand;
use Idei\Usim\Console\Commands\Support\EnumScaffoldRenderer;
use InvalidArgumentException;

/**
 * Scaffolds a PHP BackedEnum with `label(): string` and `options(): array`
 * ready for USIM `Select` components and `usim:crud` `enum(...)` fields.
 */
class UsimEnumScaffoldCommand extends BaseScaffoldCommand
{
    protected $signature = 'usim:enum
        {name : The name of the Enum to scaffold (e.g. ArticleStatus or Catalog/OrderStatus)}
        {--type=string : Backing scalar type: string or int}
        {--cases= : Comma-separated cases (e.g. "DRAFT=draft:Borrador,PUBLISHED=published:Publicado")}
        {--package-stubs : Ignore published overrides in stubs/usim/ and use built-in package stubs}
        {--force : Overwrite existing file if it exists}';

    protected $description = 'Scaffold a selection-ready PHP BackedEnum (with label() and options()) in the standard Enums folder.';

    public function handle(): int
    {
        $this->usePackageStubsOnly = (bool) $this->option('package-stubs');

        $rawName = $this->argument('name');
        $name = is_string($rawName) ? trim($rawName) : '';
        if (trim(str_replace('\\', '/', $name), '/') === '') {
            $this->error('A valid Enum name is required (e.g. php artisan usim:enum ArticleStatus).');

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');

        try {
            $backingType = EnumScaffoldRenderer::normalizeBackingType($this->option('type'));
            $cases = EnumScaffoldRenderer::parseCases($this->option('cases'), $backingType);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $target = $this->resolveTarget(
            $name,
            $this->config->enumsNamespace,
            $this->config->enumsPath,
        );

        $replacements = EnumScaffoldRenderer::buildStubReplacements(
            namespace: $target['fullNamespace'],
            enumName: $target['className'],
            backingType: $backingType,
            cases: $cases,
        );

        $stubRelativePath = 'scaffolding/enum.php.stub';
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
        $caseSummary = implode(', ', array_map(
            static fn (array $c): string => "{$c['name']}={$c['value']}",
            $cases,
        ));

        $this->info("Enum '{$fqcn}' created: '{$target['filePath']}'");
        $this->line("Cases ({$backingType}): {$caseSummary}");
        $this->line("Use in Select: ->options({$target['className']}::options()) or CRUD field: status:enum({$target['className']})");

        return self::SUCCESS;
    }
}
