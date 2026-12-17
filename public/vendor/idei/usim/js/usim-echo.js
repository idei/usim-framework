(function initUsimEcho() {
    if (typeof window === 'undefined') {
        return;
    }

    const cfg = window.USIM_BROADCAST_CONFIG;
    if (!cfg || typeof cfg !== 'object' || !cfg.enabled || !cfg.key) {
        return;
    }

    if (window.Echo && (typeof window.Echo.private === 'function' || typeof window.Echo.channel === 'function')) {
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
        if (window.USIM_PUSH && typeof window.USIM_PUSH.syncEchoChannels === 'function') {
            window.USIM_PUSH.syncEchoChannels();
        }
    } catch (error) {
        console.warn('Failed to initialize USIM Echo client:', error);
    }
})();
