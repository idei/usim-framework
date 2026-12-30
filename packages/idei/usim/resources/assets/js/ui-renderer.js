const DEFAULT_USIM_STORAGE_KEY = 'usim';
const USIM_STORAGE_KEY_SESSION = '__usim_storage_key__';
const USIM_CLIENT_ID_SESSION = '__usim_client_id__';
const DEFAULT_USIM_THEME = 'dark';
const SUPPORTED_USIM_THEMES = new Set(['light', 'dark', 'system']);

function safeParseJsonObject(rawValue) {
    if (typeof rawValue !== 'string' || !rawValue.trim()) {
        return null;
    }

    try {
        const parsed = JSON.parse(rawValue);
        return (parsed && typeof parsed === 'object') ? parsed : null;
    } catch (error) {
        return null;
    }
}

function getUsimClientId() {
    try {
        let clientId = sessionStorage.getItem(USIM_CLIENT_ID_SESSION);
        if (typeof clientId === 'string' && clientId.trim()) {
            return clientId.trim();
        }

        if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
            clientId = crypto.randomUUID();
        } else {
            clientId = 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
                const r = Math.random() * 16 | 0;
                const v = c === 'x' ? r : (r & 0x3 | 0x8);
                return v.toString(16);
            });
        }
        sessionStorage.setItem(USIM_CLIENT_ID_SESSION, clientId);
        return clientId;
    } catch (error) {
        return '';
    }
}
window.getUsimClientId = getUsimClientId;

(function initUsimPushBus() {
    if (typeof window === 'undefined' || window.USIM_PUSH) {
        return;
    }

    const LOCAL_REMOTE_DEDUP_MS = 350;
    const REMOTE_VERSION_DEDUP_MS = 2000;

    const subscribers = new Map();
    const attachedRemoteTopics = new Set();
    const recentLocalBroadcasts = new Map();
    const recentRemoteVersions = new Map();
    let remoteTransport = null;
    let broadcastChannel = null;

    function normalizeTopic(topic) {
        return typeof topic === 'string' ? topic.trim() : '';
    }

    function sanitizeChannelTopic(topic) {
        return normalizeTopic(topic)
            .replace(/[^A-Za-z0-9_-]+/g, '_')
            .replace(/_+/g, '_')
            .replace(/^_+|_+$/g, '') || 'default';
    }

    function resolveFallbackEchoTransport() {
        if (!window.Echo || (typeof window.Echo.private !== 'function' && typeof window.Echo.channel !== 'function')) {
            return null;
        }

        const channels = new Map();

        return {
            name: 'echo-fallback',

            getSocketId() {
                try {
                    if (window.Echo && typeof window.Echo.socketId === 'function') {
                        const id = window.Echo.socketId();
                        return typeof id === 'string' && id.trim() !== '' ? id.trim() : null;
                    }
                } catch (_err) {
                    // Ignore socketId errors
                }
                return null;
            },

            subscribe(topic, onRemoteEvent) {
                const key = normalizeTopic(topic);
                if (!key || channels.has(key) || !window.Echo) {
                    return false;
                }

                const cfg = (window.USIM_BROADCAST_CONFIG && typeof window.USIM_BROADCAST_CONFIG === 'object')
                    ? window.USIM_BROADCAST_CONFIG
                    : {};
                const rawPrefix = typeof cfg.channel_prefix === 'string' && cfg.channel_prefix.trim()
                    ? cfg.channel_prefix.trim().replace(/^\.+|\.+$/g, '')
                    : 'usim.topics';
                const channelName = `${rawPrefix}.${sanitizeChannelTopic(key)}`;
                const type = typeof cfg.channel_type === 'string' ? cfg.channel_type.trim().toLowerCase() : 'private';

                try {
                    const channel = type === 'public' && typeof window.Echo.channel === 'function'
                        ? window.Echo.channel(channelName)
                        : (typeof window.Echo.private === 'function' ? window.Echo.private(channelName) : null);

                    if (channel && typeof channel.listen === 'function') {
                        channel.listen('.usim.topic.changed', (event) => {
                            const eventPayload = (event && typeof event === 'object') ? event : {};
                            onRemoteEvent(eventPayload);
                        });
                        channels.set(key, channelName);
                        return true;
                    }
                } catch (_err) {
                    // Ignore Echo attachment errors when broadcasting is unconfigured
                }

                return false;
            },

            unsubscribe(topic) {
                const key = normalizeTopic(topic);
                const channelName = channels.get(key);
                if (channelName && window.Echo && typeof window.Echo.leave === 'function') {
                    try {
                        window.Echo.leave(channelName);
                    } catch (_err) {
                        // Ignore leave errors
                    }
                }
                channels.delete(key);
            },
        };
    }

    function emit(topic, payload = {}) {
        const key = normalizeTopic(topic);
        if (!key) {
            return;
        }
        const listeners = subscribers.get(key);
        if (!listeners || listeners.size === 0) {
            return;
        }
        for (const cb of Array.from(listeners)) {
            try {
                cb(payload);
            } catch (err) {
                console.warn('USIM_PUSH listener error:', err);
            }
        }
    }

    function shouldSuppressRemoteDuplicate(topic, eventPayload) {
        const now = Date.now();

        const lastLocal = recentLocalBroadcasts.get(topic);
        if (typeof lastLocal === 'number' && (now - lastLocal) <= LOCAL_REMOTE_DEDUP_MS) {
            return true;
        }

        const rawVersion = eventPayload && typeof eventPayload === 'object' ? eventPayload.version : null;
        if (typeof rawVersion === 'string' && rawVersion.trim() !== '') {
            const versionKey = `${topic}::${rawVersion.trim()}`;
            const seenAt = recentRemoteVersions.get(versionKey);
            if (typeof seenAt === 'number' && (now - seenAt) <= REMOTE_VERSION_DEDUP_MS) {
                return true;
            }
            recentRemoteVersions.set(versionKey, now);
            if (recentRemoteVersions.size > 100) {
                for (const [k, ts] of recentRemoteVersions.entries()) {
                    if ((now - ts) > REMOTE_VERSION_DEDUP_MS) {
                        recentRemoteVersions.delete(k);
                    }
                }
            }
        }

        return false;
    }

    if (typeof BroadcastChannel !== 'undefined') {
        try {
            broadcastChannel = new BroadcastChannel('usim:topics');
            broadcastChannel.addEventListener('message', (event) => {
                const data = event?.data;
                if (!data || typeof data !== 'object') {
                    return;
                }
                const topic = normalizeTopic(data.topic);
                if (!topic) {
                    return;
                }
                recentLocalBroadcasts.set(topic, Date.now());
                const payload = (data.payload && typeof data.payload === 'object') ? data.payload : {};
                emit(topic, { ...payload, source: 'push', remote: false });
            });
        } catch (_err) {
            broadcastChannel = null;
        }
    }

    function attachRemoteTopic(topic) {
        const key = normalizeTopic(topic);
        if (!key || attachedRemoteTopics.has(key)) {
            return;
        }

        if (!remoteTransport) {
            const fallback = resolveFallbackEchoTransport();
            if (fallback) {
                remoteTransport = fallback;
            }
        }

        if (!remoteTransport || typeof remoteTransport.subscribe !== 'function') {
            return;
        }

        try {
            const attached = remoteTransport.subscribe(key, (eventPayload = {}) => {
                if (shouldSuppressRemoteDuplicate(key, eventPayload)) {
                    return;
                }
                emit(key, { ...eventPayload, source: 'push', remote: true });
            });

            if (attached !== false) {
                attachedRemoteTopics.add(key);
            }
        } catch (_err) {
            // Ignore remote transport attachment errors
        }
    }

    function detachRemoteTopicIfUnused(topic) {
        const key = normalizeTopic(topic);
        const listeners = subscribers.get(key);
        if (listeners && listeners.size > 0) {
            return;
        }

        if (attachedRemoteTopics.has(key) && remoteTransport && typeof remoteTransport.unsubscribe === 'function') {
            try {
                remoteTransport.unsubscribe(key);
            } catch (_err) {
                // Ignore transport unsubscribe errors
            }
        }
        attachedRemoteTopics.delete(key);
    }

    function detachAllRemoteTopics() {
        if (remoteTransport && typeof remoteTransport.unsubscribe === 'function') {
            for (const key of Array.from(attachedRemoteTopics)) {
                try {
                    remoteTransport.unsubscribe(key);
                } catch (_err) {
                    // Ignore transport unsubscribe errors
                }
            }
        }
        attachedRemoteTopics.clear();
    }

    window.USIM_PUSH = {
        subscribe(topic, callback) {
            const key = normalizeTopic(topic);
            if (!key || typeof callback !== 'function') {
                return () => {};
            }

            let listeners = subscribers.get(key);
            if (!listeners) {
                listeners = new Set();
                subscribers.set(key, listeners);
            }
            listeners.add(callback);
            attachRemoteTopic(key);

            return () => {
                const current = subscribers.get(key);
                if (current) {
                    current.delete(callback);
                    if (current.size === 0) {
                        subscribers.delete(key);
                    }
                }
                detachRemoteTopicIfUnused(key);
            };
        },

        publishLocal(topic, payload = {}) {
            const key = normalizeTopic(topic);
            if (!key || !broadcastChannel) {
                return;
            }
            try {
                broadcastChannel.postMessage({ topic: key, payload });
            } catch (_err) {
                // Ignore BroadcastChannel postMessage failures
            }
        },

        setRemoteTransport(transport) {
            detachAllRemoteTopics();
            remoteTransport = (transport && typeof transport === 'object' && typeof transport.subscribe === 'function')
                ? transport
                : null;

            if (remoteTransport) {
                for (const key of subscribers.keys()) {
                    attachRemoteTopic(key);
                }
            }
        },

        clearRemoteTransport() {
            detachAllRemoteTopics();
            remoteTransport = null;
        },

        getSocketId() {
            if (remoteTransport && typeof remoteTransport.getSocketId === 'function') {
                try {
                    const id = remoteTransport.getSocketId();
                    if (typeof id === 'string' && id.trim() !== '') {
                        return id.trim();
                    }
                } catch (_err) {
                    // Ignore transport socketId errors
                }
            }

            if (window.Echo && typeof window.Echo.socketId === 'function') {
                try {
                    const id = window.Echo.socketId();
                    if (typeof id === 'string' && id.trim() !== '') {
                        return id.trim();
                    }
                } catch (_err) {
                    // Ignore Echo socketId errors
                }
            }

            return null;
        },

        syncEchoChannels() {
            for (const key of subscribers.keys()) {
                attachRemoteTopic(key);
            }
        },

        emit,
    };

    if (window.__USIM_PENDING_PUSH_TRANSPORT) {
        window.USIM_PUSH.setRemoteTransport(window.__USIM_PENDING_PUSH_TRANSPORT);
        delete window.__USIM_PENDING_PUSH_TRANSPORT;
    }
})();

function getUsimSocketHeaders() {
    if (typeof window === 'undefined') {
        return {};
    }

    const socketId = (window.USIM_PUSH && typeof window.USIM_PUSH.getSocketId === 'function')
        ? window.USIM_PUSH.getSocketId()
        : ((window.Echo && typeof window.Echo.socketId === 'function') ? window.Echo.socketId() : null);

    return (typeof socketId === 'string' && socketId.trim() !== '')
        ? { 'X-Socket-ID': socketId.trim() }
        : {};
}
window.getUsimSocketHeaders = getUsimSocketHeaders;

function detectUsimStorageKeyFromSessionStorage() {
    try {
        const keys = Object.keys(sessionStorage);
        let fallbackCandidate = '';

        for (const key of keys) {
            if (key === USIM_STORAGE_KEY_SESSION || key === USIM_CLIENT_ID_SESSION || key === 'pendingToast') {
                continue;
            }

            const parsedObject = safeParseJsonObject(sessionStorage.getItem(key));
            if (!parsedObject) {
                continue;
            }

            const parsedKeys = Object.keys(parsedObject);
            const hasStoreVariables = parsedKeys.some(parsedKey => parsedKey.startsWith('store_'));
            if (!hasStoreVariables) {
                continue;
            }

            // Strong signal: store_theme exists in this payload.
            if (Object.prototype.hasOwnProperty.call(parsedObject, 'store_theme')) {
                return key;
            }

            // Keep first store_* candidate as fallback.
            if (!fallbackCandidate) {
                fallbackCandidate = key;
            }
        }

        return fallbackCandidate || '';
    } catch (error) {
        // Ignore storage access errors (private mode / blocked storage)
        return '';
    }
}

function setActiveUsimStorageKey(key) {
    const normalizedKey = typeof key === 'string' ? key.trim() : '';
    if (!normalizedKey) {
        return;
    }

    window.USIM_STORAGE_KEY = normalizedKey;

    try {
        sessionStorage.setItem(USIM_STORAGE_KEY_SESSION, normalizedKey);
    } catch (error) {
        // Ignore storage access errors (private mode / blocked storage)
    }
}

function getActiveUsimStorageKey() {
    const windowKey = typeof window.USIM_STORAGE_KEY === 'string'
        ? window.USIM_STORAGE_KEY.trim()
        : '';
    if (windowKey) {
        return windowKey;
    }

    try {
        const sessionKey = sessionStorage.getItem(USIM_STORAGE_KEY_SESSION);
        if (typeof sessionKey === 'string' && sessionKey.trim()) {
            return sessionKey.trim();
        }
    } catch (error) {
        // Ignore storage access errors (private mode / blocked storage)
    }

    const detectedStorageKey = detectUsimStorageKeyFromSessionStorage();
    if (detectedStorageKey) {
        setActiveUsimStorageKey(detectedStorageKey);
        return detectedStorageKey;
    }

    return DEFAULT_USIM_STORAGE_KEY;
}

function getUsimLocalStorageObject(storageKey = getActiveUsimStorageKey()) {
    try {
        const raw = typeof localStorage !== 'undefined' ? localStorage.getItem(storageKey) : null;
        return safeParseJsonObject(raw) || {};
    } catch (_error) {
        return {};
    }
}

function getUsimSessionStorageObject(storageKey = getActiveUsimStorageKey()) {
    try {
        const raw = typeof sessionStorage !== 'undefined' ? sessionStorage.getItem(storageKey) : null;
        return safeParseJsonObject(raw) || {};
    } catch (_error) {
        return {};
    }
}

function getUsimStorageValue() {
    const storageKey = getActiveUsimStorageKey();
    const localObj = getUsimLocalStorageObject(storageKey);
    const sessionObj = getUsimSessionStorageObject(storageKey);
    const hasLocal = Object.keys(localObj).length > 0;
    const hasSession = Object.keys(sessionObj).length > 0;

    if (hasLocal || hasSession) {
        return JSON.stringify(Object.assign({}, localObj, sessionObj));
    }

    try {
        return sessionStorage.getItem(storageKey) || '';
    } catch (error) {
        return '';
    }
}

function encodeHeaderSafeValue(rawValue) {
    if (typeof rawValue !== 'string' || rawValue.length === 0) {
        return '';
    }

    try {
        const utf8Bytes = new TextEncoder().encode(rawValue);
        let binary = '';
        for (const byte of utf8Bytes) {
            binary += String.fromCharCode(byte);
        }
        return `b64:${btoa(binary)}`;
    } catch (error) {
        // Fallback: return raw value if encoding APIs are unavailable.
        return rawValue;
    }
}
window.encodeHeaderSafeValue = encodeHeaderSafeValue;

function getUsimStorageHeaderValue() {
    return encodeHeaderSafeValue(getUsimStorageValue());
}

/**
 * Get CSRF headers for HTTP requests.
 * Prefers dynamic XSRF-TOKEN cookie updated automatically by Laravel on each web response,
 * falling back to the meta tag if cookie is not yet accessible.
 */
function getCsrfHeaders() {
    const match = document.cookie.match(new RegExp('(^|;\\s*)(XSRF-TOKEN)=([^;]*)'));
    if (match && match[3]) {
        return {
            'X-XSRF-TOKEN': decodeURIComponent(match[3]),
        };
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    if (csrfToken) {
        return {
            'X-CSRF-TOKEN': csrfToken,
        };
    }

    return {};
}

// Make available globally for other modular components
window.getCsrfHeaders = getCsrfHeaders;

function getCurrentQueryParams() {
    if (typeof window === 'undefined') {
        return new URLSearchParams();
    }
    const helpers = window.USIM_COMPONENT_HELPERS;
    if (helpers && typeof helpers.getCurrentQueryParams === 'function') {
        return helpers.getCurrentQueryParams();
    }
    if (window.location && window.location.search) {
        return new URLSearchParams(window.location.search);
    }
    if (window.QUERY_PARAMS instanceof URLSearchParams) {
        return window.QUERY_PARAMS;
    }
    if (typeof window.QUERY_PARAMS === 'string') {
        return new URLSearchParams(window.QUERY_PARAMS);
    }
    return new URLSearchParams();
}
window.getCurrentQueryParams = getCurrentQueryParams;

function getUiEventUrl() {
    const helpers = window.USIM_COMPONENT_HELPERS;
    if (helpers && typeof helpers.buildUiEventUrl === 'function') {
        return helpers.buildUiEventUrl();
    }
    const origin = (typeof window !== 'undefined' && window.location?.origin) || 'http://localhost';
    const url = new URL('/api/ui-event', origin);
    const currentParams = getCurrentQueryParams();
    for (const [key, value] of currentParams.entries()) {
        url.searchParams.append(key, value);
    }
    return `${url.pathname}${url.search}`;
}
window.getUiEventUrl = getUiEventUrl;

function getUsimStorageObject() {
    const storageKey = getActiveUsimStorageKey();
    return Object.assign({}, getUsimLocalStorageObject(storageKey), getUsimSessionStorageObject(storageKey));
}

function getPersistedStoreValue(storeKey) {
    if (typeof storeKey !== 'string' || !storeKey.trim()) {
        return null;
    }

    const storageKey = getActiveUsimStorageKey();
    if (storeKey.startsWith('local_')) {
        const localObj = getUsimLocalStorageObject(storageKey);
        if (Object.prototype.hasOwnProperty.call(localObj, storeKey)) {
            return localObj[storeKey];
        }
        try {
            const legacyLocal = typeof localStorage !== 'undefined' ? localStorage.getItem(storeKey) : null;
            if (legacyLocal !== null) {
                return legacyLocal;
            }
        } catch (_error) {
            // Ignore storage read errors
        }
    }

    const storageObject = getUsimStorageObject();
    if (Object.prototype.hasOwnProperty.call(storageObject, storeKey)) {
        return storageObject[storeKey];
    }

    // Backward compatibility for legacy flat keys in sessionStorage.
    try {
        const legacyValue = sessionStorage.getItem(storeKey);
        return legacyValue !== null ? legacyValue : null;
    } catch (error) {
        return null;
    }
}

function persistStoreValue(storeKey, value) {
    if (typeof storeKey !== 'string' || !storeKey.trim()) {
        return false;
    }

    try {
        const storageKey = getActiveUsimStorageKey();
        if (storeKey.startsWith('local_') && typeof localStorage !== 'undefined') {
            const localObject = getUsimLocalStorageObject(storageKey);
            localObject[storeKey] = value;
            localStorage.setItem(storageKey, JSON.stringify(localObject));
            return true;
        }

        const sessionObject = getUsimSessionStorageObject(storageKey);
        sessionObject[storeKey] = value;
        sessionStorage.setItem(storageKey, JSON.stringify(sessionObject));
        return true;
    } catch (error) {
        // Ignore storage write errors (private mode / blocked storage)
        return false;
    }
}

function normalizeUsimTheme(theme) {
    if (typeof theme !== 'string') {
        return null;
    }

    const normalizedTheme = theme.trim().toLowerCase();
    if (!SUPPORTED_USIM_THEMES.has(normalizedTheme)) {
        return null;
    }

    return normalizedTheme;
}

function resolveEffectiveUsimTheme(themePreference) {
    const normalized = normalizeUsimTheme(themePreference);
    if (!normalized) {
        return null;
    }
    if (normalized === 'system') {
        try {
            return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches
                ? 'dark'
                : 'light';
        } catch (_error) {
            return DEFAULT_USIM_THEME;
        }
    }
    return normalized;
}

function getThemePreferenceFromDocument() {
    const pref = document.documentElement.getAttribute('data-theme-preference');
    return normalizeUsimTheme(pref) || getThemeFromDocument();
}

function getThemeFromDocument() {
    const htmlTheme = document.documentElement.getAttribute('data-theme');
    const bodyTheme = document.body ? document.body.getAttribute('data-theme') : null;
    return normalizeUsimTheme(htmlTheme) || normalizeUsimTheme(bodyTheme);
}

function applyThemeToDocument(theme, dispatchChangeEvent = false, source = 'framework') {
    const normalizedPreference = normalizeUsimTheme(theme);
    const effectiveTheme = resolveEffectiveUsimTheme(normalizedPreference);
    if (!normalizedPreference || !effectiveTheme) {
        return false;
    }

    document.documentElement.setAttribute('data-theme', effectiveTheme);
    document.documentElement.setAttribute('data-theme-preference', normalizedPreference);
    document.documentElement.style.colorScheme = effectiveTheme;

    if (document.body) {
        document.body.setAttribute('data-theme', effectiveTheme);
        document.body.setAttribute('data-theme-preference', normalizedPreference);
        document.body.style.colorScheme = effectiveTheme;
    }

    if (dispatchChangeEvent) {
        window.dispatchEvent(new CustomEvent('usim:theme-changed', {
            detail: { theme: effectiveTheme, preference: normalizedPreference, source }
        }));
    }

    return true;
}

function setGlobalUsimTheme(theme, source = 'framework-api', dispatchChangeEvent = true, persistTheme = true) {
    const normalizedPreference = normalizeUsimTheme(theme);
    const effectiveTheme = resolveEffectiveUsimTheme(normalizedPreference);
    if (!normalizedPreference || !effectiveTheme) {
        return false;
    }

    applyThemeToDocument(normalizedPreference, false, source);

    if (persistTheme) {
        persistStoreValue('local_theme', normalizedPreference);
        persistStoreValue('store_theme', normalizedPreference);
    }

    if (dispatchChangeEvent) {
        window.dispatchEvent(new CustomEvent('usim:theme-changed', {
            detail: { theme: effectiveTheme, preference: normalizedPreference, source }
        }));
    }

    return true;
}

function applyPersistedThemeFromStorage(dispatchChangeEvent = false, source = 'storage') {
    const persistedLocalTheme = getPersistedStoreValue('local_theme');
    if (normalizeUsimTheme(persistedLocalTheme)) {
        return setGlobalUsimTheme(persistedLocalTheme, source, dispatchChangeEvent, false);
    }

    const persistedStoreTheme = getPersistedStoreValue('store_theme');
    if (normalizeUsimTheme(persistedStoreTheme)) {
        return setGlobalUsimTheme(persistedStoreTheme, source, dispatchChangeEvent, false);
    }

    const documentTheme = getThemePreferenceFromDocument();
    if (documentTheme) {
        return setGlobalUsimTheme(documentTheme, source, dispatchChangeEvent, false);
    }

    return setGlobalUsimTheme(DEFAULT_USIM_THEME, source, dispatchChangeEvent, false);
}

function normalizeUsimLanguage(lang) {
    if (typeof lang !== 'string') {
        return null;
    }

    const normalized = lang.trim().toLowerCase().replace(/_/g, '-');
    return normalized || null;
}

function setDocumentLanguage(lang) {
    const normalized = normalizeUsimLanguage(lang);
    if (!normalized || typeof document === 'undefined' || !document.documentElement) {
        return null;
    }

    document.documentElement.lang = normalized;
    return normalized;
}

function applyPersistedLanguageFromStorage() {
    const persistedLang = getPersistedStoreValue('local_lang') || getPersistedStoreValue('store_lang');
    return setDocumentLanguage(persistedLang);
}

function normalizeTextLineBreaks(value) {
    const text = value === undefined || value === null ? '' : String(value);
    return text.replace(/\r\n?/g, '\n').replace(/\\n/g, '\n');
}

function escapeHtml(text) {
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function sanitizeMarkdownUrl(rawUrl) {
    const value = String(rawUrl || '').trim();
    if (!value) {
        return '#';
    }

    if (value.startsWith('/')) {
        return value;
    }

    const lowered = value.toLowerCase();
    const allowedProtocols = ['http://', 'https://', 'mailto:', 'tel:'];
    if (allowedProtocols.some(protocol => lowered.startsWith(protocol))) {
        return value;
    }

    return '#';
}

function renderSimpleMarkdownToSafeHtml(value) {
    const normalizedText = normalizeTextLineBreaks(value);
    let html = escapeHtml(normalizedText);

    // Inline code first to prevent other markdown replacements from changing code snippets.
    html = html.replace(/`([^`]+)`/g, '<code>$1</code>');

    // Links: [label](https://example.com)
    html = html.replace(/\[([^\]]+)\]\(([^)]+)\)/g, (_match, label, url) => {
        const safeUrl = escapeHtml(sanitizeMarkdownUrl(url));
        return `<a href="${safeUrl}" target="_blank" rel="noopener noreferrer">${label}</a>`;
    });

    // Basic emphasis support.
    html = html.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    html = html.replace(/__([^_]+)__/g, '<strong>$1</strong>');
    html = html.replace(/\*([^*]+)\*/g, '<em>$1</em>');
    html = html.replace(/_([^_]+)_/g, '<em>$1</em>');
    html = html.replace(/~~([^~]+)~~/g, '<del>$1</del>');

    // Headings (single-line).
    html = html.replace(/^######\s+(.+)$/gm, '<h6>$1</h6>');
    html = html.replace(/^#####\s+(.+)$/gm, '<h5>$1</h5>');
    html = html.replace(/^####\s+(.+)$/gm, '<h4>$1</h4>');
    html = html.replace(/^###\s+(.+)$/gm, '<h3>$1</h3>');
    html = html.replace(/^##\s+(.+)$/gm, '<h2>$1</h2>');
    html = html.replace(/^#\s+(.+)$/gm, '<h1>$1</h1>');

    // Preserve line breaks from plain text and escaped "\\n" payloads.
    html = html.replace(/\n/g, '<br>');

    return html;
}

// Apply theme and language as early as possible before initial UI render.
applyPersistedThemeFromStorage(false, 'framework-bootstrap');
applyPersistedLanguageFromStorage();

window.USIM_THEME = {
    get() {
        return getThemeFromDocument()
            || resolveEffectiveUsimTheme(getPersistedStoreValue('local_theme') || getPersistedStoreValue('store_theme'))
            || DEFAULT_USIM_THEME;
    },
    getPreference() {
        return getThemePreferenceFromDocument()
            || normalizeUsimTheme(getPersistedStoreValue('local_theme') || getPersistedStoreValue('store_theme'))
            || DEFAULT_USIM_THEME;
    },
    set(theme, source = 'external') {
        return setGlobalUsimTheme(theme, source, true, true);
    }
};

// Keep 'system' theme reactive when OS color scheme changes.
if (typeof window.matchMedia === 'function') {
    try {
        const systemDarkQuery = window.matchMedia('(prefers-color-scheme: dark)');
        const onSystemSchemeChange = () => {
            if (getThemePreferenceFromDocument() === 'system') {
                applyThemeToDocument('system', true, 'system-color-scheme-change');
            }
        };
        if (typeof systemDarkQuery.addEventListener === 'function') {
            systemDarkQuery.addEventListener('change', onSystemSchemeChange);
        } else if (typeof systemDarkQuery.addListener === 'function') {
            systemDarkQuery.addListener(onSystemSchemeChange);
        }
    } catch (_error) {
        // Ignore matchMedia errors
    }
}

// Sync local_theme across sibling tabs when localStorage updates.
window.addEventListener('storage', (event) => {
    if (!event || event.storageArea !== localStorage) {
        return;
    }
    const activeKey = getActiveUsimStorageKey();
    if (event.key === activeKey) {
        applyPersistedThemeFromStorage(true, 'cross-tab-local-storage');
        applyPersistedLanguageFromStorage();
    }
});

window.addEventListener('usim:theme-changed', (event) => {
    const theme = event?.detail?.theme;
    const source = event?.detail?.source;

    if (typeof source === 'string' && source.startsWith('framework-')) {
        return;
    }

    if (!normalizeUsimTheme(theme)) {
        return;
    }

    setGlobalUsimTheme(theme, 'framework-event-sync', false, true);
});

// ==================== Base Component Class ====================
class UIComponent {
    constructor(id, config) {
        this.id = id;
        this.config = config;
        this.element = null;
    }

    getComponentId() {
        const parsedId = Number.parseInt(this.id, 10);
        return Number.isNaN(parsedId) ? this.id : parsedId;
    }

    render() {
        // Override in subclasses
        throw new Error('render() must be implemented by subclass');
    }

    mount(parentElement) {
        if (!this.element) {
            this.element = this.render();
        }
        if (parentElement) {
            parentElement.appendChild(this.element);
        }
    }

    applyCommonAttributes(element) {
        const componentId = this.getComponentId();
        const isTransparentColor = (value) => {
            if (typeof value !== 'string') {
                return false;
            }

            const normalized = value.trim().toLowerCase();
            if (!normalized) {
                return false;
            }

            if (normalized === 'transparent') {
                return true;
            }

            const rgbaMatch = normalized.match(/^rgba\([^,]+,[^,]+,[^,]+,\s*([\d.]+)\s*\)$/);
            if (rgbaMatch) {
                return Number(rgbaMatch[1]) < 1;
            }

            const hslaMatch = normalized.match(/^hsla\([^,]+,[^,]+,[^,]+,\s*([\d.]+)\s*\)$/);
            if (hslaMatch) {
                return Number(hslaMatch[1]) < 1;
            }

            const hexAlphaMatch = normalized.match(/^#([0-9a-f]{8})$/);
            if (hexAlphaMatch) {
                const alphaHex = hexAlphaMatch[1].slice(6, 8);
                return parseInt(alphaHex, 16) < 255;
            }

            return false;
        };
        const normalizeSizeValue = (value) => typeof value === 'number' ? value + 'px' : value;
        const normalizeOffset = (value) => {
            if (value === undefined || value === null || value === '') return '0px';
            if (typeof value === 'number') return `${value}px`;
            const trimmed = String(value).trim();
            return /^\d+(\.\d+)?$/.test(trimmed) ? `${trimmed}px` : trimmed;
        };
        const normalizeAnchor = (value) => {
            if (!value) return null;
            const raw = String(value).trim().toUpperCase().replace(/-/g, '_');
            const aliases = {
                TOP_MIDDLE: 'TOP_CENTER',
                BOTTOM_MIDDLE: 'BOTTOM_CENTER',
                LEFT_TOP: 'TOP_LEFT',
                LEFT_MIDDLE: 'MIDDLE_LEFT',
                LEFT_BOTTOM: 'BOTTOM_LEFT',
                RIGHT_TOP: 'TOP_RIGHT',
                RIGHT_MIDDLE: 'MIDDLE_RIGHT',
                RIGHT_BOTTOM: 'BOTTOM_RIGHT',
            };
            return aliases[raw] || raw;
        };
        const layout = typeof this.config.layout === 'string'
            ? this.config.layout.toLowerCase()
            : null;

        element.setAttribute('data-component-id', componentId);
        if (this.config._order !== undefined && this.config._order !== null) {
            element.setAttribute('data-order', String(this.config._order));
        }
        if (this.config.name) {
            element.id = this.config.name;
            element.setAttribute('data-name', this.config.name);
        }

        // Visibility and layout display handling
        const isHidden = this.config.visible === false || this.config.visible === 'false';
        if (isHidden) {
            element.style.setProperty('display', 'none', 'important');
        } else {
            if (element.style.getPropertyValue('display') === 'none') {
                element.style.removeProperty('display');
            }
            // Ensure layout-specific spacing works even when CSS only defines part of the layouts.
            if (layout === 'grid') {
                element.style.setProperty('display', 'grid', 'important');
            } else if (layout === 'flex') {
                element.style.setProperty('display', 'flex', 'important');
            }
        }

        if (this.config.flex_direction) {
            element.style.setProperty('flex-direction', this.config.flex_direction, 'important');
        }
        if (this.config.flex_wrap) {
            element.style.setProperty('flex-wrap', this.config.flex_wrap, 'important');
        }

        if (this.config.grid_template_columns) {
            element.style.setProperty('grid-template-columns', this.config.grid_template_columns);
        }
        if (this.config.grid_template_rows) {
            element.style.setProperty('grid-template-rows', this.config.grid_template_rows, 'important');
        }
        if (this.config.grid_template_areas) {
            element.style.setProperty('grid-template-areas', this.config.grid_template_areas, 'important');
        }
        if (this.config.grid_auto_columns) {
            element.style.setProperty('grid-auto-columns', this.config.grid_auto_columns, 'important');
        }
        if (this.config.grid_auto_rows) {
            element.style.setProperty('grid-auto-rows', this.config.grid_auto_rows, 'important');
        }
        if (this.config.grid_auto_flow) {
            element.style.setProperty('grid-auto-flow', this.config.grid_auto_flow, 'important');
        }
        if (this.config.grid_column) {
            element.style.setProperty('grid-column', this.config.grid_column);
        }
        if (this.config.grid_row) {
            element.style.setProperty('grid-row', this.config.grid_row, 'important');
        }
        if (this.config.grid_area) {
            element.style.setProperty('grid-area', this.config.grid_area, 'important');
        }

        // Apply visual styling if specified
        if (this.config.background_color) {
            const isTopMenuBar = element.id === 'top-menu-bar' || this.config.name === 'top-menu-bar';
            if (isTopMenuBar && isTransparentColor(this.config.background_color)) {
                element.style.backgroundColor = 'var(--usim-menu-bar-bg, var(--ui-surface))';
            } else {
                element.style.backgroundColor = this.config.background_color;
            }
        }
        if (this.config.text_color) {
            element.style.color = this.config.text_color;
        }
        if (this.config.border_color) {
            element.style.borderColor = this.config.border_color;
        }
        if (this.config.background_image) {
            element.style.backgroundImage = `url(${this.config.background_image})`;
        }
        if (this.config.background_size) {
            element.style.backgroundSize = this.config.background_size;
        }
        if (this.config.background_position) {
            element.style.backgroundPosition = this.config.background_position;
        }
        if (this.config.border) {
            element.style.border = this.config.border === true
                ? '1px solid #d7dee8'
                : this.config.border;
        }
        if (this.config.box_shadow) {
            element.style.boxShadow = this.config.box_shadow;
        }
        if (this.config.border_radius) {
            element.style.borderRadius = this.config.border_radius;
        }
        if (this.config.opacity !== undefined && this.config.opacity !== null) {
            element.style.opacity = this.config.opacity;
        }

        // Apply layout properties with !important to override CSS
        if (this.config.justify_content) {
            element.style.setProperty('justify-content', this.config.justify_content, 'important');
        }
        if (this.config.align_items) {
            element.style.setProperty('align-items', this.config.align_items, 'important');
        }
        if (this.config.justify_self) {
            element.style.setProperty('justify-self', this.config.justify_self, 'important');
        }
        if (this.config.align_self) {
            element.style.setProperty('align-self', this.config.align_self, 'important');
        }
        if (this.config.gap !== undefined && this.config.gap !== null && this.config.gap !== '') {
            element.style.setProperty('gap', normalizeSizeValue(this.config.gap), 'important');
        }
        if (this.config.row_gap !== undefined && this.config.row_gap !== null && this.config.row_gap !== '') {
            element.style.setProperty('row-gap', normalizeSizeValue(this.config.row_gap), 'important');
        }
        if (this.config.column_gap !== undefined && this.config.column_gap !== null && this.config.column_gap !== '') {
            element.style.setProperty('column-gap', normalizeSizeValue(this.config.column_gap), 'important');
        }

        // Apply padding
        if (this.config.padding !== undefined) {
            if (typeof this.config.padding === 'number') {
                element.style.padding = this.config.padding + 'px';
            } else {
                element.style.padding = this.config.padding;
            }
        }

        // Apply margin
        if (this.config.margin !== undefined) {
            element.style.margin = this.config.margin;
        }
        if (this.config.margin_left !== undefined) {
            element.style.setProperty('margin-left', this.config.margin_left, 'important');
        }
        if (this.config.margin_right !== undefined) {
            element.style.setProperty('margin-right', this.config.margin_right, 'important');
        }
        if (this.config.margin_top !== undefined) {
            element.style.marginTop = this.config.margin_top;
        }
        if (this.config.margin_bottom !== undefined) {
            element.style.marginBottom = this.config.margin_bottom;
        }

        // Apply sizing
        if (this.config.width !== undefined) {
            element.style.width = this.config.width;
        }
        if (this.config.height !== undefined) {
            element.style.height = this.config.height;
        }
        if (this.config.max_width !== undefined) {
            element.style.maxWidth = normalizeSizeValue(this.config.max_width);
        }
        if (this.config.max_height !== undefined) {
            element.style.maxHeight = this.config.max_height;
        }
        if (this.config.min_width !== undefined) {
            element.style.minWidth = normalizeSizeValue(this.config.min_width);
        }
        if (this.config.min_height !== undefined) {
            element.style.minHeight = this.config.min_height;
        }

        // Apply font size
        if (this.config.font_size) {
            element.style.fontSize = this.config.font_size + 'px';
        }

        // Apply custom CSS classes
        if (typeof this.config.custom_class === 'string' && this.config.custom_class.trim() !== '') {
            this.config.custom_class
                .trim()
                .split(/\s+/)
                .filter(Boolean)
                .forEach((cls) => element.classList.add(cls));
        }

        // Apply custom data-* attributes (e.g. data-layout-slot, data-split-pane)
        if (this.config.data_attributes && typeof this.config.data_attributes === 'object') {
            Object.entries(this.config.data_attributes).forEach(([attrKey, attrVal]) => {
                if (attrKey && attrVal !== null && attrVal !== undefined) {
                    const normalizedKey = attrKey.startsWith('data-') ? attrKey : `data-${attrKey}`;
                    element.setAttribute(normalizedKey, String(attrVal));
                }
            });
        }

        // Apply accessibility attributes
        if (this.config.aria_label) {
            element.setAttribute('aria-label', this.config.aria_label);
        }
        if (this.config.role) {
            element.setAttribute('role', this.config.role);
        }

        // Generic positioning for all components (except menu dropdown trigger positioning)
        const isMenuDropdown = (this.config.type || '').toLowerCase() === 'menudropdown';
        if (!isMenuDropdown) {
            const rawPosition = this.config.position;
            const rawMode = typeof this.config.position_mode === 'string'
                ? this.config.position_mode.toLowerCase()
                : null;
            const cssPositionModes = new Set(['static', 'relative', 'absolute', 'fixed', 'sticky']);

            // Backward compatibility: allow using position as CSS mode.
            const positionAsMode = typeof rawPosition === 'string' && cssPositionModes.has(rawPosition.toLowerCase())
                ? rawPosition.toLowerCase()
                : null;

            const mode = rawMode || positionAsMode;
            const anchor = normalizeAnchor(rawPosition);

            if (mode && cssPositionModes.has(mode)) {
                element.style.position = mode;
            }

            if (this.config.z_index !== undefined && this.config.z_index !== null && this.config.z_index !== '') {
                element.style.zIndex = String(this.config.z_index);
            }

            // Anchor positioning applies only when mode supports offsets.
            const supportsAnchors = (mode === 'absolute' || mode === 'fixed');
            if (supportsAnchors && anchor) {
                const x = normalizeOffset(this.config.position_offset_x);
                const y = normalizeOffset(this.config.position_offset_y);

                // Reset before applying anchor mapping
                element.style.top = '';
                element.style.right = '';
                element.style.bottom = '';
                element.style.left = '';
                element.style.translate = '';

                switch (anchor) {
                    case 'TOP_LEFT':
                        element.style.top = y;
                        element.style.left = x;
                        break;
                    case 'TOP_CENTER':
                        element.style.top = y;
                        element.style.left = '50%';
                        element.style.translate = '-50% 0';
                        break;
                    case 'TOP_RIGHT':
                        element.style.top = y;
                        element.style.right = x;
                        break;
                    case 'MIDDLE_LEFT':
                        element.style.top = '50%';
                        element.style.left = x;
                        element.style.translate = '0 -50%';
                        break;
                    case 'CENTER':
                        element.style.top = '50%';
                        element.style.left = '50%';
                        element.style.translate = '-50% -50%';
                        break;
                    case 'MIDDLE_RIGHT':
                        element.style.top = '50%';
                        element.style.right = x;
                        element.style.translate = '0 -50%';
                        break;
                    case 'BOTTOM_LEFT':
                        element.style.bottom = y;
                        element.style.left = x;
                        break;
                    case 'BOTTOM_CENTER':
                        element.style.bottom = y;
                        element.style.left = '50%';
                        element.style.translate = '-50% 0';
                        break;
                    case 'BOTTOM_RIGHT':
                        element.style.bottom = y;
                        element.style.right = x;
                        break;
                    default:
                        // Unknown anchor: leave as-is
                        break;
                }
            }
        }

        return element;
    }

    /**
     * Dispatch an action using USIM component helpers (sendUiEvent + applyUiUpdate)
     * or fallback to sendEventToBackend.
     *
     * @param {string} action - Action name (e.g. 'on_plain_saved', 'submit')
     * @param {object} [parameters={}] - Action parameters
     * @param {string} [event='input'] - Event type
     */
    async triggerAction(action, parameters = {}, event = 'input') {
        try {
            const componentId = this.getComponentId();
            const helpers = window.USIM_COMPONENT_HELPERS;
            if (helpers?.sendUiEvent) {
                const { ok, result } = await helpers.sendUiEvent({
                    componentId,
                    event,
                    action,
                    parameters,
                });

                if (ok) {
                    helpers.applyUiUpdate?.(result);
                }
                return;
            }

            if (typeof this.sendEventToBackend === 'function') {
                await this.sendEventToBackend(event, action, parameters);
            }
        } catch (error) {
            console.error(`UIComponent [${this.constructor.name}] triggerAction error:`, error);
        }
    }

    /**
     * Send UI event to backend
     *
     * @param {string} event - Event type (click, change, etc.)
     * @param {string} action - Action name (snake_case)
     * @param {object} parameters - Event parameters
     */
    async sendEventToBackend(event, action, parameters = {}) {
        try {
            const csrfHeaders = getCsrfHeaders();
            const componentId = this.getComponentId();

            // Get USIM storage, client ID, and ClientContext headers
            const usimStorage = getUsimStorageHeaderValue();
            const usimClientId = getUsimClientId();
            const usimClientContext = typeof window.getUsimClientContextHeaderValue === 'function'
                ? window.getUsimClientContextHeaderValue()
                : '';

            // console.log('Sending event:', { component_id: componentId, action, csrfHeaders });

            const response = await fetch(getUiEventUrl(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-USIM-Storage': usimStorage,
                    ...(usimClientId ? { 'X-UI-Client-Id': usimClientId } : {}),
                    ...(usimClientContext ? { 'X-USIM-Client-Context': usimClientContext } : {}),
                    ...getUsimSocketHeaders(),
                    ...csrfHeaders,
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    component_id: componentId,
                    event: event,
                    action: action,
                    parameters: parameters,
                }),
            });

            let result = {};
            try {
                result = await response.json();
            } catch (_err) {
                result = {};
            }

            // ÉXITO: response.ok = true (status 200-299)
            if (response.ok) {
                // Handle UI updates using global renderer
                if (result && Object.keys(result).length > 0) {
                    if (globalRenderer) {
                        globalRenderer.handleUIUpdate(result);
                    } else {
                        console.error('❌ Global renderer not initialized');
                    }
                }

                // Show success message if provided
                if (result.message) {
                    this.showNotification(result.message, 'success');
                }

                // Handle redirects if provided
                if (result.redirect) {
                    try {
                        const currentUrl = new URL(window.location.href);
                        const redirectUrl = new URL(result.redirect, window.location.href);
                        if (redirectUrl.href === currentUrl.href) {
                            window.location.reload();
                            return result;
                        }
                    } catch (_e) {
                        // Ignore URL parsing errors
                    }
                    window.location.href = result.redirect;
                }

                return result;
            } else {
                // Handle 419 (CSRF token mismatch / Session expired)
                if (response.status === 419) {
                    console.warn('⚠️ Session expired or CSRF token mismatch (419). Stopping background timers.');
                    if (globalRenderer && typeof globalRenderer.destroy === 'function') {
                        globalRenderer.destroy();
                    }
                    this.showNotification('Tu sesión ha expirado o el token CSRF es inválido. Recargando...', 'warning');
                    setTimeout(() => {
                        window.location.reload();
                    }, 1200);
                    return null;
                }

                // ERROR: response.ok = false (status 400+)
                console.error('❌ Action failed:', action, result);
                this.showNotification(result.error || result.message || 'Action failed', 'error');
                return null;
            }
        } catch (error) {
            console.error('❌ Network error:', error);
            this.showNotification('Network error: ' + error.message, 'error');
            return null;
        }
    }

    /**
     * Show notification to user
     *
     * @param {string} message - Message to display
     * @param {string} type - Type (success, error, info, warning)
     */
    showNotification(message, type = 'info') {
        // Simple console notification for now
        // TODO: Implement proper UI notification system
        const emoji = { success: '✅', error: '❌', info: 'ℹ️', warning: '⚠️' }[type] || 'ℹ️';
        console.log(`${emoji} ${message}`);
    }

    /**
     * Get primary DOM element for this component.
     */
    getElement() {
        if (this.element && this.element.isConnected) {
            return this.element;
        }
        const componentId = this.getComponentId();
        return document.querySelector(`[data-component-id="${componentId}"]`) || this.element;
    }

    /**
     * Toggle visual loading state and spinner on the component.
     *
     * @param {boolean} isLoading - Whether the component is currently fetching/loading.
     * @param {object} options - Optional customization (e.g. disableElement: boolean).
     */
    setLoading(isLoading, options = {}) {
        const element = this.getElement();
        if (!element) return;

        const disableElement = options.disableElement !== false;

        if (isLoading) {
            element.classList.add('ui-is-loading');
            element.setAttribute('aria-busy', 'true');

            // Save and apply disabled state
            if (disableElement) {
                if (this._wasDisabledMap === undefined) {
                    this._wasDisabledMap = new Map();
                }

                // Check self
                if ('disabled' in element) {
                    this._wasDisabledMap.set(element, element.disabled);
                    element.disabled = true;
                }

                // Check child inputs/buttons/selects/textareas
                const interactiveElements = element.querySelectorAll('button, input, select, textarea');
                interactiveElements.forEach((el) => {
                    this._wasDisabledMap.set(el, el.disabled);
                    el.disabled = true;
                });
            }

            // Ensure spinner is present
            let spinner = element.querySelector(':scope > .ui-component-spinner') || this._uiSpinner;
            if (!spinner) {
                spinner = document.createElement('span');
                spinner.className = 'ui-component-spinner';
                spinner.setAttribute('role', 'status');
                spinner.setAttribute('aria-hidden', 'true');
                spinner.innerHTML = '<span class="ui-spinner-icon"></span>';

                // Input or textarea elements cannot contain children
                if (element.tagName === 'INPUT' || element.tagName === 'TEXTAREA') {
                    if (element.parentElement) {
                        element.parentElement.appendChild(spinner);
                    }
                } else if (element.classList && element.classList.contains('ui-select-group')) {
                    const selectWrapper = element.querySelector('.ui-select-wrapper');
                    if (selectWrapper) {
                        selectWrapper.appendChild(spinner);
                    } else {
                        element.appendChild(spinner);
                    }
                } else {
                    element.appendChild(spinner);
                }
                this._uiSpinner = spinner;
            }
        } else {
            element.classList.remove('ui-is-loading');
            element.removeAttribute('aria-busy');

            // Restore disabled state
            if (this._wasDisabledMap) {
                this._wasDisabledMap.forEach((wasDisabled, el) => {
                    if (el && 'disabled' in el) {
                        el.disabled = wasDisabled;
                    }
                });
                this._wasDisabledMap.clear();
            }

            // Remove spinner
            if (this._uiSpinner) {
                this._uiSpinner.remove();
                this._uiSpinner = null;
            }
            const existingSpinner = element.querySelector('.ui-component-spinner');
            if (existingSpinner) {
                existingSpinner.remove();
            }
            if (element.parentElement) {
                const parentSpinner = element.parentElement.querySelector(':scope > .ui-component-spinner');
                if (parentSpinner && parentSpinner === this._uiSpinner) {
                    parentSpinner.remove();
                    this._uiSpinner = null;
                }
            }
        }
    }

    /**
     * Get direct URL to fetch data for this component (e.g. for <img src="..."> or <audio src="...">).
     *
     * @param {string} action - Query action name
     * @param {object} parameters - Parameters to pass
     * @returns {string} URL string
     */
    getDataUrl(action, parameters = {}) {
        const helpers = window.USIM_COMPONENT_HELPERS;
        if (helpers && typeof helpers.buildUiDataUrl === 'function') {
            return helpers.buildUiDataUrl({
                componentId: this.getComponentId(),
                action,
                parameters,
            });
        }
        const origin = (typeof window !== 'undefined' && window.location?.origin) || 'http://localhost';
        const url = new URL('/api/ui-data', origin);
        const currentParams = getCurrentQueryParams();
        for (const [key, value] of currentParams.entries()) {
            url.searchParams.append(key, value);
        }
        url.searchParams.set('component_id', this.getComponentId());
        url.searchParams.set('action', action);
        if (parameters && typeof parameters === 'object' && Object.keys(parameters).length > 0) {
            url.searchParams.set('parameters', JSON.stringify(parameters));
        }
        return url.toString();
    }

    /**
     * Fetch data from the backend via GET, automatically managing the loading/disabled state.
     *
     * @param {string} action - Query action name (routes to Screen::getPascalCase)
     * @param {object} parameters - Query parameters
     * @param {object} options - Fetch options (e.g. rawResponse: boolean, disableElement: boolean)
     * @returns {Promise<any>}
     */
    async fetchData(action, parameters = {}, options = {}) {
        this.setLoading(true, options);

        if (this._activeAbortController) {
            this._activeAbortController.abort();
        }
        this._activeAbortController = new AbortController();

        try {
            const helpers = window.USIM_COMPONENT_HELPERS;
            let result;

            if (helpers && typeof helpers.fetchUiData === 'function') {
                result = await helpers.fetchUiData({
                    componentId: this.getComponentId(),
                    action,
                    parameters,
                    signal: this._activeAbortController.signal,
                });
            } else {
                const url = this.getDataUrl(action, parameters);
                const response = await fetch(url, {
                    method: 'GET',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: this._activeAbortController.signal,
                });
                const contentType = (response.headers.get('content-type') || '').toLowerCase();
                let data = null;
                if (contentType.includes('application/json')) {
                    data = await response.json();
                } else if (
                    contentType.startsWith('image/') ||
                    contentType.startsWith('audio/') ||
                    contentType.startsWith('video/') ||
                    contentType.includes('octet-stream') ||
                    contentType.includes('pdf')
                ) {
                    data = await response.blob();
                } else {
                    data = await response.text();
                }
                result = { ok: response.ok, status: response.status, contentType, response, data };
            }

            if (!result.ok) {
                console.error(`❌ Data fetch failed for action '${action}':`, result);
                this.showNotification(`Data fetch failed (${result.status})`, 'error');
                return null;
            }

            return options.rawResponse ? result : result.data;
        } catch (error) {
            if (error.name === 'AbortError') {
                return null;
            }
            console.error(`❌ Error fetching data for action '${action}':`, error);
            this.showNotification('Error fetching data: ' + error.message, 'error');
            return null;
        } finally {
            this.setLoading(false, options);
            this._activeAbortController = null;
        }
    }

    /**
     * Clean up component resources when unmounted.
     */
    destroy() {
        if (this._activeAbortController) {
            this._activeAbortController.abort();
            this._activeAbortController = null;
        }
    }
}

window.UIComponent = UIComponent;

// ==================== Component Factory ====================
class ComponentFactory {
    static create(id, config) {
        const componentType = typeof config?.type === 'string' ? config.type.toLowerCase() : '';

        // Prefer plugin registry when available to keep the renderer closed for modification.
        const registryInstance = window.USIM_COMPONENTS?.create?.(componentType, id, config);
        if (registryInstance) {
            return registryInstance;
        }

        console.warn(`Unknown component type: ${config?.type}`);
        return null;
    }
}

const SPECIAL_UI_KEYS = new Set([
    'action',
    'redirect',
    'toast',
    'storage',
    'modal',
    'abort',
    'update_modal',
    'clear_uploaders',
    'clear_container',
    'clear_containers',
    'set_uploader_existing_file',
    'change_theme',
    'change_language',
    'navigate',
    'broadcast_topics',
    'clear_auth',
    'logout',
    'agent_context',
    'debug_client_context'
]);

function buildModalSubtreePayload(uiUpdate) {
    if (!uiUpdate || typeof uiUpdate !== 'object') {
        return {};
    }

    const payload = {};
    const queue = [];
    const includedIds = new Set();

    // Seed with top-level modal roots (components whose parent is the modal DOM node).
    for (const [key, component] of Object.entries(uiUpdate)) {
        if (isSpecialUIKey(key) || !component || typeof component !== 'object') {
            continue;
        }

        if (component.parent === 'modal') {
            payload[key] = component;
            includedIds.add(String(key));
            queue.push(String(key));
        }
    }

    if (queue.length === 0) {
        return {};
    }

    // Expand descendants by following parent references inside the same update payload.
    while (queue.length > 0) {
        const parentId = queue.shift();

        for (const [key, component] of Object.entries(uiUpdate)) {
            if (isSpecialUIKey(key) || !component || typeof component !== 'object') {
                continue;
            }

            if (includedIds.has(String(key))) {
                continue;
            }

            if (component.parent === Number(parentId) || String(component.parent) === parentId) {
                payload[key] = component;
                includedIds.add(String(key));
                queue.push(String(key));
            }
        }
    }

    return payload;
}

function buildModalSubtrees(uiData) {
    if (!uiData || typeof uiData !== 'object') {
        return [];
    }

    const modalRoots = [];
    for (const [key, component] of Object.entries(uiData)) {
        if (isSpecialUIKey(key) || !component || typeof component !== 'object') {
            continue;
        }

        if (component.parent === 'modal') {
            modalRoots.push(String(key));
        }
    }

    if (modalRoots.length === 0) {
        return [];
    }

    // Sort modal roots by layer index ascending (layer 0 mounts first, then layer 1, etc.)
    modalRoots.sort((a, b) => {
        const layerA = Number(uiData[a]?._layer_index ?? 0);
        const layerB = Number(uiData[b]?._layer_index ?? 0);
        return layerA - layerB;
    });

    const subtrees = [];
    for (const rootId of modalRoots) {
        const payload = {};
        const queue = [rootId];
        const includedIds = new Set([rootId]);
        payload[rootId] = uiData[rootId];

        while (queue.length > 0) {
            const parentId = queue.shift();

            for (const [key, component] of Object.entries(uiData)) {
                if (isSpecialUIKey(key) || !component || typeof component !== 'object') {
                    continue;
                }

                if (includedIds.has(String(key))) {
                    continue;
                }

                if (component.parent === Number(parentId) || String(component.parent) === parentId) {
                    payload[key] = component;
                    includedIds.add(String(key));
                    queue.push(String(key));
                }
            }
        }

        subtrees.push(payload);
    }

    return subtrees;
}

function isSpecialUIKey(key) {
    return SPECIAL_UI_KEYS.has(key);
}

// ==================== UI Renderer ====================
class UIRenderer {

    constructor(data) {
        this.data = data;
        this.components = new Map();
    }

    destroy() {
        for (const [mapKey, component] of this.components.entries()) {
            if (component && typeof component.destroy === 'function') {
                component.destroy();
            }
        }
        this.components.clear();
    }

    render() {

        // Handle abort if present (checks for truthy value OR explicit action)
        if (this.data.abort || this.data.action === 'abort') {
            this.handleAbort(this.data.abort);
            return;
        }

        // Handle storage updates if present on initial render
        if (this.data.storage) {
            this.handleStorageUpdate(this.data.storage, this.data);
        }

        if (this.data.change_theme) {
            this.handleThemeChange(this.data.change_theme);
        }

        if (this.data.change_language) {
            this.handleLanguageChange(this.data.change_language);
        }

        if (this.data.debug_client_context) {
            this.handleDebugClientContextDirective(this.data.debug_client_context);
        }

        // Check for redirect instruction immediately
        if (this.data.redirect) {
            try {
                const currentUrl = new URL(window.location.href);
                const redirectUrl = new URL(this.data.redirect, window.location.href);
                if (redirectUrl.href === currentUrl.href) {
                    window.location.reload();
                    return;
                }
            } catch (_e) {
                // Ignore URL parsing errors
            }
            window.location.href = this.data.redirect;
            return;
        }

        const componentIds = Object.keys(this.data);

        // console.log('📋 Component IDs from JSON keys:', componentIds);

        // Step 1: Create all component instances
        for (const id of componentIds) {
            // Skip special keys that are not UI components
            if (isSpecialUIKey(id)) {
                continue;
            }

            const config = this.data[id];
            // console.log(`  🏗️ Creating component type="${config.type}" id="${id}"`, config);
            const component = ComponentFactory.create(id, config);
            if (component) {
                this.components.set(id, component);
                // console.log(`    ✅ Created successfully`);
            } else {
                console.log(`    ❌ Failed to create`);
            }
        }

        // console.log(`✅ Created ${this.components.size} components`);

        // Step 2: Group components by parent and sort by _order
        // Step 2: Build parent-child relationships (accounting for portal slots & unmounted portals)
        const unmountedPortalIds = new Set();
        for (const id of componentIds) {
            if (isSpecialUIKey(id)) continue;
            const component = this.components.get(id);
            if (component?.config?.portal_unmounted === true) {
                unmountedPortalIds.add(String(id));
            }
        }
        let addedUnmounted = true;
        while (addedUnmounted) {
            addedUnmounted = false;
            for (const id of componentIds) {
                if (isSpecialUIKey(id) || unmountedPortalIds.has(String(id))) continue;
                const component = this.components.get(id);
                const parentId = component?.config?.parent;
                if (parentId !== undefined && parentId !== null && unmountedPortalIds.has(String(parentId))) {
                    unmountedPortalIds.add(String(id));
                    addedUnmounted = true;
                }
            }
        }
        this.unmountedPortalIds = unmountedPortalIds;

        // Index layout slot containers by data-layout-slot name for portal resolution
        const slotContainerKeyByName = new Map();
        for (const id of componentIds) {
            if (isSpecialUIKey(id)) continue;
            const component = this.components.get(id);
            const layoutSlotName = component?.config?.data_attributes?.['layout-slot'];
            if (typeof layoutSlotName === 'string' && layoutSlotName.trim() !== '') {
                slotContainerKeyByName.set(layoutSlotName.trim(), String(id));
            }
        }

        const resolveEffectiveParent = (component) => {
            const cfg = component?.config;
            if (!cfg) return null;
            if (cfg.portal_target_id !== undefined && cfg.portal_target_id !== null && cfg.portal_target_id !== '') {
                return Number.isFinite(Number(cfg.portal_target_id)) ? Number(cfg.portal_target_id) : cfg.portal_target_id;
            }
            if (typeof cfg.portal_slot === 'string' && cfg.portal_slot.trim() !== '') {
                const slotKey = slotContainerKeyByName.get(cfg.portal_slot.trim());
                if (slotKey !== undefined) {
                    return Number.isFinite(Number(slotKey)) ? Number(slotKey) : slotKey;
                }
            }
            return cfg.parent;
        };

        const childrenByParent = new Map();
        for (const id of componentIds) {
            // Skip special keys that are not UI components
            if (isSpecialUIKey(id) || unmountedPortalIds.has(String(id))) {
                continue;
            }

            const component = this.components.get(id);
            if (!component) continue;

            const parentId = resolveEffectiveParent(component);
            let parentKey;

            if (typeof parentId === 'string') {
                // Parent is a DOM element
                parentKey = parentId;
            } else if (typeof parentId === 'number') {
                // Parent is a component - use numeric ID as component map key
                parentKey = String(parentId);
                if (!this.components.has(parentKey)) {
                    console.error(`Parent component with internal ID ${parentId} not found in JSON`);
                    continue;
                }
            }

            if (!childrenByParent.has(parentKey)) {
                childrenByParent.set(parentKey, []);
            }
            childrenByParent.get(parentKey).push({
                id: id,
                order: component.config._order ?? 999999
            });
        }

        // Sort children within each parent by their _order (or column for table cells, or row for table rows)
        for (const [parent, children] of childrenByParent.entries()) {
            children.sort((a, b) => {
                const compA = this.components.get(a.id);
                const compB = this.components.get(b.id);

                // If both are table rows, sort by row index
                if (compA && compB &&
                    compA.config.type === 'tablerow' &&
                    compB.config.type === 'tablerow') {
                    const rowA = compA.config.row ?? 999999;
                    const rowB = compB.config.row ?? 999999;
                    return rowA - rowB;
                }

                // If both are table cells or header cells, sort by column
                if (compA && compB &&
                    (compA.config.type === 'tablecell' || compA.config.type === 'tableheadercell') &&
                    (compB.config.type === 'tablecell' || compB.config.type === 'tableheadercell')) {
                    const colA = compA.config.column ?? 999999;
                    const colB = compB.config.column ?? 999999;
                    return colA - colB;
                }

                // Otherwise sort by _order
                return a.order - b.order;
            });
        }

        // Step 3: Mount components in hierarchical order
        const mounted = new Set(unmountedPortalIds);
        const maxIterations = this.components.size * 2;
        let iterations = 0;

        console.log('🚀 Starting component mounting...');

        while (mounted.size < this.components.size && iterations < maxIterations) {
            iterations++;

            // For each parent, mount its children in order
            for (const [parentKey, children] of childrenByParent.entries()) {
                for (const childInfo of children) {
                    const id = childInfo.id;
                    const component = this.components.get(id);

                    if (!component || mounted.has(id)) continue;

                    const parentId = resolveEffectiveParent(component);

                    // console.log(`  📍 Attempting to mount "${id}" (type: ${component.config.type}), parent: ${parentId}`);

                    if (typeof parentId === 'string') {
                        // Parent is a DOM element (always available)
                        const parentElement = document.getElementById(parentId);
                        if (parentElement) {
                            component.mount(parentElement);
                            mounted.add(id);
                            console.log(`    ✅ Mounted to DOM element "${parentId}"`);
                        } else {
                            console.error(`    ❌ Parent element not found: ${parentId}`);
                            mounted.add(id);
                        }
                    } else if (typeof parentId === 'number') {
                        // Parent is a component - component map key is its numeric ID as string
                        const parentComponentKey = String(parentId);
                        const parentComponent = this.components.get(parentComponentKey);

                        if (!parentComponent) {
                            console.error(`    ❌ Parent component not found for ID: ${parentId}`);
                            mounted.add(id);
                            continue;
                        }

                        // Wait for parent to be mounted first
                        if (mounted.has(parentComponentKey)) {
                            // Determine mount target
                            let mountTarget = parentComponent.element;

                            // Special case: if parent is a table, mount rows inside <table> element
                            if (parentComponent.tableElement) {
                                mountTarget = parentComponent.tableElement;

                                if (typeof parentComponent.getChildMountTarget === 'function') {
                                    const resolvedTarget = parentComponent.getChildMountTarget(component.config, component);
                                    if (resolvedTarget instanceof HTMLElement) {
                                        mountTarget = resolvedTarget;
                                    }
                                }

                                // Special case: if child is a container inside a table, it's probably the rows container
                                // Don't create a DOM element for it, just mark it as mounted and let its children mount to the table
                                if (component.config.type === 'container') {
                                    // Make this container "transparent" - its children will mount directly to the table
                                    component.element = mountTarget; // Point to the table
                                    if (typeof component.contentElement !== 'undefined') {
                                        component.contentElement = mountTarget;
                                    }
                                    mounted.add(id);
                                    console.log(`    ✅ Transparent container mounted (children will use parent table)`);
                                    continue;
                                }
                            }

                            if (typeof parentComponent.getChildMountTarget === 'function') {
                                const resolvedTarget = parentComponent.getChildMountTarget(component.config, component);
                                if (resolvedTarget instanceof HTMLElement) {
                                    mountTarget = resolvedTarget;
                                }
                            }

                            component.mount(mountTarget);
                            mounted.add(id);
                            // console.log(`    ✅ Mounted to component "${parentComponentKey}"`);
                        } else {
                            // console.log(`    ⏳ Waiting for parent "${parentComponentKey}" to be mounted first`);
                        }
                    }
                }
            }
        }

        if (mounted.size < this.components.size) {
            console.warn(`⚠️ Could not mount ${this.components.size - mounted.size} components (circular dependency or missing parents)`);
        }

        console.log(`✅ UI rendering complete (${mounted.size}/${this.components.size} mounted)`);
        this.syncDebugSimulatorStateAfterMount(this.data);
    }

    /**
     * Handle debug ClientContext simulation directive emitted by ClientSimulatorDialog.
     *
     * @param {object} directive - { mode: 'set'|'clear', override?: object, notify_backend?: boolean }
     */
    handleDebugClientContextDirective(directive) {
        if (!directive || typeof directive !== 'object') {
            return;
        }
        const ctxApi = window.USIM_CLIENT_CONTEXT;
        if (!ctxApi) {
            return;
        }

        const notifyBackend = directive.notify_backend !== false;
        if (directive.mode === 'clear') {
            ctxApi.clearOverride?.({ notifyBackend });
        } else if (directive.mode === 'set' && directive.override && typeof directive.override === 'object') {
            ctxApi.setOverride?.(directive.override, { notifyBackend });
        }
    }

    /**
     * Keep StatusBar debug simulator indicator in sync and clear tab simulation if user lacks debug access.
     */
    syncDebugSimulatorStateAfterMount(payload) {
        const ctxApi = window.USIM_CLIENT_CONTEXT;
        if (!ctxApi) {
            return;
        }

        if (payload && typeof payload === 'object') {
            for (const [key, entry] of Object.entries(payload)) {
                if (isSpecialUIKey(key) || !entry || typeof entry !== 'object') {
                    continue;
                }
                if (entry.name === 'btn_debug_client_sim' && entry.visible === false && ctxApi.isSimulated?.()) {
                    ctxApi.clearOverride?.({ notifyBackend: false });
                    return;
                }
            }
        }

        ctxApi.syncIndicator?.();
    }

    /**
     * Clear uploaders
     *
     * @param {Array} uploaderIds - Array of uploader component IDs to clear
     */
    clearUploaders(uploaderIds) {
        if (!Array.isArray(uploaderIds)) return;

        console.log('🗑️ Attempting to clear uploaders with IDs:', uploaderIds);

        uploaderIds.forEach(uploaderId => {
            // Buscar el componente por su ID numérico
            const component = this.components.get(String(uploaderId));

            if (component && typeof component.clearFiles === 'function') {
                console.log(`✅ Clearing uploader ID: ${uploaderId}`);
                component.clearFiles();
            } else {
                console.warn(`⚠️ Uploader component not found or doesn't have clearFiles method:`, uploaderId);
            }
        });
    }

    /**
     * Update uploader component with new existing file
     *
     * @param {object} updateData - Update data with id and existing_file URL
     */
    updateUploader(updateData) {
        if (!updateData || !updateData.id) return;

        console.log('🔄 Updating uploader:', updateData);

        const component = this.components.get(String(updateData.id));

        if (component && typeof component.showExistingFile === 'function') {
            console.log(`✅ Updating uploader ID ${updateData.id} with new image`);

            // Buscar el elemento del uploader en el DOM
            const uploaderElement = document.querySelector(`[data-component-id="${updateData.id}"]`);
            if (!uploaderElement) {
                console.warn(`⚠️ Uploader DOM element not found for ID:`, updateData.id);
                return;
            }

            // Buscar o crear la lista de archivos
            let fileList = uploaderElement.querySelector('.ui-uploader-file-list');
            if (!fileList) {
                fileList = document.createElement('div');
                fileList.className = 'ui-uploader-file-list';
                uploaderElement.appendChild(fileList);
            }

            // Limpiar archivos actuales
            if (typeof component.clearFiles === 'function') {
                component.clearFiles();
            }

            // Mostrar nueva imagen
            component.showExistingFile(updateData.existing_file, fileList);
        } else {
            console.warn(`⚠️ Uploader component not found or doesn't support updates:`, updateData.id);
        }
    }

    /**
     * Set existing file on uploader component
     *
     * @param {object} data - Data with uploader_id and url
     */
    setUploaderExistingFile(data) {
        if (!data || !data.uploader_id || !data.url) {
            console.warn('⚠️ Invalid data for set_uploader_existing_file:', data);
            return;
        }

        console.log('🔄 Setting existing file on uploader:', data);

        const component = this.components.get(String(data.uploader_id));

        if (component && typeof component.setExistingFile === 'function') {
            console.log(`✅ Setting existing file on uploader ID ${data.uploader_id}`);
            component.setExistingFile(data.url);
        } else {
            console.warn(`⚠️ Uploader component not found or doesn't support setExistingFile:`, data.uploader_id);
        }
    }

    /**
     * Handle storage updates - store variables in sessionStorage with non-destructive merging
     *
     * @param {object} storageData - Storage variables object
     * @param {object} [context] - Optional update context to detect explicit actions (e.g. logout)
     */
    handleStorageUpdate(storageData, context = {}) {
        if (!storageData || typeof storageData !== 'object') {
            return;
        }

        const storageKeys = Object.keys(storageData);
        if (storageKeys.length > 0) {
            const currentKey = getActiveUsimStorageKey();
            const preferredKey = storageKeys.includes(currentKey) ? currentKey : storageKeys[0];
            setActiveUsimStorageKey(preferredKey);
        }

        const isLogout = context?.action === 'logout' ||
                         context?.action === 'confirm_logout' ||
                         context?.logout === true ||
                         Boolean(context?.clear_auth);

        storageKeys.forEach(key => {
            const rawValue = storageData[key];

            try {
                const incomingObj = typeof rawValue === 'object' && rawValue !== null
                    ? rawValue
                    : safeParseJsonObject(rawValue);

                if (incomingObj && typeof incomingObj === 'object') {
                    const existingSessionObj = getUsimSessionStorageObject(key);
                    const existingLocalObj = getUsimLocalStorageObject(key);

                    const incomingSessionObj = {};
                    const incomingLocalObj = {};

                    for (const [propKey, propVal] of Object.entries(incomingObj)) {
                        if (propKey.startsWith('local_')) {
                            incomingLocalObj[propKey] = propVal;
                        } else {
                            incomingSessionObj[propKey] = propVal;
                        }
                    }

                    // Token preservation (session-scoped store_* only):
                    if (existingSessionObj.store_token && (!incomingSessionObj.store_token || incomingSessionObj.store_token === '')) {
                        if (!isLogout && incomingSessionObj.store_token !== null) {
                            incomingSessionObj.store_token = existingSessionObj.store_token;
                        }
                    }

                    if (existingSessionObj.store_token_crypt && (!incomingSessionObj.store_token_crypt || incomingSessionObj.store_token_crypt === '')) {
                        if (!isLogout && incomingSessionObj.store_token_crypt !== null) {
                            incomingSessionObj.store_token_crypt = existingSessionObj.store_token_crypt;
                        }
                    }

                    const mergedSession = Object.assign({}, existingSessionObj, incomingSessionObj);

                    if (isLogout && !incomingSessionObj.store_token) {
                        delete mergedSession.store_token;
                    }
                    if (isLogout && !incomingSessionObj.store_token_crypt) {
                        delete mergedSession.store_token_crypt;
                    }

                    if (Object.keys(mergedSession).length > 0 || Object.keys(incomingSessionObj).length > 0 || isLogout) {
                        sessionStorage.setItem(key, JSON.stringify(mergedSession));
                    }

                    if (Object.keys(incomingLocalObj).length > 0 && typeof localStorage !== 'undefined') {
                        const mergedLocal = Object.assign({}, existingLocalObj, incomingLocalObj);
                        localStorage.setItem(key, JSON.stringify(mergedLocal));
                    }
                } else if (typeof rawValue === 'object' && rawValue !== null) {
                    sessionStorage.setItem(key, JSON.stringify(rawValue));
                } else {
                    sessionStorage.setItem(key, String(rawValue));
                }
            } catch (error) {
                // Ignore storage errors (private mode / blocked storage)
            }
        });

        // Ensure screens (e.g. Home) reflect the persisted theme & language even when backend does not send explicit directives.
        applyPersistedThemeFromStorage(true, 'framework-storage-update');
        applyPersistedLanguageFromStorage();

        if (isLogout) {
            window.USIM_CLIENT_CONTEXT?.clearOverride?.({ notifyBackend: false });
        }
    }

    /**
     * Apply theme change sent by backend and notify embedded fragments.
     *
     * @param {string} theme
     */
    handleThemeChange(theme) {
        if (typeof theme !== 'string') {
            return;
        }

        const normalizedTheme = theme.trim().toLowerCase();
        if (!normalizedTheme) {
            return;
        }

        setGlobalUsimTheme(normalizedTheme, 'framework-backend-change_theme', true, true);
        console.log('🎨 Theme changed:', normalizedTheme);
    }

    /**
     * Persist language change sent by backend and sync <html lang>.
     * The actual locale is applied server-side on the next request via PrepareUIContext middleware.
     *
     * @param {string} lang
     */
    handleLanguageChange(lang) {
        const normalizedLang = normalizeUsimLanguage(lang);
        if (!normalizedLang) {
            return;
        }

        persistStoreValue('local_lang', normalizedLang);
        persistStoreValue('store_lang', normalizedLang);
        setDocumentLanguage(normalizedLang);
    }

    /**
     * Show toast notification
     *
     * @param {object} toastConfig - Toast configuration
     */
    showToast(toastConfig) {
        const {
            message,
            type = 'info',
            duration = 3000,
            open_effect = 'fade',
            show_effect = 'bounce',
            close_effect = 'fade',
            position = 'top-right'
        } = toastConfig;

        // Create toast container if it doesn't exist or update position
        let toastContainer = document.getElementById('toast-container');
        if (!toastContainer) {
            toastContainer = document.createElement('div');
            toastContainer.id = 'toast-container';
            document.body.appendChild(toastContainer);
        }
        raiseToastContainerAboveModals(toastContainer);
        document.body.appendChild(toastContainer);
        toastContainer.className = `toast-container toast-position-${position}`;

        // Create toast element with position-aware classes
        const toast = document.createElement('div');
        toast.className = `toast toast-${type} toast-open-${open_effect} toast-show-${show_effect} toast-position-${position}`;

        // Toast icon based on type
        const icons = {
            success: '✅',
            error: '❌',
            warning: '⚠️',
            info: 'ℹ️'
        };
        const icon = icons[type] || icons.info;

        toast.innerHTML = `
            <span class="toast-icon">${icon}</span>
            <span class="toast-message">${message}</span>
            <button class="toast-close" aria-label="Close">&times;</button>
        `;

        // Add to container
        toastContainer.appendChild(toast);
        raiseToastContainerAboveModals(toastContainer);

        // Trigger opening animation
        requestAnimationFrame(() => {
            toast.classList.add('toast-open');
        });

        // Close button handler
        const closeBtn = toast.querySelector('.toast-close');
        let isClosing = false;
        const closeToast = () => {
            if (isClosing) {
                return;
            }

            isClosing = true;
            toast.classList.add(`toast-close-${close_effect}`);

            setTimeout(() => {
                toast.remove();

                // Remove container if empty
                if (toastContainer.children.length === 0) {
                    toastContainer.remove();
                }
            }, 300);
        };

        closeBtn.addEventListener('click', closeToast);

        // Auto close after duration
        if (duration > 0) {
            setTimeout(closeToast, duration);
        }
    }

    /**
     * Handle abort instruction
     * @param {object|boolean} abortData
     */
    handleAbort(abortData) {
        // Normalize abortData
        const data = (typeof abortData === 'object') ? abortData : {};
        const code = data.status_code || data.code || 'ERROR';
        const message = data.message || 'La operación ha sido abortada.';

        while (modalOverlayStack.length > 0) {
            closeModal();
        }

        // Try to find main container
        const mainContainer = document.getElementById('main');
        if (!mainContainer) {
            return;
        }
        mainContainer.innerHTML = `
                <div class="ui-error-screen">
                    <div class="ui-error-icon">⛔</div>
                    <p class="ui-error-message">
                        <span class="ui-error-code">${code}</span> ${message}
                    </p>
                    <button onclick="window.location = '/'" class="ui-error-button">
                        Recargar Página
                    </button>
                </div>
            `;
    }

    /**
     * Handle UI updates from backend
     *
     * @param {object} uiUpdate - UI update object (same structure as initial render)
     */
    handleUIUpdate(uiUpdate) {
        const shouldRemoveByParent = (parentValue) => parentValue === null || parentValue === 'null';
        const parseComponentId = (jsonKey) => {
            const parsedId = Number.parseInt(jsonKey, 10);
            return Number.isNaN(parsedId) ? jsonKey : parsedId;
        };
        const canAttemptCreate = (changes) => {
            if (!changes || typeof changes !== 'object') {
                return false;
            }

            // Creating a component from delta requires at least type + parent.
            if (changes.type === undefined || changes.type === null) {
                return false;
            }

            if (changes.parent === undefined || changes.parent === null || changes.parent === 'null') {
                return false;
            }

            return true;
        };
        const processComponentUpdates = (entries) => {
            // 1) Remove first to avoid stale descendants during the same update batch.
            for (const [jsonKey, changes] of entries) {
                if (isSpecialUIKey(jsonKey) || !changes || typeof changes !== 'object') {
                    continue;
                }

                if (shouldRemoveByParent(changes.parent)) {
                    this.removeComponentAndChildren(parseComponentId(jsonKey));
                }
            }

            // 2) Then apply updates, and collect creates to resolve parent/child ordering in retries.
            const creates = [];
            const batchUnmounted = new Set(this.unmountedPortalIds || []);
            for (const [jsonKey, changes] of entries) {
                if (isSpecialUIKey(jsonKey) || !changes || typeof changes !== 'object') {
                    continue;
                }
                if (changes.portal_unmounted === true) {
                    batchUnmounted.add(String(jsonKey));
                } else if (changes.portal_unmounted === false) {
                    batchUnmounted.delete(String(jsonKey));
                }
            }
            let expandedUnmounted = true;
            while (expandedUnmounted) {
                expandedUnmounted = false;
                for (const [jsonKey, changes] of entries) {
                    if (isSpecialUIKey(jsonKey) || !changes || typeof changes !== 'object') {
                        continue;
                    }
                    if (!batchUnmounted.has(String(jsonKey)) && changes.parent !== undefined && changes.parent !== null && batchUnmounted.has(String(changes.parent))) {
                        batchUnmounted.add(String(jsonKey));
                        expandedUnmounted = true;
                    }
                }
            }
            this.unmountedPortalIds = batchUnmounted;

            for (const [jsonKey, changes] of entries) {
                if (isSpecialUIKey(jsonKey) || !changes || typeof changes !== 'object') {
                    continue;
                }

                if (shouldRemoveByParent(changes.parent)) {
                    continue;
                }

                if (batchUnmounted.has(String(jsonKey))) {
                    continue;
                }

                const componentId = parseComponentId(jsonKey);
                const existingInstance = this.findComponentInstance(componentId);
                const element = (existingInstance?.element instanceof HTMLElement && existingInstance.element.isConnected)
                    ? existingInstance.element
                    : document.querySelector(`[data-component-id="${componentId}"]`);

                const requiresTypeReplace = Boolean(
                    element && (
                        changes._replace === true
                        || (
                            changes.type
                            && existingInstance?.config?.type
                            && String(changes.type).toLowerCase() !== String(existingInstance.config.type).toLowerCase()
                        )
                    )
                );

                if (requiresTypeReplace) {
                    this.removeComponentAndChildren(componentId);
                    if (canAttemptCreate(changes)) {
                        creates.push([jsonKey, changes]);
                    }
                } else if (element) {
                    this.updateComponent(element, changes);
                } else {
                    if (canAttemptCreate(changes)) {
                        creates.push([jsonKey, changes]);
                    }
                }
            }

            // 3) Sort creates topologically by parent-child depth within this batch,
            //    then by _order. This guarantees that parent containers mount before their children.
            const createsMap = new Map(creates.map(([k, c]) => [String(k), c]));
            const getEffectiveParentKey = (config) => {
                if (config?.portal_target_id !== undefined && config?.portal_target_id !== null && config?.portal_target_id !== '') {
                    return String(config.portal_target_id);
                }
                return config?.parent !== undefined && config?.parent !== null ? String(config.parent) : null;
            };
            const getDepth = (config) => {
                let depth = 0;
                let curParent = getEffectiveParentKey(config);
                const visited = new Set();
                while (curParent && createsMap.has(curParent) && !visited.has(curParent)) {
                    visited.add(curParent);
                    depth++;
                    const parentConfig = createsMap.get(curParent);
                    curParent = getEffectiveParentKey(parentConfig);
                }
                return depth;
            };

            creates.sort(([, changesA], [, changesB]) => {
                const depthA = getDepth(changesA);
                const depthB = getDepth(changesB);
                if (depthA !== depthB) {
                    return depthA - depthB;
                }
                const orderA = Number.isFinite(Number(changesA?._order)) ? Number(changesA._order) : 0;
                const orderB = Number.isFinite(Number(changesB?._order)) ? Number(changesB._order) : 0;
                return orderA - orderB;
            });

            let pendingCreates = creates;
            const maxPasses = 15;

            for (let pass = 0; pass < maxPasses && pendingCreates.length > 0; pass++) {
                const nextPending = [];
                const isLastPass = pass === (maxPasses - 1);

                for (const [jsonKey, changes] of pendingCreates) {
                    const added = this.addComponent(jsonKey, changes, {
                        suppressMissingParentLog: !isLastPass,
                    });
                    if (!added) {
                        nextPending.push([jsonKey, changes]);
                    }
                }

                if (nextPending.length === pendingCreates.length) {
                    // No progress in this pass; stop retry loop.
                    break;
                }

                pendingCreates = nextPending;
            }

            if (pendingCreates.length > 0) {
                console.warn('⚠️ Some components could not be mounted after retries:', pendingCreates.map(([id]) => id));
            }
        };

        // Handle storage updates if present
        if (uiUpdate.storage) {
            this.handleStorageUpdate(uiUpdate.storage, uiUpdate);
        }

        if (uiUpdate.change_theme) {
            this.handleThemeChange(uiUpdate.change_theme);
        }

        if (uiUpdate.change_language) {
            this.handleLanguageChange(uiUpdate.change_language);
        }

        if (uiUpdate.debug_client_context) {
            this.handleDebugClientContextDirective(uiUpdate.debug_client_context);
        }

        // Handle abort if present (checks for truthy value OR explicit action)
        if (uiUpdate.abort || uiUpdate.action === 'abort') {
            this.handleAbort(uiUpdate.abort);
            return;
        }

        // Handle toast notifications if present (but only if no redirect)
        if (uiUpdate.toast && !uiUpdate.redirect) {
            this.showToast(uiUpdate.toast);
        }

        // Handle clear uploaders if present
        if (uiUpdate.clear_uploaders) {
            this.clearUploaders(uiUpdate.clear_uploaders);
        }

        // Notify sibling browser tabs of mutated domain topics
        if (Array.isArray(uiUpdate.broadcast_topics) && window.USIM_PUSH) {
            for (const topic of uiUpdate.broadcast_topics) {
                if (typeof topic === 'string' && topic.trim() !== '') {
                    window.USIM_PUSH.publishLocal(topic.trim(), { source: 'tab_broadcast' });
                }
            }
        }

        // Handle multiple clear_containers if present
        if (Array.isArray(uiUpdate.clear_containers)) {
            for (const cid of uiUpdate.clear_containers) {
                this.clearContainer(cid);
            }
        }

        // Handle clear container if present
        if (uiUpdate.clear_container && (!Array.isArray(uiUpdate.clear_containers) || !uiUpdate.clear_containers.includes(uiUpdate.clear_container))) {
            this.clearContainer(uiUpdate.clear_container);
        }

        // Handle set existing file on uploaders
        if (uiUpdate.set_uploader_existing_file) {
            this.setUploaderExistingFile(uiUpdate.set_uploader_existing_file);
        }

        // Handle redirects if present
        if (uiUpdate.redirect) {
            // If there's a toast, save it to show after redirect
            if (uiUpdate.toast) {
                sessionStorage.setItem('pendingToast', JSON.stringify(uiUpdate.toast));
            }
            try {
                const currentUrl = new URL(window.location.href);
                const redirectUrl = new URL(uiUpdate.redirect, window.location.href);
                if (redirectUrl.href === currentUrl.href) {
                    window.location.reload();
                    return;
                }
            } catch (_e) {
                // Ignore URL parsing errors
            }
            window.location.href = uiUpdate.redirect;
            return; // Stop processing after redirect
        }

        // Handle in-app SPA navigation (HTML5 history update)
        if (uiUpdate.navigate && typeof uiUpdate.navigate === 'object') {
            const navUrl = uiUpdate.navigate.url;
            const navRoute = uiUpdate.navigate.route;
            const navTitle = uiUpdate.navigate.title || document.title;
            const slotTarget = uiUpdate.navigate.slot || 'content_container';
            const slotContainerId = uiUpdate.navigate.slot_container_id || slotTarget;
            this.currentNavigateSlotId = slotContainerId;
            if (navUrl && window.history && typeof window.history.pushState === 'function') {
                window.history.pushState({ path: navUrl, route: navRoute, slot: slotTarget }, navTitle, navUrl);
                window.QUERY_PARAMS = new URLSearchParams(window.location.search);
                if (navTitle) {
                    document.title = navTitle;
                }
            }
            if (slotContainerId && String(slotContainerId) !== String(uiUpdate.clear_container)) {
                this.clearContainer(slotContainerId);
            }
        }

        // Check if there are components with parent='modal' - if so, open modal
        let hasModalComponents = false;
        for (const [key, component] of Object.entries(uiUpdate)) {
            if (isSpecialUIKey(key) || !component || typeof component !== 'object') {
                continue;
            }

            if (component.parent === 'modal') {
                hasModalComponents = true;
                break;
            }
        }

        if (hasModalComponents) {
            // Open modal only with modal subtree components, excluding unrelated updates.
            const modalPayload = buildModalSubtreePayload(uiUpdate);
            openModal(modalPayload);
            return; // Don't process as regular updates
        }

        // Check for update_modal (modal component updates)
        if (uiUpdate.update_modal) {
            updateModalComponents(uiUpdate.update_modal);
            // Don't return - continue processing other updates like toast
        }

        // Check for special actions
        if (uiUpdate.action) {
            console.log('🎬 Action detected:', uiUpdate.action);
            switch (uiUpdate.action) {
                case 'show_modal':
                    if (uiUpdate.modal) {
                        openModal(uiUpdate.modal);
                    }
                    return; // Don't process as regular updates

                case 'close_modal':
                    closeModal();
                    processComponentUpdates(Object.entries(uiUpdate));
                    this.syncDebugSimulatorStateAfterMount(uiUpdate);
                    return; // Don't continue processing
            }
        }

        // Handle UI updates (for non-modal actions)
        processComponentUpdates(Object.entries(uiUpdate));
        this.syncDebugSimulatorStateAfterMount(uiUpdate);
    }

    /**
     * Clear all children and descendants of a container by ID or name
     *
     * @param {number|string} containerId - Container ID or name
     */
    clearContainer(containerId) {
        if (containerId === undefined || containerId === null || containerId === '') {
            return;
        }

        let containerElement = document.querySelector(`[data-component-id="${containerId}"]`)
            || document.getElementById(String(containerId))
            || document.querySelector(`[data-layout-slot="${containerId}"]`);

        if (!containerElement && (
            containerId === 'content_container' || containerId === 'main' ||
            (this.currentNavigateSlotId && String(containerId) === String(this.currentNavigateSlotId))
        )) {
            containerElement = document.querySelector('[data-layout-slot="main"]')
                || document.querySelector('[data-name="content_container"]')
                || document.getElementById('content_container')
                || document.getElementById('main');
        }

        if (!containerElement) {
            return;
        }

        // Clean up registered components inside this container
        const directChildren = Array.from(containerElement.querySelectorAll('[data-component-id]'))
            .filter((node) => node !== containerElement && node.parentElement?.closest('[data-component-id]') === containerElement);

        for (const child of directChildren) {
            const childId = child.getAttribute('data-component-id');
            if (childId) {
                this.removeComponentAndChildren(childId);
            } else {
                child.remove();
            }
        }

        const resolvedId = containerElement.getAttribute('data-component-id') || containerId;
        const runtimeComponent = this.components ? this.components.get(String(resolvedId)) : null;
        if (typeof runtimeComponent?._buildShell === 'function') {
            runtimeComponent._buildShell();
            if (typeof runtimeComponent?._applyConfig === 'function') {
                runtimeComponent._applyConfig();
            }
        } else {
            const targetElement = runtimeComponent?.contentElement || containerElement;
            targetElement.innerHTML = '';
        }

        // Ensure no stale non-shell elements remain in containerElement
        Array.from(containerElement.children).forEach((child) => {
            if (child !== runtimeComponent?.tabListElement &&
                child !== runtimeComponent?.tabBodyElement) {
                child.remove();
            }
        });
    }

    /**
     * Remove a component and all descendants from DOM and component registry
     *
        * @param {number|string} componentId - Component id
     */
    removeComponentAndChildren(componentId) {
        const targetId = String(componentId);
        const removedIds = new Set([targetId]);

        // Remove subtree from DOM (removing parent removes visual children automatically)
        const rootElement = document.querySelector(`[data-component-id="${componentId}"]`);
        if (rootElement) {
            const descendants = rootElement.querySelectorAll('[data-component-id]');
            descendants.forEach((el) => {
                const id = el.getAttribute('data-component-id');
                if (id !== null) {
                    removedIds.add(String(id));
                }
            });

            rootElement.remove();
        }

        // Also resolve descendants from registry (covers orphaned/stale entries)
        let foundNewDescendant = true;
        while (foundNewDescendant) {
            foundNewDescendant = false;

            for (const [mapKey, component] of this.components.entries()) {
                if (!component || !component.config) {
                    continue;
                }

                const parentId = component.config.parent;
                const internalId = String(mapKey);

                if (parentId !== undefined && parentId !== null && removedIds.has(String(parentId)) && !removedIds.has(internalId)) {
                    if (component.config.portal_persist_on_navigate === true) {
                        continue;
                    }
                    removedIds.add(internalId);
                    foundNewDescendant = true;
                }
            }
        }

        // Cleanup component registry
        for (const [mapKey, component] of this.components.entries()) {
            const internalId = String(mapKey);

            if (removedIds.has(internalId) || removedIds.has(String(mapKey))) {
                if (component?.element instanceof HTMLElement && component.element.isConnected) {
                    component.element.remove();
                }
                if (component && typeof component.destroy === 'function') {
                    component.destroy();
                }
                this.components.delete(mapKey);
            }
        }

        console.debug(`🗑️ Removed component ${componentId} and ${Math.max(removedIds.size - 1, 0)} descendants`);
    }

    /**
     * Resolve a rendered component instance from either the primary renderer
     * or any active modal renderer layer.
     */
    findComponentInstance(componentId) {
        if (!componentId) {
            return null;
        }

        const key = String(componentId);
        if (this.components && this.components.has(key)) {
            return this.components.get(key);
        }

        if (typeof modalOverlayStack !== 'undefined' && Array.isArray(modalOverlayStack)) {
            for (let i = modalOverlayStack.length - 1; i >= 0; i--) {
                const modalRenderer = modalOverlayStack[i]?.renderer;
                if (modalRenderer?.components?.has(key)) {
                    return modalRenderer.components.get(key);
                }
            }
        }

        return null;
    }

    /**
     * Update existing component in DOM
     *
     * @param {HTMLElement} element - DOM element to update
     * @param {object} changes - Properties to update
     */
    updateComponent(element, changes) {
        const componentId = element.getAttribute('data-component-id');
        const componentInstance = this.findComponentInstance(componentId);

        try {
            // Generic component update delegation
            if (componentInstance && typeof componentInstance.update === 'function') {
                componentInstance.update(changes);
            }

            // Button in table cell - needs special handling to update the button inside the cell
            if (changes.button !== undefined && element.tagName === 'TD') {
                // Clear the cell and re-render with new button
                element.innerHTML = '';

                // si el botón es null, no hacemos nada más
                if (changes.button === null) {
                    return;
                }

                const btn = document.createElement('button');
                const btnStyle = changes.button.style || 'default';
                const btnSize = changes.button.size || 'small';
                btn.className = `ui-button ${btnStyle} size-${btnSize}`;
                if (changes.button.no_background) btn.classList.add('ui-button-no-background');
                if (changes.button.no_hover) btn.classList.add('ui-button-no-hover');

                const helpers = window.USIM_COMPONENT_HELPERS;
                if (helpers?.renderButtonContent) {
                    helpers.renderButtonContent(btn, changes.button, { defaultLabel: 'Action' });
                } else {
                    btn.textContent = changes.button.label || 'Action';
                }

                if (changes.button.tooltip) {
                    btn.title = changes.button.tooltip;
                }

                if (changes.button.aria_label) {
                    btn.setAttribute('aria-label', String(changes.button.aria_label));
                }

                // Handle button click
                if (changes.button.action) {
                    btn.addEventListener('click', async () => {
                        const csrfHeaders = getCsrfHeaders();
                        const componentId = element.getAttribute('data-component-id');
                        const usimStorage = getUsimStorageHeaderValue();
                        const usimClientId = getUsimClientId();

                        try {
                            const response = await fetch(getUiEventUrl(), {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-USIM-Storage': usimStorage,
                                    ...(usimClientId ? { 'X-UI-Client-Id': usimClientId } : {}),
                                    ...getUsimSocketHeaders(),
                                    ...csrfHeaders,
                                },
                                credentials: 'same-origin',
                                body: JSON.stringify({
                                    component_id: parseInt(componentId),
                                    event: 'action',
                                    action: changes.button.action,
                                    parameters: changes.button.parameters || {},
                                }),
                            });

                            const result = await response.json();

                            if (response.ok && result && globalRenderer) {
                                globalRenderer.handleUIUpdate(result);
                            }
                        } catch (error) {
                            console.error('Button click error:', error);
                        }
                    });
                }

                element.appendChild(btn);
                return;
            }

            // Text (labels fallback when component does not handle its own update)
            const handledByComponentUpdate = Boolean(componentInstance && typeof componentInstance.update === 'function');
            if (changes.text !== undefined && !handledByComponentUpdate) {
                const text = normalizeTextLineBreaks(changes.text);
                if (element.getAttribute('data-markdown') === '1') {
                    element.style.whiteSpace = 'normal';
                    element.innerHTML = renderSimpleMarkdownToSafeHtml(text);
                } else if (text.includes('\n')) {
                    // Support line breaks
                    element.style.whiteSpace = 'pre-line';
                    element.textContent = text;
                } else {
                    element.style.whiteSpace = '';
                    element.textContent = text;
                }
            }

            // Label / icon (buttons and fallback for labeled form components)
            if (changes.label !== undefined || changes.icon !== undefined || changes.icon_position !== undefined) {
                const btnComponent = componentInstance;
                if (btnComponent && typeof btnComponent._applyContent === 'function') {
                    if (changes.label !== undefined) btnComponent.config.label = changes.label;
                    if (changes.icon !== undefined) btnComponent.config.icon = changes.icon;
                    if (changes.icon_position !== undefined) btnComponent.config.icon_position = changes.icon_position;
                    btnComponent._applyContent(element);
                } else if (!handledByComponentUpdate) {
                    if (element.tagName === 'BUTTON') {
                        element.textContent = changes.label ?? element.textContent;
                    } else if (changes.label !== undefined) {
                        const labelEl = element.querySelector(
                            '.ui-checkbox-group-title, .ui-checkbox-label, .ui-input-label, .ui-select-label, .ui-textarea-label, .ui-uploader-label, label'
                        );
                        if (labelEl) {
                            labelEl.textContent = changes.label ?? '';
                        } else if (element.children.length === 0) {
                            element.textContent = changes.label ?? element.textContent;
                        }
                    }
                }
            }

            // Size (buttons)
            if (changes.size !== undefined && element.classList.contains('ui-button')) {
                element.classList.remove('size-xs', 'size-small', 'size-medium', 'size-large', 'size-xl');
                element.classList.add(`size-${changes.size || 'medium'}`);
            }

            // Trigger (menudropdown)
            if (changes.trigger !== undefined) {
                const triggerButton = element.querySelector('.menu-dropdown-trigger');
                if (triggerButton) {
                    const triggerConfig = changes.trigger;
                    const triggerLabel = triggerConfig.label || '☰ Menu';
                    const triggerIcon = triggerConfig.icon;
                    const triggerImage = triggerConfig.image;
                    const triggerAlt = triggerConfig.alt || 'Menu';
                    const triggerStyle = triggerConfig.style || 'default';

                    // Update trigger style classes
                    triggerButton.className = 'menu-dropdown-trigger';
                    triggerButton.className += ` menu-trigger-${triggerStyle}`;

                    // Build trigger content (same logic as initial render)
                    let triggerContent = '';

                    // Image trigger (priority over icon)
                    if (triggerImage) {
                        triggerContent += `<img src="${triggerImage}" alt="${triggerAlt}" class="trigger-image">`;
                        if (triggerLabel) {
                            triggerContent += `<span class="trigger-label">${triggerLabel}</span>`;
                        }
                    } else {
                        // Standard icon/label trigger
                        if (triggerIcon) {
                            triggerContent += `<span class="trigger-icon">${triggerIcon}</span>`;
                        }
                        triggerContent += `<span class="trigger-label">${triggerLabel}</span>`;
                    }

                    triggerButton.innerHTML = triggerContent;
                }
            }

            // Items (menudropdown)
            if (changes.items !== undefined) {
                const component = componentId ? (
                    this.components?.get(String(componentId)) ||
                    this.components?.get(Number(componentId)) ||
                    globalRenderer?.components?.get(String(componentId)) ||
                    globalRenderer?.components?.get(Number(componentId))
                ) : null;

                if (component && component.config) {
                    component.config.items = changes.items;
                }

                const menuContent = element.querySelector('.menu-dropdown-content');
                if (menuContent) {
                    menuContent.innerHTML = '';
                    const items = Array.isArray(changes.items) ? changes.items : [];
                    items.forEach(item => {
                        if (component && typeof component.renderMenuItem === 'function') {
                            menuContent.appendChild(component.renderMenuItem(item));
                        }
                    });

                    if (items.length > 0 && changes.visible !== false && element.style.display === 'none') {
                        element.style.display = '';
                    } else if (items.length === 0 && changes.visible === undefined) {
                        element.style.display = 'none';
                    }
                }
            }

            // Permissions (menudropdown) - Re-render menu items with new permissions
            if (changes.permissions !== undefined) {
                const menuContainer = element;
                const component = componentId ? globalRenderer?.components?.get(String(componentId)) : null;

                if (component && component.config) {
                    // Update component config
                    component.config.permissions = changes.permissions;

                    // Re-render menu content
                    const menuContent = element.querySelector('.menu-dropdown-content');

                    if (menuContent) {
                        // Clear existing content
                        menuContent.innerHTML = '';

                        // Re-render all items with new permissions
                        const items = component.config.items || [];

                        items.forEach(item => {
                            const itemElement = component.renderMenuItem(item);
                            menuContent.appendChild(itemElement);
                        });

                        // Check if all items are hidden
                        const permissions = changes.permissions;
                        const hasVisibleItems = items.some(item => {
                            if (item.type === 'separator') {
                                return false;
                            }
                            const isVisible = component.isItemVisible(item, permissions);
                            if (item.submenu && item.submenu.length > 0) {
                                return isVisible && component.hasVisibleChildren(item.submenu, permissions);
                            }
                            return isVisible;
                        });                        // Hide/show entire menu
                        menuContainer.style.display = hasVisibleItems ? '' : 'none';

                        // Close menu if it was open
                        menuContent.classList.remove('show');
                        const trigger = element.querySelector('.menu-dropdown-trigger');
                        if (trigger) {
                            trigger.classList.remove('active');
                        }
                    }
                }
            }

            // Style/classes
            if (changes.style !== undefined) {
                element.classList.remove('default', 'primary', 'secondary', 'success', 'warning', 'danger', 'info');
                element.classList.add(changes.style);
            }

            // Inline color/border updates (support explicit null to clear stale styles)
            if (changes.background_color !== undefined) {
                element.style.backgroundColor = changes.background_color ?? '';
            }

            if (changes.text_color !== undefined) {
                element.style.color = changes.text_color ?? '';
            }

            if (changes.border_color !== undefined) {
                element.style.borderColor = changes.border_color ?? '';
            }

            if (changes.align !== undefined) {
                element.style.textAlign = changes.align ?? '';
            }

            // Width constraints (tables) - keep columns stable across incremental updates
            if (changes.min_width !== undefined || changes.max_width !== undefined) {
                const minWidth = changes.min_width ?? changes.max_width;
                const maxWidth = changes.max_width ?? changes.min_width;

                if (changes.min_width === 0 && changes.max_width === 0) {
                    element.style.width = '0';
                    element.style.maxWidth = '0';
                    element.style.minWidth = '0';
                    element.style.padding = '0';
                    element.style.overflow = 'hidden';
                    element.style.border = 'none';
                } else {
                    const targetWidth = minWidth ?? maxWidth;

                    if (targetWidth !== undefined && targetWidth !== null) {
                        element.style.width = `${targetWidth}px`;
                    }

                    if (minWidth !== undefined && minWidth !== null) {
                        element.style.minWidth = `${minWidth}px`;
                    }

                    if (maxWidth !== undefined && maxWidth !== null) {
                        element.style.maxWidth = `${maxWidth}px`;
                    }
                }
            }

            // Button background/hover behavior
            if (changes.no_background !== undefined) {
                if (changes.no_background) {
                    element.classList.add('ui-button-no-background');
                } else {
                    element.classList.remove('ui-button-no-background');
                }
            }

            if (changes.no_hover !== undefined) {
                if (changes.no_hover) {
                    element.classList.add('ui-button-no-hover');
                } else {
                    element.classList.remove('ui-button-no-hover');
                }
            }

            // Generic component positioning updates
            const hasPositioningUpdate = (
                changes.position !== undefined ||
                changes.position_mode !== undefined ||
                changes.position_offset_x !== undefined ||
                changes.position_offset_y !== undefined ||
                changes.z_index !== undefined
            );
            if (hasPositioningUpdate) {
                const runtimeComponent = componentId ? this.components?.get(String(componentId)) : null;
                if (runtimeComponent && runtimeComponent.config) {
                    if (changes.position !== undefined) runtimeComponent.config.position = changes.position;
                    if (changes.position_mode !== undefined) runtimeComponent.config.position_mode = changes.position_mode;
                    if (changes.position_offset_x !== undefined) runtimeComponent.config.position_offset_x = changes.position_offset_x;
                    if (changes.position_offset_y !== undefined) runtimeComponent.config.position_offset_y = changes.position_offset_y;
                    if (changes.z_index !== undefined) runtimeComponent.config.z_index = changes.z_index;
                    runtimeComponent.applyCommonAttributes(element);
                }
            }

            // Visibility
            if (changes.visible !== undefined) {
                const runtimeComponent = componentId ? this.components?.get(String(componentId)) : null;
                if (runtimeComponent && runtimeComponent.config) {
                    runtimeComponent.config.visible = (changes.visible === null ? true : changes.visible);
                }

                const isHidden = changes.visible === false || changes.visible === 'false';
                if (isHidden) {
                    element.style.setProperty('display', 'none', 'important');
                } else {
                    const layout = (runtimeComponent?.config?.layout || '').toLowerCase();
                    if (layout === 'grid') {
                        element.style.setProperty('display', 'grid', 'important');
                    } else if (layout === 'flex') {
                        element.style.setProperty('display', 'flex', 'important');
                    } else {
                        element.style.removeProperty('display');
                    }
                }
            }

            // Enabled/disabled state
            if (changes.enabled !== undefined) {
                if (element.tagName === 'BUTTON' || element.tagName === 'INPUT') {
                    element.disabled = !changes.enabled;
                }
            }

            // Disabled state (for selects and other elements)
            if (changes.disabled !== undefined) {
                const targetElement = element.querySelector('select, input, textarea, button') || element;
                targetElement.disabled = changes.disabled;
            }

            // Value (inputs)
            if (changes.value !== undefined) {
                const nextValue = changes.value ?? '';
                if (element.tagName === 'INPUT' || element.tagName === 'TEXTAREA') {
                    element.value = nextValue;
                } else {
                    const input = element.querySelector('input, textarea');
                    if (input) input.value = nextValue;
                }
                const runtimeComponent = componentId ? this.components?.get(String(componentId)) : null;
                if (runtimeComponent && runtimeComponent.config) {
                    runtimeComponent.config.value = nextValue;
                }
            }

            // Error state (inputs)
            if (changes.error !== undefined) {
                const inputWrapper = element.querySelector('.ui-input-wrapper');
                const input = element.querySelector('input');

                if (inputWrapper && input) {
                    // Remove existing error icon if any
                    const existingIcon = inputWrapper.querySelector('.ui-input-error-icon');
                    if (existingIcon) {
                        existingIcon.remove();
                    }

                    if (changes.error) {
                        // Add error state
                        input.classList.add('ui-input-error');

                        // Create and add error icon
                        const errorIcon = document.createElement('span');
                        errorIcon.className = 'ui-input-error-icon';
                        errorIcon.innerHTML = '⚠️';
                        errorIcon.setAttribute('data-tooltip', changes.error);
                        inputWrapper.appendChild(errorIcon);
                    } else {
                        // Remove error state
                        input.classList.remove('ui-input-error');
                    }
                }
            }

            // Help text (inputs)
            if (changes.help_text !== undefined) {
                let labelRow = element.querySelector('.ui-input-label-row');
                let helpIcon = element.querySelector('.ui-input-help-icon');

                if (changes.help_text) {
                    if (!helpIcon) {
                        if (!labelRow) {
                            labelRow = document.createElement('div');
                            labelRow.className = 'ui-input-label-row';
                            const label = element.querySelector('label');
                            if (label) {
                                label.parentNode.insertBefore(labelRow, label);
                                labelRow.appendChild(label);
                            } else {
                                element.insertBefore(labelRow, element.firstChild);
                            }
                        }
                        helpIcon = document.createElement('span');
                        helpIcon.className = 'ui-input-help-icon';
                        helpIcon.textContent = '?';
                        helpIcon.setAttribute('role', 'img');
                        helpIcon.setAttribute('aria-label', 'Ayuda');
                        labelRow.appendChild(helpIcon);
                    }
                    helpIcon.setAttribute('data-tooltip', changes.help_text);
                } else if (helpIcon) {
                    helpIcon.remove();
                }
            }

            // Existing file (uploader fallback when component does not define update())
            if (changes.existing_file !== undefined) {
                const registeredUploader = componentId && this.components
                    ? this.components.get(String(componentId))
                    : null;

                if (!registeredUploader || typeof registeredUploader.update !== 'function') {
                    let uploaderInstance = element.uploaderInstance;

                    if (!uploaderInstance) {
                        const uploaderElement = element.querySelector('.ui-uploader-group');
                        if (uploaderElement) {
                            uploaderInstance = uploaderElement.uploaderInstance;
                        }
                    }

                    if (uploaderInstance && typeof uploaderInstance.setExistingFile === 'function') {
                        uploaderInstance.setExistingFile(changes.existing_file);
                    }
                }
            }

            // Options (selects fallback when component does not define update())
            if (changes.options !== undefined && !handledByComponentUpdate) {
                const select = element.querySelector('select') || (element.tagName === 'SELECT' ? element : null);
                if (select) {
                    const previousValue = select.multiple
                        ? Array.from(select.selectedOptions).map(opt => opt.value)
                        : select.value;

                    // Clear existing options (except placeholder if exists)
                    const placeholder = select.querySelector('option[disabled][value=""]');
                    select.innerHTML = '';

                    // Re-add placeholder if it existed
                    if (placeholder) {
                        select.appendChild(placeholder);
                    }

                    // Add new options (support both array and object formats)
                    if (Array.isArray(changes.options)) {
                        // Array format: [{value, label}]
                        changes.options.forEach(opt => {
                            const option = document.createElement('option');
                            if (typeof opt === 'object' && opt !== null) {
                                option.value = opt.value !== undefined ? String(opt.value) : '';
                                option.textContent = opt.label !== undefined
                                    ? String(opt.label)
                                    : (opt.name !== undefined ? String(opt.name) : option.value);
                                if (opt.disabled) option.disabled = true;
                            } else {
                                option.value = String(opt);
                                option.textContent = String(opt);
                            }
                            select.appendChild(option);
                        });
                    } else if (changes.options && typeof changes.options === 'object') {
                        // Object format: {value: label}
                        for (const [value, label] of Object.entries(changes.options)) {
                            const option = document.createElement('option');
                            option.value = value;
                            option.textContent = String(label);
                            select.appendChild(option);
                        }
                    }

                    const targetValue = changes.value !== undefined ? changes.value : previousValue;
                    if (select.multiple) {
                        const selectedValues = Array.isArray(targetValue)
                            ? targetValue.map(v => String(v))
                            : (targetValue !== undefined && targetValue !== null && targetValue !== '' ? [String(targetValue)] : []);
                        Array.from(select.options).forEach(opt => {
                            opt.selected = selectedValues.includes(String(opt.value));
                        });
                    } else if (targetValue !== undefined && targetValue !== null) {
                        const normalizedTarget = String(targetValue);
                        select.value = normalizedTarget;
                        if (normalizedTarget === '' && placeholder && select.value !== '') {
                            placeholder.selected = true;
                        }
                    } else if (placeholder) {
                        placeholder.selected = true;
                    }
                }
            }

            // Placeholder (selects fallback when component does not define update())
            if (changes.placeholder !== undefined && !handledByComponentUpdate) {
                const select = element.querySelector('select') || (element.tagName === 'SELECT' ? element : null);
                if (select) {
                    let placeholder = select.querySelector('option[disabled][value=""]');
                    if (changes.placeholder) {
                        if (placeholder) {
                            placeholder.textContent = String(changes.placeholder);
                        } else {
                            // Create placeholder if it doesn't exist
                            placeholder = document.createElement('option');
                            placeholder.value = '';
                            placeholder.textContent = String(changes.placeholder);
                            placeholder.disabled = true;
                            if (!select.value) {
                                placeholder.selected = true;
                            }
                            select.insertBefore(placeholder, select.firstChild);
                        }
                    } else if (placeholder) {
                        placeholder.remove();
                    }
                }
            }

            // Checked (checkboxes)
            if (changes.checked !== undefined) {
                const component = componentId ? this.components?.get(String(componentId)) : null;
                if (component && component.config) {
                    component.config.checked = changes.checked;
                }

                if (element.type === 'checkbox') {
                    element.checked = changes.checked;
                } else {
                    const checkbox = element.querySelector('input[type="checkbox"]');
                    if (checkbox) checkbox.checked = changes.checked;
                }
            }

            // Pagination (tables) - Update pagination info and controls
            if (changes.pagination !== undefined || changes.total_items !== undefined) {
                const paginationDiv = element.querySelector('.ui-pagination');
                if (paginationDiv) {
                    const pagination = changes.pagination || {};
                    const currentPage = pagination.current_page || 1;
                    const perPage = pagination.per_page || 10;
                    const totalItems = changes.total_items || pagination.total_items || 0;
                    const totalPages = pagination.total_pages || Math.ceil(totalItems / perPage);
                    const canNext = pagination.can_next !== undefined ? pagination.can_next : (currentPage < totalPages);
                    const canPrev = pagination.can_prev !== undefined ? pagination.can_prev : (currentPage > 1);

                    // Get component reference once for all operations
                    const component = componentId ? globalRenderer?.components?.get(String(componentId)) : null;

                    // Labels from backend (fall back to component config labels, then English)
                    const deltaLabels = pagination.labels
                        || component?.config?.pagination?.labels
                        || {};
                    const dLabelPrevious = deltaLabels.previous || '\u00ab Previous';
                    const dLabelNext = deltaLabels.next || 'Next \u00bb';
                    const dLabelShowing = deltaLabels.showing || 'Showing :start-:end of :total items';

                    // Update info text
                    const infoDiv = paginationDiv.querySelector('.ui-pagination-info');
                    if (infoDiv) {
                        const start = (currentPage - 1) * perPage + 1;
                        const end = Math.min(currentPage * perPage, totalItems);
                        infoDiv.textContent = dLabelShowing
                            .replace(':start', start)
                            .replace(':end', end)
                            .replace(':total', totalItems);
                    }

                    // Update controls
                    const controlsDiv = paginationDiv.querySelector('.ui-pagination-controls');
                    if (controlsDiv) {
                        // If component not found, skip interactive controls
                        if (!component) {
                            console.warn(`Component ${componentId} not found in registry for pagination update`);
                            return;
                        }

                        // Clear all controls and rebuild
                        controlsDiv.innerHTML = '';

                        // Re-create loading indicator
                        const loadingDiv = document.createElement('div');
                        loadingDiv.className = 'ui-pagination-loading';
                        loadingDiv.style.display = 'none';
                        loadingDiv.style.marginLeft = '16px';
                        loadingDiv.style.alignItems = 'center';
                        loadingDiv.style.gap = '8px';
                        loadingDiv.innerHTML = `
                            <span class="spinner" style="
                                display: inline-block;
                                width: 16px;
                                height: 16px;
                                border: 2px solid #f3f3f3;
                                border-top: 2px solid #3498db;
                                border-radius: 50%;
                                animation: spin 1s linear infinite;
                            "></span>
                        `;
                        controlsDiv.appendChild(loadingDiv);
                        controlsDiv.paginationLoading = loadingDiv;

                        // Previous button
                        const prevBtn = document.createElement('button');
                        prevBtn.className = 'ui-pagination-button';
                        prevBtn.type = 'button';
                        prevBtn.textContent = dLabelPrevious;
                        prevBtn.disabled = !canPrev;
                        if (component) {
                            prevBtn.addEventListener('click', (event) => {
                                event.preventDefault();
                                component.changePage(currentPage - 1, paginationDiv);
                            });
                        }
                        controlsDiv.appendChild(prevBtn);

                        // Page number buttons
                        if (component && component.getPageNumbers) {
                            const pages = component.getPageNumbers(currentPage, totalPages);
                            pages.forEach(page => {
                                if (page === '...') {
                                    const ellipsis = document.createElement('span');
                                    ellipsis.textContent = '...';
                                    ellipsis.style.padding = '0 8px';
                                    controlsDiv.appendChild(ellipsis);
                                } else {
                                    const pageBtn = document.createElement('button');
                                    pageBtn.className = 'ui-pagination-button';
                                    pageBtn.type = 'button';
                                    if (page === currentPage) {
                                        pageBtn.classList.add('active');
                                    }
                                    pageBtn.textContent = page;
                                    pageBtn.addEventListener('click', (event) => {
                                        event.preventDefault();
                                        component.changePage(page, paginationDiv);
                                    });
                                    controlsDiv.appendChild(pageBtn);
                                }
                            });
                        }

                        // Next button
                        const nextBtn = document.createElement('button');
                        nextBtn.className = 'ui-pagination-button';
                        nextBtn.type = 'button';
                        nextBtn.textContent = dLabelNext;
                        nextBtn.disabled = !canNext;
                        if (component) {
                            nextBtn.addEventListener('click', (event) => {
                                event.preventDefault();
                                component.changePage(currentPage + 1, paginationDiv);
                            });
                        }
                        controlsDiv.appendChild(nextBtn);
                    }

                    // Update component config
                    if (component) {
                        if (changes.pagination) {
                            component.config.pagination = changes.pagination;
                        }
                        if (changes.total_items !== undefined) {
                            component.config.total_items = changes.total_items;
                            if (component.config.pagination) {
                                component.config.pagination.total_items = changes.total_items;
                            }
                        }
                    }
                }
            }

            // console.log(`✅ Component ${componentId} updated successfully`);
        } catch (error) {
            console.error(`❌ Error updating component ${componentId}:`, error);
        }
    }

    /**
     * Resolve DOM mount target for a portal container targeting a layout slot.
     */
    resolvePortalTargetElement(config) {
        if (!config || typeof config !== 'object') {
            return null;
        }

        if (config.portal_target_id !== undefined && config.portal_target_id !== null && config.portal_target_id !== '') {
            const byComp = this.components.get(String(config.portal_target_id));
            if (byComp?.element instanceof HTMLElement && byComp.element.isConnected) {
                return byComp.element;
            }
            const byId = document.querySelector(`[data-component-id="${config.portal_target_id}"]`)
                || document.getElementById(String(config.portal_target_id));
            if (byId instanceof HTMLElement) {
                return byId;
            }
        }

        if (typeof config.portal_slot === 'string' && config.portal_slot.trim() !== '') {
            const slotEl = document.querySelector(`[data-layout-slot="${config.portal_slot.trim()}"]`);
            if (slotEl instanceof HTMLElement) {
                return slotEl;
            }
        }

        return null;
    }

    /**
     * Add new component to DOM
     *
     * @param {string} jsonKey - JSON key of the component
     * @param {object} config - Component configuration
     * @param {object} options - Behavior options
     */
    addComponent(jsonKey, config, options = {}) {
        try {
            if (config?.portal_unmounted === true || this.unmountedPortalIds?.has(String(config?.parent))) {
                if (!this.unmountedPortalIds) {
                    this.unmountedPortalIds = new Set();
                }
                this.unmountedPortalIds.add(String(jsonKey));
                return true;
            }

            const { suppressMissingParentLog = false } = options;
            const component = ComponentFactory.create(jsonKey, config);

            if (!component) {
                console.error(`❌ ComponentFactory returned null for type: ${config.type}`);
                return false;
            }

            const element = component.render();
            if (element instanceof HTMLElement && !component.element) {
                component.element = element;
            }
            this.components.set(String(jsonKey), component);

            // Resolve portal slot target first when portal_slot / portal_target_id is declared
            const isPortal = (typeof config.portal_slot === 'string' && config.portal_slot.trim() !== '')
                || (config.portal_target_id !== undefined && config.portal_target_id !== null && config.portal_target_id !== '');

            let parentElement = null;
            let parentComponent = null;

            if (isPortal) {
                parentElement = this.resolvePortalTargetElement(config);
            } else {
                // Find parent and append
                parentComponent = this.components.get(String(config.parent));

                if (parentComponent?.tableElement) {
                    parentElement = parentComponent.tableElement;
                } else if (parentComponent?.element instanceof HTMLElement) {
                    parentElement = parentComponent.element;
                }

                if (parentComponent && typeof parentComponent.getChildMountTarget === 'function') {
                    const resolvedTarget = parentComponent.getChildMountTarget(config, component);
                    if (resolvedTarget instanceof HTMLElement) {
                        parentElement = resolvedTarget;
                    }
                }

                // Special case: if child is a container inside a table, it's the transparent rows container
                if (parentComponent?.tableElement && config.type === 'container') {
                    component.element = parentElement; // Point to table's tbodyElement
                    if (typeof component.contentElement !== 'undefined') {
                        component.contentElement = parentElement;
                    }
                    this.components.set(String(jsonKey), component);
                    return true;
                }

                if (!(parentElement instanceof HTMLElement) || !parentElement.isConnected) {
                    parentElement = document.querySelector(`[data-component-id="${config.parent}"]`)
                        || document.getElementById(String(config.parent))
                        || (config.parent === 'content_container' || (this.currentNavigateSlotId && String(config.parent) === String(this.currentNavigateSlotId))
                            ? document.querySelector('[data-layout-slot="main"]') || document.querySelector('[data-name="content_container"]') || document.getElementById('content_container')
                            : null)
                        || (config.parent === 'main' ? document.getElementById('main') : null);
                }
            }

            const insertByTableOrder = (parent, child, childConfig) => {
                if (!(parent instanceof HTMLElement) || !(child instanceof HTMLElement) || !childConfig) {
                    return false;
                }

                if (childConfig.type === 'tablerow' && parent.matches('table, tbody, thead, tfoot')) {
                    const rowIndex = Number(childConfig.row);
                    if (!Number.isInteger(rowIndex) || rowIndex < 0) {
                        return false;
                    }

                    const siblings = Array.from(parent.children)
                        .filter((node) => node instanceof HTMLElement && node.matches('tr.ui-table-row'));

                    const nextSibling = siblings.find((rowNode) => {
                        const siblingRowIndex = Number(rowNode.getAttribute('data-row'));
                        return Number.isInteger(siblingRowIndex) && siblingRowIndex > rowIndex;
                    });

                    child.setAttribute('data-row', String(rowIndex));
                    if (nextSibling) {
                        parent.insertBefore(child, nextSibling);
                    } else {
                        parent.appendChild(child);
                    }

                    return true;
                }

                if ((childConfig.type === 'tablecell' || childConfig.type === 'tableheadercell') &&
                    parent.matches('tr.ui-table-row, tr.ui-table-header-row, tr')) {
                    const columnIndex = Number(childConfig.column);
                    if (!Number.isInteger(columnIndex) || columnIndex < 0) {
                        return false;
                    }

                    child.setAttribute('data-column', String(columnIndex));

                    const siblings = Array.from(parent.children)
                        .filter((node) => node instanceof HTMLElement && node.matches('td.ui-table-cell, th.ui-table-header-cell, td, th'));

                    const nextSibling = siblings.find((cellNode) => {
                        const siblingCol = Number(cellNode.getAttribute('data-column'));
                        return Number.isInteger(siblingCol) && siblingCol > columnIndex;
                    });

                    if (nextSibling) {
                        parent.insertBefore(child, nextSibling);
                    } else {
                        parent.appendChild(child);
                    }

                    return true;
                }

                return false;
            };

            if (parentElement) {
                if (!insertByTableOrder(parentElement, element, config)) {
                    const orderIndex = Number(config._order);
                    if (Number.isInteger(orderIndex) && orderIndex > 0) {
                        element.setAttribute('data-order', String(orderIndex));
                        const nextSibling = Array.from(parentElement.children).find((node) => {
                            if (!(node instanceof HTMLElement)) return false;
                            const siblingOrder = Number(node.getAttribute('data-order'));
                            return Number.isInteger(siblingOrder) && siblingOrder > orderIndex;
                        });
                        if (nextSibling) {
                            parentElement.insertBefore(element, nextSibling);
                        } else {
                            parentElement.appendChild(element);
                        }
                    } else {
                        parentElement.appendChild(element);
                    }
                }
                console.debug(`➕ Component ${jsonKey} added to parent ${config.parent}`);
                return true;
            } else {
                if (config.parent === undefined || config.parent === null) {
                    // Incremental deltas can arrive without parent when payload only includes changed fields.
                    this.components.delete(String(jsonKey));
                    return false;
                }

                if (!suppressMissingParentLog) {
                    console.error(`❌ Parent ${config.parent} not found for component ${jsonKey}`);
                }
                this.components.delete(String(jsonKey));
                return false;
            }
        } catch (error) {
            console.error(`❌ Error adding component:`, error);
            this.components.delete(String(jsonKey));
            return false;
        }
    }
}

window.UIRenderer = UIRenderer;

// Global renderer instance
let globalRenderer = null;

// ==================== Error Handling ====================
/**
 * Build a user-friendly error message based on HTTP status and response data
 */
function buildErrorMessage(status, errorData = {}) {
    // Map HTTP status codes to friendly messages
    const errorMessages = {
        404: {
            title: 'Pantalla no encontrada',
            getMessage: (data) => {
                if (data.screen) {
                    return `La pantalla "${data.screen}" no existe en esta aplicación.`;
                }
                return 'La pantalla solicitada no fue encontrada.';
            }
        },
        403: {
            title: 'Acceso denegado',
            getMessage: () => 'No tienes permiso para acceder a esta pantalla.'
        },
        401: {
            title: 'Autenticación requerida',
            getMessage: () => 'Debes iniciar sesión para acceder a esta pantalla.'
        },
        500: {
            title: 'Error del servidor',
            getMessage: (data) => data.message || 'Ocurrió un error interno del servidor. Intenta más tarde.'
        },
        503: {
            title: 'Servicio no disponible',
            getMessage: () => 'El servidor está en mantenimiento. Intenta más tarde.'
        }
    };

    const errorSpec = errorMessages[status];
    if (errorSpec) {
        return `${errorSpec.title}: ${errorSpec.getMessage(errorData)}`;
    }

    return `Error HTTP ${status}: ${errorData.error || 'No se pudo cargar la pantalla.'}`;
}

/**
 * Build error screen HTML with styling and help information
 */
function buildErrorScreenHTML(message) {
    return `
        <div style="
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            padding: 20px;
        ">
            <div style="
                background: white;
                border-radius: 12px;
                box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
                padding: 40px;
                max-width: 500px;
                text-align: center;
            ">
                <div style="
                    font-size: 64px;
                    margin-bottom: 20px;
                ">⚠️</div>

                <h1 style="
                    color: #333;
                    margin: 0 0 12px 0;
                    font-size: 24px;
                    font-weight: 600;
                ">Oops, algo salió mal</h1>

                <p style="
                    color: #666;
                    margin: 0 0 24px 0;
                    font-size: 16px;
                    line-height: 1.5;
                ">${escapeHtml(message)}</p>

                <div style="
                    display: flex;
                    gap: 12px;
                    justify-content: center;
                ">
                    <button onclick="window.location = '/'" style="
                        background: #667eea;
                        color: white;
                        border: none;
                        border-radius: 6px;
                        padding: 10px 24px;
                        font-size: 14px;
                        font-weight: 500;
                        cursor: pointer;
                        transition: background 0.3s ease;
                    " onmouseover="this.style.background='#5568d3'" onmouseout="this.style.background='#667eea'">
                        Ir a inicio
                    </button>
                    <button onclick="window.history.back()" style="
                        background: #f0f0f0;
                        color: #333;
                        border: none;
                        border-radius: 6px;
                        padding: 10px 24px;
                        font-size: 14px;
                        font-weight: 500;
                        cursor: pointer;
                        transition: background 0.3s ease;
                    " onmouseover="this.style.background='#e0e0e0'" onmouseout="this.style.background='#f0f0f0'">
                        Volver atrás
                    </button>
                </div>

                <p style="
                    color: #999;
                    margin: 24px 0 0 0;
                    font-size: 12px;
                    border-top: 1px solid #eee;
                    padding-top: 16px;
                ">Si el problema persiste, contacta con soporte.</p>
            </div>
        </div>
    `;
}

// ==================== Main Application ====================
async function loadScreenUI(screenName = null, forceReset = null) {
    try {
        // Use screen name from window global (set by Laravel) or parameter
        const screen = screenName || window.SCREEN_NAME || 'home';

        // Apply persisted theme and language before rendering the screen.
        applyPersistedThemeFromStorage(false, 'framework-initial-load');
        applyPersistedLanguageFromStorage();

        // Build query parameters string
        const urlParams = new URLSearchParams();

        // Add reset parameter if needed
        const shouldReset = forceReset === null ? Boolean(window.RESET_STATE) : Boolean(forceReset);
        if (shouldReset) {
            urlParams.append('reset', 'true');
        }

        // Add any existing query parameters from window.QUERY_PARAMS
        if (window.QUERY_PARAMS && window.QUERY_PARAMS.toString()) {
            // Merge existing params into urlParams
            for (const [key, value] of window.QUERY_PARAMS.entries()) {
                urlParams.append(key, value);
            }
        }

        // Get the parameters from the URL
        const params = window.PARAMS || {};
        // si hay params, los añadimos a urlParams
        for (const [key, value] of Object.entries(params)) {
            urlParams.append(key, value);
        }

        // Build final query string (with ? prefix if there are params)
        const queryString = urlParams.toString() ? `?${urlParams.toString()}` : '';

        const usimStorage = getUsimStorageHeaderValue();
        const usimClientId = getUsimClientId();
        const usimClientContext = typeof window.getUsimClientContextHeaderValue === 'function'
            ? window.getUsimClientContextHeaderValue()
            : '';
        const csrfHeaders = getCsrfHeaders();
        // Use /api/ui/ prefix to separate UI definitions from Data API
        const response = await fetch(`/api/ui/${screen}${queryString}`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-USIM-Storage': usimStorage,
                ...(usimClientId ? { 'X-UI-Client-Id': usimClientId } : {}),
                ...(usimClientContext ? { 'X-USIM-Client-Context': usimClientContext } : {}),
                ...csrfHeaders,
            }
        });

        if (!response.ok) {
            const errorData = await response.json().catch(() => ({}));
            const errorMessage = buildErrorMessage(response.status, errorData);
            throw new Error(errorMessage);
        }

        const uiData = await response.json();

        // Destroy previous renderer and its active timers/components if any
        if (globalRenderer && typeof globalRenderer.destroy === 'function') {
            globalRenderer.destroy();
        }

        // Restore modal stack layers if any exist (persisted modals on F5)
        const modalSubtrees = buildModalSubtrees(uiData);
        let mainPayload = uiData;

        if (modalSubtrees.length > 0) {
            const allModalKeys = new Set();
            for (const tree of modalSubtrees) {
                for (const key of Object.keys(tree)) {
                    allModalKeys.add(key);
                }
            }

            mainPayload = Object.fromEntries(
                Object.entries(uiData).filter(([key]) => !allModalKeys.has(key))
            );
        }

        // Create and store global renderer for main UI
        globalRenderer = new UIRenderer(mainPayload);
        globalRenderer.render();

        // Open each modal layer in order (bottom to top)
        for (const modalPayload of modalSubtrees) {
            openModal(modalPayload);
        }

        // Re-apply and broadcast persisted theme after render so embedded fragments
        // (like Home landing blocks) that subscribe to usim:theme-changed can sync.
        applyPersistedThemeFromStorage(true, 'framework-post-render-sync');

        console.log('✅ Screen UI loaded successfully');

    } catch (error) {
        console.error('Error loading screen UI:', error);
        document.getElementById('main').innerHTML = buildErrorScreenHTML(error.message);
    }
}

// Listen for UI actions
window.addEventListener('ui-action', (event) => {
    console.log('UI Action triggered:', event.detail);
    // Here you can handle actions globally
    // e.g., send to backend, update state, etc.
});

// ==================== Modal Functions ====================

const MODAL_ROOT_ID = 'modal-root';
const MODAL_BASE_Z_INDEX = 1400;
const modalOverlayPool = [];
const modalOverlayStack = [];
const modalTimeouts = new Map();
let modalOverlayCounter = 0;

function raiseToastContainerAboveModals(toastContainer = document.getElementById('toast-container')) {
    if (!toastContainer) {
        return;
    }

    const topModalZIndex = MODAL_BASE_Z_INDEX + Math.max(modalOverlayStack.length - 1, 0);
    const targetZIndex = Math.min(2147483647, Math.max(20000, topModalZIndex + 18600));

    toastContainer.style.setProperty('z-index', String(targetZIndex), 'important');
}

function ensureModalRoot() {
    let root = document.getElementById(MODAL_ROOT_ID);
    if (!root) {
        root = document.createElement('div');
        root.id = MODAL_ROOT_ID;
        document.body.appendChild(root);
    }
    return root;
}

function createModalLayer() {
    const root = ensureModalRoot();
    const overlayIndex = ++modalOverlayCounter;

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay hidden';
    overlay.dataset.modalOverlay = '1';
    overlay.dataset.overlayIndex = String(overlayIndex);

    const container = document.createElement('div');
    container.className = 'modal-container';
    container.dataset.modalContainer = '1';

    overlay.appendChild(container);
    root.appendChild(overlay);

    return { overlayIndex, overlay, container };
}

function getTopModalLayer() {
    return modalOverlayStack[modalOverlayStack.length - 1] || null;
}

function getTopModalContainer() {
    const topLayer = getTopModalLayer();
    return topLayer?.container || null;
}

function setBodyModalState() {
    if (modalOverlayStack.length > 0) {
        document.body.classList.add('modal-open');
    } else {
        document.body.classList.remove('modal-open');
    }
}

function clearLayerTimer(layerOrIndex) {
    const overlayIndex = typeof layerOrIndex === 'number'
        ? layerOrIndex
        : layerOrIndex?.overlayIndex;

    if (!overlayIndex || !modalTimeouts.has(overlayIndex)) {
        return;
    }

    const timer = modalTimeouts.get(overlayIndex);
    if (timer.kind === 'interval') {
        clearInterval(timer.handle);
    } else {
        clearTimeout(timer.handle);
    }
    modalTimeouts.delete(overlayIndex);
}

function setLayerTimer(layer, handle, kind) {
    clearLayerTimer(layer);
    modalTimeouts.set(layer.overlayIndex, { handle, kind });
}

function acquireModalLayer() {
    if (modalOverlayPool.length === 0) {
        return createModalLayer();
    }

    let selectedIndex = 0;
    for (let i = 1; i < modalOverlayPool.length; i++) {
        if (modalOverlayPool[i].overlayIndex < modalOverlayPool[selectedIndex].overlayIndex) {
            selectedIndex = i;
        }
    }

    return modalOverlayPool.splice(selectedIndex, 1)[0];
}

function releaseModalLayer(layer) {
    clearLayerTimer(layer);
    if (layer.renderer?.components) {
        layer.renderer.components.forEach((component) => {
            if (component && typeof component.destroy === 'function') {
                component.destroy();
            }
        });
        layer.renderer.components.clear();
    }
    layer.renderer = null;
    layer.container.removeAttribute('id');
    layer.container.innerHTML = '';
    layer.overlay.classList.add('hidden');
    layer.overlay.style.pointerEvents = 'none';

    if (!modalOverlayPool.some((entry) => entry.overlayIndex === layer.overlayIndex)) {
        modalOverlayPool.push(layer);
    }
}

/**
 * Open a modal with UI content
 * @param {Object} uiData - UI configuration for modal content (should have parent='modal')
 */
function openModal(uiData) {
    if (!uiData || typeof uiData !== 'object') {
        console.error('Invalid modal payload');
        return;
    }

    const previousTop = getTopModalLayer();
    if (previousTop) {
        previousTop.container.removeAttribute('id');
        previousTop.overlay.style.pointerEvents = 'none';
    }

    const layer = acquireModalLayer();
    layer.container.innerHTML = '';
    layer.container.id = 'modal';
    layer.overlay.style.zIndex = String(MODAL_BASE_Z_INDEX + modalOverlayStack.length);
    layer.overlay.style.pointerEvents = 'auto';

    // Add ui-container class to modal container so collectContextValues() can find inputs.
    if (!layer.container.classList.contains('ui-container')) {
        layer.container.classList.add('ui-container');
    }

    const modalRenderer = new UIRenderer(uiData);
    modalRenderer.render();
    layer.renderer = modalRenderer;

    layer.overlay.classList.remove('hidden');
    modalOverlayStack.push(layer);
    raiseToastContainerAboveModals();
    setBodyModalState();

    let timeoutConfig = null;

    for (const [, component] of Object.entries(uiData)) {
        if (component.parent === 'modal' && component._timeout && component._timeout_ms) {
            timeoutConfig = component;
            break;
        }
    }

    if (timeoutConfig) {
        const timeoutMs = timeoutConfig._timeout_ms;
        const showCountdown = timeoutConfig._show_countdown ?? true;
        const timeoutAction = timeoutConfig._timeout_action || 'close_modal';
        const callerServiceId = timeoutConfig._caller_service_id;
        const timeUnitLabel = timeoutConfig._time_unit_label || 'segundos';

        if (showCountdown) {
            startModalCountdown(layer, timeoutMs, timeoutConfig._timeout, timeoutConfig._time_unit, timeUnitLabel, timeoutAction, callerServiceId);
        } else {
            const timeoutHandle = setTimeout(() => {
                executeTimeoutAction(timeoutAction, callerServiceId);
            }, timeoutMs);
            setLayerTimer(layer, timeoutHandle, 'timeout');
        }
    }

    console.log('✅ Modal opened');
}

/**
 * Close the modal
 */
function closeModal() {
    const closingLayer = modalOverlayStack.pop();
    if (!closingLayer) {
        return;
    }

    releaseModalLayer(closingLayer);

    const topLayer = getTopModalLayer();
    if (topLayer) {
        topLayer.container.id = 'modal';
        topLayer.overlay.style.pointerEvents = 'auto';
        topLayer.overlay.style.zIndex = String(MODAL_BASE_Z_INDEX + modalOverlayStack.length - 1);
    }

    setBodyModalState();
    raiseToastContainerAboveModals();

    console.log('✅ Modal closed');
}

/**
 * Update components inside modal
 * @param {Object} updates - Object with component names as keys and their updates as values
 */
function updateModalComponents(updates) {
    const modalContainer = getTopModalContainer();

    if (!modalContainer) {
        console.error('❌ Modal container not found');
        return;
    }

    // First, clear all existing errors in modal inputs
    const allInputGroups = modalContainer.querySelectorAll('.ui-input-group');
    allInputGroups.forEach(inputGroup => {
        if (globalRenderer) {
            globalRenderer.updateComponent(inputGroup, { error: null });
        }
    });

    // Iterate through each field update
    for (const [fieldName, changes] of Object.entries(updates)) {
        // Find the input group by looking for an input with id matching the field name
        // The input id is set to the component name in InputComponent.render()
        const input = modalContainer.querySelector(`input[id="${fieldName}"]`);

        if (!input) {
            console.warn(`⚠️ Input field "${fieldName}" not found in modal`);
            continue;
        }

        // Get the input's wrapper (ui-input-group) which is the component container
        const inputGroup = input.closest('.ui-input-group');

        if (!inputGroup) {
            console.warn(`⚠️ Input group not found for field "${fieldName}"`);
            continue;
        }

        // Apply the changes using the existing updateComponent logic
        if (globalRenderer) {
            globalRenderer.updateComponent(inputGroup, changes);
        } else {
            console.error('❌ Global renderer not available');
        }
    }
}

/**
 * Start countdown timer for modal
 */
function startModalCountdown(layer, totalMs, initialValue, timeUnit, timeUnitLabel, timeoutAction, callerServiceId) {

    const delayedStartHandle = setTimeout(() => {
        // Try to find countdown label by ID (name property creates id attribute)
        let countdownLabel = layer.container.querySelector('#countdown');

        if (!countdownLabel) {
            // Fallback: Try by querySelector
            countdownLabel = layer.container.querySelector('.ui-label.h2');
            console.log('⚠️ Countdown not found by ID, using fallback selector');
        }

        if (!countdownLabel) {
            console.error('❌ Countdown label not found!');
            console.log('📋 Modal HTML:', layer.container?.innerHTML || 'Modal not found');
            return;
        }

        const startTime = Date.now();
        const endTime = startTime + totalMs;

        let updateCount = 0;

        // Update countdown every 100ms for smooth updates
        const intervalHandle = setInterval(() => {
            const remaining = endTime - Date.now();
            updateCount++;

            if (remaining <= 0) {
                clearLayerTimer(layer);
                // console.log(`⏱️ Timeout completed after ${updateCount} updates`);
                // console.log('🎬 Executing action:', timeoutAction);
                executeTimeoutAction(timeoutAction, callerServiceId);
            } else {
                // Calculate remaining time in the original unit
                const remainingValue = Math.ceil(getRemainingValue(remaining, timeUnit));
                const label = remainingValue === 1 ? getSingularLabel(timeUnit) : timeUnitLabel;
                const newText = `${remainingValue} ${label}`;

                // Update the label
                countdownLabel.textContent = newText;
            }
        }, 100);

        setLayerTimer(layer, intervalHandle, 'interval');

        console.log('✅ Countdown timer started successfully!');
    }, 150); // Wait 150ms for DOM rendering

    setLayerTimer(layer, delayedStartHandle, 'timeout');
}

/**
 * Get remaining value in the specified time unit
 */
function getRemainingValue(remainingMs, timeUnit) {
    switch (timeUnit) {
        case 'seconds': return remainingMs / 1000;
        case 'minutes': return remainingMs / (60 * 1000);
        case 'hours': return remainingMs / (60 * 60 * 1000);
        case 'days': return remainingMs / (24 * 60 * 60 * 1000);
        default: return remainingMs / 1000;
    }
}

/**
 * Get singular label for time unit
 */
function getSingularLabel(timeUnit) {
    switch (timeUnit) {
        case 'seconds': return 'segundo';
        case 'minutes': return 'minuto';
        case 'hours': return 'hora';
        case 'days': return 'día';
        default: return 'segundo';
    }
}

/**
 * Execute action when timeout completes
 */
async function executeTimeoutAction(action, callerServiceId) {
    if (action === 'close_modal') {
        closeModal();
    } else {
        // Execute custom action via backend
        try {
            const csrfHeaders = getCsrfHeaders();
            const usimStorage = getUsimStorageHeaderValue();
            const usimClientId = getUsimClientId();

            const response = await fetch(getUiEventUrl(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-USIM-Storage': usimStorage,
                    ...(usimClientId ? { 'X-UI-Client-Id': usimClientId } : {}),
                    ...getUsimSocketHeaders(),
                    ...csrfHeaders,
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    component_id: callerServiceId,
                    event: 'timeout',
                    action: action,
                    parameters: {},
                }),
            });

            const result = await response.json();

            if (response.ok && globalRenderer) {
                globalRenderer.handleUIUpdate(result);
            }
        } catch (error) {
            console.error('❌ Error executing timeout action:', error);
            closeModal();
        }
    }
}

// Close modal when clicking on overlay background
document.addEventListener('DOMContentLoaded', () => {
    // Ensure modal root is available even if template did not include it.
    ensureModalRoot();

    // document.addEventListener('click', (e) => {
    //     const overlay = e.target;
    //     if (!(overlay instanceof HTMLElement)) {
    //         return;
    //     }

    //     if (!overlay.classList.contains('modal-overlay')) {
    //         return;
    //     }

    //     const topLayer = getTopModalLayer();
    //     if (!topLayer) {
    //         return;
    //     }

    //     // Only close if clicking directly on the top overlay background.
    //     if (overlay === topLayer.overlay) {
    //         closeModal();
    //     }
    // });
});

// Make modal functions globally available
window.openModal = openModal;
window.closeModal = closeModal;

// Load UI on page load
document.addEventListener('DOMContentLoaded', async () => {
    if (window.USIM_DISABLE_AUTO_BOOT === true) {
        return;
    }

    const initialResetState = Boolean(window.RESET_STATE);

    await loadScreenUI(null, initialResetState);  // Load main UI (layouts embed menu/sidebar/status bar natively)

    // Clear reset flag after screen consumed it, preserving other query params.
    if (initialResetState) {
        const cleanParams = new URLSearchParams(window.location.search);
        cleanParams.delete('reset');
        const cleanQuery = cleanParams.toString();
        const cleanUrl = cleanQuery
            ? `${window.location.pathname}?${cleanQuery}`
            : window.location.pathname;
        window.history.replaceState({}, document.title, cleanUrl);
        window.QUERY_PARAMS = cleanParams;
        window.RESET_STATE = false;
    }

    // Start observing discrete viewport/orientation changes (virtual-keyboard safe)
    if (window.USIM_CLIENT_CONTEXT && typeof window.USIM_CLIENT_CONTEXT.startObserving === 'function') {
        window.USIM_CLIENT_CONTEXT.startObserving();
    }

    // Handle browser Back/Forward after SPA history.pushState navigation
    window.addEventListener('popstate', async (event) => {
        const nextRoute = event?.state?.route
            || window.location.pathname.replace(/^\/+/, '')
            || window.SCREEN_NAME
            || 'home';
        window.QUERY_PARAMS = new URLSearchParams(window.location.search);
        await loadScreenUI(nextRoute, false);
    });

    // Check for pending toast after page load
    const pendingToast = sessionStorage.getItem('pendingToast');
    if (pendingToast) {
        sessionStorage.removeItem('pendingToast');
        try {
            const toastConfig = JSON.parse(pendingToast);
            if (globalRenderer) {
                globalRenderer.showToast(toastConfig);
            }
        } catch (error) {
            console.error('Error showing pending toast:', error);
        }
    }
});
