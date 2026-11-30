<?php

declare(strict_types=1);

use App\Models\User;
use App\UI\Screens\Catalog\ProductManager;
use Idei\Usim\Components\Uploader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('uploads, confirms, serves, and emits reactive Image + Uploader reset diffs in scaffolded Master-Detail CRUD', function (): void {
    /** @var Tests\TestCase $this */
    if (! class_exists(ProductManager::class)) {
        $this->markTestSkipped('Catalog/ProductManager is not scaffolded in this workspace.');
    }

    app(\Idei\Usim\Support\RoleAndPermissionSyncService::class)->sync();
    $this->loginAs('root');

    // Isolate JSON repository to a temp file so tests never mutate workspace products.json
    $tmpJsonPath = sys_get_temp_dir().'/usim-test-products-'.uniqid().'.json';
    app()->bind(
        \App\Contracts\Repositories\Catalog\ProductRepositoryInterface::class,
        static fn (): \App\Repositories\Catalog\JsonProductRepository => new \App\Repositories\Catalog\JsonProductRepository($tmpJsonPath)
    );

    try {
        // 1. Upload temporary PNG via POST /api/upload/temporary
        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
        expect($pngBinary)->toBeString();

        $tempFile = UploadedFile::fake()->createWithContent('product-cover.png', (string) $pngBinary);
        $uploadResponse = $this->postJson('/api/upload/temporary', [
            'file' => $tempFile,
            'component_id' => '999999',
        ]);

        $uploadResponse->assertOk()->assertJsonPath('success', true);
        $tempId = $uploadResponse->json('data.temp_id');
        expect($tempId)->toBeString()->not->toBeEmpty();

        // 2. Render ProductManager and select first product -> emits img_image + upl_image reset_version diff
        $ui = uiScenario($this, ProductManager::class, ['reset' => true]);
        $imgId = $ui->component('img_image')->id();
        $uplId = $ui->component('upl_image')->id();

        $selectResp = $ui->action('lst_items', 'item_selected', ['selected' => [1]]);
        $selectResp->assertOk();
        expect($selectResp->json("{$uplId}.reset_version"))->toBeGreaterThanOrEqual(1);

        // 3. Save product with upl_image_temp_ids -> persists file, updates img_image src diff, increments upl_image reset_version
        $saveResp = $ui->action('btn_save', 'save_detail', [
            'input_sku' => 'TEST-IMG-001',
            'input_name' => 'Producto Con Imagen',
            'input_price' => '199.50',
            'chk_active' => true,
            'sel_category_id' => '1',
            'lst_tag_ids' => ['1'],
            'txt_notes' => 'Test image persistence',
            'upl_image_temp_ids' => json_encode([$tempId]),
        ]);
        $saveResp->assertOk();

        $updatedSrc = $saveResp->json("{$imgId}.src");
        expect($updatedSrc)->toBeString()->toContain('/files/uploads/images/');
        expect($saveResp->json("{$uplId}.reset_version"))->toBeGreaterThanOrEqual(2);

        // 4. Verify stored file is served with HTTP 200 and image/png MIME type
        $relativePath = ltrim((string) parse_url((string) $updatedSrc, PHP_URL_PATH), '/');
        expect($relativePath)->toStartWith('files/uploads/images/');

        $serveResp = $this->get('/'.$relativePath);
        $serveResp->assertOk();
        expect($serveResp->headers->get('Content-Type'))->toBe('image/png');

        // Clean up test file from storage
        $diskPath = substr($relativePath, strlen('files/'));
        $uploadDisk = is_string(config('usim.upload_disk')) ? config('usim.upload_disk') : 'local';
        Storage::disk($uploadDisk)->delete($diskPath);
        DB::table('temporary_uploads')->where('id', $tempId)->delete();
    } finally {
        @unlink($tmpJsonPath);
    }
});

it('increments reset_version monotonically when calling Uploader::clear()', function (): void {
    $uploader = new Uploader('upl_test');
    $initial = $uploader->toJson()[$uploader->getId()];
    expect($initial['reset_version'] ?? null)->toBe(0);

    $uploader->clear();
    $afterFirst = $uploader->toJson()[$uploader->getId()];
    expect($afterFirst['reset_version'] ?? null)->toBe(1)
        ->and($afterFirst['existing_file'] ?? null)->toBeNull();

    $uploader->clear();
    $afterSecond = $uploader->toJson()[$uploader->getId()];
    expect($afterSecond['reset_version'] ?? null)->toBe(2);
});
