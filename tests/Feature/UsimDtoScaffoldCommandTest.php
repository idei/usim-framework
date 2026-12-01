<?php

declare(strict_types=1);

use Idei\Usim\Attributes\Crud\BelongsTo;
use Idei\Usim\Attributes\Crud\BelongsToMany;
use Idei\Usim\Attributes\Crud\CrudField;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

$cleanupDtoTempDir = static function (): void {
    $dir = app_path('DTOs/Testing/DtoTemp');
    if (File::isDirectory($dir)) {
        File::deleteDirectory($dir);
    }
};

beforeEach(function () use ($cleanupDtoTempDir): void {
    $cleanupDtoTempDir();
});

afterEach(function () use ($cleanupDtoTempDir): void {
    $cleanupDtoTempDir();
});

/**
 * @param  array<string, mixed>  $parameters
 */
function runDtoArtisan(TestCase $test, string $command, array $parameters = []): PendingCommand
{
    $pending = $test->artisan($command, $parameters);
    assert($pending instanceof PendingCommand);

    return $pending;
}

it('scaffolds a showcase DTO with all allowed types when --fields is omitted and enforces DTO suffix', function (): void {
    /** @var TestCase $this */
    runDtoArtisan($this, 'usim:dto', [
        'name' => 'Testing/DtoTemp/Catalog/Product',
    ])
        ->expectsOutputToContain("DTO 'App\\DTOs\\Testing\\DtoTemp\\Catalog\\ProductDTO' created:")
        ->assertSuccessful();

    $dtoPath = app_path('DTOs/Testing/DtoTemp/Catalog/ProductDTO.php');
    expect(File::exists($dtoPath))->toBeTrue();

    $content = File::get($dtoPath);
    expect($content)
        ->toContain('namespace App\\DTOs\\Testing\\DtoTemp\\Catalog;')
        ->toContain('final readonly class ProductDTO implements Arrayable')
        ->toContain("#[CrudField(type: 'image')]")
        ->toContain("#[CrudField(type: 'email')]")
        ->toContain("#[CrudField(type: 'password')]")
        ->toContain("#[CrudField(type: 'url')]")
        ->toContain("#[CrudField(type: 'tel')]")
        ->toContain("#[CrudField(type: 'date')]")
        ->toContain("#[CrudField(type: 'datetime')]")
        ->toContain("#[CrudField(type: 'time')]")
        ->toContain("#[CrudField(type: 'color')]")
        ->toContain("#[CrudField(type: 'textarea')]")
        ->toContain("#[CrudField(type: 'richtext')]")
        ->toContain("#[CrudField(type: 'label', readonly: true, variant: 'badge', style: 'info')]")
        ->toContain("#[CrudField(type: 'enum', enum: Style::class)]")
        ->toContain('#[BelongsTo(Listable::class)]')
        ->toContain('#[BelongsToMany(Listable::class)]')
        ->toContain('public int $quantity = 0,')
        ->toContain('public float $price = 0.0,')
        ->toContain('public bool $active = true,')
        ->toContain('public ?string $nickname = null,');

    require_once $dtoPath;

    /** @var class-string<Arrayable<string, mixed>> $fqcn */
    $fqcn = 'App\\DTOs\\Testing\\DtoTemp\\Catalog\\ProductDTO';
    $instance = $fqcn::fromArray([
        'id' => 7,
        'image' => 'hero.png',
        'name' => 'Widget',
        'nickname' => 'Wdg',
        'email' => 'widget@example.com',
        'password' => 'secret',
        'description' => 'All-types showcase',
        'quantity' => 5,
        'price' => 12.5,
        'active' => false,
        'relatedId' => 'cat-1',
        'relatedIds' => ['t1', 't2'],
    ]);

    expect($instance)->toBeInstanceOf(Arrayable::class);
    $array = $instance->toArray();
    expect($array['id'])->toBe(7);
    expect($array['name'])->toBe('Widget');
    expect($array['quantity'])->toBe(5);
    expect($array['price'])->toBe(12.5);
    expect($array['active'])->toBeFalse();
    expect($array['relatedId'])->toBe('cat-1');
    expect($array['relatedIds'])->toBe(['t1', 't2']);

    $retagged = $instance->withId(99);
    expect($retagged->toArray()['id'])->toBe(99);
});

it('avoids duplicating the DTO suffix regardless of input casing', function (string $inputName, string $expectedClass): void {
    /** @var TestCase $this */
    runDtoArtisan($this, 'usim:dto', [
        'name' => "Testing/DtoTemp/{$inputName}",
        '--fields' => 'code:string,active:bool',
    ])->assertSuccessful();

    $expectedPath = app_path("DTOs/Testing/DtoTemp/{$expectedClass}.php");
    expect(File::exists($expectedPath))->toBeTrue();
    expect(File::get($expectedPath))->toContain("final readonly class {$expectedClass} implements Arrayable");
})->with([
    'plain name' => ['Order', 'OrderDTO'],
    'uppercase DTO suffix' => ['InvoiceDTO', 'InvoiceDTO'],
    'mixed-case Dto suffix' => ['CustomerDto', 'CustomerDTO'],
    'snake_case dto suffix' => ['payment_dto', 'PaymentDTO'],
    'kebab-case dto suffix' => ['shipment-dto', 'ShipmentDTO'],
]);

it('scaffolds a custom DTO from --fields with relations and respects --force', function (): void {
    /** @var TestCase $this */
    runDtoArtisan($this, 'usim:dto', [
        'name' => 'Testing/DtoTemp/ArticleDTO',
        '--fields' => 'cover:image,title:string,views:int,rating:float?,published:bool,authorId:one(Blog/AuthorService),tagIds:many(Blog/TagService)',
    ])->assertSuccessful();

    $dtoPath = app_path('DTOs/Testing/DtoTemp/ArticleDTO.php');
    expect(File::exists($dtoPath))->toBeTrue();

    $content = File::get($dtoPath);
    expect($content)
        ->toContain('use '.BelongsTo::class.';')
        ->toContain('use '.BelongsToMany::class.';')
        ->toContain('use '.CrudField::class.';')
        ->toContain('use App\\Services\\Blog\\AuthorService;')
        ->toContain('use App\\Services\\Blog\\TagService;')
        ->toContain('public int $views = 0,')
        ->toContain('public ?float $rating = null,')
        ->toContain('public bool $published = true,');

    // Without --force, refuses to overwrite
    runDtoArtisan($this, 'usim:dto', [
        'name' => 'Testing/DtoTemp/ArticleDTO',
        '--fields' => 'title:string',
    ])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    // With --force, overwrites cleanly
    runDtoArtisan($this, 'usim:dto', [
        'name' => 'Testing/DtoTemp/ArticleDTO',
        '--fields' => 'title:string',
        '--force' => true,
    ])->assertSuccessful();

    expect(File::get($dtoPath))
        ->toContain("public string \$title = '',")
        ->not->toContain('public int $views');
});

it('fails fast without writing files when --fields is malformed in both usim:dto and usim:crud', function (): void {
    /** @var TestCase $this */
    runDtoArtisan($this, 'usim:dto', [
        'name' => 'Testing/DtoTemp/Broken',
        '--fields' => 'price:flaot,name:string',
    ])
        ->expectsOutputToContain('Unsupported field type [flaot]')
        ->assertFailed();

    expect(File::exists(app_path('DTOs/Testing/DtoTemp/BrokenDTO.php')))->toBeFalse();

    runDtoArtisan($this, 'usim:crud', [
        'name' => 'Testing/DtoTemp/BrokenManager',
        '--with-stack' => 'json',
        '--fields' => 'categoryId:one(Catalog/CategoryService',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('Unbalanced opening parenthesis')
        ->assertFailed();
});
