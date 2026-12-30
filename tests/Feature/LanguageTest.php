<?php

use App\UI\Screens\Home;
use Idei\Usim\Components\Container;
use Idei\Usim\Contracts\UIStateRepositoryInterface;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Models\UsimLanguage;
use Idei\Usim\Screen;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\UI;
use Illuminate\Support\Facades\Event;

it('changes application language without reset=true or reset_screen and rebuilds cleanly across round-trips in the same tab', function () {
    UsimLanguage::create(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_active' => true, 'is_fallback' => true]);
    UsimLanguage::create(['code' => 'es', 'name' => 'Spanish', 'native_name' => 'Español', 'is_active' => true, 'is_fallback' => false]);

    // 1. Initial page load of Home in EN
    $ui = uiScenario($this, Home::class);
    $clientId = (string) session()->get(UIStateManager::CLIENT_ID_COOKIE);
    expect($clientId)->not->toBe('');
    expect($ui->component('lang_menu')->data()['trigger']['label'] ?? '')->toBe('EN');

    // Track whether UsimEvent('reset_screen') is ever dispatched during language change
    $dispatchedEvents = [];
    Event::listen(UsimEvent::class, function (UsimEvent $event) use (&$dispatchedEvents): void {
        $dispatchedEvents[] = $event->eventName;
    });

    // 2. Click changeLang to switch to Spanish
    $response = $ui->action('lang_menu', 'changeLang', ['lang' => 'es']);
    $response->assertOk();
    expect($response->json('change_language'))->toBe('es');
    expect((string) $response->json('redirect'))->not->toContain('reset=true');
    expect($dispatchedEvents)->not->toContain('reset_screen');

    $esStorageJson = $ui->opaqueUsim();
    $esStorage = json_decode($esStorageJson, true);
    expect($esStorage['store_lang'] ?? '')->toBe('es');

    // 3. Same-tab reload of Home WITHOUT reset=true -> cached snapshots miss lazily on _locale and rebuild in ES
    $esReloadResponse = $this
        ->withHeader(UIStateManager::CLIENT_ID_HEADER, $clientId)
        ->withUnencryptedCookie(UIStateManager::CLIENT_ID_COOKIE, $clientId)
        ->getJson(screenApiUrl(Home::class), [
            'X-USIM-Storage' => $esStorageJson,
        ]);
    $esReloadResponse->assertOk();

    $esPayload = $esReloadResponse->json();
    expect(json_encode($esPayload))->not->toContain('"_locale"');
    $ui->ingest($esPayload, 'initial');
    expect($ui->component('lang_menu')->data()['trigger']['label'] ?? '')->toBe('ES');

    // 4. Round-trip back to EN in the same tab -> must rebuild cleanly in EN without stale cache
    $responseBack = $ui->action('lang_menu', 'changeLang', ['lang' => 'en']);
    $responseBack->assertOk();
    expect($responseBack->json('change_language'))->toBe('en');
    expect((string) $responseBack->json('redirect'))->not->toContain('reset=true');

    $enStorageJson = $ui->opaqueUsim();
    expect(json_decode($enStorageJson, true)['store_lang'] ?? '')->toBe('en');

    $enReloadResponse = $this
        ->withHeader(UIStateManager::CLIENT_ID_HEADER, $clientId)
        ->withUnencryptedCookie(UIStateManager::CLIENT_ID_COOKIE, $clientId)
        ->getJson(screenApiUrl(Home::class), [
            'X-USIM-Storage' => $enStorageJson,
        ]);
    $enReloadResponse->assertOk();

    $enPayload = $enReloadResponse->json();
    expect(json_encode($enPayload))->not->toContain('"_locale"');
    $ui->ingest($enPayload, 'initial');
    expect($ui->component('lang_menu')->data()['trigger']['label'] ?? '')->toBe('EN');
});

it('invalidates cached UI snapshot lazily on locale mismatch while preserving state_* and never leaking _locale', function () {
    $screen = new class extends Screen
    {
        public static ?string $layout = null;

        protected int $state_counter = 0;

        public int $buildCount = 0;

        protected function buildBaseUI(Container $container, ...$params): void
        {
            $this->buildCount++;

            $greeting = app()->getLocale() === 'es' ? 'Hola' : 'Hello';
            $container->add(
                UI::label('lbl_greeting')->text("{$greeting} #{$this->state_counter}")
            );
        }

        public function onBump(): void
        {
            $this->state_counter++;
        }
    };

    // 1. Initial render in EN
    app()->setLocale('en');
    $screen->render(incomingStorage: [], parent: 'main');
    expect($screen->buildCount)->toBe(1);

    $enSnapshot = app(UIStateRepositoryInterface::class)->get($screen->getContextIdentifier());
    expect($enSnapshot)->not->toBeNull();
    $rootEntriesEn = array_filter($enSnapshot ?? [], fn (array $c): bool => ($c['root'] ?? false) === true);
    $rootEn = reset($rootEntriesEn);
    expect($rootEn['_locale'] ?? null)->toBe('en');

    // 2. Mutate state_* via action in EN -> snapshot hits cache, state_counter becomes 1
    $screen->handleAction(method: 'onBump');
    expect($screen->buildCount)->toBe(1);
    expect($screen->getStateVariables()['state_counter'] ?? null)->toBe(1);

    // 3. Switch locale to ES and render WITHOUT shouldReset -> rebuilds UI in ES while preserving state_counter = 1
    app()->setLocale('es');
    $screen->render(incomingStorage: [], parent: 'main', shouldReset: false);
    expect($screen->buildCount)->toBe(2);
    expect($screen->getStateVariables()['state_counter'] ?? null)->toBe(1);

    $container = $screen->getContainer();
    expect($container)->not->toBeNull();
    $label = $container?->findByName('lbl_greeting');
    expect($label?->toJson()[$label->getId()]['text'] ?? null)->toBe('Hola #1');

    // Container::toJson() must NEVER expose _locale to frontend payloads
    expect(json_encode($container?->toJson()))->not->toContain('"_locale"');

    // 4. Subsequent render in same locale ES hits cache (buildCount unchanged)
    $screen->render(incomingStorage: [], parent: 'main', shouldReset: false);
    expect($screen->buildCount)->toBe(2);

    // 5. Switch back to EN -> rebuilds cleanly in EN with state_counter STILL = 1
    app()->setLocale('en');
    $screen->render(incomingStorage: [], parent: 'main', shouldReset: false);
    expect($screen->buildCount)->toBe(3);
    $labelEn = $screen->getContainer()?->findByName('lbl_greeting');
    expect($labelEn?->toJson()[$labelEn->getId()]['text'] ?? null)->toBe('Hello #1');
});

it('preserves active modal stack and rebuilds it in the new locale on same-tab reload without reset=true', function () {
    UsimLanguage::create(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_active' => true, 'is_fallback' => true]);
    UsimLanguage::create(['code' => 'es', 'name' => 'Spanish', 'native_name' => 'Español', 'is_active' => true, 'is_fallback' => false]);

    // 1. Load Home in EN and open Login modal
    $ui = uiScenario($this, Home::class);
    $clientId = (string) session()->get(UIStateManager::CLIENT_ID_COOKIE);
    $ui->click('btn_login')->assertOk();
    expect(UIStateManager::getClientActiveModalStack($clientId))->not->toBeEmpty();

    // 2. Switch language to ES via Menu (no reset=true)
    $response = $ui->action('lang_menu', 'changeLang', ['lang' => 'es']);
    $response->assertOk();
    expect((string) $response->json('redirect'))->not->toContain('reset=true');

    $esStorageJson = $ui->opaqueUsim();

    // 3. Reload Home in the SAME tab without reset=true -> modal stack is preserved and restored in ES
    $reloadResponse = $this
        ->withHeader(UIStateManager::CLIENT_ID_HEADER, $clientId)
        ->withUnencryptedCookie(UIStateManager::CLIENT_ID_COOKIE, $clientId)
        ->getJson(screenApiUrl(Home::class), [
            'X-USIM-Storage' => $esStorageJson,
        ]);
    $reloadResponse->assertOk();

    $payload = $reloadResponse->json();
    expect(UIStateManager::getClientActiveModalStack($clientId))->not->toBeEmpty();
    expect(json_encode($payload))->not->toContain('"_locale"');

    // Modal subtree is present in the reload payload (parent === 'modal')
    $hasModalRoot = collect($payload)->contains(
        fn (mixed $item): bool => is_array($item) && ($item['parent'] ?? null) === 'modal'
    );
    expect($hasModalRoot)->toBeTrue();
});

it('renders dynamic html lang attribute in usim::app view based on active locale', function () {
    app()->setLocale('en');
    $htmlEn = view('usim::app', ['screen' => 'home', 'reset' => false])->render();
    expect($htmlEn)->toContain('<html lang="en">');

    app()->setLocale('es');
    $htmlEs = view('usim::app', ['screen' => 'home', 'reset' => false])->render();
    expect($htmlEs)->toContain('<html lang="es">');
});
