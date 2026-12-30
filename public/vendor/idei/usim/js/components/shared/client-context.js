/**
 * USIM ClientContext detector and safe orientation tracker.
 *
 * Computes two-axis Material 3 Window Size Classes (`width_class`, `height_class`),
 * orientation, input modality, locale, timezone, and passive hardware capabilities.
 * Suppresses false `landscape` transitions caused by mobile virtual keyboards and
 * debounces threshold crossings before notifying the backend.
 */
(function initUsimClientContext(global) {
    if (typeof global === 'undefined') {
        return;
    }

    const DEBOUNCE_MS = 200;
    const WIDTH_COMPACT_MAX = 600;
    const WIDTH_MEDIUM_MAX = 840;
    const HEIGHT_COMPACT_MAX = 480;
    const HEIGHT_MEDIUM_MAX = 900;

    let lastStableWidth = typeof global.innerWidth === 'number' ? global.innerWidth : 1280;
    let lastStableHeight = typeof global.innerHeight === 'number' ? global.innerHeight : 800;
    let lastKnownOrientation = null;
    let lastEmittedFingerprint = null;
    let debounceTimer = null;
    let activeSyncAbortController = null;
    let listenersAttached = false;

    function classifyWidth(width) {
        if (width < WIDTH_COMPACT_MAX) {
            return 'compact';
        }
        if (width <= WIDTH_MEDIUM_MAX) {
            return 'medium';
        }
        return 'expanded';
    }

    function classifyHeight(height) {
        if (height < HEIGHT_COMPACT_MAX) {
            return 'compact';
        }
        if (height <= HEIGHT_MEDIUM_MAX) {
            return 'medium';
        }
        return 'expanded';
    }

    function isEditableElement(el) {
        if (!el || typeof el !== 'object') {
            return false;
        }
        const tag = typeof el.tagName === 'string' ? el.tagName.toUpperCase() : '';
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
            return true;
        }
        return Boolean(el.isContentEditable);
    }

    function isVirtualKeyboardLikelyOpen() {
        const doc = global.document;
        if (!doc || !isEditableElement(doc.activeElement)) {
            return false;
        }

        const currentWidth = typeof global.innerWidth === 'number' ? global.innerWidth : lastStableWidth;
        const currentHeight = typeof global.innerHeight === 'number' ? global.innerHeight : lastStableHeight;
        const visualHeight = typeof global.visualViewport?.height === 'number'
            ? global.visualViewport.height
            : currentHeight;

        const widthUnchanged = Math.abs(currentWidth - lastStableWidth) < 20;
        const heightCollapsed = visualHeight < lastStableHeight * 0.78 || currentHeight < lastStableHeight * 0.78;

        return widthUnchanged && heightCollapsed;
    }

    function detectOrientation(width, height) {
        const screenOrientationType = global.screen?.orientation?.type;
        if (typeof screenOrientationType === 'string') {
            if (screenOrientationType.startsWith('portrait')) {
                return 'portrait';
            }
            if (screenOrientationType.startsWith('landscape')) {
                return 'landscape';
            }
        }

        if (isVirtualKeyboardLikelyOpen() && lastKnownOrientation) {
            return lastKnownOrientation;
        }

        return width >= height ? 'landscape' : 'portrait';
    }

    function safeMatchMedia(query) {
        try {
            return typeof global.matchMedia === 'function' ? Boolean(global.matchMedia(query)?.matches) : false;
        } catch (_err) {
            return false;
        }
    }

    function detectInputMode() {
        if (safeMatchMedia('(pointer: coarse)')) {
            return 'touch';
        }
        return 'pointer';
    }

    function detectTimezone() {
        try {
            const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
            return typeof tz === 'string' && tz.trim() !== '' ? tz.trim() : null;
        } catch (_err) {
            return null;
        }
    }

    function detectLocale() {
        try {
            const navLang = global.navigator?.language;
            if (typeof navLang === 'string' && navLang.trim() !== '') {
                return navLang.trim().toLowerCase().replace(/_/g, '-');
            }
        } catch (_err) {
            // Ignore navigator errors
        }
        return null;
    }

    function detectHardwareCapabilities() {
        const nav = global.navigator || {};
        const hasMediaDevices = Boolean(nav.mediaDevices && typeof nav.mediaDevices.getUserMedia === 'function');

        return {
            camera: hasMediaDevices,
            microphone: hasMediaDevices,
            code_scanner: hasMediaDevices,
            geolocation: 'geolocation' in nav,
            motion: 'DeviceMotionEvent' in global,
            pedometer: false,
            passkeys: typeof global.PublicKeyCredential !== 'undefined',
            nfc: 'NDEFReader' in global,
            push_notifications: 'Notification' in global && 'serviceWorker' in nav && 'PushManager' in global,
            wake_lock: 'wakeLock' in nav,
            share: typeof nav.share === 'function',
            clipboard: Boolean(nav.clipboard && typeof nav.clipboard.writeText === 'function'),
            haptics: typeof nav.vibrate === 'function',
        };
    }

    function getClientContext() {
        const width = typeof global.innerWidth === 'number' && global.innerWidth > 0 ? global.innerWidth : lastStableWidth;
        const height = typeof global.innerHeight === 'number' && global.innerHeight > 0 ? global.innerHeight : lastStableHeight;

        const keyboardOpen = isVirtualKeyboardLikelyOpen();
        const effectiveWidth = width;
        const effectiveHeight = keyboardOpen ? lastStableHeight : height;

        if (!keyboardOpen) {
            lastStableWidth = width;
            lastStableHeight = height;
        }

        const orientation = detectOrientation(effectiveWidth, effectiveHeight);
        lastKnownOrientation = orientation;

        const widthClass = classifyWidth(effectiveWidth);
        const heightClass = classifyHeight(effectiveHeight);
        const inputMode = detectInputMode();
        const colorScheme = safeMatchMedia('(prefers-color-scheme: dark)') ? 'dark' : 'light';
        const reducedMotion = safeMatchMedia('(prefers-reduced-motion: reduce)');
        const highContrast = safeMatchMedia('(prefers-contrast: more)');
        const hover = safeMatchMedia('(hover: hover)');
        const dynamicOrientation = Boolean(global.screen?.orientation) || inputMode === 'touch';

        return {
            platform: 'web',
            width_class: widthClass,
            viewport_class: widthClass,
            height_class: heightClass,
            orientation,
            input_mode: inputMode,
            locale: detectLocale(),
            timezone: detectTimezone(),
            capabilities: {
                color_scheme: colorScheme,
                reduced_motion: reducedMotion,
                high_contrast: highContrast,
                safe_area: true,
                hover,
                dynamic_orientation: dynamicOrientation,
                hardware: detectHardwareCapabilities(),
            },
        };
    }

    function getStructuralFingerprint(ctx) {
        const c = ctx || getClientContext();
        return `${c.platform}|${c.width_class}|${c.height_class}|${c.orientation}|${c.input_mode}`;
    }

    function getClientContextHeaderValue() {
        const ctx = getClientContext();
        const json = JSON.stringify(ctx);
        if (typeof global.encodeHeaderSafeValue === 'function') {
            return global.encodeHeaderSafeValue(json);
        }
        return json;
    }

    function collectDirtyFormValues() {
        const dirty = {};
        const renderer = global.globalRenderer;
        if (!renderer || !(renderer.components instanceof Map)) {
            return dirty;
        }

        for (const component of renderer.components.values()) {
            const name = component?.config?.name;
            if (typeof name !== 'string' || !name) {
                continue;
            }
            const type = String(component.config?.type || '').toLowerCase();
            const el = component.element;
            if (!el) {
                continue;
            }

            if (type === 'input') {
                const inputEl = el.tagName === 'INPUT' ? el : el.querySelector('input');
                if (inputEl && inputEl.value !== undefined && String(inputEl.value) !== String(component.config.value ?? '')) {
                    dirty[name] = inputEl.value;
                }
            } else if (type === 'textarea') {
                const textareaEl = el.tagName === 'TEXTAREA' ? el : el.querySelector('textarea');
                if (textareaEl && textareaEl.value !== undefined && String(textareaEl.value) !== String(component.config.value ?? '')) {
                    dirty[name] = textareaEl.value;
                }
            } else if (type === 'select') {
                const selectEl = el.tagName === 'SELECT' ? el : el.querySelector('select');
                if (selectEl) {
                    const currentVal = selectEl.multiple
                        ? Array.from(selectEl.selectedOptions).map(o => o.value)
                        : selectEl.value;
                    if (JSON.stringify(currentVal) !== JSON.stringify(component.config.value ?? '')) {
                        dirty[name] = currentVal;
                    }
                }
            } else if (type === 'checkbox') {
                const checkEl = el.tagName === 'INPUT' ? el : el.querySelector('input[type="checkbox"]');
                if (checkEl && Boolean(checkEl.checked) !== Boolean(component.config.checked)) {
                    dirty[name] = Boolean(checkEl.checked);
                }
            } else if (type === 'rich_text' && typeof component.getValue === 'function') {
                const htmlVal = component.getValue();
                if (typeof htmlVal === 'string' && htmlVal !== String(component.config.value ?? '')) {
                    dirty[name] = htmlVal;
                }
            }
        }

        return dirty;
    }

    function resolvePrimaryRootComponentId() {
        const renderer = global.globalRenderer;
        if (!renderer || !(renderer.components instanceof Map)) {
            return null;
        }
        for (const [id, comp] of renderer.components.entries()) {
            if (comp?.config?.root === true) {
                const numeric = Number.parseInt(String(id), 10);
                if (!Number.isNaN(numeric)) {
                    return numeric;
                }
            }
        }
        const firstKey = renderer.components.keys().next().value;
        if (firstKey !== undefined) {
            const numeric = Number.parseInt(String(firstKey), 10);
            if (!Number.isNaN(numeric)) {
                return numeric;
            }
        }
        return null;
    }

    async function notifyBackendContextChange(ctx) {
        const rootId = resolvePrimaryRootComponentId();
        if (rootId === null) {
            return;
        }

        if (activeSyncAbortController) {
            activeSyncAbortController.abort();
        }
        activeSyncAbortController = new AbortController();
        const signal = activeSyncAbortController.signal;

        const dirtyValues = collectDirtyFormValues();
        const helpers = global.USIM_COMPONENT_HELPERS;

        try {
            if (helpers && typeof helpers.sendUiEvent === 'function') {
                const { ok, result } = await helpers.sendUiEvent({
                    componentId: rootId,
                    event: 'context_change',
                    action: '_usim_client_context_changed',
                    parameters: {
                        _dirty_values: dirtyValues,
                        client_context: ctx,
                    },
                    signal,
                });

                if (ok && result && Object.keys(result).length > 0) {
                    helpers.applyUiUpdate?.(result);
                }
            }
        } catch (error) {
            if (error?.name !== 'AbortError') {
                console.warn('⚠️ Failed to sync client context change:', error);
            }
        }
    }

    function handleViewportOrOrientationSignal() {
        if (isVirtualKeyboardLikelyOpen()) {
            return;
        }

        if (debounceTimer) {
            clearTimeout(debounceTimer);
        }

        debounceTimer = setTimeout(() => {
            debounceTimer = null;
            if (isVirtualKeyboardLikelyOpen()) {
                return;
            }

            const nextCtx = getClientContext();
            const nextFingerprint = getStructuralFingerprint(nextCtx);
            if (lastEmittedFingerprint === null) {
                lastEmittedFingerprint = nextFingerprint;
                return;
            }

            if (nextFingerprint === lastEmittedFingerprint) {
                return;
            }

            lastEmittedFingerprint = nextFingerprint;
            global.dispatchEvent(new CustomEvent('usim:client-context-changed', {
                detail: { context: nextCtx },
            }));
            notifyBackendContextChange(nextCtx);
        }, DEBOUNCE_MS);
    }

    function startObserving() {
        if (listenersAttached) {
            return;
        }
        listenersAttached = true;

        const initialCtx = getClientContext();
        lastEmittedFingerprint = getStructuralFingerprint(initialCtx);

        global.addEventListener('resize', handleViewportOrOrientationSignal, { passive: true });
        global.addEventListener('orientationchange', handleViewportOrOrientationSignal, { passive: true });
        if (global.screen?.orientation && typeof global.screen.orientation.addEventListener === 'function') {
            global.screen.orientation.addEventListener('change', handleViewportOrOrientationSignal);
        }
    }

    function resetTrackerForTesting() {
        if (debounceTimer) {
            clearTimeout(debounceTimer);
            debounceTimer = null;
        }
        if (activeSyncAbortController) {
            activeSyncAbortController.abort();
            activeSyncAbortController = null;
        }
        lastStableWidth = typeof global.innerWidth === 'number' ? global.innerWidth : 1280;
        lastStableHeight = typeof global.innerHeight === 'number' ? global.innerHeight : 800;
        lastKnownOrientation = null;
        lastEmittedFingerprint = getStructuralFingerprint(getClientContext());
    }

    global.USIM_CLIENT_CONTEXT = {
        get: getClientContext,
        getHeaderValue: getClientContextHeaderValue,
        getStructuralFingerprint,
        isVirtualKeyboardLikelyOpen,
        collectDirtyFormValues,
        startObserving,
        _handleSignal: handleViewportOrOrientationSignal,
        _resetForTesting: resetTrackerForTesting,
    };

    global.getUsimClientContextHeaderValue = getClientContextHeaderValue;
})(window);
