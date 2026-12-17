<?php

declare(strict_types=1);

use App\Models\User;
use Idei\Usim\Events\UsimTopicChanged;
use Idei\Usim\Support\UsimBroadcastClientConfig;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

it('sanitizes dotted topic names into broadcaster-compatible channel segments', function (): void {
    config(['usim.broadcasting.channel_prefix' => 'usim.topics']);

    expect(UsimTopicChanged::channelNameFor('crud.product'))->toBe('usim.topics.crud_product');
    expect(UsimTopicChanged::channelNameFor('chat.room.1'))->toBe('usim.topics.chat_room_1');
    expect(UsimTopicChanged::channelNameFor('  orders / pending  '))->toBe('usim.topics.orders_pending');
});

it('authorizes authenticated users and denies guests on private usim topic channels', function (): void {
    /** @var TestCase $this */
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-app-key',
        'broadcasting.connections.reverb.secret' => 'test-app-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app-id',
    ]);
    Broadcast::forgetDrivers();
    UsimTopicChanged::registerDefaultChannel();

    $socketId = '1234.5678';

    $guestResponse = $this->post('/broadcasting/auth', [
        'socket_id' => $socketId,
        'channel_name' => 'private-'.UsimTopicChanged::channelNameFor('crud.product'),
    ]);
    $guestResponse->assertForbidden();

    $user = User::factory()->create();

    foreach (['crud.product', 'chat.room.1'] as $topic) {
        $channelName = 'private-'.UsimTopicChanged::channelNameFor($topic);
        $authResponse = $this->actingAs($user)->post('/broadcasting/auth', [
            'socket_id' => $socketId,
            'channel_name' => $channelName,
        ]);

        $authResponse->assertOk();
        $authResponse->assertJsonStructure(['auth']);
    }
});

it('preserves app-level channel overrides instead of overwriting them in registerDefaultChannel', function (): void {
    /** @var TestCase $this */
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-app-key',
        'broadcasting.connections.reverb.secret' => 'test-app-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app-id',
    ]);
    Broadcast::forgetDrivers();

    Broadcast::channel(UsimTopicChanged::channelPattern(), static fn (): bool => false, ['guards' => ['web']]);
    UsimTopicChanged::registerDefaultChannel();

    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => 'private-'.UsimTopicChanged::channelNameFor('crud.product'),
    ]);

    $response->assertForbidden();
});

it('resolves safe browser Echo configuration without exposing backend secrets', function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'reverb-public-key',
        'broadcasting.connections.reverb.secret' => 'top-secret-never-expose',
        'usim.broadcasting.enabled' => false,
        'usim.broadcasting.client.key' => '',
        'usim.broadcasting.client.host' => null,
        'usim.broadcasting.client.port' => null,
        'usim.broadcasting.client.scheme' => null,
    ]);

    expect(UsimBroadcastClientConfig::resolve()['enabled'])->toBeFalse();

    config([
        'usim.broadcasting.enabled' => true,
        'usim.broadcasting.client.key' => '',
        'broadcasting.connections.reverb.key' => '',
    ]);
    expect(UsimBroadcastClientConfig::resolve()['enabled'])->toBeFalse();

    config([
        'usim.broadcasting.enabled' => true,
        'broadcasting.connections.reverb.key' => 'reverb-public-key',
        'usim.broadcasting.channel_prefix' => 'usim.topics',
        'usim.broadcasting.channel_type' => 'private',
    ]);

    $defaultResolved = UsimBroadcastClientConfig::resolve();
    expect($defaultResolved)->toMatchArray([
        'enabled' => true,
        'broadcaster' => 'reverb',
        'key' => 'reverb-public-key',
        'wsHost' => null,
        'wsPort' => null,
        'wssPort' => null,
        'forceTLS' => null,
        'channel_prefix' => 'usim.topics',
        'channel_type' => 'private',
        'authEndpoint' => '/broadcasting/auth',
    ]);
    expect(json_encode($defaultResolved))->not->toContain('top-secret-never-expose');

    config([
        'usim.broadcasting.client.broadcaster' => 'pusher',
        'usim.broadcasting.client.key' => 'override-key',
        'usim.broadcasting.client.host' => 'ws.example.com',
        'usim.broadcasting.client.port' => '443',
        'usim.broadcasting.client.scheme' => 'https',
        'usim.broadcasting.client.cluster' => 'sa1',
        'usim.broadcasting.channel_type' => 'public',
    ]);

    $explicitResolved = UsimBroadcastClientConfig::resolve();
    expect($explicitResolved)->toMatchArray([
        'enabled' => true,
        'broadcaster' => 'pusher',
        'key' => 'override-key',
        'wsHost' => 'ws.example.com',
        'wsPort' => 443,
        'wssPort' => 443,
        'forceTLS' => true,
        'cluster' => 'sa1',
        'channel_type' => 'public',
    ]);
});

it('conditionally renders Echo vendor scripts in usim::app view based on broadcasting config', function (): void {
    /** @var TestCase $this */
    config([
        'usim.headless_mode' => false,
        'usim.broadcasting.enabled' => false,
        'usim.broadcasting.client.key' => '',
        'broadcasting.connections.reverb.key' => '',
    ]);

    $disabledResponse = $this->get('/');
    $disabledResponse->assertOk();
    $disabledResponse->assertSee('window.USIM_BROADCAST_CONFIG', false);
    $disabledResponse->assertDontSee('js/usim-echo.js', false);
    $disabledResponse->assertDontSee('js/vendor/echo.iife.js', false);

    config([
        'usim.broadcasting.enabled' => true,
        'usim.broadcasting.client.key' => 'reverb-demo-key',
    ]);

    $enabledResponse = $this->get('/');
    $enabledResponse->assertOk();
    $enabledResponse->assertSee('window.USIM_BROADCAST_CONFIG', false);
    $enabledResponse->assertSee('reverb-demo-key', false);
    $enabledResponse->assertSee('js/vendor/pusher.min.js', false);
    $enabledResponse->assertSee('js/vendor/echo.iife.js', false);
    $enabledResponse->assertSee('js/usim-echo.js', false);
});
