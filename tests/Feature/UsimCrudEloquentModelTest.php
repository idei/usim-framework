<?php

declare(strict_types=1);

use Idei\Usim\Components\Input;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\RichText;
use Idei\Usim\Components\Select;
use Idei\Usim\Screen;
use Idei\Usim\Testing\ScreenTestHarness;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Tests\Fixtures\Crud\FixtureArticleModel;
use Tests\Fixtures\Crud\FixtureArticleStatus;
use Tests\Fixtures\Crud\FixtureCategoryModel;
use Tests\Fixtures\Crud\FixtureTagModel;
use Tests\Fixtures\Crud\FixtureUnmigratedModel;
use Tests\TestCase;

$cleanupEloquentCrudTemp = static function (): void {
    $dirs = [
        app_path('UI/Screens/Testing/EloquentTemp'),
        app_path('UI/Requests/Testing/EloquentTemp'),
        app_path('DTOs/Testing/EloquentTemp'),
        app_path('Contracts/Repositories/Testing/EloquentTemp'),
        app_path('Repositories/Testing/EloquentTemp'),
        app_path('Services/Testing/EloquentTemp'),
        lang_path('es/screens/testing/eloquent_temp'),
        lang_path('en/screens/testing/eloquent_temp'),
        lang_path('es/requests/testing/eloquent_temp'),
        lang_path('en/requests/testing/eloquent_temp'),
        base_path('tests/Feature/Testing/EloquentTemp'),
    ];

    foreach ($dirs as $dir) {
        if (File::isDirectory($dir)) {
            File::deleteDirectory($dir);
        }
    }
};

$dropFixtureTables = static function (): void {
    Schema::dropIfExists('fixture_article_tag');
    Schema::dropIfExists('fixture_articles');
    Schema::dropIfExists('fixture_tags');
    Schema::dropIfExists('fixture_categories');
};

beforeEach(function () use ($cleanupEloquentCrudTemp, $dropFixtureTables): void {
    $cleanupEloquentCrudTemp();
    $dropFixtureTables();

    Schema::create('fixture_categories', static function (Blueprint $table): void {
        $table->id();
        $table->string('code', 40);
        $table->string('name', 120);
        $table->timestamps();
    });

    Schema::create('fixture_tags', static function (Blueprint $table): void {
        $table->id();
        $table->string('name', 80);
        $table->timestamps();
    });

    Schema::create('fixture_articles', static function (Blueprint $table): void {
        $table->id();
        $table->string('cover')->nullable();
        $table->string('title', 120);
        $table->text('body');
        $table->integer('views')->default(0);
        $table->float('rating')->nullable();
        $table->boolean('is_featured')->default(false);
        $table->date('published_at')->nullable();
        $table->string('status', 32)->default('draft');
        $table->foreignId('category_id')->constrained('fixture_categories');
        $table->string('secret_hash')->nullable();
        $table->timestamps();
    });

    Schema::create('fixture_article_tag', static function (Blueprint $table): void {
        $table->unsignedBigInteger('article_id');
        $table->unsignedBigInteger('tag_id');
    });
});

afterEach(function () use ($cleanupEloquentCrudTemp, $dropFixtureTables): void {
    $cleanupEloquentCrudTemp();
    $dropFixtureTables();
});

/**
 * @param  array<string, mixed>  $parameters
 */
function runEloquentCrudArtisan(TestCase $test, string $command, array $parameters = []): PendingCommand
{
    $pending = $test->artisan($command, $parameters);
    assert($pending instanceof PendingCommand);

    return $pending;
}

it('scaffolds full Clean Architecture stack from an Eloquent Model and runs complete CRUD lifecycle against SQLite', function (): void {
    /** @var TestCase $this */
    $catNews = FixtureCategoryModel::query()->create(['code' => 'NEWS', 'name' => 'News']);
    $catTech = FixtureCategoryModel::query()->create(['code' => 'TECH', 'name' => 'Technology']);
    $tagLaravel = FixtureTagModel::query()->create(['name' => 'Laravel']);
    $tagUsim = FixtureTagModel::query()->create(['name' => 'USIM']);

    $catNewsId = $catNews->getKey();
    $catTechId = $catTech->getKey();
    $tagLaravelId = $tagLaravel->getKey();
    $tagUsimId = $tagUsim->getKey();
    assert(is_int($catNewsId) && is_int($catTechId) && is_int($tagLaravelId) && is_int($tagUsimId));

    $article = FixtureArticleModel::query()->create([
        'cover' => null,
        'title' => 'Intro to USIM',
        'body' => '<p>Hello USIM</p>',
        'views' => 42,
        'rating' => 4.8,
        'is_featured' => true,
        'published_at' => '2026-05-10',
        'status' => FixtureArticleStatus::PUBLISHED,
        'category_id' => $catNewsId,
        'secret_hash' => 'internal-secret',
    ]);
    $articleId = $article->getKey();
    assert(is_int($articleId));
    $article->tags()->sync([$tagLaravelId]);

    runEloquentCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/EloquentTemp/ArticleManager',
        '--model' => FixtureArticleModel::class,
        '--fields' => 'body:richtext,auditBadge:badge',
        '--except' => 'rating',
        '--visibility' => 'public',
        '--no-test' => true,
    ])
        ->expectsOutputToContain('Eloquent Repository created:')
        ->expectsOutputToContain('Lookup Service created:')
        ->assertSuccessful();

    $dtoPath = app_path('DTOs/Testing/EloquentTemp/ArticleDTO.php');
    $repoInterfacePath = app_path('Contracts/Repositories/Testing/EloquentTemp/ArticleRepositoryInterface.php');
    $repoEloquentPath = app_path('Repositories/Testing/EloquentTemp/EloquentArticleRepository.php');
    $servicePath = app_path('Services/Testing/EloquentTemp/ArticleService.php');
    $catLookupPath = app_path('Services/Testing/EloquentTemp/FixtureCategoryModelLookupService.php');
    $tagLookupPath = app_path('Services/Testing/EloquentTemp/FixtureTagModelLookupService.php');
    $requestPath = app_path('UI/Requests/Testing/EloquentTemp/SaveArticleManagerRequest.php');
    $screenPath = app_path('UI/Screens/Testing/EloquentTemp/ArticleManager.php');
    $yamlPath = app_path('UI/Screens/Testing/EloquentTemp/article-manager.layout.yaml');

    foreach ([
        $dtoPath,
        $repoInterfacePath,
        $repoEloquentPath,
        $servicePath,
        $catLookupPath,
        $tagLookupPath,
        $requestPath,
        $screenPath,
    ] as $file) {
        expect(File::exists($file))->toBeTrue();
        require_once $file;
    }

    $requestContent = File::get($requestPath);
    expect($requestContent)
        ->toContain('Rule::enum(FixtureArticleStatus::class)')
        ->toContain("'categoryId' => 'required|exists:fixture_categories,id'")
        ->toContain("'title' => 'required|string|max:255'");
    expect($requestContent)->not()->toContain('secretHash');
    expect($requestContent)->not()->toContain('rating');
    expect($requestContent)->not()->toContain('lbl_audit_badge');

    $yamlContent = File::get($yamlPath);
    expect($yamlContent)
        ->toContain('img_cover:')
        ->toContain('rte_body:')
        ->toContain('sel_status:')
        ->toContain('sel_category_id:')
        ->toContain('lst_tag_ids:')
        ->toContain('lbl_audit_badge:');
    expect($yamlContent)->not()->toContain('secret_hash');
    expect($yamlContent)->not()->toContain('rating');

    $screenFqcn = 'App\\UI\\Screens\\Testing\\EloquentTemp\\ArticleManager';
    assert(is_subclass_of($screenFqcn, Screen::class));

    // 1. Initial render -> LookupService populates 1:N Select, BackedEnum populates status Select, DB rows populate ItemList
    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $catSelect = $harness->getComponent('sel_category_id');
    $statusSelect = $harness->getComponent('sel_status');
    $masterList = $harness->getComponent('lst_items');
    assert($catSelect instanceof Select);
    assert($statusSelect instanceof Select);
    assert($masterList instanceof ItemList);

    expect($catSelect->get('options'))->toBeArray()->toHaveCount(2);
    expect($statusSelect->get('options'))->toBeArray()->toHaveCount(3);
    expect($masterList->get('items'))->toBeArray()->toHaveCount(1);

    // 2. Select persisted article -> Hydrates RichText, Date, Enum, BelongsTo, and BelongsToMany
    $harness->call('item_selected', ['selected' => [$articleId]]);
    $titleInput = $harness->getComponent('input_title');
    $bodyRte = $harness->getComponent('rte_body');
    $pubDate = $harness->getComponent('input_published_at');
    $statusSelectAfter = $harness->getComponent('sel_status');
    $catSelectAfter = $harness->getComponent('sel_category_id');
    $tagsList = $harness->getComponent('lst_tag_ids');
    assert($titleInput instanceof Input);
    assert($bodyRte instanceof RichText);
    assert($pubDate instanceof Input);
    assert($statusSelectAfter instanceof Select);
    assert($catSelectAfter instanceof Select);
    assert($tagsList instanceof ItemList);

    expect($titleInput->get('value'))->toBe('Intro to USIM');
    expect($bodyRte->get('value'))->toBe('<p>Hello USIM</p>');
    expect($pubDate->get('value'))->toBe('2026-05-10');
    expect($statusSelectAfter->get('value'))->toBe('published');
    expect($catSelectAfter->get('value'))->toBe((string) $catNewsId);
    expect($tagsList->get('selected_items'))->toBe([$tagLaravelId]);

    // 3. Direct-edit save -> Updates SQLite row & syncs M:N pivot table
    $harness->call('save_detail', [
        'input_title' => 'USIM 2.28 Eloquent Guide',
        'rte_body' => '<p>Updated RichText</p>',
        'input_views' => '100',
        'chk_is_featured' => false,
        'input_published_at' => '2026-06-01',
        'sel_status' => FixtureArticleStatus::ARCHIVED->value,
        'sel_category_id' => (string) $catTechId,
        'lst_tag_ids' => [$tagLaravelId, $tagUsimId],
    ]);

    $fresh = FixtureArticleModel::query()->with('tags')->find($articleId);
    assert($fresh instanceof FixtureArticleModel);
    expect($fresh->getAttribute('title'))->toBe('USIM 2.28 Eloquent Guide');
    expect($fresh->getAttribute('body'))->toBe('<p>Updated RichText</p>');
    expect($fresh->getAttribute('views'))->toBe(100);
    expect($fresh->getAttribute('is_featured'))->toBeFalse();
    expect($fresh->getAttribute('status'))->toBe(FixtureArticleStatus::ARCHIVED);
    expect($fresh->getAttribute('category_id'))->toBe($catTechId);
    expect($fresh->tags()->pluck('fixture_tags.id')->all())->toEqualCanonicalizing([$tagLaravelId, $tagUsimId]);

    // 4. Create new article -> Inserts into SQLite & syncs tags
    $harness->click('btn_new');
    $harness->call('save_detail', [
        'input_title' => 'Second Article',
        'rte_body' => '<p>Created via Screen</p>',
        'input_views' => '5',
        'chk_is_featured' => true,
        'input_published_at' => '',
        'sel_status' => FixtureArticleStatus::DRAFT->value,
        'sel_category_id' => (string) $catNewsId,
        'lst_tag_ids' => [$tagUsimId],
    ]);

    expect(FixtureArticleModel::query()->count())->toBe(2);

    // 5. Delete newly created article -> Removes row from SQLite
    $harness->click('btn_delete');
    $harness->call('confirm_delete');
    expect(FixtureArticleModel::query()->count())->toBe(1);
});

it('auto-infers screen name from --model and falls back to $fillable/$casts when table is not migrated yet', function (): void {
    /** @var TestCase $this */
    runEloquentCrudArtisan($this, 'usim:crud', [
        '--model' => FixtureUnmigratedModel::class,
        '--dry-run' => true,
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('Fields: code:text, title:text, active:checkbox, status:enum')
        ->expectsOutputToContain('EloquentFixtureUnmigratedModelRepository.php')
        ->expectsOutputToContain('FixtureUnmigratedModelManager.php')
        ->assertSuccessful();
});

it('supports php artisan usim:dto --model with partial --fields overrides and --except exclusions', function (): void {
    /** @var TestCase $this */
    runEloquentCrudArtisan($this, 'usim:dto', [
        'name' => 'Testing/EloquentTemp/Article',
        '--model' => FixtureArticleModel::class,
        '--fields' => 'body:richtext',
        '--except' => 'rating',
    ])->assertSuccessful();

    $dtoPath = app_path('DTOs/Testing/EloquentTemp/ArticleDTO.php');
    expect(File::exists($dtoPath))->toBeTrue();

    $content = File::get($dtoPath);
    expect($content)
        ->toContain("#[CrudField(type: 'richtext')]")
        ->toContain("#[CrudField(type: 'enum', enum: FixtureArticleStatus::class)]")
        ->toContain("#[CrudField(type: 'image')]")
        ->toContain("#[CrudField(type: 'date')]")
        ->toContain('#[BelongsTo(FixtureCategoryModelLookupService::class)]')
        ->toContain('#[BelongsToMany(FixtureTagModelLookupService::class)]');
    expect($content)->not()->toContain('$rating');
    expect($content)->not()->toContain('$secretHash');
});

it('rejects combining --model with --with-stack cleanly', function (): void {
    /** @var TestCase $this */
    runEloquentCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/EloquentTemp/ConflictManager',
        '--model' => FixtureArticleModel::class,
        '--with-stack' => 'json',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('cannot be combined')
        ->assertFailed();
});
