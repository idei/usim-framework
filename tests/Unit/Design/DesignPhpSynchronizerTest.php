<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignPhpSynchronizer;
use Idei\Usim\Design\LayoutAstNormalizer;
use Illuminate\Filesystem\Filesystem;

test('DesignPhpSynchronizer adds missing Screen PHP properties, button action stubs, and UIRequest rules', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-sync-'.uniqid());
    $fs->ensureDirectoryExists($tmpDir);

    $screenPath = $tmpDir.'/SampleScreen.php';
    $requestPath = $tmpDir.'/SampleRequest.php';

    $fs->put($screenPath, <<<'PHP'
<?php

declare(strict_types=1);

namespace App\UI\Screens\Demo;

use Idei\Usim\Components\Input;
use Idei\Usim\Screen;

class SampleScreen extends Screen
{
    protected Input $input_title;

    public function onExistingAction(array $params = []): void
    {
        // existing logic preserved
    }
}
PHP);

    $fs->put($requestPath, <<<'PHP'
<?php

declare(strict_types=1);

namespace App\UI\Requests\Demo;

use Idei\Usim\Http\Requests\UIRequest;

class SampleRequest extends UIRequest
{
    protected array $map = [
        'title' => 'input_title',
    ];

    public function rules(): array
    {
        return [
            'title' => ['required', 'string'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'Title',
        ];
    }
}
PHP);

    $yaml = <<<'YAML'
name: sample_wrapper
appearance: card
grid:
  cols: [1fr]
  gap: m
  children:
    - input_title: { label: "Title", required: true }
    - input_contact_email: { label: "Contact Email", type: email, required: true }
    - txt_notes: { label: "Notes", rows: 3 }
    - btn_send_report: { label: "Send Report", style: primary, action: send_report }
    - btn_existing: { label: "Keep", style: secondary, action: existing_action }
YAML;

    try {
        $normalizer = new LayoutAstNormalizer;
        $sync = new DesignPhpSynchronizer($fs);
        $ast = $normalizer->parseYamlToAst($yaml);

        $plan = $sync->analyze($ast, $screenPath, $requestPath);

        $propNames = array_column($plan['missing_properties'], 'name');
        expect($propNames)->toContain('input_contact_email', 'txt_notes', 'btn_send_report', 'btn_existing')
            ->and($propNames)->not->toContain('input_title');

        $handlerMethods = array_column($plan['missing_handlers'], 'method');
        expect($handlerMethods)->toBe(['onSendReport']);

        $requestKeys = array_column($plan['missing_request_fields'], 'field_key');
        expect($requestKeys)->toBe(['contact_email', 'notes']);

        $patchedScreen = $sync->buildPatchedScreenPhp($ast, $screenPath, syncProperties: true, syncHandlers: true);
        expect($patchedScreen)->not->toBeNull()
            ->and($patchedScreen)->toContain('use Idei\Usim\Components\Textarea;')
            ->and($patchedScreen)->toContain('use Idei\Usim\Components\Button;')
            ->and($patchedScreen)->toContain('protected Input $input_contact_email;')
            ->and($patchedScreen)->toContain('protected Textarea $txt_notes;')
            ->and($patchedScreen)->toContain('protected Button $btn_send_report;')
            ->and($patchedScreen)->toContain('public function onSendReport(array $params = []): void')
            ->and($patchedScreen)->toContain('// existing logic preserved');

        $patchedRequest = $sync->buildPatchedRequestPhp($ast, $screenPath, $requestPath);
        expect($patchedRequest)->not->toBeNull()
            ->and($patchedRequest)->toContain("'contact_email' => 'input_contact_email',")
            ->and($patchedRequest)->toContain("'contact_email' => ['required', 'email'],")
            ->and($patchedRequest)->toContain("'contact_email' => 'Contact Email',")
            ->and($patchedRequest)->toContain("'notes' => 'txt_notes',")
            ->and($patchedRequest)->toContain("'notes' => ['nullable', 'string'],");
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});

test('DesignPhpSynchronizer removes unused orphaned UIElement properties and warns about referenced ones', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-sync-orphans-'.uniqid());
    $fs->ensureDirectoryExists($tmpDir);

    $screenPath = $tmpDir.'/OrphanScreen.php';

    $fs->put($screenPath, <<<'PHP'
<?php

declare(strict_types=1);

namespace App\UI\Screens\Demo;

use Idei\Usim\Components\Container;
use Idei\Usim\Components\Image;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screen;

class OrphanScreen extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    protected string $state_note = '';

    protected NewLabel $lbl_old_title;

    protected Image $img_unused_logo;

    protected NewLabel $lbl_status;

    protected Input $input_name;

    protected Container $dynamic_box;

    protected function startingUI(): Container
    {
        $this->dynamic_box = new Container('dynamic_box');
        $this->lbl_status->text('Ready');

        return $this->layoutContainer();
    }
}
PHP);

    $previousYaml = <<<'YAML'
name: orphan_wrapper
appearance: card
grid:
  cols: [1fr]
  gap: m
  children:
    - lbl_old_title: { text: "Old" }
    - img_unused_logo: { src: "/images/logo.png" }
    - lbl_status: { text: "Status" }
    - input_name: { label: "Name" }
YAML;

    $nextYaml = <<<'YAML'
name: orphan_wrapper
appearance: card
grid:
  cols: [1fr]
  gap: m
  children:
    - lbl_new_title: { text: "New" }
    - input_name: { label: "Name" }
YAML;

    try {
        $normalizer = new LayoutAstNormalizer;
        $sync = new DesignPhpSynchronizer($fs);
        $previousAst = $normalizer->parseYamlToAst($previousYaml);
        $nextAst = $normalizer->parseYamlToAst($nextYaml);

        $plan = $sync->analyze($nextAst, $screenPath, null, $previousAst);

        $removableNames = array_column($plan['removable_properties'], 'name');
        expect($removableNames)->toBe(['lbl_old_title', 'img_unused_logo']);

        $referenced = $plan['referenced_orphan_properties'];
        expect($referenced)->toHaveCount(1)
            ->and($referenced[0]['name'])->toBe('lbl_status')
            ->and($referenced[0]['methods'])->toBe(['startingUI']);

        // When removeOrphanedProperties is false, orphaned properties are preserved
        $patchedKeep = $sync->buildPatchedScreenPhp(
            ast: $nextAst,
            screenPhpPath: $screenPath,
            syncProperties: true,
            syncHandlers: true,
            previousAst: $previousAst,
            removeOrphanedProperties: false,
        );
        expect($patchedKeep)->not->toBeNull()
            ->and($patchedKeep)->toContain('protected NewLabel $lbl_old_title;')
            ->and($patchedKeep)->toContain('protected Image $img_unused_logo;')
            ->and($patchedKeep)->toContain('protected NewLabel $lbl_new_title;');

        // Default removes unused orphans + truly unused imports (Image), keeps NewLabel (still used by lbl_new_title & lbl_status)
        $patched = $sync->buildPatchedScreenPhp(
            ast: $nextAst,
            screenPhpPath: $screenPath,
            syncProperties: true,
            syncHandlers: true,
            previousAst: $previousAst,
            removeOrphanedProperties: true,
        );
        expect($patched)->not->toBeNull()
            ->and($patched)->not->toContain('protected NewLabel $lbl_old_title;')
            ->and($patched)->not->toContain('protected Image $img_unused_logo;')
            ->and($patched)->not->toContain('use Idei\Usim\Components\Image;')
            ->and($patched)->toContain('use Idei\Usim\Components\NewLabel;')
            ->and($patched)->toContain('protected NewLabel $lbl_new_title;')
            ->and($patched)->toContain('protected NewLabel $lbl_status;')
            ->and($patched)->toContain('protected Container $dynamic_box;')
            ->and($patched)->toContain('protected string $state_note = \'\';');
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});

test('DesignPhpSynchronizer keeps imports outside class body and recognizes trait-provided properties and handlers', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-sync-traits-'.uniqid());
    $fs->ensureDirectoryExists($tmpDir);

    $screenPath = $tmpDir.'/TraitScreen.php';

    $fs->put($screenPath, <<<'PHP'
<?php

declare(strict_types=1);

namespace App\UI\Screens\Editorial;

use Idei\Usim\Components\Button;
use Idei\Usim\Concerns\InteractsWithMasterDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Screen;

class TraitScreen extends Screen
{
    use InteractsWithMasterDetail;

    protected Button $btn_new;

    protected function detailService(): Detailable
    {
        throw new \RuntimeException('stub');
    }

    protected function hydrateDetailFields(object $dto): void {}
}
PHP);

    $yaml = <<<'YAML'
name: trait_wrapper
appearance: plain
grid:
  cols: [1fr]
  gap: m
  children:
    - lbl_detail_heading: { font_weight: bold }
    - lbl_empty_title: { size: xl }
    - btn_new: { style: primary, action: start_create }
    - btn_cancel: { style: secondary, action: cancel_detail }
    - btn_delete: { style: danger, action: request_delete }
    - btn_refresh: { icon: refresh, action: refresh }
    - btn_publish: { style: primary, action: publish_now }
YAML;

    try {
        $normalizer = new LayoutAstNormalizer;
        $sync = new DesignPhpSynchronizer($fs);
        $ast = $normalizer->parseYamlToAst($yaml);

        $plan = $sync->analyze($ast, $screenPath);

        $propNames = array_column($plan['missing_properties'], 'name');
        expect($propNames)->not->toContain('lbl_detail_heading')
            ->and($propNames)->toContain('lbl_empty_title', 'btn_cancel', 'btn_delete', 'btn_refresh', 'btn_publish');

        $handlerMethods = array_column($plan['missing_handlers'], 'method');
        expect($handlerMethods)->toBe(['onPublishNow']);

        $patched = $sync->buildPatchedScreenPhp($ast, $screenPath, syncProperties: true, syncHandlers: true);
        expect($patched)->not->toBeNull();

        $importPos = strpos($patched, 'use Idei\Usim\Components\NewLabel;');
        $classPos = strpos($patched, 'class TraitScreen extends Screen');
        $traitUsePos = strpos($patched, 'use InteractsWithMasterDetail;');

        expect($importPos)->not->toBeFalse()
            ->and($classPos)->not->toBeFalse()
            ->and($traitUsePos)->not->toBeFalse()
            ->and($importPos)->toBeLessThan($classPos)
            ->and($patched)->toContain('public function onPublishNow(array $params = []): void')
            ->and($patched)->not->toContain('public function onStartCreate(')
            ->and($patched)->not->toContain('public function onCancelDetail(')
            ->and($patched)->not->toContain('public function onRequestDelete(')
            ->and($patched)->not->toContain('public function onRefresh(');

        // Verify the patched PHP file is syntactically valid
        $checkPath = $tmpDir.'/TraitScreenPatched.php';
        $fs->put($checkPath, $patched);
        exec('php -l '.escapeshellarg($checkPath), $lintOut, $lintCode);
        expect($lintCode)->toBe(0);
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});
