<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Attributes\Crud\CrudField;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;

/**
 * Open/Closed strategy contract for a CRUD / DTO field widget type.
 *
 * Implement this interface and register an instance in `CrudWidgetRegistry`
 * to support custom field types across `usim:dto` and `usim:crud` without
 * modifying core parser, inspector, or stub renderer classes.
 */
interface CrudWidgetInterface
{
    /**
     * Canonical widget identifier (e.g. 'text', 'richtext', 'label', 'enum', 'image').
     */
    public function name(): string;

    /**
     * Lowercase scalar CLI `--fields` tokens handled by this widget (e.g. ['richtext', 'rte', 'html']).
     *
     * @return list<string>
     */
    public function fieldTokens(): array;

    /**
     * Lowercase parameterized CLI `--fields` modifiers handled by this widget (e.g. ['one', 'belongs_to']).
     *
     * @return list<string>
     */
    public function parameterizedTokens(): array;

    /**
     * Component name prefix and USIM UI component FQCN (e.g. ['rte_', RichText::class]).
     *
     * @return array{0: string, 1: class-string}
     */
    public function componentSpec(): array;

    /**
     * Default grid column span inside the detail form (1 or 2).
     */
    public function defaultSpan(): int;

    /**
     * Whether this widget participates as an editable input inside `UIRequest`.
     */
    public function isMutableInput(): bool;

    /**
     * Build a normalized descriptor from a parsed CLI `--fields` entry.
     */
    public function buildDescriptorFromSpec(
        string $property,
        string $snakeName,
        string $rawToken,
        bool $nullable,
        ?string $parameterArg = null,
        string $defaultServicesNamespace = 'App\\Services',
    ): CrudFieldDescriptor;

    /**
     * Build a normalized descriptor from PHP Reflection on an existing DTO property.
     *
     * @param  'string'|'int'|'float'|'bool'|'array'  $phpType
     */
    public function buildDescriptorFromReflection(
        string $property,
        string $snakeName,
        string $phpType,
        bool $nullable,
        bool $hasDefault,
        mixed $defaultValue,
        ?CrudField $meta,
    ): CrudFieldDescriptor;

    /**
     * Infer default Laravel validation rule string for a reflected/parsed descriptor.
     *
     * @param  'string'|'int'|'float'|'bool'|'array'  $phpType
     */
    public function inferValidationRules(string $phpType, bool $nullable): string;

    /**
     * Build the validation rule PHP expression and any extra `use` imports for `UIRequest`.
     *
     * @return array{rule: string, imports: list<string>}
     */
    public function buildRequestRuleExpression(CrudFieldDescriptor $field): array;

    /**
     * Optional PHP attributes, required imports, and constructor docblock line for DTO scaffolding.
     *
     * @return array{imports: list<string>, attributes: list<string>, docblock: ?string}
     */
    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array;

    /**
     * Build the declarative YAML snippet for `screen.layout.yaml`.
     */
    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string;

    /**
     * Build the PHP hydration statement(s) for `hydrateDetailFields()`.
     */
    public function buildHydrateStatement(CrudFieldDescriptor $field, bool $forceReadOnly): string;

    /**
     * Build the PHP reset statement(s) for `resetDetailFields()`.
     */
    public function buildResetStatement(CrudFieldDescriptor $field): string;

    /**
     * Build the PHP error-clearing statement for `clearDetailValidationErrors()`, or `''` if none.
     */
    public function buildClearErrorStatement(CrudFieldDescriptor $field): string;

    /**
     * Build ES and EN screen dictionary entries for this widget.
     *
     * @return array{group: 'fields'|'lists'|'labels'|'none', es: string, en: string}
     */
    public function buildLangEntry(CrudFieldDescriptor $field): array;

    /**
     * Build a sample PHP value expression for seeded mock repositories.
     */
    public function buildSampleSeedValueExpr(CrudFieldDescriptor $field, int $index): string;
}
