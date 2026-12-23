<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Idei\Usim\Persistence\Support\PhpArrayFileExporter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Adds or removes field translation entries across all active screen and UIRequest
 * PHP language dictionaries using `PhpArrayFileExporter` (never corrupting existing keys).
 */
final class LangFieldPatcher
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly CrudWidgetRegistry $widgets,
    ) {}

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     * @return list<FieldPatchOutcome>
     */
    public function add(FieldTargetContext $context, array $fields): array
    {
        $outcomes = [];

        foreach ($context->screenLangPaths as $locale => $path) {
            $existed = $this->filesystem->exists($path);
            $data = $existed ? PhpArrayFileExporter::load($path) : [];
            $changed = false;
            $addedKeys = [];

            foreach ($fields as $field) {
                $widget = $this->widgets->get($field->widget);
                $entry = $widget->buildLangEntry($field);
                $group = $entry['group'];
                if ($group === 'none') {
                    continue;
                }

                $section = is_array($data[$group] ?? null) ? $data[$group] : [];
                $key = $field->snakeName;

                if (! array_key_exists($key, $section)) {
                    $section[$key] = $this->buildStructuredLangEntry($field, $locale, $group);
                    $data[$group] = $section;
                    $changed = true;
                    $addedKeys[] = "{$group}.{$key}";
                }
            }

            if (! $changed) {
                $outcomes[] = new FieldPatchOutcome(
                    label: "Lang ({$locale})",
                    path: $path,
                    status: 'skipped',
                    summary: 'Translation keys already exist.',
                );
                continue;
            }

            $outcomes[] = new FieldPatchOutcome(
                label: "Lang ({$locale})",
                path: $path,
                status: $existed ? 'patched' : 'created',
                summary: 'Added '.implode(', ', $addedKeys),
                newContent: $this->exportArrayToPhp($data),
            );
        }

        foreach ($context->requestLangPaths as $locale => $path) {
            $data = PhpArrayFileExporter::load($path);
            $attributes = is_array($data['attributes'] ?? null) ? $data['attributes'] : [];
            $changed = false;
            $addedKeys = [];

            foreach ($fields as $field) {
                if (! array_key_exists($field->property, $attributes)) {
                    $attributes[$field->property] = $field->humanLabel();
                    $changed = true;
                    $addedKeys[] = $field->property;
                }
            }

            if ($changed) {
                $data['attributes'] = $attributes;
                $outcomes[] = new FieldPatchOutcome(
                    label: "Request Lang ({$locale})",
                    path: $path,
                    status: 'patched',
                    summary: 'Added attributes: '.implode(', ', $addedKeys),
                    newContent: $this->exportArrayToPhp($data),
                );
            }
        }

        return $outcomes;
    }

    /**
     * @param  list<string>  $fieldNames
     * @return list<FieldPatchOutcome>
     */
    public function remove(FieldTargetContext $context, array $fieldNames): array
    {
        $outcomes = [];
        $snakeNames = array_values(array_unique(array_map(
            static fn (string $n): string => Str::snake(FieldInsertionPosition::stripComponentPrefix($n)),
            $fieldNames,
        )));
        $camelNames = array_values(array_unique(array_map(
            static fn (string $n): string => Str::camel(FieldInsertionPosition::stripComponentPrefix($n)),
            $fieldNames,
        )));

        foreach ($context->screenLangPaths as $locale => $path) {
            if (! $this->filesystem->exists($path)) {
                continue;
            }
            $data = PhpArrayFileExporter::load($path);
            $removed = [];

            foreach (['fields', 'lists', 'labels'] as $group) {
                $section = $data[$group] ?? null;
                if (! is_array($section)) {
                    continue;
                }
                foreach ($snakeNames as $snake) {
                    if (array_key_exists($snake, $section)) {
                        unset($section[$snake]);
                        $removed[] = "{$group}.{$snake}";
                    }
                }
                $data[$group] = $section;
            }

            if ($removed === []) {
                $outcomes[] = new FieldPatchOutcome(
                    label: "Lang ({$locale})",
                    path: $path,
                    status: 'skipped',
                    summary: 'No matching translation keys found.',
                );
                continue;
            }

            $outcomes[] = new FieldPatchOutcome(
                label: "Lang ({$locale})",
                path: $path,
                status: 'patched',
                summary: 'Removed '.implode(', ', $removed),
                newContent: $this->exportArrayToPhp($data),
            );
        }

        foreach ($context->requestLangPaths as $locale => $path) {
            $data = PhpArrayFileExporter::load($path);
            if (! is_array($data['attributes'] ?? null)) {
                continue;
            }
            $removed = [];
            foreach (array_unique(array_merge($camelNames, $snakeNames)) as $key) {
                if (array_key_exists($key, $data['attributes'])) {
                    unset($data['attributes'][$key]);
                    $removed[] = $key;
                }
            }
            if ($removed !== []) {
                $outcomes[] = new FieldPatchOutcome(
                    label: "Request Lang ({$locale})",
                    path: $path,
                    status: 'patched',
                    summary: 'Removed attributes: '.implode(', ', $removed),
                    newContent: $this->exportArrayToPhp($data),
                );
            }
        }

        return $outcomes;
    }

    /**
     * @return array<string, string>|string
     */
    private function buildStructuredLangEntry(CrudFieldDescriptor $field, string $locale, string $group): array|string
    {
        $label = $field->humanLabel();
        if ($group === 'labels') {
            return $label;
        }

        $isSpanish = strtolower($locale) === 'es';

        if ($group === 'lists') {
            return [
                'search_placeholder' => $isSpanish ? "Buscar {$label}..." : "Search {$label}...",
                'empty_message' => $isSpanish ? "No hay opciones de {$label}" : "No {$label} available",
                'no_results_message' => $isSpanish ? 'Sin coincidencias' : 'No matches found',
            ];
        }

        if ($field->widget === 'checkbox' || $field->widget === 'image') {
            return ['label' => $label];
        }

        return [
            'label' => $label,
            'placeholder' => $isSpanish ? "Ingresa {$label}" : "Enter {$label}",
        ];
    }

    /**
     * @param  array<mixed, mixed>  $data
     */
    private function exportArrayToPhp(array $data): string
    {
        $temp = sys_get_temp_dir().'/usim_lang_export_'.uniqid().'.php';
        PhpArrayFileExporter::write($temp, $data);
        $content = $this->filesystem->get($temp);
        $this->filesystem->delete($temp);

        return $content;
    }
}
