<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use InvalidArgumentException;

/**
 * Extensible Open/Closed registry mapping widget names and `--fields` DSL tokens
 * to their corresponding `CrudWidgetInterface` strategy.
 *
 * Host applications and third-party packages can extend `usim:dto` and `usim:crud`
 * by registering custom `CrudWidgetInterface` implementations in their ServiceProvider:
 *
 * ```php
 * app(CrudWidgetRegistry::class)->register(new CurrencyWidget);
 * ```
 */
final class CrudWidgetRegistry
{
    /** @var array<string, CrudWidgetInterface> */
    private array $byName = [];

    /** @var array<string, CrudWidgetInterface> */
    private array $byFieldToken = [];

    /** @var array<string, CrudWidgetInterface> */
    private array $byParameterizedToken = [];

    /**
     * Create a registry pre-populated with all built-in USIM CRUD/DTO widgets.
     */
    public static function withDefaults(): self
    {
        $registry = new self;

        $registry
            ->register(new InputWidget(
                widgetName: 'text',
                tokens: ['string', 'str'],
                htmlInputType: 'text',
                validationSuffix: 'string|max:255',
                emitCrudFieldAttribute: false,
            ))
            ->register(new InputWidget(
                widgetName: 'email',
                tokens: ['email'],
                htmlInputType: 'email',
                validationSuffix: 'email|max:255',
                emitCrudFieldAttribute: true,
                sampleKind: 'email',
            ))
            ->register(new InputWidget(
                widgetName: 'password',
                tokens: ['password'],
                htmlInputType: 'password',
                validationSuffix: 'string|max:255',
                emitCrudFieldAttribute: true,
            ))
            ->register(new InputWidget(
                widgetName: 'url',
                tokens: ['url'],
                htmlInputType: 'url',
                validationSuffix: 'url|max:2048',
                emitCrudFieldAttribute: true,
                sampleKind: 'url',
            ))
            ->register(new InputWidget(
                widgetName: 'tel',
                tokens: ['tel', 'phone'],
                htmlInputType: 'tel',
                validationSuffix: 'string|max:50',
                emitCrudFieldAttribute: true,
                sampleKind: 'tel',
            ))
            ->register(new InputWidget(
                widgetName: 'date',
                tokens: ['date'],
                htmlInputType: 'date',
                validationSuffix: 'date',
                emitCrudFieldAttribute: true,
                sampleKind: 'date',
            ))
            ->register(new InputWidget(
                widgetName: 'datetime',
                tokens: ['datetime', 'datetime-local'],
                htmlInputType: 'datetime-local',
                validationSuffix: 'date',
                emitCrudFieldAttribute: true,
                sampleKind: 'datetime',
            ))
            ->register(new InputWidget(
                widgetName: 'time',
                tokens: ['time'],
                htmlInputType: 'time',
                validationSuffix: 'string|max:16',
                emitCrudFieldAttribute: true,
                sampleKind: 'time',
            ))
            ->register(new InputWidget(
                widgetName: 'color',
                tokens: ['color'],
                htmlInputType: 'color',
                validationSuffix: 'string|max:32',
                emitCrudFieldAttribute: true,
                sampleKind: 'color',
            ))
            ->register(new NumberWidget)
            ->register(new TextareaWidget)
            ->register(new RichTextWidget)
            ->register(new LabelWidget)
            ->register(new CheckboxWidget)
            ->register(new ImageWidget)
            ->register(new EnumSelectWidget)
            ->register(new BelongsToWidget)
            ->register(new BelongsToManyWidget);

        return $registry;
    }

    /**
     * Register (or override) a widget strategy and index its DSL tokens.
     */
    public function register(CrudWidgetInterface $widget): self
    {
        $name = strtolower(trim($widget->name()));
        if ($name === '') {
            throw new InvalidArgumentException('CRUD widget name cannot be empty.');
        }

        $this->byName[$name] = $widget;

        foreach ($widget->fieldTokens() as $token) {
            $cleanToken = strtolower(trim($token));
            if ($cleanToken !== '') {
                $this->byFieldToken[$cleanToken] = $widget;
            }
        }

        foreach ($widget->parameterizedTokens() as $token) {
            $cleanToken = strtolower(trim($token));
            if ($cleanToken !== '') {
                $this->byParameterizedToken[$cleanToken] = $widget;
            }
        }

        return $this;
    }

    public function has(string $widgetName): bool
    {
        return isset($this->byName[strtolower(trim($widgetName))]);
    }

    public function get(string $widgetName): CrudWidgetInterface
    {
        $key = strtolower(trim($widgetName));
        if (! isset($this->byName[$key])) {
            throw new InvalidArgumentException("Unregistered CRUD widget [{$widgetName}].");
        }

        return $this->byName[$key];
    }

    public function findByFieldToken(string $token): ?CrudWidgetInterface
    {
        return $this->byFieldToken[strtolower(trim($token))] ?? null;
    }

    public function findByParameterizedToken(string $token): ?CrudWidgetInterface
    {
        return $this->byParameterizedToken[strtolower(trim($token))] ?? null;
    }

    /**
     * @return array<string, CrudWidgetInterface>
     */
    public function all(): array
    {
        return $this->byName;
    }

    /**
     * Human-readable summary of all registered DSL tokens for CLI error messages & help.
     */
    public function supportedTypesSummary(): string
    {
        $scalars = [];
        $parameterized = [];

        foreach ($this->byName as $widget) {
            $tokens = $widget->fieldTokens();
            if ($tokens !== []) {
                $scalars[] = $tokens[0];
            }

            $paramTokens = $widget->parameterizedTokens();
            if ($paramTokens !== []) {
                $argHint = $widget->name() === 'enum' ? 'Enum' : 'Service';
                $parameterized[] = "{$paramTokens[0]}({$argHint})";
            }
        }

        $all = array_merge($scalars, $parameterized);

        return implode(', ', $all).' (append "?" for nullable types)';
    }
}
