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
    expect($registry->findByFieldToken('image')?->name())->toBe('image');
    expect($registry->findByParameterizedToken('image')?->name())->toBe('image');
    expect($registry->findByParameterizedToken('enum')?->name())->toBe('enum');
    expect($registry->findByParameterizedToken('one')?->name())->toBe('belongs_to');
    expect($registry->findByParameterizedToken('many')?->name())->toBe('belongs_to_many');
});

it('parses unconstrained image, image_{x}_{y}, and image(x:y) aspect ratios and validates bounds', function (): void {
    $parser = new FieldSpecificationParser;
    $renderer = new CrudStubRenderer;

    $fields = $parser->parse('freePhoto:image?,squareAvatar:image_1_1?,heroBanner:image_16_9?,cardThumb:image(4:3)?,portraitCover:photo(9_16)?');
    expect($fields)->toHaveCount(5);

    expect($fields[0]->aspect)->toBeNull();
    expect($fields[1]->aspect)->toBe('1:1');
    expect($fields[2]->aspect)->toBe('16:9');
    expect($fields[3]->aspect)->toBe('4:3');
    expect($fields[4]->aspect)->toBe('9:16');

    $dtoMeta = $renderer->buildDtoReplacements('App\\DTOs', 'MediaShowcaseDTO', $fields);
    expect($dtoMeta['constructor_params'])
        ->toContain("#[CrudField(type: 'image')]\npublic ?string \$freePhoto = null,")
        ->toContain("#[CrudField(type: 'image', aspect: '1:1')]\npublic ?string \$squareAvatar = null,")
        ->toContain("#[CrudField(type: 'image', aspect: '16:9')]\npublic ?string \$heroBanner = null,")
        ->toContain("#[CrudField(type: 'image', aspect: '4:3')]\npublic ?string \$cardThumb = null,")
        ->toContain("#[CrudField(type: 'image', aspect: '9:16')]\npublic ?string \$portraitCover = null,");

    $meta = new CrudServiceMetadata(
        serviceFqcn: 'App\\Services\\MediaService',
        dtoFqcn: 'App\\DTOs\\MediaShowcaseDTO',
        isListable: true,
        isDetailable: true,
        isCreatable: true,
        isUpdatable: true,
        isDeletable: true,
        fields: $fields,
    );

    $yaml = $renderer->buildLayoutYamlReplacements('MediaManager', $meta)['detail_fields_yaml'];
    expect($yaml)
        ->toContain('upl_free_photo: { span: 2, label: .fields.free_photo.label, storage: uploads/images, remove_action: clear_media, allowed_types: [\'image/*\'], max_files: 1, multiple: false, max_size: 5 }')
        ->toContain('upl_square_avatar: { span: 2, label: .fields.square_avatar.label, storage: uploads/images, remove_action: clear_media, aspect: "1:1", allowed_types: [\'image/*\'], max_files: 1, multiple: false, max_size: 5, size: 2 }')
        ->toContain('upl_hero_banner: { span: 2, label: .fields.hero_banner.label, storage: uploads/images, remove_action: clear_media, aspect: "16:9", allowed_types: [\'image/*\'], max_files: 1, multiple: false, max_size: 5, size: 3 }')
        ->not->toContain('cnt_media_')
        ->not->toContain('img_free_photo');

    foreach (['bad:image()', 'bad:image(abc)', 'bad:image_0_9', 'bad:image_16_0', 'bad:image_101_1'] as $invalidSpec) {
        expect(fn (): array => $parser->parse($invalidSpec))->toThrow(InvalidArgumentException::class);
    }
});

it('resolves Uploader storage filenames via ImageSourceResolver and preserves _storage_path across deserialize', function (): void {
    $uploader = (new \Idei\Usim\Components\Uploader('upl_cover'))
        ->storage('uploads/images')
        ->removeAction('clear_media')
        ->aspect(null)
        ->existingFile('product-hero.webp');

    $serialized = $uploader->toJson();
    $payload = reset($serialized);
    expect($payload)->toBeArray()
        ->and($payload['existing_file'])->toContain('/files/uploads/images/product-hero.webp')
        ->and($payload['remove_action'])->toBe('clear_media')
        ->and($payload['aspect_ratio'] ?? null)->toBeNull();

    $id = (int) array_key_first($serialized);
    $restored = \Idei\Usim\Components\Uploader::deserialize($id, $payload);
    $restored->existingFile('second-photo.png');
    $reSerialized = $restored->toJson();
    $rePayload = reset($reSerialized);
    expect($rePayload)->toBeArray()
        ->and($rePayload['existing_file'])->toContain('/files/uploads/images/second-photo.png');

    $restored->existingFile('https://cdn.example.com/external.jpg');
    $extSerialized = $restored->toJson();
    $extPayload = reset($extSerialized);
    expect($extPayload)->toBeArray()
        ->and($extPayload['existing_file'])->toBe('https://cdn.example.com/external.jpg');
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
