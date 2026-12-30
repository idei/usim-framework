import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { JSDOM } from 'jsdom';

const packageJsRoot = path.resolve(
    process.cwd(),
    'packages/idei/usim/resources/assets/js',
);

function createBrowserEnv({ width = 390, height = 844, darkScheme = false, coarsePointer = true } = {}) {
    const dom = new JSDOM('<!doctype html><html><head></head><body><main id="main"></main><div id="modal-root"></div></body></html>', {
        url: 'http://localhost/home',
        runScripts: 'dangerously',
    });

    const { window } = dom;
    Object.defineProperty(window, 'innerWidth', { value: width, writable: true, configurable: true });
    Object.defineProperty(window, 'innerHeight', { value: height, writable: true, configurable: true });
    window.visualViewport = { width, height };
    window.matchMedia = (query) => ({
        matches: (query.includes('prefers-color-scheme: dark') && darkScheme)
            || (query.includes('pointer: coarse') && coarsePointer),
        media: query,
        addEventListener() {},
        removeEventListener() {},
    });

    const context = dom.getInternalVMContext();
    context.fetch = async () => ({ ok: true, status: 200, json: async () => ({}) });
    context.requestAnimationFrame = (cb) => cb();

    const loadScript = (relPath) => {
        const code = fs.readFileSync(path.join(packageJsRoot, relPath), 'utf8');
        vm.runInContext(code, context, { filename: relPath });
    };

    loadScript('component-registry.js');
    loadScript('components/shared/client-context.js');
    loadScript('ui-renderer.js');
    loadScript('components/shared/ui-event.js');
    loadScript('components/shared/content-render.js');
    loadScript('components/carousel/index.js');

    return { dom, window, context };
}

test('computes two-axis width_class and height_class and suppresses false landscape when virtual keyboard opens', () => {
    const { window } = createBrowserEnv({ width: 390, height: 844, coarsePointer: true });

    const portraitCtx = window.USIM_CLIENT_CONTEXT.get();
    assert.equal(portraitCtx.width_class, 'compact');
    assert.equal(portraitCtx.height_class, 'medium');
    assert.equal(portraitCtx.orientation, 'portrait');
    assert.equal(portraitCtx.input_mode, 'touch');

    // Focus an input and shrink height as mobile virtual keyboard opens (390x360)
    const input = window.document.createElement('input');
    window.document.body.appendChild(input);
    input.focus();
    window.innerHeight = 360;
    window.visualViewport.height = 360;

    assert.equal(window.USIM_CLIENT_CONTEXT.isVirtualKeyboardLikelyOpen(), true);
    const kbCtx = window.USIM_CLIENT_CONTEXT.get();
    assert.equal(kbCtx.orientation, 'portrait', 'virtual keyboard must NOT trigger false landscape');
    assert.equal(kbCtx.height_class, 'medium', 'virtual keyboard must keep last stable height_class');

    // Now blur input and perform a real rotation to phone landscape (844x390)
    input.blur();
    window.innerWidth = 844;
    window.innerHeight = 390;
    window.visualViewport.width = 844;
    window.visualViewport.height = 390;

    const landscapeCtx = window.USIM_CLIENT_CONTEXT.get();
    assert.equal(landscapeCtx.width_class, 'expanded');
    assert.equal(landscapeCtx.height_class, 'compact');
    assert.equal(landscapeCtx.orientation, 'landscape');
});

test('routes local_* keys to localStorage, store_* keys to sessionStorage, and resolves system theme', () => {
    const { window } = createBrowserEnv({ width: 1280, height: 800, darkScheme: false, coarsePointer: false });
    const renderer = new window.UIRenderer({});

    renderer.handleStorageUpdate({
        usim: JSON.stringify({
            local_theme: 'system',
            local_lang: 'es',
            store_token: 'tok-abc',
            store_page: 2,
        }),
    });

    const localObj = JSON.parse(window.localStorage.getItem('usim') || '{}');
    const sessionObj = JSON.parse(window.sessionStorage.getItem('usim') || '{}');

    assert.equal(localObj.local_theme, 'system');
    assert.equal(localObj.local_lang, 'es');
    assert.equal(localObj.store_token, undefined, 'store_token must NEVER leak into localStorage');

    assert.equal(sessionObj.store_token, 'tok-abc');
    assert.equal(sessionObj.store_page, 2);
    assert.equal(sessionObj.local_theme, undefined, 'local_theme belongs in localStorage');

    // OS prefers light scheme -> system theme resolves to light while remembering preference = system
    assert.equal(window.document.documentElement.getAttribute('data-theme'), 'light');
    assert.equal(window.document.documentElement.getAttribute('data-theme-preference'), 'system');
    assert.equal(window.document.documentElement.lang, 'es');

    // Outbound X-USIM-Storage merges both local_* and store_*
    const headerVal = window.getUsimStorageHeaderValue();
    assert.ok(headerVal.startsWith('b64:'));
    const decoded = JSON.parse(Buffer.from(headerVal.slice(4), 'base64').toString('utf8'));
    assert.equal(decoded.local_theme, 'system');
    assert.equal(decoded.store_token, 'tok-abc');
});

test('raises toast z-index above uploader/dropdown/crop overlays and cleans up Carousel autoplay timer on destroy', () => {
    const { window } = createBrowserEnv({ width: 1280, height: 800 });
    const renderer = new window.UIRenderer({});

    renderer.showToast({ message: 'Saved', type: 'success', duration: 0 });
    const toastContainer = window.document.getElementById('toast-container');
    assert.ok(toastContainer);
    const zIndex = Number.parseInt(toastContainer.style.getPropertyValue('z-index'), 10);
    assert.ok(zIndex >= 20000, `Expected toast z-index >= 20000, got ${zIndex}`);

    const carousel = new window.CarouselComponent(9001, {
        type: 'carousel',
        mode: 'auto',
        autoplay: { enabled: true, timeout_ms: 60000, action: 'tick' },
        items: [],
    });
    carousel.render();
    assert.ok(carousel.timer !== null, 'autoplay timer should be scheduled');
    carousel.destroy();
    assert.equal(carousel.timer, null, 'autoplay timer must be cleared on destroy()');
});

test('debug client simulator overrides X-USIM-Client-Context in sessionStorage only, updates StatusBar indicator, and clears on logout or hidden button', () => {
    const { window } = createBrowserEnv({ width: 1280, height: 800, darkScheme: true, coarsePointer: false });

    // Mount a StatusBar simulator button with an SVG icon + text node (matching renderButtonContent)
    const simBtn = window.document.createElement('button');
    simBtn.className = 'ui-button secondary size-xs usim-statusbar-sim-btn';
    simBtn.setAttribute('title', 'Simulate client context');
    const iconEl = window.document.createElement('span');
    iconEl.className = 'ui-button-icon';
    simBtn.appendChild(iconEl);
    simBtn.appendChild(window.document.createTextNode('Sim'));
    window.document.body.appendChild(simBtn);

    const renderer = new window.UIRenderer({});

    // Apply simulation via backend directive
    renderer.handleDebugClientContextDirective({
        mode: 'set',
        notify_backend: false,
        override: {
            preset: 'phone_landscape',
            platform: 'android',
            width_class: 'compact',
            height_class: 'compact',
            orientation: 'landscape',
            input_mode: 'touch',
            timezone: 'Asia/Tokyo',
            dir: 'rtl',
            capabilities: {
                reduced_motion: true,
                hardware: {
                    camera: false,
                    code_scanner: true,
                },
            },
        },
    });

    // Must live ONLY in sessionStorage (never localStorage)
    assert.ok(window.sessionStorage.getItem('usim_debug_client_context_override'));
    assert.equal(window.localStorage.getItem('usim_debug_client_context_override'), null);
    assert.equal(window.USIM_CLIENT_CONTEXT.isSimulated(), true);

    const ctx = window.USIM_CLIENT_CONTEXT.get();
    assert.equal(ctx.platform, 'android');
    assert.equal(ctx.width_class, 'compact');
    assert.equal(ctx.viewport_class, 'compact');
    assert.equal(ctx.height_class, 'compact');
    assert.equal(ctx.orientation, 'landscape');
    assert.equal(ctx.input_mode, 'touch');
    assert.equal(ctx.timezone, 'Asia/Tokyo');
    assert.equal(ctx.capabilities.reduced_motion, true);
    assert.equal(ctx.capabilities.hardware.camera, false);
    assert.equal(ctx.capabilities.hardware.code_scanner, true);

    // Document RTL + amber statusbar indicator (preserving SVG icon)
    assert.equal(window.document.documentElement.getAttribute('dir'), 'rtl');
    assert.equal(window.document.documentElement.getAttribute('data-usim-simulated'), '1');
    assert.equal(simBtn.classList.contains('is-simulating'), true);
    assert.ok(simBtn.querySelector('.ui-button-icon'), 'SVG icon must be preserved');
    assert.ok(simBtn.textContent.includes('Sim: android'));

    // Logout automatically clears the tab override
    renderer.handleStorageUpdate({ usim: JSON.stringify({}) }, { clear_auth: true });
    assert.equal(window.USIM_CLIENT_CONTEXT.isSimulated(), false);
    assert.equal(window.sessionStorage.getItem('usim_debug_client_context_override'), null);
    assert.equal(window.document.documentElement.getAttribute('dir'), null);
    assert.equal(simBtn.classList.contains('is-simulating'), false);
    assert.equal(simBtn.textContent.trim(), 'Sim');

    // Re-enable simulation and verify non-debug StatusBar render (visible: false) auto-clears it
    renderer.handleDebugClientContextDirective({
        mode: 'set',
        notify_backend: false,
        override: { platform: 'kiosk', width_class: 'expanded', height_class: 'expanded', orientation: 'landscape', input_mode: 'gamepad' },
    });
    assert.equal(window.USIM_CLIENT_CONTEXT.isSimulated(), true);

    renderer.syncDebugSimulatorStateAfterMount({
        99901: { name: 'btn_debug_client_sim', visible: false },
    });
    assert.equal(window.USIM_CLIENT_CONTEXT.isSimulated(), false);
});

test('simulated Phone Portrait sets viewport frame attributes/CSS vars and switches Split into drawer mode', () => {
    const { window, context } = createBrowserEnv({ width: 1280, height: 900, darkScheme: true, coarsePointer: false });
    const splitCode = fs.readFileSync(path.join(packageJsRoot, 'components/split/index.js'), 'utf8');
    vm.runInContext(splitCode, context, { filename: 'components/split/index.js' });

    const split = new window.UsimSplitComponent(7001, {
        type: 'split',
        split_orientation: 'horizontal',
        collapsible: true,
        collapse_target: 'first',
        split_size: '300px',
    });
    const splitEl = split.render();
    window.document.body.appendChild(splitEl);
    assert.equal(split._compactMode, null, 'desktop viewport starts side-by-side');

    window.USIM_CLIENT_CONTEXT.setOverride({
        platform: 'android',
        width_class: 'compact',
        height_class: 'medium',
        orientation: 'portrait',
        input_mode: 'touch',
    }, { notifyBackend: false });

    const docEl = window.document.documentElement;
    assert.equal(docEl.getAttribute('data-usim-sim-frame'), 'phone-portrait');
    assert.equal(docEl.getAttribute('data-usim-sim-width'), 'compact');
    assert.equal(docEl.getAttribute('data-usim-sim-orientation'), 'portrait');
    assert.equal(docEl.style.getPropertyValue('--usim-sim-frame-width'), '390px');
    assert.equal(docEl.style.getPropertyValue('--usim-sim-frame-height'), '844px');

    const effective = window.USIM_CLIENT_CONTEXT.getEffectiveViewportSize();
    assert.deepEqual({ ...effective }, {
        width: 390,
        height: 844,
        simulated: true,
        frameMode: 'phone-portrait',
    });

    assert.equal(split._compactMode, 'drawer', 'Split must enter drawer mode under simulated Phone Portrait');

    window.USIM_CLIENT_CONTEXT.clearOverride({ notifyBackend: false });

    assert.equal(docEl.getAttribute('data-usim-simulated'), null);
    assert.equal(docEl.getAttribute('data-usim-sim-frame'), null);
    assert.equal(docEl.getAttribute('data-usim-sim-width'), null);
    assert.equal(docEl.getAttribute('data-usim-sim-height'), null);
    assert.equal(docEl.getAttribute('data-usim-sim-orientation'), null);
    assert.equal(docEl.style.getPropertyValue('--usim-sim-frame-width'), '');
    assert.equal(docEl.style.getPropertyValue('--usim-sim-frame-height'), '');

    const restored = window.USIM_CLIENT_CONTEXT.getEffectiveViewportSize();
    assert.deepEqual({ ...restored }, { width: 1280, height: 900, simulated: false });
    assert.equal(split._compactMode, null, 'Split must return to side-by-side when simulation is cleared');
    split.destroy();
});
