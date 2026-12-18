(function initUsimEcho() {
    if (typeof window === 'undefined') {
        return;
    }

    function normalizeTopic(topic) {
        return typeof topic === 'string' ? topic.trim() : '';
    }

    function sanitizeChannelTopic(topic) {
        return normalizeTopic(topic)
            .replace(/[^A-Za-z0-9_-]+/g, '_')
            .replace(/_+/g, '_')
            .replace(/^_+|_+$/g, '') || 'default';
    }

    function resolveBroadcastChannelName(topic) {
        const cfg = (window.USIM_BROADCAST_CONFIG && typeof window.USIM_BROADCAST_CONFIG === 'object')
            ? window.USIM_BROADCAST_CONFIG
            : {};
        const rawPrefix = typeof cfg.channel_prefix === 'string' && cfg.channel_prefix.trim()
            ? cfg.channel_prefix.trim().replace(/^\.+|\.+$/g, '')
            : 'usim.topics';
        return `${rawPrefix}.${sanitizeChannelTopic(topic)}`;
    }

    function resolveBroadcastChannelType() {
        const cfg = (window.USIM_BROADCAST_CONFIG && typeof window.USIM_BROADCAST_CONFIG === 'object')
            ? window.USIM_BROADCAST_CONFIG
            : {};
        const type = typeof cfg.channel_type === 'string' ? cfg.channel_type.trim().toLowerCase() : 'private';
        return type === 'public' ? 'public' : 'private';
    }

    function createEchoTransport() {
        const activeChannels = new Map();

        return {
            name: 'echo',

            getSocketId() {
                try {
                    if (window.Echo && typeof window.Echo.socketId === 'function') {
                        const id = window.Echo.socketId();
                        return typeof id === 'string' && id.trim() !== '' ? id.trim() : null;
                    }
                } catch (_err) {
                    // Ignore socketId errors while disconnected
                }
                return null;
            },

            subscribe(topic, onRemoteEvent) {
                const key = normalizeTopic(topic);
                if (!key || activeChannels.has(key) || !window.Echo) {
                    return false;
                }

                const channelName = resolveBroadcastChannelName(key);
                const channelType = resolveBroadcastChannelType();

                try {
                    const channel = channelType === 'public' && typeof window.Echo.channel === 'function'
                        ? window.Echo.channel(channelName)
                        : (typeof window.Echo.private === 'function' ? window.Echo.private(channelName) : null);

                    if (channel && typeof channel.listen === 'function') {
                        channel.listen('.usim.topic.changed', (event) => {
                            const eventPayload = (event && typeof event === 'object') ? event : {};
                            onRemoteEvent(eventPayload);
                        });
                        activeChannels.set(key, channelName);
                        return true;
                    }
                } catch (_err) {
                    // Ignore Echo attachment errors when broadcasting is unconfigured
                }

                return false;
            },

            unsubscribe(topic) {
                const key = normalizeTopic(topic);
                const channelName = activeChannels.get(key);
                if (channelName && window.Echo && typeof window.Echo.leave === 'function') {
                    try {
                        window.Echo.leave(channelName);
                    } catch (_err) {
                        // Ignore leave errors
                    }
                }
                activeChannels.delete(key);
            },
        };
    }

    function registerEchoTransport() {
        const transport = createEchoTransport();
        if (window.USIM_PUSH && typeof window.USIM_PUSH.setRemoteTransport === 'function') {
            window.USIM_PUSH.setRemoteTransport(transport);
        } else {
            window.__USIM_PENDING_PUSH_TRANSPORT = transport;
        }
    }

    const cfg = window.USIM_BROADCAST_CONFIG;
    if (!cfg || typeof cfg !== 'object' || !cfg.enabled || !cfg.key) {
        return;
    }

    if (window.Echo && (typeof window.Echo.private === 'function' || typeof window.Echo.channel === 'function')) {
        registerEchoTransport();
        return;
    }

    const EchoConstructor = typeof window.Echo === 'function'
        ? window.Echo
        : (window.Echo && typeof window.Echo.default === 'function' ? window.Echo.default : null);

    if (typeof EchoConstructor !== 'function') {
        return;
    }

    const wsHost = (typeof cfg.wsHost === 'string' && cfg.wsHost.trim() !== '')
        ? cfg.wsHost.trim()
        : window.location.hostname;

    const forceTLS = typeof cfg.forceTLS === 'boolean'
        ? cfg.forceTLS
        : (window.location.protocol === 'https:');

    const explicitPort = typeof cfg.wsPort === 'number' && cfg.wsPort > 0
        ? cfg.wsPort
        : (window.location.port ? Number(window.location.port) : (forceTLS ? 443 : 80));

    const wssPort = (typeof cfg.wssPort === 'number' && cfg.wssPort > 0)
        ? cfg.wssPort
        : (explicitPort || 443);

    const csrfMeta = typeof document !== 'undefined'
        ? document.querySelector('meta[name="csrf-token"]')
        : null;
    const csrfToken = csrfMeta ? (csrfMeta.getAttribute('content') || '') : '';

    const broadcaster = cfg.broadcaster === 'pusher' ? 'pusher' : 'reverb';
    const options = {
        broadcaster,
        key: cfg.key,
        wsHost,
        wsPort: explicitPort,
        wssPort,
        forceTLS,
        enabledTransports: ['ws', 'wss'],
        authEndpoint: cfg.authEndpoint || '/broadcasting/auth',
        auth: {
            headers: csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {},
        },
    };

    if (broadcaster === 'pusher') {
        options.cluster = cfg.cluster || 'mt1';
    }

    if (typeof window.Pusher !== 'undefined') {
        options.Pusher = window.Pusher;
    }

    try {
        window.Echo = new EchoConstructor(options);
        registerEchoTransport();
    } catch (error) {
        console.warn('Failed to initialize USIM Echo client:', error);
    }
})();
