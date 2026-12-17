<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

use Illuminate\Console\Command;

/**
 * Guided interactive CLI wizard for `php artisan usim:screen`.
 */
class ScreenInteractiveWizard
{
    public function prompt(Command $command, ScreenScaffoldOptions $options): ScreenScaffoldOptions
    {
        $name = $this->askName($command, $options->name);
        if ($name === '') {
            return $options;
        }

        $layoutOption = $this->askLayout($command, $options->layoutOption);
        $type = $this->askPresetType($command, $options->type, $layoutOption);
        $slotsOption = $this->askSlots($command, $options->slotsOption, $layoutOption, $type);
        $visibility = $this->askVisibility($command, $layoutOption);
        [$yaml, $imperative] = $this->askFormat($command, $options->yaml, $options->imperative);

        $i18n = $options->i18n || $command->confirm('Generate i18n language files (en/es)?', true);
        $withTest = $options->withTest || $command->confirm('Generate a Pest feature test?', true);
        $runDiscover = $options->runDiscover || $command->confirm('Run php artisan usim:discover now?', false);

        return new ScreenScaffoldOptions(
            name: $name,
            type: $type,
            layoutOption: $layoutOption,
            slotsOption: $slotsOption,
            visibility: $visibility,
            yaml: $yaml,
            imperative: $imperative,
            force: $options->force,
            i18n: $i18n,
            withRequest: $options->withRequest,
            withTest: $withTest,
            runDiscover: $runDiscover,
            packageStubs: $options->packageStubs,
            refresh: $options->refresh,
            pollOption: $options->pollOption,
            onFocus: $options->onFocus,
            topicsOption: $options->topicsOption,
        );
    }

    private function askName(Command $command, string $current): string
    {
        if ($current !== '') {
            return $current;
        }

        $asked = $command->ask('Screen name (e.g. Orders/OrderExplorer)');

        return is_string($asked) ? trim($asked) : '';
    }

    private function askLayout(Command $command, ?string $current): string
    {
        if ($current !== null) {
            return $current;
        }

        $chosen = $command->choice(
            'Which page layout should wrap this screen?',
            ['default', 'workbench', 'main', 'none'],
            'workbench',
        );

        return is_string($chosen) ? $chosen : 'default';
    }

    private function askPresetType(Command $command, string $current, string $layoutOption): string
    {
        if ($current !== 'basic') {
            return $current;
        }

        $defaultType = match ($layoutOption) {
            'workbench' => 'workspace',
            'none' => 'modal',
            default => 'basic',
        };

        $chosen = $command->choice(
            'Which template preset do you want?',
            ['basic', 'workspace', 'modal', 'kiosk'],
            $defaultType,
        );

        return is_string($chosen) ? $chosen : 'basic';
    }

    private function askSlots(Command $command, ?string $current, string $layoutOption, string $type): ?string
    {
        if ($current !== null) {
            return $current;
        }

        if ($layoutOption !== 'workbench' && $type !== 'workspace') {
            return null;
        }

        $chosen = $command->ask(
            'Workbench slots to project (comma-separated: top_bar,left_panel,right_panel,bottom_panel,status_bar,status_bar_right or none)',
            'top_bar,left_panel,right_panel,status_bar',
        );

        return is_string($chosen) ? trim($chosen) : 'none';
    }

    private function askVisibility(Command $command, string $layoutOption): string
    {
        $chosen = $command->choice(
            'Screen visibility?',
            ['public', 'authenticated', 'guest'],
            $layoutOption === 'workbench' ? 'authenticated' : 'public',
        );

        return is_string($chosen) ? $chosen : 'public';
    }

    /**
     * @return array{0: bool, 1: bool}
     */
    private function askFormat(Command $command, bool $yaml, bool $imperative): array
    {
        if ($imperative || $yaml) {
            return [$yaml, $imperative];
        }

        $wantsYaml = $command->confirm('Generate declarative sibling .layout.yaml?', true);

        return [$wantsYaml, ! $wantsYaml];
    }
}
