<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

use Idei\Usim\Console\Commands\Support\Crud\CrudCommandLineSpec;
use Idei\Usim\Console\Commands\Support\Screen\ScreenScaffoldOptions;

/**
 * Reconstructs copy-paste-ready non-interactive Artisan commands from interactive wizard selections.
 */
final class ScaffoldCommandLineBuilder
{
    public function forScreen(ScreenScaffoldOptions $options): string
    {
        return $this->build(
            commandName: 'usim:screen',
            argument: $options->name,
            options: [
                'type' => $options->type !== 'basic' ? $options->type : null,
                'layout' => $options->layoutOption,
                'slots' => $options->slotsOption,
                'visibility' => $options->visibility !== 'public' ? $options->visibility : null,
                'poll' => $options->pollOption,
                'topics' => $options->topicsOption,
            ],
            flags: [
                'imperative' => $options->imperative,
                'refresh' => $options->refresh && $options->pollOption === null && ! $options->onFocus && ($options->topicsOption === null || trim($options->topicsOption) === ''),
                'on-focus' => $options->onFocus,
                'jobs' => $options->jobs,
                'request' => $options->withRequest,
                'i18n' => $options->i18n,
                'test' => $options->withTest,
                'package-stubs' => $options->packageStubs,
                'discover' => $options->runDiscover,
                'force' => $options->force,
                'no-interaction' => true,
            ],
        );
    }

    public function forCrud(CrudCommandLineSpec $spec): string
    {
        return $this->build(
            commandName: 'usim:crud',
            argument: $spec->name,
            options: [
                'domain' => $spec->domainOption,
                'model' => $spec->modelOption,
                'service' => $spec->serviceOption,
                'with-stack' => $spec->stackDriver,
                'fields' => $spec->fieldsOption,
                'list-fields' => $spec->listFieldsOption,
                'except' => $spec->exceptOption,
                'list' => $spec->listMode !== 'panel' ? $spec->listMode : null,
                'layout' => $spec->layoutOption !== 'workbench' ? $spec->layoutOption : null,
                'visibility' => $spec->visibility !== 'authenticated' ? $spec->visibility : null,
                'poll' => $spec->pollSeconds !== null ? (string) $spec->pollSeconds : null,
                'topics' => $spec->topicsOption,
            ],
            flags: [
                'no-i18n' => ! $spec->i18n,
                'no-test' => ! $spec->withTest,
                'no-refresh-button' => ! $spec->withRefreshButton,
                'jobs' => $spec->withJobs,
                'package-stubs' => $spec->packageStubs,
                'discover' => $spec->runDiscover,
                'force' => $spec->force,
                'no-interaction' => true,
            ],
        );
    }

    public function forJobs(
        ?string $screen = null,
        ?string $job = null,
        ?string $subject = null,
        bool $ai = false,
        ?string $poll = null,
        bool $withTest = false,
        bool $packageStubs = false,
        bool $runDiscover = false,
        bool $force = false,
    ): string {
        return $this->build(
            commandName: 'usim:jobs',
            argument: $screen,
            options: [
                'job' => $job,
                'subject' => $subject,
                'poll' => $poll,
            ],
            flags: [
                'ai' => $ai,
                'test' => $withTest,
                'package-stubs' => $packageStubs,
                'discover' => $runDiscover,
                'force' => $force,
                'no-interaction' => true,
            ],
        );
    }

    /**
     * @param  array<string, ?string>  $options
     * @param  array<string, bool>  $flags
     */
    public function build(string $commandName, ?string $argument, array $options, array $flags): string
    {
        $parts = ['php artisan '.$commandName];

        if ($argument !== null && trim($argument) !== '') {
            $parts[] = $this->formatToken(trim($argument));
        }

        foreach ($options as $key => $value) {
            if ($value !== null && trim($value) !== '') {
                $parts[] = "--{$key}=".$this->formatToken(trim($value));
            }
        }

        foreach ($flags as $flag => $enabled) {
            if ($enabled) {
                $parts[] = "--{$flag}";
            }
        }

        return implode(' ', $parts);
    }

    private function formatToken(string $value): string
    {
        if (preg_match('/^[A-Za-z0-9_.\/,-]+$/', $value) === 1) {
            return $value;
        }

        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);

        return '"'.$escaped.'"';
    }
}
