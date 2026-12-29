<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Patches Eloquent Repository (`toDto` / `toAttributes`), Eloquent Model (`$fillable` / `$casts`),
 * and optionally generates additive/drop Laravel migrations when `--migration` is requested.
 */
final class ModelAndMigrationFieldPatcher
{
    public function __construct(
        private readonly Filesystem $filesystem,
    ) {}

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     * @return list<FieldPatchOutcome>
     */
    public function add(
        FieldTargetContext $context,
        array $fields,
        FieldInsertionPosition $position,
        bool $generateMigration,
    ): array {
        $outcomes = [];

        $repoOutcome = $this->patchRepositoryAdd($context, $fields);
        if ($repoOutcome !== null) {
            $outcomes[] = $repoOutcome;
        }

        $modelOutcome = $this->patchModelAdd($context, $fields);
        if ($modelOutcome !== null) {
            $outcomes[] = $modelOutcome;
        }

        if ($generateMigration && $context->modelTable !== null) {
            $outcomes[] = $this->buildAddMigration($context->modelTable, $fields, $position);
        }

        return $outcomes;
    }

    /**
     * @param  list<string>  $fieldNames
     * @return list<FieldPatchOutcome>
     */
    public function remove(
        FieldTargetContext $context,
        array $fieldNames,
        bool $generateMigration,
    ): array {
        $outcomes = [];
        $snakeCols = array_values(array_unique(array_map(
            static fn (string $n): string => Str::snake(FieldInsertionPosition::stripComponentPrefix($n)),
            $fieldNames,
        )));

        $repoOutcome = $this->patchRepositoryRemove($context, $fieldNames);
        if ($repoOutcome !== null) {
            $outcomes[] = $repoOutcome;
        }

        $modelOutcome = $this->patchModelRemove($context, $snakeCols);
        if ($modelOutcome !== null) {
            $outcomes[] = $modelOutcome;
        }

        if ($generateMigration && $context->modelTable !== null && $snakeCols !== []) {
            $outcomes[] = $this->buildDropMigration($context->modelTable, $snakeCols);
        }

        return $outcomes;
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function patchRepositoryAdd(FieldTargetContext $context, array $fields): ?FieldPatchOutcome
    {
        if ($context->repositoryPath === null || ! $this->filesystem->exists($context->repositoryPath)) {
            return null;
        }

        $source = $this->filesystem->get($context->repositoryPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";

        $toAdd = array_values(array_filter(
            $fields,
            static fn (CrudFieldDescriptor $f): bool => ! $f->isRelation()
                && preg_match('/[\'"]'.preg_quote($f->snakeName, '/').'[\'"]\s*=>/', $source) !== 1,
        ));

        if ($toAdd === []) {
            return new FieldPatchOutcome(
                label: 'Repository',
                path: $context->repositoryPath,
                status: 'skipped',
                summary: 'Repository already maps all target fields.',
            );
        }

        $toDtoLines = array_map(fn (CrudFieldDescriptor $f): string => $this->renderRepoToDtoLine($f), $toAdd);
        $toAttrLines = array_map(fn (CrudFieldDescriptor $f): string => $this->renderRepoToAttrLine($f), $toAdd);

        $patched = $this->insertBeforeLinePattern($source, 'function toDto(', '/^\s*\);\s*$/', $toDtoLines, $newline, ',');
        $patched = $this->insertBeforeLinePattern($patched, 'function toAttributes(', '/^\s*\];\s*$/', $toAttrLines, $newline, ',');

        if ($patched === $source) {
            return new FieldPatchOutcome(
                label: 'Repository',
                path: $context->repositoryPath,
                status: 'manual_required',
                summary: 'Custom Repository structure detected; add mapping manually.',
                manualSnippet: implode($newline, $toAttrLines),
            );
        }

        return new FieldPatchOutcome(
            label: 'Repository',
            path: $context->repositoryPath,
            status: 'patched',
            summary: 'Mapped '.implode(', ', array_map(static fn (CrudFieldDescriptor $f): string => $f->snakeName, $toAdd)),
            newContent: $patched,
        );
    }

    /**
     * @param  list<string>  $fieldNames
     */
    private function patchRepositoryRemove(FieldTargetContext $context, array $fieldNames): ?FieldPatchOutcome
    {
        if ($context->repositoryPath === null || ! $this->filesystem->exists($context->repositoryPath)) {
            return null;
        }

        $source = $this->filesystem->get($context->repositoryPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $lines = explode($newline, $source);
        $removed = [];
        $filtered = [];

        foreach ($lines as $line) {
            $drop = false;
            foreach ($fieldNames as $rawName) {
                $stripped = FieldInsertionPosition::stripComponentPrefix($rawName);
                $camel = Str::camel($stripped);
                $snake = Str::snake($stripped);
                if (preg_match('/^\s*'.preg_quote($camel, '/').'\s*:/', $line) === 1
                    || preg_match('/^\s*[\'"]'.preg_quote($snake, '/').'[\'"]\s*=>\s*\$dto->'.preg_quote($camel, '/').'\b/', $line) === 1
                ) {
                    $drop = true;
                    $removed[$snake] = true;
                    break;
                }
            }
            if (! $drop) {
                $filtered[] = $line;
            }
        }

        if ($removed === []) {
            return new FieldPatchOutcome(
                label: 'Repository',
                path: $context->repositoryPath,
                status: 'skipped',
                summary: 'No matching field mapping found in Repository.',
            );
        }

        return new FieldPatchOutcome(
            label: 'Repository',
            path: $context->repositoryPath,
            status: 'patched',
            summary: 'Removed '.implode(', ', array_keys($removed)),
            newContent: implode($newline, $filtered),
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function patchModelAdd(FieldTargetContext $context, array $fields): ?FieldPatchOutcome
    {
        if ($context->modelPath === null || ! $this->filesystem->exists($context->modelPath)) {
            return null;
        }

        $source = $this->filesystem->get($context->modelPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";

        $fillableToAdd = [];
        $castsToAdd = [];
        foreach ($fields as $field) {
            if ($field->isRelation()) {
                continue;
            }
            if (preg_match('/[\'"]'.preg_quote($field->snakeName, '/').'[\'"]/', $source) !== 1) {
                $fillableToAdd[] = "        '{$field->snakeName}',";
            }
            $castExpr = $this->resolveModelCast($field);
            if ($castExpr !== null && preg_match('/[\'"]'.preg_quote($field->snakeName, '/').'[\'"]\s*=>/', $source) !== 1) {
                $castsToAdd[] = "        '{$field->snakeName}' => {$castExpr},";
            }
        }

        if ($fillableToAdd === [] && $castsToAdd === []) {
            return new FieldPatchOutcome(
                label: 'Eloquent Model',
                path: $context->modelPath,
                status: 'skipped',
                summary: 'Model already declares target fillable/cast entries.',
            );
        }

        $patched = $source;
        if ($fillableToAdd !== []) {
            $patched = $this->insertBeforeLinePattern($patched, '$fillable', '/^\s*\];\s*$/', $fillableToAdd, $newline, ',');
        }
        if ($castsToAdd !== []) {
            if (str_contains($patched, 'function casts()')) {
                $patched = $this->insertBeforeLinePattern($patched, 'function casts()', '/^\s*\];\s*$/', $castsToAdd, $newline, ',');
            } elseif (str_contains($patched, '$casts')) {
                $patched = $this->insertBeforeLinePattern($patched, '$casts', '/^\s*\];\s*$/', $castsToAdd, $newline, ',');
            }
        }

        if ($patched === $source) {
            return new FieldPatchOutcome(
                label: 'Eloquent Model',
                path: $context->modelPath,
                status: 'manual_required',
                summary: 'Add new column(s) to Model $fillable / casts manually.',
                manualSnippet: implode($newline, array_merge($fillableToAdd, $castsToAdd)),
            );
        }

        return new FieldPatchOutcome(
            label: 'Eloquent Model',
            path: $context->modelPath,
            status: 'patched',
            summary: 'Updated $fillable / casts',
            newContent: $patched,
        );
    }

    /**
     * @param  list<string>  $snakeCols
     */
    private function patchModelRemove(FieldTargetContext $context, array $snakeCols): ?FieldPatchOutcome
    {
        if ($context->modelPath === null || ! $this->filesystem->exists($context->modelPath)) {
            return null;
        }

        $source = $this->filesystem->get($context->modelPath);
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $lines = explode($newline, $source);
        $removed = [];
        $filtered = [];

        foreach ($lines as $line) {
            $drop = false;
            foreach ($snakeCols as $col) {
                if (preg_match('/^\s*[\'"]'.preg_quote($col, '/').'[\'"]\s*(,|=>)/', $line) === 1) {
                    $drop = true;
                    $removed[$col] = true;
                    break;
                }
            }
            if (! $drop) {
                $filtered[] = $line;
            }
        }

        if ($removed === []) {
            return new FieldPatchOutcome(
                label: 'Eloquent Model',
                path: $context->modelPath,
                status: 'skipped',
                summary: 'No matching column found in Model.',
            );
        }

        return new FieldPatchOutcome(
            label: 'Eloquent Model',
            path: $context->modelPath,
            status: 'patched',
            summary: 'Removed '.implode(', ', array_keys($removed)),
            newContent: implode($newline, $filtered),
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildAddMigration(
        string $table,
        array $fields,
        FieldInsertionPosition $position,
    ): FieldPatchOutcome {
        $cols = array_values(array_filter($fields, static fn (CrudFieldDescriptor $f): bool => ! $f->isRelation()));
        $slug = implode('_and_', array_slice(array_map(static fn (CrudFieldDescriptor $f): string => $f->snakeName, $cols), 0, 3));
        $timestamp = date('Y_m_d_His');
        $path = database_path("migrations/{$timestamp}_add_{$slug}_to_{$table}_table.php");

        $afterCol = $position->after !== null
            ? Str::snake(FieldInsertionPosition::stripComponentPrefix($position->after))
            : null;

        $upLines = [];
        $downLines = [];
        foreach ($cols as $field) {
            $colExpr = $this->schemaColumnExpression($field, $afterCol);
            $upLines[] = "            if (! Schema::hasColumn('{$table}', '{$field->snakeName}')) {";
            $upLines[] = "                {$colExpr};";
            $upLines[] = '            }';
            $downLines[] = "            if (Schema::hasColumn('{$table}', '{$field->snakeName}')) {";
            $downLines[] = "                \$table->dropColumn('{$field->snakeName}');";
            $downLines[] = '            }';
            if ($afterCol !== null) {
                $afterCol = $field->snakeName;
            }
        }

        $upBody = implode("\n", $upLines);
        $downBody = implode("\n", $downLines);

        $content = <<<PHP
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('{$table}', function (Blueprint \$table): void {
{$upBody}
        });
    }

    public function down(): void
    {
        Schema::table('{$table}', function (Blueprint \$table): void {
{$downBody}
        });
    }
};
PHP;

        return new FieldPatchOutcome(
            label: 'Migration (add)',
            path: $path,
            status: 'created',
            summary: "Add column(s) to {$table}",
            newContent: $content."\n",
        );
    }

    /**
     * @param  list<string>  $snakeCols
     */
    private function buildDropMigration(string $table, array $snakeCols): FieldPatchOutcome
    {
        $slug = implode('_and_', array_slice($snakeCols, 0, 3));
        $timestamp = date('Y_m_d_His');
        $path = database_path("migrations/{$timestamp}_drop_{$slug}_from_{$table}_table.php");

        $upLines = [];
        foreach ($snakeCols as $col) {
            $upLines[] = "            if (Schema::hasColumn('{$table}', '{$col}')) {";
            $upLines[] = "                \$table->dropColumn('{$col}');";
            $upLines[] = '            }';
        }
        $upBody = implode("\n", $upLines);

        $content = <<<PHP
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('{$table}', function (Blueprint \$table): void {
{$upBody}
        });
    }

    public function down(): void
    {
        // Restore dropped column definitions manually if rolling back.
    }
};
PHP;

        return new FieldPatchOutcome(
            label: 'Migration (drop)',
            path: $path,
            status: 'created',
            summary: "Drop column(s) from {$table}",
            newContent: $content."\n",
        );
    }

    public function schemaColumnExpression(CrudFieldDescriptor $field, ?string $afterColumn = null): string
    {
        $col = $field->snakeName;
        $stringDef = $field->maxLength !== null
            ? "\$table->string('{$col}', {$field->maxLength})"
            : "\$table->string('{$col}')";

        $base = match (true) {
            $field->widget === 'richtext' => "\$table->longText('{$col}')",
            $field->widget === 'textarea' => "\$table->text('{$col}')",
            $field->widget === 'date' => "\$table->date('{$col}')",
            $field->widget === 'datetime' => "\$table->dateTime('{$col}')",
            $field->widget === 'time' => "\$table->time('{$col}')",
            $field->phpType === 'bool' => "\$table->boolean('{$col}')->default(false)",
            $field->phpType === 'int' => "\$table->integer('{$col}')",
            $field->phpType === 'float' => "\$table->decimal('{$col}', 12, 2)",
            $field->phpType === 'array' => "\$table->json('{$col}')",
            default => $stringDef,
        };

        if ($field->nullable) {
            $base .= '->nullable()';
        } elseif (! $field->unique && $field->phpType === 'string' && ! in_array($field->widget, ['textarea', 'richtext', 'date', 'datetime', 'time'], true)) {
            $base .= "->default('')";
        } elseif (! $field->unique && $field->phpType === 'int') {
            $base .= '->default(0)';
        } elseif (! $field->unique && $field->phpType === 'float') {
            $base .= '->default(0)';
        }

        if ($field->unique) {
            $base .= '->unique()';
        } elseif ($field->index) {
            $base .= '->index()';
        }

        if ($afterColumn !== null && $afterColumn !== '') {
            $base .= "->after('{$afterColumn}')";
        }

        return $base;
    }

    private function renderRepoToDtoLine(CrudFieldDescriptor $field): string
    {
        $p = $field->property;
        $col = $field->snakeName;

        if ($field->isEnum() && $field->enumFqcn !== null) {
            $fqcn = '\\'.ltrim($field->enumFqcn, '\\');
            if ($field->nullable) {
                return "            {$p}: \$model->{$col} instanceof {$fqcn} ? \$model->{$col} : (is_string(\$model->{$col}) || is_int(\$model->{$col}) ? {$fqcn}::tryFrom(\$model->{$col}) : null),";
            }

            return "            {$p}: \$model->{$col} instanceof {$fqcn} ? \$model->{$col} : {$fqcn}::from((string) \$model->{$col}),";
        }

        return match ($field->phpType) {
            'int' => $field->nullable
                ? "            {$p}: \$model->{$col} !== null ? (int) \$model->{$col} : null,"
                : "            {$p}: (int) (\$model->{$col} ?? 0),",
            'float' => $field->nullable
                ? "            {$p}: \$model->{$col} !== null ? (float) \$model->{$col} : null,"
                : "            {$p}: (float) (\$model->{$col} ?? 0.0),",
            'bool' => "            {$p}: (bool) (\$model->{$col} ?? false),",
            'array' => "            {$p}: is_array(\$model->{$col}) ? array_values(\$model->{$col}) : [],",
            default => $field->nullable
                ? "            {$p}: is_scalar(\$model->{$col}) && (string) \$model->{$col} !== '' ? (string) \$model->{$col} : null,"
                : "            {$p}: is_scalar(\$model->{$col}) ? (string) \$model->{$col} : '',",
        };
    }

    private function renderRepoToAttrLine(CrudFieldDescriptor $field): string
    {
        $valueExpr = $field->isEnum()
            ? ($field->nullable ? "\$dto->{$field->property}?->value" : "\$dto->{$field->property}->value")
            : "\$dto->{$field->property}";

        return "            '{$field->snakeName}' => {$valueExpr},";
    }

    private function resolveModelCast(CrudFieldDescriptor $field): ?string
    {
        if ($field->isEnum() && $field->enumFqcn !== null) {
            return '\\'.ltrim($field->enumFqcn, '\\').'::class';
        }

        return match (true) {
            $field->phpType === 'bool' => "'boolean'",
            $field->phpType === 'int' => "'integer'",
            $field->phpType === 'float' => "'float'",
            $field->phpType === 'array' => "'array'",
            $field->widget === 'date' => "'date'",
            $field->widget === 'datetime' => "'datetime'",
            default => null,
        };
    }

    /**
     * @param  list<string>  $entries
     * @param  non-empty-string  $newline
     */
    private function insertBeforeLinePattern(
        string $source,
        string $sectionNeedle,
        string $closeRegex,
        array $entries,
        string $newline,
        string $comma,
    ): string {
        $lines = explode($newline, $source);
        $found = false;
        $insertAt = null;

        foreach ($lines as $idx => $line) {
            if (str_contains($line, $sectionNeedle)) {
                $found = true;
                continue;
            }
            if ($found && preg_match($closeRegex, $line) === 1) {
                $insertAt = $idx;
                break;
            }
        }

        if ($insertAt === null) {
            return $source;
        }

        if ($insertAt > 0) {
            $prev = rtrim($lines[$insertAt - 1]);
            if ($prev !== '' && ! str_ends_with($prev, $comma) && ! str_ends_with($prev, '[') && ! str_ends_with($prev, '(')) {
                $lines[$insertAt - 1] = $prev.$comma;
            }
        }

        array_splice($lines, $insertAt, 0, $entries);

        return implode($newline, $lines);
    }
}
