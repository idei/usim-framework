<?php

declare(strict_types=1);

use App\Models\User;
use App\UI\Screens\Demo\ChatDemo;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimTopicChanged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    Cache::forget(ChatDemo::CACHE_KEY);
});

it('redirects unauthenticated guests to the login screen', function (): void {
    /** @var \Tests\TestCase $this */
    expect(ChatDemo::$visibility)->toBe(Visibility::AUTHENTICATED);

    $response = $this->getJson('/api/ui/demo/chat-demo?reset=true');
    $response->assertOk();

    $redirect = $response->json('redirect');
    expect($redirect)->toBeString()->toContain('/auth/login');
});

it('renders Chat Demo screen for any authenticated user with passive topic refresh timer and no issues', function (): void {
    /** @var \Tests\TestCase $this */
    expect(ChatDemo::getLayoutClass())->not->toBeEmpty();

    $user = User::factory()->create(['name' => 'Regular Member']);
    $this->actingAs($user);

    $ui = uiScenario($this, ChatDemo::class, ['reset' => true]);

    expect($ui->component('lbl_title')->data()['text'] ?? null)->not->toBeEmpty();
    expect($ui->component('lbl_chat_feed')->data()['html'] ?? null)->toContain('usim-chat-feed-scroll');
    expect($ui->component('tmr_auto_refresh')->data())->toMatchArray([
        'action' => 'refresh',
        'interval' => 0,
        'on_focus' => true,
        'topics' => [ChatDemo::TOPIC],
    ]);

    $ui->assertNoIssues();
});

it('renders sent messages on the right with user profile image and broadcasts UsimTopicChanged', function (): void {
    /** @var \Tests\TestCase $this */
    Event::fake([UsimTopicChanged::class]);

    config([
        'usim.broadcasting.enabled' => true,
        'usim.broadcasting.client.key' => 'reverb-demo-key',
    ]);

    $user = User::factory()->create([
        'name' => 'Alice Tester',
        'username' => 'alice_tester',
    ]);
    $user->forceFill(['profile_image' => 'alice-avatar.png'])->save();
    $this->actingAs($user);

    $ui = uiScenario($this, ChatDemo::class, ['reset' => true]);

    expect(fn () => $ui->component('input_sender'))->toThrow(RuntimeException::class);

    $ui->click('btn_send', [
        'input_message' => 'Hola desde Reverb!',
    ]);

    $html = (string) ($ui->component('lbl_chat_feed')->data()['html'] ?? '');
    expect($html)
        ->toContain('data-chat-align="right"')
        ->toContain('@alice_tester')
        ->not->toContain('Alice Tester')
        ->toContain('Hola desde Reverb!')
        ->toContain('<img ')
        ->toContain('alice-avatar.png');
    expect($ui->component('input_message')->data()['value'] ?? null)->toBe('');

    Event::assertDispatched(UsimTopicChanged::class, static function (UsimTopicChanged $event): bool {
        return $event->topic === ChatDemo::TOPIC;
    });

    $ui->assertNoIssues();
});

it('validates empty messages without broadcasting', function (): void {
    /** @var \Tests\TestCase $this */
    Event::fake([UsimTopicChanged::class]);

    $user = User::factory()->create(['name' => 'Alice Tester']);
    $this->actingAs($user);

    $ui = uiScenario($this, ChatDemo::class, ['reset' => true]);
    $ui->click('btn_send', ['input_message' => '   ']);

    expect($ui->component('input_message')->data()['error'] ?? null)->not->toBeEmpty();
    expect((string) ($ui->component('lbl_chat_feed')->data()['html'] ?? ''))
        ->not->toContain('data-chat-align=');

    Event::assertNotDispatched(UsimTopicChanged::class);
});

it('renders received messages on the left with avatar, escapes HTML, and clears chat history', function (): void {
    /** @var \Tests\TestCase $this */
    Event::fake([UsimTopicChanged::class]);

    config([
        'usim.broadcasting.enabled' => true,
        'usim.broadcasting.client.key' => 'reverb-demo-key',
    ]);

    $sender = User::factory()->create(['name' => 'Alice Remote', 'username' => 'alice_remote']);
    $sender->forceFill(['profile_image' => 'remote-alice.jpg'])->save();

    $receiver = User::factory()->create(['name' => 'Bob Receiver', 'username' => 'bob_receiver']);
    $this->actingAs($receiver);

    $ui = uiScenario($this, ChatDemo::class, ['reset' => true]);

    Cache::put(ChatDemo::CACHE_KEY, [
        [
            'id' => 'msg-remote-1',
            'sender' => '@alice_remote',
            'user_id' => (string) $sender->id,
            'avatar_url' => null,
            'text' => 'Mensaje remoto <b>seguro</b>',
            'time' => '18:50:00',
        ],
        [
            'id' => 'msg-own-1',
            'sender' => '@bob_receiver',
            'user_id' => (string) $receiver->id,
            'avatar_url' => null,
            'text' => 'Respuesta propia',
            'time' => '18:50:10',
        ],
    ], now()->addHour());

    $ui->action('tmr_auto_refresh', 'refresh', [
        'source' => 'push',
        'topic' => ChatDemo::TOPIC,
    ]);

    $html = (string) ($ui->component('lbl_chat_feed')->data()['html'] ?? '');
    expect($html)
        ->toContain('data-chat-align="left"')
        ->toContain('data-chat-align="right"')
        ->toContain('remote-alice.jpg')
        ->toContain('Mensaje remoto &lt;b&gt;seguro&lt;/b&gt;')
        ->not->toContain('<b>seguro</b>')
        ->toContain('>BR<');

    $ui->click('btn_clear');

    expect((string) ($ui->component('lbl_chat_feed')->data()['html'] ?? ''))
        ->not->toContain('data-chat-align=');
    Event::assertDispatched(UsimTopicChanged::class);

    $ui->assertNoIssues();
});

it('records data fingerprint during forced renders so unchanged push refreshes emit zero chat feed diff', function (): void {
    /** @var \Tests\TestCase $this */
    Event::fake([UsimTopicChanged::class]);

    $user = User::factory()->create(['name' => 'Fingerprint Tester']);
    $this->actingAs($user);

    $ui = uiScenario($this, ChatDemo::class, ['reset' => true]);

    $ui->click('btn_send', [
        'input_sender' => 'Fingerprint Tester',
        'input_message' => 'Single render message',
    ]);

    $feedId = (string) $ui->component('lbl_chat_feed')->id();

    $response = $ui->action('tmr_auto_refresh', 'refresh', [
        'source' => 'push',
        'topic' => ChatDemo::TOPIC,
    ]);

    $response->assertOk();
    expect($response->json($feedId))->toBeNull();
});
