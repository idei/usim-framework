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
