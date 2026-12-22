<?php

use Idei\Usim\Components\Timer;
use Idei\Usim\Screens\Device\DevicePairingScreen;
use Idei\Usim\Support\LayoutLoader\LayoutApplicationContext;
use Idei\Usim\Support\LayoutLoader\LayoutOrchestrator;
use Idei\Usim\UI;
use Tests\TestCase;

beforeEach(function () {
    $this->useFullPackageUsimConfig();
});

it('creates a timer component with default configuration', function () {
    $timer = UI::timer('test_timer');

    expect($timer)->toBeInstanceOf(Timer::class);

    $json = $timer->toJson()[$timer->getId()];
    expect($json['type'] ?? null)->toBe('timer');
    expect($json['name'] ?? null)->toBe('test_timer');
    expect($json['interval'] ?? null)->toBe(5000);
    expect($json['repeat'] ?? null)->toBeFalse();
    expect($json['enabled'] ?? null)->toBeTrue();
    expect($json['immediate'] ?? null)->toBeFalse();
    expect($json['pause_when_hidden'] ?? null)->toBeTrue();
    expect($json['action'] ?? null)->toBeNull();
    expect($json['parameters'] ?? null)->toBeArray();
});

it('supports fluent builder methods for timer configuration', function () {
    $timer = UI::timer('poller')
        ->action('refresh_data')
        ->every(3500)
        ->immediate()
        ->pauseWhenHidden(false)
        ->param('source', 'kiosk');

    $json = $timer->toJson()[$timer->getId()];
    expect($json['action'])->toBe('refresh_data');
    expect($json['interval'])->toBe(3500);
    expect($json['repeat'])->toBeTrue();
    expect($json['immediate'])->toBeTrue();
    expect($json['pause_when_hidden'])->toBeFalse();
    expect($json['parameters'])->toBe(['source' => 'kiosk']);

    // Test pause / resume
    $timer->stop();
    expect($timer->toJson()[$timer->getId()]['enabled'])->toBeFalse();

    $timer->start();
    expect($timer->toJson()[$timer->getId()]['enabled'])->toBeTrue();

    // Test one-shot after
    $timer->after(1000);
    $updated = $timer->toJson()[$timer->getId()];
    expect($updated['interval'])->toBe(1000);
    expect($updated['repeat'])->toBeFalse();
});

it('deserializes timer component properly from json array', function () {
    $data = [
        'type' => 'timer',
        'name' => 'sync_timer',
        'action' => 'do_sync',
        'interval' => 2500,
        'repeat' => true,
        'enabled' => true,
        'pause_when_hidden' => false,
        'parent' => 10,
    ];

    $timer = Timer::deserialize(500, $data);
    expect($timer)->toBeInstanceOf(Timer::class);
    expect($timer->getId())->toBe(500);

    $json = $timer->toJson()[500];
    expect($json['type'])->toBe('timer');
    expect($json['name'])->toBe('sync_timer');
    expect($json['action'])->toBe('do_sync');
    expect($json['interval'])->toBe(2500);
    expect($json['repeat'])->toBeTrue();
    expect($json['pause_when_hidden'])->toBeFalse();
});

it('exposes timer component in device pairing screen tree', function () {
    /** @var TestCase $this */
    $ui = uiScenario($this, DevicePairingScreen::class, ['reset' => true]);

    $timerData = $ui->component('tmr_pairing_poll')->data();
    expect($timerData['type'] ?? null)->toBe('timer');
    expect($timerData['action'] ?? null)->toBe('check_status');
    expect($timerData['interval'] ?? null)->toBe(4000);
    expect($timerData['repeat'] ?? null)->toBeTrue();
    expect($timerData['enabled'] ?? null)->toBeTrue();
});

it('supports passive mode (interval 0), on_focus, and topic subscriptions on Timer', function () {
    $timer = UI::timer('tmr_passive')
        ->action('refresh')
        ->interval(0)
        ->onFocus(3000)
        ->topics(['catalog.product', ' catalog.category ', 'catalog.product', '']);

    $json = $timer->toJson()[$timer->getId()];
    expect($json['interval'])->toBe(0);
    expect($json['repeat'])->toBeFalse();
    expect($json['on_focus'])->toBe(3000);
    expect($json['topics'])->toBe(['catalog.product', 'catalog.category']);

    $timer->onFocus(true);
    expect($timer->toJson()[$timer->getId()]['on_focus'])->toBeTrue();

    $deserialized = Timer::deserialize(600, $json);
    expect($deserialized->get('on_focus'))->toBe(3000);
    expect($deserialized->get('topics'))->toBe(['catalog.product', 'catalog.category']);
});

it('mounts declarative refresh YAML block via LayoutOrchestrator and RefreshConfigApplier', function () {
    $orchestrator = LayoutOrchestrator::createDefault();

    // 1. Passive refresh (on_focus + topics, no polling)
    $passiveContainer = UI::container('passive_root');
    $orchestrator->applyToContainer($passiveContainer, [
        'name' => 'passive_root',
        'refresh' => [
            'action' => 'refresh',
            'on_focus' => true,
            'topics' => ['orders.order', 'catalog.product'],
        ],
    ], new LayoutApplicationContext(callingContext: null, autoTranslate: false));

    $passiveTimer = $passiveContainer->findByName('tmr_auto_refresh');
    expect($passiveTimer)->toBeInstanceOf(Timer::class);
    expect($passiveTimer?->get('action'))->toBe('refresh');
    expect($passiveTimer?->get('interval'))->toBe(0);
    expect($passiveTimer?->get('repeat'))->toBeFalse();
    expect($passiveTimer?->get('on_focus'))->toBeTrue();
    expect($passiveTimer?->get('topics'))->toBe(['orders.order', 'catalog.product']);

    // 2. Polled refresh with interval + pause_when_hidden
    $polledContainer = UI::container('polled_root');
    $orchestrator->applyToContainer($polledContainer, [
        'name' => 'polled_root',
        'refresh' => [
            'action' => 'sync_metrics',
            'interval' => 12000,
            'pause_when_hidden' => false,
        ],
    ], new LayoutApplicationContext(callingContext: null, autoTranslate: false));

    $polledTimer = $polledContainer->findByName('tmr_auto_refresh');
    expect($polledTimer)->toBeInstanceOf(Timer::class);
    expect($polledTimer?->get('action'))->toBe('sync_metrics');
    expect($polledTimer?->get('interval'))->toBe(12000);
    expect($polledTimer?->get('repeat'))->toBeTrue();
    expect($polledTimer?->get('pause_when_hidden'))->toBeFalse();
});
