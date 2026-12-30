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
