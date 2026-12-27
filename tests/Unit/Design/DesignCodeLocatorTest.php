<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignCodeLocator;
use Idei\Usim\Design\DesignEditorLinker;
use Idei\Usim\Design\DesignPhpSynchronizer;
use Illuminate\Filesystem\Filesystem;

test('DesignCodeLocator finds property, method with body, empty method, class, yaml node, and request rules/map', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-code-locator-'.uniqid());
    $fs->ensureDirectoryExists($tmpDir);

    $screenPath = $tmpDir.'/SampleScreen.php';
    $requestPath = $tmpDir.'/SampleRequest.php';
    $yamlPath = $tmpDir.'/sample.layout.yaml';

    $fs->put($screenPath, <<<'PHP'
<?php

declare(strict_types=1);

namespace App\UI\Screens\Demo;

use Idei\Usim\Components\Input;
use Idei\Usim\Screen;

class SampleScreen extends Screen
{
    protected Input $input_title;

    public function onSave(array $params = []): void
    {
        $ok = true;
    }

    public function onEmpty(array $params = []): void
    {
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
        'mapped_only' => 'input_mapped_only',
    ];

    public function rules(): array
    {
        return [
            'title' => ['required', 'string'],
        ];
    }
}
PHP);

    $fs->put($yamlPath, <<<'YAML'
name: sample_wrapper
grid:
  cols: [1fr]
  children:
    - input_title: { label: Title }
    - btn_save: { label: Save, action: save }
YAML);

    try {
        $locator = new DesignCodeLocator($fs);

        $classLoc = $locator->locateClass($screenPath);
        expect($classLoc)->toBe(['file' => $screenPath, 'line' => 10, 'column' => 1]);

        $propLoc = $locator->locateProperty($screenPath, 'input_title');
        expect($propLoc)->toBe(['file' => $screenPath, 'line' => 12, 'column' => 5]);

        $saveLoc = $locator->locateMethod($screenPath, 'onsave');
        expect($saveLoc)->toBe(['file' => $screenPath, 'line' => 16, 'column' => 9]);

        $emptyLoc = $locator->locateMethod($screenPath, 'onEmpty');
        expect($emptyLoc)->toBe(['file' => $screenPath, 'line' => 20, 'column' => 5]);

        $yamlLoc = $locator->locateYamlNode($yamlPath, 'btn_save');
        expect($yamlLoc)->toBe(['file' => $yamlPath, 'line' => 6, 'column' => 7]);

        $ruleLoc = $locator->locateRequestField($requestPath, 'input_title');
        expect($ruleLoc)->toBe(['file' => $requestPath, 'line' => 19, 'column' => 13]);

        $mapLoc = $locator->locateRequestField($requestPath, 'input_mapped_only');
        expect($mapLoc)->toBe(['file' => $requestPath, 'line' => 13, 'column' => 9]);

        expect($locator->locateProperty($screenPath, 'missing_prop'))->toBeNull();
        expect($locator->locateMethod($screenPath, 'onMissing'))->toBeNull();
        expect($locator->locateYamlNode($yamlPath, 'missing_node'))->toBeNull();
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});

test('DesignPhpSynchronizer::ensureHandler creates handler stub once and returns null when already present', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-ensure-handler-'.uniqid());
    $fs->ensureDirectoryExists($tmpDir);

    $screenPath = $tmpDir.'/HandlerScreen.php';
    $fs->put($screenPath, <<<'PHP'
<?php

declare(strict_types=1);

namespace App\UI\Screens\Demo;

use Idei\Usim\Screen;

class HandlerScreen extends Screen
{
}
PHP);

    try {
        $sync = new DesignPhpSynchronizer($fs);

        $patched = $sync->ensureHandler($screenPath, 'publish_now', 'btn_publish');
        expect($patched)->not->toBeNull()
            ->and($patched)->toContain('public function onPublishNow(array $params = []): void')
            ->and($patched)->toContain("Handle 'publish_now' action triggered by \$btn_publish");

        $fs->put($screenPath, (string) $patched);

        expect($sync->ensureHandler($screenPath, 'publish_now', 'btn_publish'))->toBeNull();
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});

test('DesignEditorLinker::buildUrl supports presets, custom templates, and path mapping', function (): void {
    $linker = new DesignEditorLinker;

    config([
        'usim.design.editor' => 'vscode',
        'usim.design.editor_url_template' => null,
        'usim.design.editor_path_map' => null,
    ]);
    expect($linker->buildUrl('/workspaces/app/Foo.php', 12, 5))
        ->toBe('vscode://file/workspaces/app/Foo.php:12:5');

    config(['usim.design.editor' => 'phpstorm']);
    expect($linker->buildUrl('/workspaces/app/Foo.php', 12, 5))
        ->toBe('phpstorm://open?file='.rawurlencode('/workspaces/app/Foo.php').'&line=12');

    config([
        'usim.design.editor' => 'vscode',
        'usim.design.editor_path_map' => '/workspaces/app=/home/dev/app',
    ]);
    expect($linker->buildUrl('/workspaces/app/Foo.php', 20, 3))
        ->toBe('vscode://file/home/dev/app/Foo.php:20:3');

    config([
        'usim.design.editor_url_template' => 'myide://open/{file}:{line}?col={column}',
        'usim.design.editor_path_map' => null,
    ]);
    expect($linker->buildUrl('/tmp/Bar.php', 7, 2))
        ->toBe('myide://open//tmp/Bar.php:7?col=2');
});

test('DesignEditorLinker::open auto-detects live remote VS Code CLI socket, ignores dead sockets, and respects url mode', function (): void {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('Unix domain sockets are not supported on Windows.');
    }

    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/editor-remote-'.uniqid());
    $cliDir = $tmpDir.'/fake/bin/remote-cli';
    $fs->ensureDirectoryExists($cliDir);

    $outFile = $tmpDir.'/out.txt';
    $cliBin = $cliDir.'/code';
    $fs->put($cliBin, "#!/bin/sh\nprintf '%s\\n%s\\n' \"\$*\" \"\$VSCODE_IPC_HOOK_CLI\" > ".escapeshellarg($outFile)."\n");
    chmod($cliBin, 0755);

    $liveSockPath = $tmpDir.'/ipc-live.sock';
    $deadSockPath = $tmpDir.'/ipc-dead.sock';

    // Create a dead socket file (bound and immediately closed)
    $deadServer = @stream_socket_server('unix://'.$deadSockPath, $errno, $errstr);
    if (is_resource($deadServer)) {
        fclose($deadServer);
    } else {
        $fs->put($deadSockPath, '');
    }

    // Create a live socket server and keep it open during the test
    $liveServer = @stream_socket_server('unix://'.$liveSockPath, $errno, $errstr);
    expect(is_resource($liveServer))->toBeTrue();

    $prevHook = getenv('VSCODE_IPC_HOOK_CLI');
    $prevServerHook = $_SERVER['VSCODE_IPC_HOOK_CLI'] ?? null;
    putenv('VSCODE_IPC_HOOK_CLI');
    unset($_SERVER['VSCODE_IPC_HOOK_CLI']);

    try {
        config([
            'usim.design.editor_open_mode' => 'auto',
            'usim.design.editor_remote_cli' => null,
            'usim.design.editor_cli' => 'code --goto {path}:{line}:{column}',
        ]);

        // Ensure dead socket has a newer mtime than live socket so liveness check must skip it
        touch($liveSockPath, time() - 10);
        touch($deadSockPath, time());

        $linker = new DesignEditorLinker($tmpDir.'/ipc-*.sock', [$cliDir.'/code']);

        $result = $linker->open('/x/y.php', 3, 5);
        expect($result)->toBe(['opened_via' => 'cli', 'remote_session' => true]);
        expect($fs->exists($outFile))->toBeTrue();
        $out = $fs->get($outFile);
        expect($out)->toContain('--goto /x/y.php:3:5')
            ->and($out)->toContain($liveSockPath);

        // No remote session & no local CLI -> auto falls back to url
        $emptyLinker = new DesignEditorLinker($tmpDir.'/none-*.sock', [$tmpDir.'/none/code'], []);
        expect($emptyLinker->open('/x/y.php', 3, 5))
            ->toBe(['opened_via' => 'url', 'remote_session' => false]);

        // Explicit url mode never invokes remote CLI
        $fs->delete($outFile);
        config(['usim.design.editor_open_mode' => 'url']);
        expect($linker->open('/x/y.php', 3, 5))
            ->toBe(['opened_via' => 'url', 'remote_session' => false]);
        expect($fs->exists($outFile))->toBeFalse();
    } finally {
        if ($prevHook !== false) {
            putenv('VSCODE_IPC_HOOK_CLI='.$prevHook);
        }
        if ($prevServerHook !== null) {
            $_SERVER['VSCODE_IPC_HOOK_CLI'] = $prevServerHook;
        }
        if (is_resource($liveServer)) {
            fclose($liveServer);
        }
        $fs->deleteDirectory($tmpDir);
    }
});

test('DesignEditorLinker::open invokes local CLI binary in auto mode with safe argv quoting and falls back to url', function (): void {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('Shell script stub binaries are Unix-only.');
    }

    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/editor-local-'.uniqid());
    $fs->ensureDirectoryExists($tmpDir);

    $outFile = $tmpDir.'/args.txt';
    $codeBin = $tmpDir.'/code';
    $fs->put($codeBin, "#!/bin/sh\nprintf '[%s]\\n' \"\$@\" > ".escapeshellarg($outFile)."\n");
    chmod($codeBin, 0755);

    $phpstormBin = $tmpDir.'/phpstorm';
    $stormOut = $tmpDir.'/storm.txt';
    $fs->put($phpstormBin, "#!/bin/sh\nprintf '[%s]\\n' \"\$@\" > ".escapeshellarg($stormOut)."\n");
    chmod($phpstormBin, 0755);

    $failBin = $tmpDir.'/cursor';
    $fs->put($failBin, "#!/bin/sh\nexit 1\n");
    chmod($failBin, 0755);

    try {
        config([
            'usim.design.editor_open_mode' => 'auto',
            'usim.design.editor' => 'vscode',
            'usim.design.editor_cli' => 'code --goto {path}:{line}:{column}',
        ]);

        $linker = new DesignEditorLinker($tmpDir.'/no-ipc-*.sock', [$tmpDir.'/none'], [$tmpDir]);
        $fileWithSpaces = '/tmp/My Project/Article DTO.php';

        $res = $linker->open($fileWithSpaces, 18, 2);
        expect($res)->toBe(['opened_via' => 'cli', 'remote_session' => false])
            ->and($fs->get($outFile))->toBe("[--goto]\n[{$fileWithSpaces}:18:2]\n");

        // phpstorm preset uses --line <line> <file>
        config(['usim.design.editor' => 'phpstorm']);
        $stormRes = $linker->open($fileWithSpaces, 42, 1);
        expect($stormRes)->toBe(['opened_via' => 'cli', 'remote_session' => false])
            ->and($fs->get($stormOut))->toBe("[--line]\n[42]\n[{$fileWithSpaces}]\n");

        // Failing local CLI falls back to url
        config(['usim.design.editor' => 'cursor']);
        expect($linker->open($fileWithSpaces, 10, 1))
            ->toBe(['opened_via' => 'url', 'remote_session' => false]);

        // Custom shell CLI template quotes compound {path}:{line}:{column} as a single argument
        $fs->delete($outFile);
        config([
            'usim.design.editor' => 'vscode',
            'usim.design.editor_open_mode' => 'cli',
            'usim.design.editor_cli' => escapeshellarg($codeBin).' --goto {path}:{line}:{column}',
        ]);
        $shellRes = $linker->open($fileWithSpaces, 21, 3);
        expect($shellRes)->toBe(['opened_via' => 'cli', 'remote_session' => false])
            ->and($fs->get($outFile))->toBe("[--goto]\n[{$fileWithSpaces}:21:3]\n");
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});
