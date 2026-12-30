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
    const SIM_OVERRIDE_STORAGE_KEY = 'usim_debug_client_context_override';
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
    let initialDocumentDir = null;
    let isDispatchingSimulatedResize = false;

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

    function getSimulationOverride() {
        try {
            if (typeof global.sessionStorage === 'undefined') {
                return null;
            }
            const raw = global.sessionStorage.getItem(SIM_OVERRIDE_STORAGE_KEY);
            if (!raw) {
                return null;
            }
            const parsed = JSON.parse(raw);
            if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
                return null;
            }
            return parsed;
        } catch (_err) {
            return null;
        }
    }

    function isSimulated() {
        return getSimulationOverride() !== null;
    }

    function getDetectedClientContext() {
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

    function mergeSimulationOverride(baseCtx, override) {
        if (!override || typeof override !== 'object') {
            return baseCtx;
        }

        const merged = {
            ...baseCtx,
            capabilities: {
                ...(baseCtx.capabilities || {}),
                hardware: {
                    ...((baseCtx.capabilities && baseCtx.capabilities.hardware) || {}),
                },
            },
        };

        if (typeof override.platform === 'string' && override.platform.trim() !== '') {
            merged.platform = override.platform.trim().toLowerCase();
        }
        if (typeof override.width_class === 'string' && override.width_class.trim() !== '') {
            const w = override.width_class.trim().toLowerCase();
            merged.width_class = w;
            merged.viewport_class = w;
        }
        if (typeof override.height_class === 'string' && override.height_class.trim() !== '') {
            merged.height_class = override.height_class.trim().toLowerCase();
        }
        if (typeof override.orientation === 'string' && override.orientation.trim() !== '') {
            merged.orientation = override.orientation.trim().toLowerCase();
        }
        if (typeof override.input_mode === 'string' && override.input_mode.trim() !== '') {
            merged.input_mode = override.input_mode.trim().toLowerCase();
        }
        if (typeof override.locale === 'string' && override.locale.trim() !== '') {
            merged.locale = override.locale.trim().toLowerCase().replace(/_/g, '-');
        }
        if (typeof override.timezone === 'string' && override.timezone.trim() !== '') {
            merged.timezone = override.timezone.trim();
        }

        if (override.capabilities && typeof override.capabilities === 'object') {
            const cap = override.capabilities;
            if (typeof cap.color_scheme === 'string' && (cap.color_scheme === 'dark' || cap.color_scheme === 'light')) {
                merged.capabilities.color_scheme = cap.color_scheme;
            }
            if (typeof cap.reduced_motion === 'boolean') {
                merged.capabilities.reduced_motion = cap.reduced_motion;
            }
            if (typeof cap.high_contrast === 'boolean') {
                merged.capabilities.high_contrast = cap.high_contrast;
            }
            if (typeof cap.hover === 'boolean') {
                merged.capabilities.hover = cap.hover;
            }
            if (typeof cap.dynamic_orientation === 'boolean') {
                merged.capabilities.dynamic_orientation = cap.dynamic_orientation;
            }
            if (cap.hardware && typeof cap.hardware === 'object') {
                for (const [hwKey, hwVal] of Object.entries(cap.hardware)) {
                    if (typeof hwVal === 'boolean') {
                        merged.capabilities.hardware[hwKey] = hwVal;
                    }
                }
            }
        }

        return merged;
    }

    function getClientContext() {
        const detected = getDetectedClientContext();
        const override = getSimulationOverride();
        return override ? mergeSimulationOverride(detected, override) : detected;
    }

    function resolveSimulatedFrameSpec(ctx) {
        if (!ctx || typeof ctx !== 'object') {
            return { mode: 'none', width: null, height: null };
        }
        const widthClass = ctx.width_class || 'expanded';
        const heightClass = ctx.height_class || 'medium';
        const orientation = ctx.orientation || 'landscape';

        if (widthClass === 'compact' && orientation === 'portrait') {
            return { mode: 'phone-portrait', width: 390, height: 844 };
        }
        if (widthClass === 'compact' && orientation === 'landscape') {
            return { mode: 'phone-landscape', width: 580, height: 380 };
        }
        if (widthClass === 'medium' && orientation === 'portrait') {
            return { mode: 'tablet-portrait', width: 768, height: 1024 };
        }
        if (widthClass === 'medium' && orientation === 'landscape') {
            return { mode: 'tablet-landscape', width: 820, height: 460 };
        }
        if (widthClass === 'expanded' && heightClass === 'compact') {
            return { mode: 'phone-landscape', width: 844, height: 390 };
        }

        return { mode: 'none', width: null, height: null };
    }

    function getEffectiveViewportSize() {
        const realWidth = typeof global.innerWidth === 'number' && global.innerWidth > 0 ? global.innerWidth : lastStableWidth;
        const realHeight = typeof global.innerHeight === 'number' && global.innerHeight > 0 ? global.innerHeight : lastStableHeight;

        const override = getSimulationOverride();
        if (!override) {
            return { width: realWidth, height: realHeight, simulated: false };
        }

        const frame = resolveSimulatedFrameSpec(getClientContext());
        if (frame.mode !== 'none' && frame.width && frame.height) {
            return {
                width: Math.min(frame.width, Math.max(realWidth - 24, 320)),
                height: Math.min(frame.height, Math.max(realHeight - 24, 320)),
                simulated: true,
                frameMode: frame.mode,
            };
        }

        return { width: realWidth, height: realHeight, simulated: true, frameMode: 'none' };
    }

    function applySimulationPresentation(override) {
        const docEl = global.document?.documentElement;
        if (!docEl) {
            return;
        }
        if (initialDocumentDir === null) {
            initialDocumentDir = docEl.getAttribute('dir') || '';
        }

        if (override && typeof override === 'object') {
            const ctx = mergeSimulationOverride(getDetectedClientContext(), override);
            const frame = resolveSimulatedFrameSpec(ctx);

            docEl.setAttribute('data-usim-simulated', '1');
            docEl.setAttribute('data-usim-sim-width', ctx.width_class);
            docEl.setAttribute('data-usim-sim-height', ctx.height_class);
            docEl.setAttribute('data-usim-sim-orientation', ctx.orientation);
            docEl.setAttribute('data-usim-sim-frame', frame.mode);

            if (frame.mode !== 'none' && frame.width && frame.height) {
                docEl.style.setProperty('--usim-sim-frame-width', `${frame.width}px`);
                docEl.style.setProperty('--usim-sim-frame-height', `${frame.height}px`);
            } else {
                docEl.style.removeProperty('--usim-sim-frame-width');
                docEl.style.removeProperty('--usim-sim-frame-height');
            }

            if (override.dir === 'rtl' || override.dir === 'ltr') {
                docEl.setAttribute('dir', override.dir);
            }
        } else {
            docEl.removeAttribute('data-usim-simulated');
            docEl.removeAttribute('data-usim-sim-width');
            docEl.removeAttribute('data-usim-sim-height');
            docEl.removeAttribute('data-usim-sim-orientation');
            docEl.removeAttribute('data-usim-sim-frame');
            docEl.style.removeProperty('--usim-sim-frame-width');
            docEl.style.removeProperty('--usim-sim-frame-height');
            if (initialDocumentDir) {
                docEl.setAttribute('dir', initialDocumentDir);
            } else {
                docEl.removeAttribute('dir');
            }
        }
    }

    function dispatchSimulatedViewportResize() {
        if (typeof global.dispatchEvent !== 'function' || typeof global.Event !== 'function') {
            return;
        }
        isDispatchingSimulatedResize = true;
        try {
            global.dispatchEvent(new global.Event('resize'));
        } finally {
            isDispatchingSimulatedResize = false;
        }
    }

    function formatShortWidth(value) {
        if (value === 'compact') return 'cmp';
        if (value === 'medium') return 'med';
        if (value === 'expanded') return 'exp';
        return String(value || '');
    }

    function formatShortOrientation(value) {
        if (value === 'portrait') return 'port';
        if (value === 'landscape') return 'land';
        return String(value || '');
    }

    function setButtonTextPreservingIcon(btn, text) {
        if (!btn) {
            return;
        }
        const labelSpan = btn.querySelector('.btn-label');
        if (labelSpan) {
            labelSpan.textContent = text;
            return;
        }
        for (const child of Array.from(btn.childNodes || [])) {
            if (child.nodeType === 3) {
                child.nodeValue = text;
                return;
            }
        }
        if (global.document && typeof global.document.createTextNode === 'function') {
            btn.appendChild(global.document.createTextNode(text));
        } else {
            btn.textContent = text;
        }
    }

    function readButtonTextPreservingIcon(btn) {
        if (!btn) {
            return 'Sim';
        }
        const labelSpan = btn.querySelector('.btn-label');
        if (labelSpan) {
            return (labelSpan.textContent || '').trim() || 'Sim';
        }
        for (const child of Array.from(btn.childNodes || [])) {
            if (child.nodeType === 3 && String(child.nodeValue || '').trim() !== '') {
                return String(child.nodeValue).trim();
            }
        }
        return (btn.textContent || '').trim() || 'Sim';
    }

    function syncSimulatorIndicator(explicitOverride) {
        const doc = global.document;
        if (!doc || typeof doc.querySelectorAll !== 'function') {
            return;
        }

        const override = explicitOverride === undefined ? getSimulationOverride() : explicitOverride;
        const buttons = doc.querySelectorAll('.usim-statusbar-sim-btn');
        if (!buttons || buttons.length === 0) {
            return;
        }

        buttons.forEach((btn) => {
            if (!btn.dataset.usimDefaultLabel) {
                btn.dataset.usimDefaultLabel = readButtonTextPreservingIcon(btn);
            }
            if (!btn.dataset.usimDefaultTitle && btn.getAttribute('title')) {
                btn.dataset.usimDefaultTitle = btn.getAttribute('title');
            }

            if (override) {
                const ctx = getClientContext();
                const shortBadge = `Sim: ${ctx.platform} · ${formatShortWidth(ctx.width_class)} · ${formatShortOrientation(ctx.orientation)}`;
                btn.classList.add('is-simulating');
                setButtonTextPreservingIcon(btn, shortBadge);
                const dirPart = override.dir === 'rtl' ? ' · RTL' : '';
                btn.setAttribute(
                    'title',
                    `Simulated ClientContext: ${ctx.platform} | ${ctx.width_class}×${ctx.height_class} | ${ctx.orientation} | ${ctx.input_mode}${dirPart}`
                );
            } else {
                btn.classList.remove('is-simulating');
                if (btn.dataset.usimDefaultLabel) {
                    setButtonTextPreservingIcon(btn, btn.dataset.usimDefaultLabel);
                }
                if (btn.dataset.usimDefaultTitle) {
                    btn.setAttribute('title', btn.dataset.usimDefaultTitle);
                }
            }
        });
    }

    function setOverride(overrideObj, options = {}) {
        const { notifyBackend = true } = options;
        if (!overrideObj || typeof overrideObj !== 'object' || Array.isArray(overrideObj)) {
            return clearOverride({ notifyBackend });
        }

        try {
            if (typeof global.sessionStorage !== 'undefined') {
                global.sessionStorage.setItem(SIM_OVERRIDE_STORAGE_KEY, JSON.stringify(overrideObj));
            }
        } catch (_err) {
            // Ignore storage errors
        }

        applySimulationPresentation(overrideObj);
        syncSimulatorIndicator(overrideObj);

        const nextCtx = getClientContext();
        lastEmittedFingerprint = getStructuralFingerprint(nextCtx);

        if (typeof global.dispatchEvent === 'function' && typeof global.CustomEvent === 'function') {
            global.dispatchEvent(new global.CustomEvent('usim:client-context-changed', {
                detail: { context: nextCtx, simulated: true },
            }));
        }
        dispatchSimulatedViewportResize();

        if (notifyBackend) {
            notifyBackendContextChange(nextCtx);
        }

        return nextCtx;
    }

    function clearOverride(options = {}) {
        const { notifyBackend = true } = options;
        const hadOverride = isSimulated();

        try {
            if (typeof global.sessionStorage !== 'undefined') {
                global.sessionStorage.removeItem(SIM_OVERRIDE_STORAGE_KEY);
            }
        } catch (_err) {
            // Ignore storage errors
        }

        applySimulationPresentation(null);
        syncSimulatorIndicator(null);

        const nextCtx = getClientContext();
        lastEmittedFingerprint = getStructuralFingerprint(nextCtx);

        if (hadOverride && typeof global.dispatchEvent === 'function' && typeof global.CustomEvent === 'function') {
            global.dispatchEvent(new global.CustomEvent('usim:client-context-changed', {
                detail: { context: nextCtx, simulated: false },
            }));
        }
        if (hadOverride) {
            dispatchSimulatedViewportResize();
        }

        if (notifyBackend && hadOverride) {
            notifyBackendContextChange(nextCtx);
        }

        return nextCtx;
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
        // Prefer primary (non-modal) root so debug simulator modals notify the underlying screen
        for (const [id, comp] of renderer.components.entries()) {
            if (comp?.config?.root === true && comp?.config?.parent !== 'modal') {
                const numeric = Number.parseInt(String(id), 10);
                if (!Number.isNaN(numeric)) {
                    return numeric;
                }
            }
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
        if (isDispatchingSimulatedResize || isVirtualKeyboardLikelyOpen()) {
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

        const existingOverride = getSimulationOverride();
        applySimulationPresentation(existingOverride);
        syncSimulatorIndicator(existingOverride);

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
        try {
            global.sessionStorage?.removeItem(SIM_OVERRIDE_STORAGE_KEY);
        } catch (_err) {
            // Ignore
        }
        applySimulationPresentation(null);
        syncSimulatorIndicator(null);
        lastStableWidth = typeof global.innerWidth === 'number' ? global.innerWidth : 1280;
        lastStableHeight = typeof global.innerHeight === 'number' ? global.innerHeight : 800;
        lastKnownOrientation = null;
        lastEmittedFingerprint = getStructuralFingerprint(getClientContext());
    }

    global.USIM_CLIENT_CONTEXT = {
        get: getClientContext,
        getDetected: getDetectedClientContext,
        getEffectiveViewportSize,
        getHeaderValue: getClientContextHeaderValue,
        getStructuralFingerprint,
        isVirtualKeyboardLikelyOpen,
        collectDirtyFormValues,
        isSimulated,
        getOverride: getSimulationOverride,
        setOverride,
        clearOverride,
        syncIndicator: syncSimulatorIndicator,
        startObserving,
        _handleSignal: handleViewportOrOrientationSignal,
        _resetForTesting: resetTrackerForTesting,
    };

    global.getUsimClientContextHeaderValue = getClientContextHeaderValue;

    // Apply any existing tab override immediately so initial component mounts (e.g. Split) match the simulated frame.
    const initialOverride = getSimulationOverride();
    if (initialOverride) {
        applySimulationPresentation(initialOverride);
    }
})(window);
