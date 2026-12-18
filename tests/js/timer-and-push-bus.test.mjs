import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';

function createUsimTestWindow({ loadEchoBeforeRenderer = false, echoSocketId = '1234.5678' } = {}) {
    const channels = new Map();
    const broadcastChannels = new Map();

    class FakeBroadcastChannel {
        constructor(name) {
            this.name = name;
            this.listeners = new Set();
            if (!broadcastChannels.has(name)) {
                broadcastChannels.set(name, new Set());
            }
            broadcastChannels.get(name).add(this);
        }

        addEventListener(type, listener) {
            if (type === 'message') {
                this.listeners.add(listener);
            }
        }

        postMessage(data) {
            const peers = broadcastChannels.get(this.name);
            if (!peers) {
                return;
            }
            for (const peer of peers) {
                if (peer === this) {
                    continue;
                }
                for (const listener of peer.listeners) {
                    listener({ data });
                }
            }
        }

        close() {
            broadcastChannels.get(this.name)?.delete(this);
        }
    }

    const dom = new JSDOM('<!DOCTYPE html><html><head><meta name="csrf-token" content="test-csrf"></head><body><div id="main"></div></body></html>', {
        runScripts: 'dangerously',
        url: 'http://localhost/',
    });

    dom.window.BroadcastChannel = FakeBroadcastChannel;
    dom.window.fetch = async () => ({ ok: true, json: async () => ({}) });
    dom.window.USIM_BROADCAST_CONFIG = {
        enabled: true,
        broadcaster: 'reverb',
        key: 'reverb-test-key',
        channel_prefix: 'usim.topics',
        channel_type: 'private',
    };

    dom.window.Echo = function FakeEcho(options) {
        this.options = options;
        this.leftChannels = [];
        this.socketId = () => echoSocketId;
        this.private = (name) => {
            const listeners = new Map();
            const channel = {
                name,
                type: 'private',
                listen(eventName, cb) {
                    listeners.set(eventName, cb);
                    return channel;
                },
                trigger(eventName, payload) {
                    const cb = listeners.get(eventName);
                    if (cb) {
                        cb(payload);
                    }
                },
            };
            channels.set(name, channel);
            return channel;
        };
        this.channel = (name) => this.private(name);
        this.leave = (name) => {
            this.leftChannels.push(name);
            channels.delete(name);
        };
    };

    const runScript = (relativePath) => {
        const code = fs.readFileSync(path.resolve(relativePath), 'utf8');
        const script = dom.window.document.createElement('script');
        script.textContent = code;
        dom.window.document.head.appendChild(script);
    };

    if (loadEchoBeforeRenderer) {
        runScript('packages/idei/usim/resources/assets/js/usim-echo.js');
    }

    runScript('packages/idei/usim/resources/assets/js/component-registry.js');
    runScript('packages/idei/usim/resources/assets/js/ui-renderer.js');

    if (!loadEchoBeforeRenderer) {
        runScript('packages/idei/usim/resources/assets/js/usim-echo.js');
    }

    runScript('packages/idei/usim/resources/assets/js/components/timer/index.js');

    return {
        window: dom.window,
        channels,
        FakeBroadcastChannel,
    };
}

test('USIM_PUSH + usim-echo.js: registers Echo transport when loaded before ui-renderer and exposes X-Socket-ID header', () => {
    const { window, channels } = createUsimTestWindow({ loadEchoBeforeRenderer: true, echoSocketId: '4242.9999' });

    assert.deepEqual({ ...window.getUsimSocketHeaders() }, { 'X-Socket-ID': '4242.9999' });

    const received = [];
    const unsubscribe = window.USIM_PUSH.subscribe('demo.chat', (payload) => {
        received.push(payload);
    });

    const channel = channels.get('usim.topics.demo_chat');
    assert.ok(channel, 'Echo private channel should be subscribed for sanitized topic');

    channel.trigger('.usim.topic.changed', { topic: 'demo.chat', version: 'v1' });
    assert.equal(received.length, 1);
    assert.equal(received[0].remote, true);
    assert.equal(received[0].version, 'v1');

    // Duplicate remote delivery of same version is suppressed
    channel.trigger('.usim.topic.changed', { topic: 'demo.chat', version: 'v1' });
    assert.equal(received.length, 1);

    unsubscribe();
    assert.equal(channels.has('usim.topics.demo_chat'), false);
});

test('USIM_PUSH: deduplicates remote Echo echo-back right after sibling-tab BroadcastChannel message', () => {
    const { window, channels, FakeBroadcastChannel } = createUsimTestWindow({ loadEchoBeforeRenderer: true });

    const received = [];
    window.USIM_PUSH.subscribe('crud.product', (payload) => {
        received.push(payload);
    });

    // Simulate sibling tab posting on BroadcastChannel('usim:topics')
    const siblingChannel = new FakeBroadcastChannel('usim:topics');
    siblingChannel.postMessage({ topic: 'crud.product', payload: { source: 'tab_broadcast' } });

    assert.equal(received.length, 1);
    assert.equal(received[0].remote, false);

    // Immediately after, Echo delivers the same topic from Reverb -> must be deduplicated
    const channel = channels.get('usim.topics.crud_product');
    channel.trigger('.usim.topic.changed', { topic: 'crud.product', version: 'v2' });

    assert.equal(received.length, 1, 'Remote push immediately following local BroadcastChannel must not double-trigger');
    siblingChannel.close();
});

test('USIM_PUSH: supports custom pluggable remote transport via setRemoteTransport()', () => {
    const { window } = createUsimTestWindow({ loadEchoBeforeRenderer: true });

    const subscribed = [];
    const unsubscribed = [];
    const handlers = new Map();

    window.USIM_PUSH.setRemoteTransport({
        name: 'mercure-mock',
        getSocketId: () => 'mercure-client-1',
        subscribe(topic, onRemoteEvent) {
            subscribed.push(topic);
            handlers.set(topic, onRemoteEvent);
            return true;
        },
        unsubscribe(topic) {
            unsubscribed.push(topic);
            handlers.delete(topic);
        },
    });

    assert.deepEqual({ ...window.getUsimSocketHeaders() }, { 'X-Socket-ID': 'mercure-client-1' });

    const events = [];
    const unsub = window.USIM_PUSH.subscribe('orders.live', (payload) => events.push(payload));

    assert.deepEqual(subscribed, ['orders.live']);
    handlers.get('orders.live')({ version: 'm-1' });
    assert.equal(events.length, 1);
    assert.equal(events[0].remote, true);

    unsub();
    assert.deepEqual(unsubscribed, ['orders.live']);
});

test('TimerComponent: coalesces push events arriving while a passive refresh is inFlight instead of dropping them', async () => {
    const { window } = createUsimTestWindow({ loadEchoBeforeRenderer: true });

    const calls = [];
    let resolveFirstRequest;
    const firstRequestPromise = new Promise((resolve) => {
        resolveFirstRequest = resolve;
    });

    const timer = new window.TimerComponent('9001', {
        name: 'tmr_auto_refresh',
        action: 'refresh',
        interval: 0,
        repeat: false,
        enabled: true,
        topics: ['demo.chat'],
    });

    timer.sendEventToBackend = async (_event, action, params) => {
        calls.push({ action, params });
        if (calls.length === 1) {
            await firstRequestPromise;
        }
        return {};
    };

    timer.render();

    // First push starts inFlight request
    const firstTrigger = timer.triggerAction({ source: 'push', topic: 'demo.chat', seq: 1 });
    assert.equal(calls.length, 1);
    assert.equal(timer.inFlight, true);

    // Two rapid pushes arrive while inFlight -> coalesced into a single trailing refresh
    await timer.triggerAction({ source: 'push', topic: 'demo.chat', seq: 2 });
    await timer.triggerAction({ source: 'push', topic: 'demo.chat', seq: 3 });
    assert.equal(calls.length, 1);

    resolveFirstRequest();
    await firstTrigger;
    // Wait a microtask for trailing coalesced triggerAction to complete
    await new Promise((resolve) => setTimeout(resolve, 10));

    assert.equal(calls.length, 2, 'Should run exactly one trailing refresh after inFlight completes');
    assert.equal(calls[1].params.seq, 3, 'Should coalesce to the latest queued push payload');

    timer.destroy();
});
