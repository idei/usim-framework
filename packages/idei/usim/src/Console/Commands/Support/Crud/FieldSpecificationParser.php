<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud;

use Idei\Usim\Console\Commands\Support\Crud\Widgets\BelongsToWidget;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Enums\Style;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Shared, strict parser for USIM CLI `--fields="..."` specifications.
 *
 * Delegates widget resolution to `CrudWidgetRegistry` so both built-in types
 * (`string`, `text`, `richtext`, `label`, `badge`, `date`, `url`, `enum(...)`,
 * `one(...)`, `many(...)`, etc.) and custom user-registered widgets work across
 * `usim:dto` and `usim:crud` without duplication.
 */
final class FieldSpecificationParser
{
    public const DEFAULT_CRUD_FIELDS_SPEC = 'name:string,description:text?,active:bool';

    public const DEFAULT_DTO_SHOWCASE_SPEC = 'image:image,name:string,nickname:string?,email:email,password:password,website:url?,phone:tel?,publishedAt:date?,scheduledAt:datetime?,reminderAt:time?,accentColor:color?,description:text?,content:richtext?,statusBadge:badge,quantity:int,price:float,active:bool,status:enum('.Style::class.'),relatedId:one('.Listable::class.'),relatedIds:many('.Listable::class.')';

    private const TEXTAREA_FIELD_NAMES = [
        'description',
        'notes',
        'summary',
        'body',
        'content',
        'bio',
        'comment',
        'comments',
        'details',
    ];

    private const IMAGE_FIELD_NAMES = [
        'image',
        'photo',
        'avatar',
        'thumbnail',
        'cover',
        'picture',
    ];

    private const RESERVED_PROPERTY_NAMES = [
        'this',
    ];

    private readonly CrudWidgetRegistry $widgets;

    public function __construct(?CrudWidgetRegistry $widgets = null)
    {
        $this->widgets = $widgets ?? CrudWidgetRegistry::withDefaults();
    }

    public function registry(): CrudWidgetRegistry
    {
        return $this->widgets;
    }

    /**
     * Parse a `--fields` specification string into normalized field descriptors.
     *
     * @return list<CrudFieldDescriptor>
     *
     * @throws InvalidArgumentException
     */
    public function parse(
        ?string $rawFields,
        string $defaultServicesNamespace = 'App\\Services',
        ?string $defaultWhenNull = self::DEFAULT_CRUD_FIELDS_SPEC,
    ): array {
        if ($rawFields === null) {
            if ($defaultWhenNull === null) {
                throw new InvalidArgumentException('The --fields specification cannot be null.');
            }

            $spec = $defaultWhenNull;
        } else {
            $spec = trim($rawFields);
            if ($spec === '') {
                throw new InvalidArgumentException(
                    'The --fields specification cannot be empty. Provide comma-separated definitions like "sku:string,name:string,price:float,active:bool".'
                );
            }
        }

        $segments = $this->splitFieldSegments($spec);
        $descriptors = [];
        $seenProperties = [];

        foreach ($segments as $segment) {
            $descriptor = $this->parseSegment($segment, $defaultServicesNamespace, $seenProperties);
            if ($descriptor !== null) {
                $descriptors[] = $descriptor;
            }
        }

        if ($descriptors === []) {
            throw new InvalidArgumentException(
                'The --fields specification must define at least one field other than [id].'
            );
        }

        return $descriptors;
    }

    /**
     * Build the default showcase field list covering every built-in USIM DTO field type.
     *
     * @return list<CrudFieldDescriptor>
     */
    public function defaultShowcaseFields(): array
    {
        return $this->parse(self::DEFAULT_DTO_SHOWCASE_SPEC);
    }

    /**
     * Normalize a user-supplied service class reference (FQCN or short path like `Catalog/ProductService`).
     */
    public function resolveServiceFqcn(string $rawService, string $defaultNamespace = 'App\\Services'): string
    {
        return BelongsToWidget::resolveServiceFqcn($rawService, $defaultNamespace);
    }

    /**
     * Human-readable summary of all registered field type tokens for CLI errors/help.
     */
    public function supportedTypesSummary(): string
    {
        return $this->widgets->supportedTypesSummary();
    }

    /**
     * Split comma-separated field definitions while respecting parentheses and rejecting syntax errors.
     *
     * @return list<string>
     */
    private function splitFieldSegments(string $spec): array
    {
        $segments = [];
        $current = '';
        $depth = 0;
        $inPatternBlock = false;
        $length = strlen($spec);

        for ($i = 0; $i < $length; $i++) {
            $char = $spec[$i];

            if ($char === '(') {
                if ($depth === 0) {
                    $inPatternBlock = (bool) preg_match('/:\s*pattern\s*$/i', $current);
                } elseif (! $inPatternBlock) {
                    throw new InvalidArgumentException(
                        "Nested parentheses are not allowed in --fields specification near [{$spec}]."
                    );
                }
                $depth++;
            } elseif ($char === ')') {
                if ($depth === 0) {
                    throw new InvalidArgumentException(
                        "Unbalanced closing parenthesis ')' in --fields specification [{$spec}]."
                    );
                }
                $depth--;
                if ($depth === 0) {
                    $inPatternBlock = false;
                }
            } elseif ($char === ',' && $depth === 0) {
                $trimmed = trim($current);
                if ($trimmed === '') {
                    throw new InvalidArgumentException(
                        "Empty field segment detected around comma in --fields specification [{$spec}]."
                    );
                }
                $segments[] = $trimmed;
                $current = '';

                continue;
            }

            $current .= $char;
        }

        if ($depth !== 0) {
            throw new InvalidArgumentException(
                "Unbalanced opening parenthesis '(' in --fields specification [{$spec}]."
            );
        }

        $trimmedTail = trim($current);
        if ($trimmedTail === '') {
            throw new InvalidArgumentException(
                "Trailing comma or empty field segment detected in --fields specification [{$spec}]."
            );
        }

        $segments[] = $trimmedTail;

        return $segments;
    }

    private const SUPPORTED_MODIFIERS = [
        'unique',
        'index',
        'min',
        'pattern',
    ];

    /**
     * @param  array<string, true>  $seenProperties
     */
    private function parseSegment(
        string $segment,
        string $defaultServicesNamespace,
        array &$seenProperties,
    ): ?CrudFieldDescriptor {
        [$rawName, $rawType, $rawModifiers] = $this->splitNameTypeAndModifiers($segment);

        $this->assertValidPropertyName($rawName, $segment);

        if ($rawName === 'id') {
            return null;
        }

        $dedupeKey = strtolower($rawName);
        if (isset($seenProperties[$dedupeKey])) {
            throw new InvalidArgumentException(
                "Duplicate field name [{$rawName}] in --fields specification."
            );
        }
        $seenProperties[$dedupeKey] = true;

        $modifierNullable = false;
        $unique = false;
        $index = false;
        $minLength = null;
        $pattern = null;
        $seenModifiers = [];
        $modifierCount = count($rawModifiers);

        foreach ($rawModifiers as $idx => $rawMod) {
            $trimmedMod = trim($rawMod);
            if ($trimmedMod === '') {
                throw new InvalidArgumentException(
                    "Empty field modifier in [{$segment}] (unexpected extra ':'; supported modifiers: ".implode(', ', self::SUPPORTED_MODIFIERS).').'
                );
            }

            $modEndsWithNullable = str_ends_with($trimmedMod, '?');
            if ($modEndsWithNullable) {
                if ($idx !== $modifierCount - 1) {
                    throw new InvalidArgumentException(
                        "Invalid nullable syntax [{$trimmedMod}] for field [{$rawName}]. Place '?' at the end of the type or final modifier."
                    );
                }
                $trimmedMod = trim(substr($trimmedMod, 0, -1));
                $modifierNullable = true;
            }

            $modName = strtolower($trimmedMod);
            $modArg = null;
            if (preg_match('/^([a-zA-Z_]+)\s*\((.*)\)$/s', $trimmedMod, $modMatches) === 1) {
                $modName = strtolower($modMatches[1]);
                $modArg = trim($modMatches[2]);
            }

            if (! in_array($modName, self::SUPPORTED_MODIFIERS, true)) {
                throw new InvalidArgumentException(
                    "Unsupported field modifier [{$trimmedMod}] in [{$segment}] (unexpected extra ':'; supported modifiers: ".implode(', ', self::SUPPORTED_MODIFIERS).').'
                );
            }

            if (isset($seenModifiers[$modName])) {
                throw new InvalidArgumentException(
                    "Duplicate field modifier [{$modName}] in [{$segment}] (unexpected extra ':')."
                );
            }
            $seenModifiers[$modName] = true;

            if ($modName === 'unique') {
                if ($modArg !== null) {
                    throw new InvalidArgumentException("Modifier [unique] does not accept parameters in [{$segment}].");
                }
                $unique = true;
            } elseif ($modName === 'index') {
                if ($modArg !== null) {
                    throw new InvalidArgumentException("Modifier [index] does not accept parameters in [{$segment}].");
                }
                $index = true;
            } elseif ($modName === 'min') {
                if ($modArg === null || ! ctype_digit($modArg) || (int) $modArg < 1 || (int) $modArg > 65535) {
                    throw new InvalidArgumentException(
                        "Invalid min length [".($modArg ?? '')."] for field [{$rawName}]. Expected a positive integer between 1 and 65535 (e.g. min(3))."
                    );
                }
                $minLength = (int) $modArg;
            } elseif ($modName === 'pattern') {
                if ($modArg === null || $modArg === '') {
                    throw new InvalidArgumentException(
                        "Missing regex expression inside pattern(...) for field [{$rawName}]."
                    );
                }
                $delimited = '/'.str_replace('/', '\/', $modArg).'/u';
                if (@preg_match($delimited, '') === false) {
                    throw new InvalidArgumentException(
                        "Invalid regex pattern [{$modArg}] for field [{$rawName}]."
                    );
                }
                $pattern = $modArg;
            }
        }

        [$cleanType, $typeNullable] = $this->extractNullability($rawType, $rawName);
        if ($typeNullable && $modifierNullable) {
            throw new InvalidArgumentException(
                "Invalid type expression [{$segment}] for field [{$rawName}]. Use at most one trailing '?' (e.g. 'text?')."
            );
        }

        $nullable = $typeNullable || $modifierNullable;
        $cleanType = $this->normalizeAspectTokenAlias($cleanType);
        $snake = Str::snake($rawName);

        $descriptor = (str_contains($cleanType, '(') || str_contains($cleanType, ')'))
            ? $this->parseParameterizedDescriptor($rawName, $snake, $cleanType, $nullable, $defaultServicesNamespace)
            : $this->parseScalarDescriptor($rawName, $snake, strtolower($cleanType), $nullable, $defaultServicesNamespace);

        if ($minLength !== null && $descriptor->maxLength !== null && $minLength > $descriptor->maxLength) {
            throw new InvalidArgumentException(
                "Invalid length bounds for field [{$rawName}]: min({$minLength}) cannot exceed max({$descriptor->maxLength})."
            );
        }

        if ($unique || $index || $minLength !== null || $pattern !== null) {
            $rules = $descriptor->validationRules;
            if ($minLength !== null) {
                if (preg_match('/\bmin:\d+\b/', $rules) === 1) {
                    $rules = (string) preg_replace('/\bmin:\d+\b/', "min:{$minLength}", $rules, 1);
                } else {
                    $rules .= "|min:{$minLength}";
                }
            }

            return $descriptor->withModifiers(
                minLength: $minLength,
                pattern: $pattern,
                unique: $unique,
                index: $index,
                validationRules: $rules,
            );
        }

        return $descriptor;
    }

    /**
     * Normalize CLI-friendly `{token}_{x}_{y}` aspect aliases (e.g. `image_16_9`)
     * into canonical parameterized widget syntax (`image(16:9)`).
     */
    private function normalizeAspectTokenAlias(string $cleanType): string
    {
        if (preg_match('/^([a-zA-Z]+)_([0-9]+)_([0-9]+)$/', $cleanType, $matches) === 1) {
            $prefix = strtolower($matches[1]);
            if ($this->widgets->findByParameterizedToken($prefix) !== null) {
                return "{$prefix}({$matches[2]}:{$matches[3]})";
            }
        }

        return $cleanType;
    }

    /**
     * @return array{0: string, 1: string, 2: list<string>}
     */
    private function splitNameTypeAndModifiers(string $segment): array
    {
        $colonPositions = [];
        $depth = 0;
        $length = strlen($segment);

        for ($i = 0; $i < $length; $i++) {
            $char = $segment[$i];
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')' && $depth > 0) {
                $depth--;
            } elseif ($char === ':' && $depth === 0) {
                $colonPositions[] = $i;
            }
        }

        if ($colonPositions === []) {
            return [trim($segment), 'string', []];
        }

        $firstColon = $colonPositions[0];
        $rawName = trim(substr($segment, 0, $firstColon));

        if (count($colonPositions) === 1) {
            $rawType = trim(substr($segment, $firstColon + 1));
            if ($rawType === '') {
                throw new InvalidArgumentException(
                    "Missing field type after ':' in field definition [{$segment}]. Supported types: {$this->supportedTypesSummary()}."
                );
            }

            return [$rawName, $rawType, []];
        }

        $secondColon = $colonPositions[1];
        $rawType = trim(substr($segment, $firstColon + 1, $secondColon - $firstColon - 1));
        if ($rawType === '') {
            throw new InvalidArgumentException(
                "Missing field type after ':' in field definition [{$segment}]. Supported types: {$this->supportedTypesSummary()}."
            );
        }

        $modifiers = [];
        $totalColons = count($colonPositions);
        for ($idx = 1; $idx < $totalColons; $idx++) {
            $start = $colonPositions[$idx] + 1;
            $end = $idx + 1 < $totalColons ? $colonPositions[$idx + 1] : $length;
            $modifiers[] = trim(substr($segment, $start, $end - $start));
        }

        return [$rawName, $rawType, $modifiers];
    }

    private function assertValidPropertyName(string $name, string $segment): void
    {
        if ($name === '') {
            throw new InvalidArgumentException(
                "Missing field name in field definition [{$segment}]."
            );
        }

        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException(
                "Invalid field name [{$name}] in [{$segment}]. Field names must be valid PHP identifiers (letters, digits, underscores; cannot start with a digit)."
            );
        }

        if (in_array(strtolower($name), self::RESERVED_PROPERTY_NAMES, true)) {
            throw new InvalidArgumentException(
                "Reserved field name [{$name}] cannot be used as a DTO property."
            );
        }
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function extractNullability(string $rawType, string $fieldName): array
    {
        if (str_starts_with($rawType, '?')) {
            throw new InvalidArgumentException(
                "Invalid nullable syntax [{$rawType}] for field [{$fieldName}]. Place '?' at the end of the type (e.g. 'string?')."
            );
        }

        $nullable = str_ends_with($rawType, '?');
        $cleanType = $nullable ? trim(substr($rawType, 0, -1)) : $rawType;

        if ($cleanType === '' || str_contains($cleanType, '?')) {
            throw new InvalidArgumentException(
                "Invalid type expression [{$rawType}] for field [{$fieldName}]. Use at most one trailing '?' (e.g. 'text?')."
            );
        }

        return [$cleanType, $nullable];
    }

    private function parseParameterizedDescriptor(
        string $rawName,
        string $snake,
        string $cleanType,
        bool $nullable,
        string $defaultServicesNamespace,
    ): CrudFieldDescriptor {
        if (preg_match('/^([a-zA-Z_]+)\s*\(([^()]*)\)$/', $cleanType, $matches) !== 1) {
            throw new InvalidArgumentException(
                "Malformed parameterized type [{$cleanType}] for field [{$rawName}]. Expected one(Service), many(Service), enum(EnumClass), or image(W:H)."
            );
        }

        $modifier = strtolower($matches[1]);
        $argument = trim($matches[2]);

        $scalarWidget = $this->widgets->findByFieldToken($modifier);
        if ($scalarWidget instanceof Widgets\InputWidget) {
            if (! ctype_digit($argument) || (int) $argument < 1 || (int) $argument > 65535) {
                throw new InvalidArgumentException(
                    "Invalid length [{$argument}] for field [{$rawName}]. Expected a positive integer between 1 and 65535."
                );
            }

            $maxLength = (int) $argument;
            $baseDescriptor = $scalarWidget->buildDescriptorFromSpec(
                property: $rawName,
                snakeName: $snake,
                rawToken: $modifier,
                nullable: $nullable,
                parameterArg: null,
                defaultServicesNamespace: $defaultServicesNamespace,
            );

            $rules = $baseDescriptor->validationRules;
            if (preg_match('/\bmax:\d+\b/', $rules) === 1) {
                $rules = (string) preg_replace('/\bmax:\d+\b/', "max:{$maxLength}", $rules, 1);
            } else {
                $rules .= "|max:{$maxLength}";
            }

            return $baseDescriptor->withModifiers(maxLength: $maxLength, validationRules: $rules);
        }

        $widget = $this->widgets->findByParameterizedToken($modifier);

        if ($widget === null) {
            throw new InvalidArgumentException(
                "Unsupported parameterized modifier [{$matches[1]}] for field [{$rawName}]. Supported types: {$this->supportedTypesSummary()}."
            );
        }

        return $widget->buildDescriptorFromSpec(
            property: $rawName,
            snakeName: $snake,
            rawToken: $modifier,
            nullable: $nullable,
            parameterArg: $argument,
            defaultServicesNamespace: $defaultServicesNamespace,
        );
    }

    private function parseScalarDescriptor(
        string $property,
        string $snake,
        string $cleanType,
        bool $nullable,
        string $defaultServicesNamespace,
    ): CrudFieldDescriptor {
        $widget = $this->widgets->findByFieldToken($cleanType);
        if ($widget === null) {
            throw new InvalidArgumentException(
                "Unsupported field type [{$cleanType}] for field [{$property}]. Supported types: {$this->supportedTypesSummary()}."
            );
        }

        // Preserve smart name-based widget inference for generic `string` / `str` fields
        if ($widget->name() === 'text') {
            $inferredName = $this->inferWidgetNameForStringField($snake);
            if ($inferredName !== 'text' && $this->widgets->has($inferredName)) {
                $widget = $this->widgets->get($inferredName);
            }
        }

        return $widget->buildDescriptorFromSpec(
            property: $property,
            snakeName: $snake,
            rawToken: $cleanType,
            nullable: $nullable,
            parameterArg: null,
            defaultServicesNamespace: $defaultServicesNamespace,
        );
    }

    private function inferWidgetNameForStringField(string $snakeName): string
    {
        if ($this->isImageFieldName($snakeName)) {
            return 'image';
        }

        if ($snakeName === 'email' || str_ends_with($snakeName, '_email')) {
            return 'email';
        }

        if ($snakeName === 'password' || str_ends_with($snakeName, '_password')) {
            return 'password';
        }

        if (in_array($snakeName, self::TEXTAREA_FIELD_NAMES, true)) {
            return 'textarea';
        }

        return 'text';
    }

    private function isImageFieldName(string $snakeName): bool
    {
        if (in_array($snakeName, self::IMAGE_FIELD_NAMES, true)) {
            return true;
        }

        foreach (self::IMAGE_FIELD_NAMES as $suffix) {
            if (str_ends_with($snakeName, '_'.$suffix)) {
                return true;
            }
        }

        return false;
    }
}
