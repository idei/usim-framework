<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

/**
 * Generates localized PHP translation files (`lang/{locale}/screens/...`)
 * synchronized with `i18n: auto` declarative Screen layouts.
 */
class ScreenLangFileRenderer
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
     * @param  list<string>  $slotNames
     */
    public function render(string $locale, string $humanName, string $type, array $slotNames, bool $refresh = false, bool $jobs = false): string
    {
        $isEs = str_starts_with(strtolower($locale), 'es');
        $preset = $this->presets->get($type);
        $hasToggleable = $this->slots->hasToggleableSlots($slotNames);

        $base = $preset->baseLangEntries($isEs, $humanName, $hasToggleable);
        $labels = $base['labels'];
        $actions = $base['actions'];
        $extraSections = [];

        foreach ($this->slots->resolveDefinitions($slotNames) as $slot) {
            $entries = $slot->langEntries($isEs, $humanName);
            $labels = [...$labels, ...($entries['labels'] ?? [])];
            $actions = [...$actions, ...($entries['actions'] ?? [])];
            $extraSections = [...$extraSections, ...($entries['sections'] ?? [])];
        }

        $messages = [
            'action_done' => $isEs ? 'Acción ejecutada correctamente.' : 'Action executed successfully.',
            'saved' => $isEs ? 'Cambios guardados correctamente.' : 'Changes saved successfully.',
        ];

        if ($refresh) {
            $actions['refresh'] = $isEs ? 'Actualizar' : 'Refresh';
            $messages['refreshed'] = $isEs ? 'Información actualizada.' : 'Data refreshed.';
        }

        if ($jobs) {
            $labels['job_status'] = $isEs ? 'Sin tareas activas' : 'Idle';
            $actions['run_job'] = $isEs ? 'Ejecutar tarea asíncrona' : 'Run async task';
            $extraSections['checkboxes'] = [
                ...($extraSections['checkboxes'] ?? []),
                'notify_job_email' => $isEs ? 'Notificarme por email al finalizar' : 'Notify me by email when finished',
            ];
            $messages['job_dispatched'] = $isEs ? 'Tarea en segundo plano encolada.' : 'Background task queued.';
        }

        $extraSections['messages'] = $messages;

        $payload = $this->assemblePayload($humanName, $preset->icon(), $labels, $actions, $extraSections);

        return "<?php\n\nreturn ".YamlLineHelper::exportPhpArray($payload).";\n";
    }

    /**
     * @param  array<string, string>  $labels
     * @param  array<string, string>  $actions
     * @param  array<string, array<string, string>>  $extraSections
     * @return array<string, mixed>
     */
    private function assemblePayload(
        string $humanName,
        string $icon,
        array $labels,
        array $actions,
        array $extraSections,
    ): array {
        $payload = [
            'title' => $humanName,
            'menu_title' => $humanName,
            'icon' => $icon,
            'labels' => $labels,
        ];

        if ($actions !== []) {
            $payload['actions'] = $actions;
        }

        foreach ($extraSections as $sectionKey => $sectionValues) {
            $payload[$sectionKey] = $sectionValues;
        }

        return $payload;
    }
}
