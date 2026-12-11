<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

/**
 * Contract for a Workbench layout slot projection supported by `php artisan usim:screen`.
 */
interface SlotDefinitionInterface
{
    public function name(): string;

    /**
     * @return list<string>
     */
    public function aliases(): array;

    public function isToggleable(): bool;

    /**
     * @return list<string>
     */
    public function phpImports(): array;

    /**
     * @return list<string>
     */
    public function phpProperties(): array;

    /**
     * @return list<string>
     */
    public function phpHandlerMethods(bool $i18n): array;

    public function toggleButtonYaml(bool $i18n): ?string;

    /**
     * @return list<string>
     */
    public function yamlLines(string $humanName, bool $i18n): array;

    /**
     * @return array{
     *     labels?: array<string, string>,
     *     actions?: array<string, string>,
     *     sections?: array<string, array<string, string>>
     * }
     */
    public function langEntries(bool $isEs, string $humanName): array;
}
