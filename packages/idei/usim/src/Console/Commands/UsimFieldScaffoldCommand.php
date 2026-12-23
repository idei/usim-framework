<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\BaseScaffoldCommand;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Console\Commands\Support\Fields\FieldEvolutionPlanner;
use Idei\Usim\Console\Commands\Support\Fields\FieldInsertionPosition;
use Idei\Usim\Console\Commands\Support\Fields\FieldOperation;
use Idei\Usim\Console\Commands\Support\Fields\FieldPatchOutcome;
use Idei\Usim\Console\Commands\Support\Fields\FieldsHistoryManager;
use Idei\Usim\Console\Commands\Support\Fields\FieldTargetContext;
use Idei\Usim\Console\Commands\Support\Fields\FieldTargetContextResolver;
use Idei\Usim\Console\Commands\Support\ScaffoldFileRecorder;
use Idei\Usim\Console\Commands\Support\ScaffoldHelpBuilder;
use Idei\Usim\Console\Commands\Support\ScaffoldUndoRunner;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;

/**
 * Day-2 field evolution command: list, add, or remove synchronized fields across a USIM Screen,
 * `.layout.yaml`, DTO, UIRequest, Repository, Model, Migrations, and EN/ES language dictionaries.
 */
class UsimFieldScaffoldCommand extends BaseScaffoldCommand
{
    protected $signature = 'usim:field
        {operation? : Operation to perform: list, add, remove}
        {target? : Screen path relative to App\\UI\\Screens (e.g. Catalog/ProductManager)}
        {fields? : Field definitions for add ("barcode:string?,weight:float?") or comma-separated names for remove}
        {--after= : Insert new field(s) immediately after the given existing field or component name}
        {--before= : Insert new field(s) immediately before the given existing field or component name}
        {--migration : Generate an additive (or drop) Laravel migration when a Model table is resolved}
        {--no-i18n : Skip updating lang/<locale>/screens and lang/<locale>/requests dictionaries}
        {--dry-run : Preview planned file changes without writing to disk}
        {--undo : Revert the most recent usim:field invocation (LIFO)}
        {--force : Force undo even when generated/patched files were edited afterwards}
        {--discover : Run php artisan usim:discover after applying changes}';

    protected $description = 'List, add, or remove fields across an existing USIM Screen/CRUD stack (YAML, PHP, DTO, UIRequest, Model, Migration & i18n)';

    public function __construct(
        UsimConfig $config,
        Filesystem $filesystem,
        private readonly FieldSpecificationParser $parser,
        private readonly FieldsHistoryManager $history,
        private readonly ScaffoldUndoRunner $undoRunner,
    ) {
        parent::__construct($config, $filesystem);

        $this->setHelp(ScaffoldHelpBuilder::forField());
    }

    public function handle(): int
    {
        if ((bool) $this->option('undo')) {
            return $this->undoRunner->execute(
                command: $this,
                history: $this->history,
                commandName: 'usim:field',
                dryRun: (bool) $this->option('dry-run'),
                force: (bool) $this->option('force'),
            );
        }

        $rawOp = $this->argument('operation');
        $operation = FieldOperation::tryFromInput(is_string($rawOp) ? $rawOp : null);
        if ($operation === null) {
            $this->error('Invalid or missing operation. Expected one of: list, add, remove (or pass --undo).');

            return self::FAILURE;
        }

        $rawTarget = $this->argument('target');
        if (! is_string($rawTarget) || trim($rawTarget) === '') {
            $this->error('Missing Screen target (e.g. Catalog/ProductManager).');

            return self::FAILURE;
        }

        $resolver = new FieldTargetContextResolver($this->filesystem, $this->config);

        try {
            $context = $resolver->resolve($rawTarget, $this->resolveActiveLocales());
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($operation === FieldOperation::LIST) {
            return $this->renderFieldList($resolver, $context);
        }

        $rawFields = $this->argument('fields');
        if (! is_string($rawFields) || trim($rawFields) === '') {
            $this->error("Missing fields argument for [usim:field {$operation->value}].");

            return self::FAILURE;
        }

        try {
            $position = FieldInsertionPosition::fromOptions(
                is_string($this->option('after')) ? $this->option('after') : null,
                is_string($this->option('before')) ? $this->option('before') : null,
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $planner = new FieldEvolutionPlanner($this->filesystem, $this->parser);
        $includeI18n = ! (bool) $this->option('no-i18n');
        $includeMigration = (bool) $this->option('migration');

        if ($operation === FieldOperation::ADD) {
            try {
                $descriptors = $this->parser->parse($rawFields, defaultWhenNull: null);
            } catch (InvalidArgumentException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            $outcomes = $planner->planAdd($context, $descriptors, $position, $includeI18n, $includeMigration);
        } else {
            $fieldNames = array_values(array_filter(array_map('trim', explode(',', $rawFields)), static fn (string $v): bool => $v !== ''));
            if ($fieldNames === []) {
                $this->error('Provide at least one field name to remove.');

                return self::FAILURE;
            }
            $outcomes = $planner->planRemove($context, $fieldNames, $includeI18n, $includeMigration);
        }

        $dryRun = (bool) $this->option('dry-run');

        return $this->applyOutcomes($context, $operation, $outcomes, $dryRun);
    }

    private function renderFieldList(FieldTargetContextResolver $resolver, FieldTargetContext $context): int
    {
        $this->info("Target: {$context->screenClass}");
        $this->line('  Screen:     '.$context->screenPath);
        $this->line('  Layout:     '.($context->layoutYamlPath ?? '<none>'));
        $this->line('  DTO:        '.($context->dtoClass ?? '<none>'));
        $this->line('  UIRequest:  '.($context->requestClass ?? '<none>'));
        $this->line('  Repository: '.($context->repositoryClass ?? '<none>'));
        $this->line('  Model:      '.($context->modelClass ?? '<none>'));
        $this->newLine();

        $fields = $resolver->inspectCurrentFields($context);
        if ($fields === []) {
            $this->comment('No editable fields detected.');

            return self::SUCCESS;
        }

        $rows = array_map(
            static fn (array $row): array => [
                $row['field'],
                $row['component'],
                $row['phpType'],
                implode(', ', $row['sources']),
            ],
            $fields,
        );

        $this->table(['Field', 'Component', 'Type', 'Detected in'], $rows);

        return self::SUCCESS;
    }

    /**
     * @param  list<FieldPatchOutcome>  $outcomes
     */
    private function applyOutcomes(
        FieldTargetContext $context,
        FieldOperation $operation,
        array $outcomes,
        bool $dryRun,
    ): int {
        $recorder = new ScaffoldFileRecorder($this->history, $this->filesystem);
        $writes = 0;

        foreach ($outcomes as $outcome) {
            $prefix = match ($outcome->status) {
                'patched' => $dryRun ? '[DRY-RUN PATCH]' : '[PATCHED]',
                'created' => $dryRun ? '[DRY-RUN CREATE]' : '[CREATED]',
                'manual_required' => '[MANUAL]',
                default => '[SKIPPED]',
            };

            $this->line("  {$prefix} {$outcome->label}: {$outcome->summary} ({$outcome->path})");

            if ($outcome->manualSnippet !== null) {
                $this->comment("    Suggested snippet:\n".$outcome->manualSnippet);
            }

            if (! $dryRun && $outcome->hasWrite() && $outcome->newContent !== null) {
                $snapshot = $recorder->snapshot($outcome->path);
                $this->filesystem->ensureDirectoryExists(dirname($outcome->path));
                $this->filesystem->put($outcome->path, $outcome->newContent);
                $recorder->recordWritten($outcome->label, $outcome->path, $snapshot);
                $writes++;
            }
        }

        if ($dryRun) {
            $this->info('Dry-run complete. Zero files were modified.');

            return self::SUCCESS;
        }

        $discovered = false;
        if ((bool) $this->option('discover') && $writes > 0) {
            $this->call('usim:discover');
            $discovered = true;
        }

        if ($writes > 0) {
            $recorder->commit("{$operation->value}:{$context->screenName}", $discovered);
            $this->info("Completed usim:field {$operation->value} ({$writes} file(s) updated). Run `php artisan usim:field --undo` to revert.");
        } else {
            $this->comment('No files required changes.');
        }

        return self::SUCCESS;
    }
}
