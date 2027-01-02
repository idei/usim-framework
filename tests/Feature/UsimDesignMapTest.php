<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignSessionManager;
use Illuminate\Filesystem\Filesystem;

test('/design architecture map blocks unauthenticated requests when overlay is disabled and opens when enabled', function (): void {
    app(DesignSessionManager::class)->revoke();
    config(['usim.design.overlay' => null]);

    $this->get('/design')->assertStatus(403);
    $this->getJson('/_usim/design/api/map')->assertStatus(403);

    config(['usim.design.overlay' => true]);

    $this->get('/design')
        ->assertOk()
        ->assertSee('USIM Architecture Map')
        ->assertSee('design-map.js', false);

    $resp = $this->getJson('/_usim/design/api/map')->assertOk();
    $nodes = collect($resp->json('nodes'));
    $nodeIds = $nodes->pluck('id')->all();

    expect($nodeIds)->toContain(
        'screen:Idei\\Usim\\Screens\\Auth\\Login',
        'service:Idei\\Usim\\Services\\Auth\\LoginService',
        'provider:App\\Providers\\AppServiceProvider',
        'provider:usim_repositories',
        'datastore:db:default',
    );

    expect($nodes->contains(fn ($n) => ($n['origin'] ?? '') === 'vendor'))->toBeTrue()
        ->and($resp->json('view.vendor_mode'))->toBe('hidden')
        ->and($resp->json('view.group_by_folder'))->toBeTrue()
        ->and($resp->json('view.show_testing'))->toBeFalse()
        ->and($resp->json('view.spotlight'))->toBeTrue();
});

test('/_usim/design/api/map/open-code locates real service methods and blocks paths outside base_path', function (): void {
    config([
        'usim.design.overlay' => true,
        'usim.design.editor_open_mode' => 'url',
        'usim.design.editor' => 'vscode',
    ]);

    $servicePath = base_path('packages/idei/usim/src/Services/Auth/LoginService.php');
    $resp = $this->postJson('/_usim/design/api/map/open-code', [
        'file' => $servicePath,
        'method' => 'login',
    ])->assertOk();

    expect($resp->json('relative_file'))->toBe('packages/idei/usim/src/Services/Auth/LoginService.php')
        ->and($resp->json('line'))->toBeGreaterThan(1)
        ->and($resp->json('open_url'))->toBeTrue()
        ->and($resp->json('editor_url'))->toStartWith('vscode://file/');

    $this->postJson('/_usim/design/api/map/open-code', [
        'file' => '/etc/passwd',
    ])->assertStatus(403);
});

test('/_usim/design/api/map/layout persists and reloads usim-map.yaml cleanly', function (): void {
    config(['usim.design.overlay' => true]);
    $fs = new Filesystem;
    $mapPath = base_path('usim-map.yaml');
    $backup = $fs->exists($mapPath) ? $fs->get($mapPath) : null;

    try {
        $this->postJson('/_usim/design/api/map/layout', [
            'viewport' => ['x' => 55, 'y' => 25, 'zoom' => 1.1],
            'view' => [
                'vendor_mode' => 'all',
                'group_by_folder' => true,
                'show_testing' => false,
                'spotlight' => true,
            ],
            'groups' => [
                'group:vendor:screen:Auth' => ['collapsed' => true, 'x' => 80, 'y' => 120],
            ],
            'nodes' => [
                'screen:Idei\\Usim\\Screens\\Auth\\Login' => ['x' => 222, 'y' => 333],
            ],
            'edge_labels' => [],
            'edge_ports' => [
                'manual:p1' => ['source_port' => 'bottom-1', 'target_port' => 'top-2'],
            ],
            'manual_edges' => [
                [
                    'id' => 'manual:p1',
                    'from' => 'screen:Idei\\Usim\\Screens\\Auth\\Login',
                    'to' => 'service:Idei\\Usim\\Services\\Auth\\LoginService',
                    'label' => 'authenticates',
                    'kind' => 'manual',
                ],
            ],
            'manual_stores' => [],
        ])->assertOk()
            ->assertJson(['saved' => true, 'map_file' => 'usim-map.yaml']);

        expect($fs->exists($mapPath))->toBeTrue();

        $graphResp = $this->getJson('/_usim/design/api/map')->assertOk();
        $loginNode = collect($graphResp->json('nodes'))->firstWhere('id', 'screen:Idei\\Usim\\Screens\\Auth\\Login');
        $manualEdge = collect($graphResp->json('edges'))->firstWhere('id', 'manual:p1');

        expect($loginNode['x'])->toBe(222)->and($loginNode['y'])->toBe(333)
            ->and($graphResp->json('viewport.zoom'))->toBe(1.1)
            ->and($graphResp->json('view.vendor_mode'))->toBe('all')
            ->and($graphResp->json('groups')['group:vendor:screen:Auth']['collapsed'])->toBeTrue()
            ->and($graphResp->json('edge_ports')['manual:p1'])->toBe(['source_port' => 'bottom-1', 'target_port' => 'top-2'])
            ->and($manualEdge['source_port'])->toBe('bottom-1')
            ->and($manualEdge['target_port'])->toBe('top-2');
    } finally {
        if ($backup === null) {
            $fs->delete($mapPath);
        } else {
            $fs->put($mapPath, $backup);
        }
    }
});

test('usim:enum scaffolds a selection-ready BackedEnum and /_usim/design/api/map/scaffold + folders work end-to-end', function (): void {
    config(['usim.design.overlay' => true]);
    $fs = new Filesystem;
    $suffix = 'T'.substr(md5((string) uniqid('', true)), 0, 8);
    $folder = "TempDesign{$suffix}";
    $enumDir = app_path("Enums/{$folder}");
    $mapPath = base_path('usim-map.yaml');
    $mapBackup = $fs->exists($mapPath) ? $fs->get($mapPath) : null;

    try {
        $this->artisan('usim:enum', [
            'name' => "{$folder}/OrderStatus",
            '--type' => 'string',
            '--cases' => 'PENDING=pending:Pendiente,PAID=paid:Pagado',
        ])->assertSuccessful();

        $cliFile = "{$enumDir}/OrderStatus.php";
        expect($fs->exists($cliFile))->toBeTrue();
        $cliCode = $fs->get($cliFile);
        expect($cliCode)->toContain("namespace App\\Enums\\{$folder};")
            ->and($cliCode)->toContain('enum OrderStatus: string')
            ->and($cliCode)->toContain("case PENDING = 'pending';")
            ->and($cliCode)->toContain("self::PAID => 'Pagado',")
            ->and($cliCode)->toContain('public static function options(): array');

        // Persist folders via layout endpoint
        $this->postJson('/_usim/design/api/map/layout', [
            'viewport' => ['x' => 0, 'y' => 0, 'zoom' => 1.0],
            'folders' => [$folder, 'Billing'],
            'nodes' => [],
            'edge_labels' => [],
            'manual_edges' => [],
            'manual_stores' => [],
        ])->assertOk();

        // Scaffold another Enum through the Design Map HTTP endpoint
        $scafResp = $this->postJson('/_usim/design/api/map/scaffold', [
            'kind' => 'enum',
            'params' => [
                'name' => "{$folder}/PriorityLevel",
                'backing_type' => 'int',
                'cases' => [
                    ['name' => 'LOW', 'value' => '1', 'label' => 'Baja'],
                    ['name' => 'HIGH', 'value' => '2', 'label' => 'Alta'],
                ],
            ],
        ])->assertCreated();

        $httpFile = "{$enumDir}/PriorityLevel.php";
        expect($fs->exists($httpFile))->toBeTrue()
            ->and($scafResp->json('kind'))->toBe('enum')
            ->and($scafResp->json('graph.folders'))->toContain($folder, 'Billing');

        $nodeIds = collect($scafResp->json('graph.nodes'))->pluck('id')->all();
        expect($nodeIds)->toContain(
            'enum:App\\Enums\\ArticleStatus',
            "enum:App\\Enums\\{$folder}\\OrderStatus",
            "enum:App\\Enums\\{$folder}\\PriorityLevel",
        );
    } finally {
        $fs->deleteDirectory($enumDir);
        if ($mapBackup === null) {
            $fs->delete($mapPath);
        } else {
            $fs->put($mapPath, $mapBackup);
        }
    }
});

test('/design streams its own CSS/JS assets on Day-0 and /_usim/install hides Architecture Map link until Day-2', function (): void {
    config(['usim.design.overlay' => true]);

    $this->get('/design')
        ->assertOk()
        ->assertSee('/_usim/design/assets/design-map.css', false)
        ->assertSee('/_usim/design/assets/design-map.js', false);

    $this->get('/_usim/design/assets/design-map.css')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/css; charset=utf-8');

    $this->get('/_usim/design/assets/design-map.js')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/javascript; charset=utf-8');

    $this->get('/_usim/design/assets/secret.php')->assertNotFound();

    // Day-0 install mode hides Architecture Map link; Day-2 mode exposes it
    $day0Html = $this->get('/_usim/install?mode=install')->assertOk()->getContent();
    expect($day0Html)->toContain('id="is-map-link"')
        ->and($day0Html)->toMatch('/id="is-map-link"[^>]*\bhidden\b/');

    $day2Html = $this->get('/_usim/install?mode=day2')->assertOk()->getContent();
    expect($day2Html)->toContain('id="is-map-link"')
        ->and($day2Html)->not->toMatch('/id="is-map-link"[^>]*\bhidden\b/');
});
