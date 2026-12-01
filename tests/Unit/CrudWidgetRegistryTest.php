<?php

declare(strict_types=1);

use Idei\Usim\Components\Input;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\CrudServiceMetadata;
use Idei\Usim\Console\Commands\Support\Crud\CrudStubRenderer;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\AbstractCrudWidget;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;

final class CustomMoneyWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'money';
    }

    public function fieldTokens(): array
    {
        return ['money', 'currency'];
    }

    public function componentSpec(): array
    {
        return ['input_', Input::class];
    }

    public function buildDescriptorFromSpec(
        string $property,
        string $snakeName,
        string $rawToken,
        bool $nullable,
        ?string $parameterArg = null,
        string $defaultServicesNamespace = 'App\\Services',
    ): CrudFieldDescriptor {
        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'float',
            nullable: $nullable,
            hasDefault: $nullable,
            defaultValue: null,
            widget: 'money',
            componentName: 'input_'.$snakeName,
            componentClass: Input::class,
            validationRules: $this->inferValidationRules('float', $nullable),
            span: 1,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        return ($nullable ? 'nullable' : 'required').'|numeric|min:0';
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        return "- {$field->componentName}: { span: 1, type: number, step: 0.01, prefix: '$', width: full }";
    }
}

it('registers all built-in USIM CRUD and DTO widgets by default', function (): void {
    $registry = CrudWidgetRegistry::withDefaults();

    foreach ([
        'text',
        'email',
        'password',
        'url',
        'tel',
        'date',
        'datetime',
        'time',
        'color',
        'number',
        'textarea',
        'richtext',
        'label',
        'checkbox',
        'image',
        'enum',
        'belongs_to',
        'belongs_to_many',
    ] as $expected) {
        expect($registry->has($expected))->toBeTrue();
    }

    expect($registry->findByFieldToken('richtext')?->name())->toBe('richtext');
    expect($registry->findByFieldToken('badge')?->name())->toBe('label');
    expect($registry->findByFieldToken('pill')?->name())->toBe('label');
    expect($registry->findByParameterizedToken('enum')?->name())->toBe('enum');
    expect($registry->findByParameterizedToken('one')?->name())->toBe('belongs_to');
    expect($registry->findByParameterizedToken('many')?->name())->toBe('belongs_to_many');
});

it('supports extending usim:dto and usim:crud with custom widgets via CrudWidgetRegistry without modifying core classes', function (): void {
    $registry = CrudWidgetRegistry::withDefaults();
    $registry->register(new CustomMoneyWidget);

    $parser = new FieldSpecificationParser($registry);
    $renderer = new CrudStubRenderer($registry);

    $fields = $parser->parse('budget:money,title:string');
    expect($fields)->toHaveCount(2);
    expect($fields[0]->widget)->toBe('money');
    expect($fields[0]->phpType)->toBe('float');
    expect($fields[0]->validationRules)->toBe('required|numeric|min:0');

    $meta = new CrudServiceMetadata(
        serviceFqcn: 'App\\Services\\ProjectService',
        dtoFqcn: 'App\\DTOs\\ProjectDTO',
        isListable: true,
        isDetailable: true,
        isCreatable: true,
        isUpdatable: true,
        isDeletable: false,
        fields: $fields,
    );

    $yaml = $renderer->buildLayoutYamlReplacements('ProjectManager', $meta);
    expect($yaml['detail_fields_yaml'])->toContain("input_budget: { span: 1, type: number, step: 0.01, prefix: '$', width: full }");
});
