<?php

declare(strict_types=1);

use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Enums\Style;

it('parses all supported scalar, nullable, and relational field types including whitespace and aliases', function (): void {
    $parser = new FieldSpecificationParser;

    $fields = $parser->parse(
        ' id:int , cover : image , sku , name : string , email : email , secret : password , notes : text? , stock : integer , price : decimal? , active : boolean , categoryId : one( Catalog/CategoryService ) , optionalBrandId : belongs_to(App\\Services\\Catalog\\BrandService)? , tagIds : many( Catalog/TagService ) '
    );

    expect($fields)->toHaveCount(12);

    $byProp = [];
    foreach ($fields as $field) {
        $byProp[$field->property] = $field;
    }

    expect($byProp['cover']->widget)->toBe('image');
    expect($byProp['cover']->nullable)->toBeTrue();
    expect($byProp['sku']->phpType)->toBe('string');
    expect($byProp['sku']->widget)->toBe('text');
    expect($byProp['sku']->nullable)->toBeFalse();
    expect($byProp['email']->widget)->toBe('email');
    expect($byProp['secret']->widget)->toBe('password');
    expect($byProp['notes']->widget)->toBe('textarea');
    expect($byProp['notes']->nullable)->toBeTrue();
    expect($byProp['stock']->phpType)->toBe('int');
    expect($byProp['price']->phpType)->toBe('float');
    expect($byProp['price']->nullable)->toBeTrue();
    expect($byProp['active']->phpType)->toBe('bool');
    expect($byProp['categoryId']->widget)->toBe('belongs_to');
    expect($byProp['categoryId']->nullable)->toBeFalse();
    expect($byProp['categoryId']->relatedServiceFqcn)->toBe('App\\Services\\Catalog\\CategoryService');
    expect($byProp['optionalBrandId']->widget)->toBe('belongs_to');
    expect($byProp['optionalBrandId']->nullable)->toBeTrue();
    expect($byProp['optionalBrandId']->relatedServiceFqcn)->toBe('App\\Services\\Catalog\\BrandService');
    expect($byProp['tagIds']->widget)->toBe('belongs_to_many');
    expect($byProp['tagIds']->relatedServiceFqcn)->toBe('App\\Services\\Catalog\\TagService');
});

it('parses richtext, label/badge, date/time/url/tel/color, and enum types cleanly', function (): void {
    $parser = new FieldSpecificationParser;

    $fields = $parser->parse(
        'body:richtext,statusBadge:badge,summary:label,website:url?,phone:tel?,publishedAt:date?,scheduledAt:datetime?,reminderAt:time?,accent:color?,tone:enum('.Style::class.')'
    );

    $byProp = [];
    foreach ($fields as $field) {
        $byProp[$field->property] = $field;
    }

    expect($byProp['body']->widget)->toBe('richtext');
    expect($byProp['body']->componentName)->toBe('rte_body');
    expect($byProp['body']->span)->toBe(2);

    expect($byProp['statusBadge']->widget)->toBe('label');
    expect($byProp['statusBadge']->componentName)->toBe('lbl_status_badge');
    expect($byProp['statusBadge']->variant)->toBe('badge');
    expect($byProp['statusBadge']->isDisplayOnly())->toBeTrue();

    expect($byProp['summary']->widget)->toBe('label');
    expect($byProp['summary']->variant)->toBe('text');
    expect($byProp['summary']->isDisplayOnly())->toBeTrue();

    expect($byProp['website']->widget)->toBe('url');
    expect($byProp['phone']->widget)->toBe('tel');
    expect($byProp['publishedAt']->widget)->toBe('date');
    expect($byProp['scheduledAt']->widget)->toBe('datetime');
    expect($byProp['reminderAt']->widget)->toBe('time');
    expect($byProp['accent']->widget)->toBe('color');

    expect($byProp['tone']->widget)->toBe('enum');
    expect($byProp['tone']->componentName)->toBe('sel_tone');
    expect($byProp['tone']->enumFqcn)->toBe(Style::class);
});

it('builds default DTO showcase fields covering every allowed USIM field type', function (): void {
    $parser = new FieldSpecificationParser;
    $fields = $parser->defaultShowcaseFields();

    $widgets = array_values(array_unique(array_map(static fn ($f): string => $f->widget, $fields)));
    $phpTypes = array_values(array_unique(array_map(static fn ($f): string => $f->phpType, $fields)));

    expect($widgets)->toContain(
        'image',
        'text',
        'email',
        'password',
        'url',
        'tel',
        'date',
        'datetime',
        'time',
        'color',
        'textarea',
        'richtext',
        'label',
        'number',
        'checkbox',
        'enum',
        'belongs_to',
        'belongs_to_many',
    );
    expect($phpTypes)->toContain('string', 'int', 'float', 'bool', 'array');

    $relations = array_values(array_filter($fields, static fn ($f): bool => $f->isRelation()));
    expect($relations)->toHaveCount(2);
    expect($relations[0]->relatedServiceFqcn)->toBe(Listable::class);
    expect($relations[1]->relatedServiceFqcn)->toBe(Listable::class);
});

dataset('invalid_field_specifications', [
    'empty string' => ['', 'cannot be empty'],
    'whitespace only' => ['   ', 'cannot be empty'],
    'leading comma' => [',name:string', 'Empty field segment'],
    'trailing comma' => ['name:string,', 'Trailing comma'],
    'consecutive commas' => ['name:string,,price:float', 'Empty field segment'],
    'unclosed parenthesis' => ['categoryId:one(Catalog/CategoryService', 'Unbalanced opening parenthesis'],
    'stray closing parenthesis' => ['name:string)', 'Unbalanced closing parenthesis'],
    'nested parenthesis' => ['categoryId:one(Catalog(Sub))', 'Nested parentheses'],
    'missing field name' => [':string', 'Missing field name'],
    'numeric leading field name' => ['123name:string', 'Invalid field name'],
    'hyphenated field name' => ['first-name:string', 'Invalid field name'],
    'dollar prefixed field name' => ['$name:string', 'Invalid field name'],
    'reserved property name' => ['this:string', 'Reserved field name'],
    'duplicate field name' => ['name:string,name:int', 'Duplicate field name'],
    'case-insensitive duplicate field name' => ['name:string,Name:int', 'Duplicate field name'],
    'missing type after colon' => ['name:', 'Missing field type'],
    'extra colon outside parens' => ['name:string:extra', "unexpected extra ':'"],
    'prefix nullable syntax' => ['name:?string', 'Invalid nullable syntax'],
    'double question mark' => ['name:string??', 'Invalid type expression'],
    'unknown typo scalar type' => ['price:flaot', 'Unsupported field type [flaot]'],
    'nullable boolean' => ['active:bool?', 'Boolean field [active] cannot be nullable'],
    'empty relation service' => ['categoryId:one()', 'Missing target Service'],
    'invalid relation service chars' => ['categoryId:one(Bad Service!)', 'Invalid service reference'],
    'nullable many relation' => ['tagIds:many(Catalog/TagService)?', 'cannot be nullable'],
    'empty enum class' => ['tone:enum()', 'Missing BackedEnum class'],
    'invalid enum class chars' => ['tone:enum(Bad Enum!)', 'Invalid enum reference'],
    'unknown relation modifier' => ['items:hasMany(Catalog/ItemService)', 'Unsupported parameterized modifier'],
    'only id field' => ['id:int', 'at least one field other than [id]'],
]);

it('rejects malformed --fields specifications with clear exceptions', function (string $spec, string $expectedMessage): void {
    $parser = new FieldSpecificationParser;

    expect(static fn (): array => $parser->parse($spec))
        ->toThrow(InvalidArgumentException::class, $expectedMessage);
})->with('invalid_field_specifications');
