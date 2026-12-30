<?php

declare(strict_types=1);

use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Design\DesignPreviewCompiler;
use Idei\Usim\DTOs\ClientContext;
use Idei\Usim\Enums\Orientation;
use Idei\Usim\Enums\ViewportSizeClass;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Layout\AbstractLayout;
use Idei\Usim\Layout\MainLayout;
use Idei\Usim\Screen;
use Idei\Usim\Support\ClientContextHolder;
use Idei\Usim\Support\ComponentDiffer;
use Idei\Usim\Support\Translation\TranslationResolver;
use Idei\Usim\Support\UIIdGenerator;
use Idei\Usim\Testing\ScreenTestHarness;
use Idei\Usim\UI;

class Phase1ResponsiveOptInScreen extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public static ?string $layout = null;

    protected static array $responsiveContextDimensions = ['width_class', 'height_class', 'orientation'];

    protected string $local_theme = 'dark';

    protected string $local_secret_crypt = '';

    protected string $state_step = 'initial';

    protected NewLabel $lbl_mode;

    protected Input $input_draft;

    protected function buildBaseUI(Container $container, ...$params): void
    {
        $mode = $this->isCompactHeight() && $this->isLandscape()
            ? 'phone-landscape'
            : ($this->isCompactWidth() ? 'phone-portrait' : 'desktop');

        $this->lbl_mode = UI::newLabel('lbl_mode')->text("Mode: {$mode}");
        $this->input_draft = UI::input('input_draft')->value('');

        $container->add($this->lbl_mode);
        $container->add($this->input_draft);
    }

    public function onAdvanceStep(): void
    {
        $this->state_step = 'editing_step_2';
        $this->input_draft->value('Unsaved Draft Text');
    }

    public function onSaveLocalSecret(): void
    {
        $this->local_theme = 'system';
        $this->local_secret_crypt = 'pin-4321';
    }

    public function getStep(): string
    {
        return $this->state_step;
    }

    public function getLocalTheme(): string
    {
        return $this->local_theme;
    }

    public function getLocalSecret(): string
    {
        return $this->local_secret_crypt;
    }
}

class Phase1WrappedAgentScreen extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public static ?string $layout = MainLayout::class;

    protected function buildBaseUI(Container $container, ...$params): void
    {
        $container->add(UI::newLabel('lbl_agent')->text('Hello'));
    }

    public function getAgentContext(): array
    {
        return [
            'purpose' => 'Verify agent_context emission under AbstractLayout',
            'inputs' => ['none'],
        ];
    }
}

afterEach(function () {
    ClientContextHolder::clear();
    Screen::resetRequestContext();
    AbstractLayout::resetRequestState();
    TranslationResolver::clearContext();
    UIIdGenerator::reset();
});

it('supports local_* and local_*_crypt storage variables alongside store_*', function () {
    $harness = ScreenTestHarness::for(Phase1ResponsiveOptInScreen::class)
        ->withStorage(['store_theme' => 'light'])
        ->render();

    /** @var Phase1ResponsiveOptInScreen $screen */
    $screen = $harness->getScreen();

    // Backward-compatible fallback: local_theme hydrated from store_theme when local_theme absent
    expect($screen->getLocalTheme())->toBe('light');

    $harness->call('save_local_secret');

    $storage = $screen->getStorageVariables();
    expect($storage['local_theme'] ?? null)->toBe('system')
        ->and($storage['local_secret_crypt'] ?? null)->toBeString()
        ->and($storage['local_secret_crypt'])->not->toBe('pin-4321')
        ->and(decrypt($storage['local_secret_crypt']))->toBe('pin-4321');

    // Re-inject encrypted local_secret_crypt into a fresh Screen instance
    /** @var Phase1ResponsiveOptInScreen $fresh */
    $fresh = Screen::make(Phase1ResponsiveOptInScreen::class);
    $fresh->injectStorageValues($storage);
    expect($fresh->getLocalTheme())->toBe('system')
        ->and($fresh->getLocalSecret())->toBe('pin-4321');
});

it('lazily rebuilds opt-in screens on rotation while preserving state_* and edited input values without ID shifting', function () {
    $harness = ScreenTestHarness::for(Phase1ResponsiveOptInScreen::class)
        ->withClientContext([
            'width_class' => 'compact',
            'height_class' => 'medium',
            'orientation' => 'portrait',
            'input_mode' => 'touch',
        ])
        ->render();

    /** @var Phase1ResponsiveOptInScreen $screen */
    $screen = $harness->getScreen();
    /** @var NewLabel $lblMode */
    $lblMode = $harness->getComponent('lbl_mode');
    /** @var Input $inputDraft */
    $inputDraft = $harness->getComponent('input_draft');

    expect($lblMode)->toBeInstanceOf(NewLabel::class)
        ->and($inputDraft)->toBeInstanceOf(Input::class)
        ->and($lblMode->get('text'))->toBe('Mode: phone-portrait');

    $portraitLabelId = $lblMode->getId();
    $portraitInputId = $inputDraft->getId();

    $harness->call('advance_step');
    /** @var Input $inputAfterAdvance */
    $inputAfterAdvance = $harness->getComponent('input_draft');
    expect($screen->getStep())->toBe('editing_step_2')
        ->and($inputAfterAdvance->get('value'))->toBe('Unsaved Draft Text');

    // Rotate phone to landscape (844x390 -> expanded width + compact height)
    $harness->rotate(Orientation::LANDSCAPE, ViewportSizeClass::EXPANDED, ViewportSizeClass::COMPACT);

    /** @var NewLabel $lblAfterRotate */
    $lblAfterRotate = $harness->getComponent('lbl_mode');
    /** @var Input $inputAfterRotate */
    $inputAfterRotate = $harness->getComponent('input_draft');

    expect($lblAfterRotate->get('text'))->toBe('Mode: phone-landscape')
        ->and($screen->getStep())->toBe('editing_step_2')
        ->and($inputAfterRotate->get('value'))->toBe('Unsaved Draft Text')
        ->and($lblAfterRotate->getId())->toBe($portraitLabelId)
        ->and($inputAfterRotate->getId())->toBe($portraitInputId);
});

it('emits _replace flag in ComponentDiffer when a component ID changes type', function () {
    $differ = new ComponentDiffer;
    $old = [
        10001 => ['type' => 'newlabel', 'parent' => 10000, 'text' => 'Old'],
    ];
    $new = [
        10001 => ['type' => 'button', 'parent' => 10000, 'label' => 'New', '_client_context' => 'w=compact'],
    ];

    $diff = $differ->compare($old, $new);

    expect($diff)->toHaveKey(10001)
        ->and($diff[10001]['type'])->toBe('button')
        ->and($diff[10001]['_replace'])->toBeTrue()
        ->and($diff[10001])->not->toHaveKey('_client_context');
});

it('emits agent_context even when a screen is wrapped in AbstractLayout', function () {
    $harness = ScreenTestHarness::for(Phase1WrappedAgentScreen::class)
        ->render(wrapLayout: true);

    $changes = app(\Idei\Usim\UIChangesCollector::class)->all();

    expect($changes)->toHaveKey('agent_context')
        ->and($changes['agent_context']['purpose'] ?? null)
        ->toBe('Verify agent_context emission under AbstractLayout');
});

it('clears request-scoped static holders cleanly between Octane requests', function () {
    ClientContextHolder::set(ClientContext::fromArray([
        'width_class' => 'compact',
        'height_class' => 'compact',
        'orientation' => 'landscape',
    ]));
    Screen::setCurrentIncomingStorage(['store_token' => 'secret-user-a']);
    Screen::setCurrentQueryParams(['page' => '9']);
    TranslationResolver::setContextClass(Phase1ResponsiveOptInScreen::class);

    // Simulate PrepareUIContext request start
    $middleware = new \Idei\Usim\Http\Middleware\PrepareUIContext;
    $request = \Illuminate\Http\Request::create('/api/ui/home', 'GET');
    $middleware->handle($request, static fn () => response()->json(['ok' => true]));

    expect(ClientContextHolder::current()->isExpandedWidth())->toBeTrue()
        ->and(Screen::getCurrentIncomingStorage())->toBe([])
        ->and(Screen::getCurrentQueryParams())->toBe([]);
});

it('restores ClientContextHolder cleanly after DesignPreviewCompiler compiles with simulated context', function () {
    $compiler = new DesignPreviewCompiler;
    $ast = [
        'name' => 'root',
        'root' => [
            '_uid' => 'n1',
            'name' => 'root',
            'type' => 'container',
            'is_container' => true,
            'is_root' => true,
            'props' => [],
            'grid' => ['cols' => ['1fr']],
            'children' => [],
        ],
        'slots' => [],
    ];

    expect(ClientContextHolder::hasExplicitContext())->toBeFalse();

    $compiler->compileSlot(
        ast: $ast,
        slot: 'main',
        clientContext: ClientContext::fromArray([
            'width_class' => 'compact',
            'height_class' => 'compact',
            'orientation' => 'landscape',
        ]),
    );

    expect(ClientContextHolder::hasExplicitContext())->toBeFalse();
});

it('handles consecutive Octane RequestReceived sandboxes without breaking Carbon or flushed config', function () {
    if (! class_exists(\Laravel\Octane\Events\RequestReceived::class)) {
        $this->markTestSkipped('Laravel Octane is not installed.');
    }

    /** @var \Illuminate\Foundation\Application $baseApp */
    $baseApp = app();

    $sandbox1 = clone $baseApp;
    $sandbox2 = null;

    try {
        \Laravel\Octane\CurrentApplication::set($sandbox1);

        $req1 = \Illuminate\Http\Request::create('/', 'GET');
        $event1 = new \Laravel\Octane\Events\RequestReceived($baseApp, $sandbox1, $req1);
        $sandbox1->make('events')->dispatch($event1);
        (new \Laravel\Octane\Listeners\FlushLocaleState)->handle($event1);

        ClientContextHolder::set(ClientContext::fromArray([
            'width_class' => 'compact',
            'height_class' => 'compact',
            'orientation' => 'landscape',
        ]));
        Screen::setCurrentIncomingStorage(['store_token' => 'user-a-token']);

        // End of Request 1 in Octane Worker::handle() flushes the sandbox (removing 'config')
        $sandbox1->flush();

        // Request 2 arrives while Carbon's appGetter still points to the flushed $sandbox1
        $sandbox2 = clone $baseApp;
        \Laravel\Octane\CurrentApplication::set($sandbox2);

        $req2 = \Illuminate\Http\Request::create('/home', 'GET');
        $event2 = new \Laravel\Octane\Events\RequestReceived($baseApp, $sandbox2, $req2);

        // Must NOT throw BindingResolutionException: Target class [config] does not exist.
        $sandbox2->make('events')->dispatch($event2);
        (new \Laravel\Octane\Listeners\FlushLocaleState)->handle($event2);

        expect(ClientContextHolder::hasExplicitContext())->toBeFalse()
            ->and(ClientContextHolder::current()->isExpandedWidth())->toBeTrue()
            ->and(Screen::getCurrentIncomingStorage())->toBe([]);
    } finally {
        if ($sandbox2 instanceof \Illuminate\Foundation\Application) {
            $sandbox2->flush();
        }
        \Laravel\Octane\CurrentApplication::set($baseApp);
        $carbonProvider = $baseApp->getProvider(\Carbon\Laravel\ServiceProvider::class);
        if ($carbonProvider instanceof \Carbon\Laravel\ServiceProvider) {
            $carbonProvider->setAppGetter(static fn () => $baseApp);
        }
    }
});
