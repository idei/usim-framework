import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';

function loadDesignAst() {
    const dom = new JSDOM('<!DOCTYPE html><html><head></head><body></body></html>', {
        runScripts: 'dangerously',
        url: 'http://localhost/',
    });

    const code = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/design-studio.js'),
        'utf8'
    );
    const script = dom.window.document.createElement('script');
    script.textContent = code;
    dom.window.document.head.appendChild(script);

    return dom.window.UsimDesignAst;
}

function makeSampleAst() {
    return {
        name: 'sample_wrapper',
        root: {
            _uid: 'node_1',
            name: 'sample_wrapper',
            type: 'container',
            is_container: true,
            is_root: true,
            props: { appearance: 'card' },
            grid: { cols: ['1fr', '1fr'], gap: 'm' },
            children: [
                {
                    _uid: 'node_2',
                    name: 'input_name',
                    type: 'input',
                    is_container: false,
                    is_root: false,
                    props: { label: 'Name', span: 1 },
                    grid: null,
                    children: [],
                },
                {
                    _uid: 'node_3',
                    name: 'cnt_box',
                    type: 'container',
                    is_container: true,
                    is_root: false,
                    props: { appearance: 'subtle' },
                    grid: { cols: ['1fr'], gap: 's' },
                    children: [],
                },
                {
                    _uid: 'node_4',
                    name: 'btn_save',
                    type: 'button',
                    is_container: false,
                    is_root: false,
                    props: { label: 'Save', action: 'save' },
                    grid: null,
                    children: [],
                },
            ],
        },
        slots: {},
    };
}

test('UsimDesignAst: inserts from palette with unique names, moves before/inside, reorders, duplicates, and removes', () => {
    const Ast = loadDesignAst();
    const ast = makeSampleAst();

    const newBtn = Ast.createNodeFromPalette(ast, {
        type: 'button',
        name_prefix: 'btn_',
        is_container: false,
        default_props: { label: 'Action', style: 'primary', action: 'handle_action' },
    });

    assert.equal(newBtn.name, 'btn_1');
    assert.equal(newBtn.props.action, '1');

    // Insert inside nested container cnt_box
    assert.equal(Ast.insertNode(ast, 'main', newBtn, 'node_3', 'inside'), true);
    assert.equal(ast.root.children[1].children.length, 1);
    assert.equal(ast.root.children[1].children[0].name, 'btn_1');

    // Move input_name inside cnt_box
    assert.equal(Ast.moveNode(ast, 'main', 'node_2', 'node_3', 'inside'), true);
    assert.equal(ast.root.children.length, 2);
    assert.equal(ast.root.children[0].children.length, 2);

    // Prevent dropping a container inside itself
    assert.equal(Ast.moveNode(ast, 'main', 'node_3', 'node_2', 'after'), false);

    // Reorder btn_save before cnt_box
    assert.equal(Ast.reorderNodeByOffset(ast, 'main', 'node_4', -1), true);
    assert.equal(ast.root.children[0].name, 'btn_save');

    // Duplicate btn_save
    const copy = Ast.duplicateNode(ast, 'main', 'node_4');
    assert.ok(copy);
    assert.equal(copy.name, 'btn_save_copy_1');
    assert.equal(ast.root.children[1].name, 'btn_save_copy_1');

    // Remove copy
    assert.equal(Ast.removeNode(ast, 'main', copy._uid), true);
    assert.equal(ast.root.children.length, 2);
});

test('UsimDesignAst: updates props, grid columns, renames safely, and manages slots', () => {
    const Ast = loadDesignAst();
    const ast = makeSampleAst();

    assert.equal(Ast.updateNodeProp(ast, 'main', 'node_2', 'span', 2), true);
    assert.equal(ast.root.children[0].props.span, 2);

    assert.equal(Ast.updateNodeGrid(ast, 'main', 'node_1', 'cols', ['1fr', 'auto']), true);
    assert.deepEqual(ast.root.grid.cols, ['1fr', 'auto']);

    assert.equal(Ast.renameNode(ast, 'main', 'node_2', '123-invalid'), false);
    assert.equal(Ast.renameNode(ast, 'main', 'node_2', 'input_full_name'), true);
    assert.equal(ast.root.children[0].name, 'input_full_name');

    assert.equal(Ast.addSlot(ast, 'top_bar'), true);
    assert.equal(Ast.addSlot(ast, 'top_bar'), false);
    assert.ok(Ast.getSlotRootNode(ast, 'top_bar'));

    assert.equal(Ast.removeSlot(ast, 'top_bar'), true);
    assert.equal(Ast.getSlotRootNode(ast, 'top_bar'), null);
});

test('design-studio.js exposes UsimDesignStudio.mount without auto-booting when USIM_DESIGN_BOOT is absent', () => {
    const dom = new JSDOM('<!DOCTYPE html><html><head></head><body></body></html>', {
        runScripts: 'dangerously',
        url: 'http://localhost/',
    });
    const studioCode = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/design-studio.js'),
        'utf8'
    );
    const script = dom.window.document.createElement('script');
    script.textContent = studioCode;
    dom.window.document.head.appendChild(script);

    assert.equal(typeof dom.window.UsimDesignStudio?.mount, 'function');
    assert.equal(dom.window.document.getElementById('usim-dov-toggle'), null);
});

test('design-overlay.js injects toggle button only when window.USIM_DESIGN_OVERLAY is present', () => {
    const studioCode = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/design-studio.js'),
        'utf8'
    );
    const overlayCode = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/design-overlay.js'),
        'utf8'
    );

    const runInDom = (withConfig) => {
        const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><main id="main"></main></body></html>', {
            runScripts: 'dangerously',
            url: 'http://localhost/',
        });
        if (withConfig) {
            dom.window.USIM_DESIGN_OVERLAY = { apiBase: '/_usim/design/api' };
        }
        [studioCode, overlayCode].forEach((code) => {
            const script = dom.window.document.createElement('script');
            script.textContent = code;
            dom.window.document.body.appendChild(script);
        });
        return dom.window.document;
    };

    assert.equal(runInDom(false).getElementById('usim-dov-toggle'), null);
    assert.ok(runInDom(true).getElementById('usim-dov-toggle'));
});

test('design-studio.css keeps pointer-events enabled on button design nodes', () => {
    const css = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/css/design-studio.css'),
        'utf8'
    );

    assert.ok(css.includes('.usim-ds-canvas-mount button:not([data-design-uid])'));
    assert.equal(/\.usim-ds-canvas-mount button\s*[,{]/.test(css), false);
});

test('neutralizeDisabledControls removes disabled attribute in preview and marks aria/data flags', () => {
    const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><div id="m"><button disabled>A</button><input disabled></div></body></html>', {
        runScripts: 'dangerously',
        url: 'http://localhost/',
    });
    const studioCode = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/design-studio.js'),
        'utf8'
    );
    const script = dom.window.document.createElement('script');
    script.textContent = studioCode;
    dom.window.document.head.appendChild(script);

    const mount = dom.window.document.getElementById('m');
    const count = dom.window.UsimDesignStudio.neutralizeDisabledControls(mount);

    assert.equal(count, 2);
    assert.equal(mount.querySelectorAll('[disabled]').length, 0);
    assert.equal(mount.querySelectorAll('[data-design-disabled="1"]').length, 2);
    assert.equal(mount.querySelectorAll('[aria-disabled="true"]').length, 2);
});

test('design overlay defines resizable drawer width and palette/outline height handles', () => {
    const css = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/css/design-overlay.css'),
        'utf8'
    );
    const js = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/design-overlay.js'),
        'utf8'
    );

    assert.ok(css.includes('var(--usim-dov-width'));
    assert.ok(css.includes('var(--usim-dov-top-height'));
    assert.ok(js.includes('usim-dov-resize-x'));
    assert.ok(js.includes('usim-dov-resize-y'));
});

test('design-studio.js guards against async re-disabling via MutationObserver', () => {
    const studioCode = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/design-studio.js'),
        'utf8'
    );

    assert.ok(studioCode.includes('MutationObserver'));
    assert.ok(studioCode.includes("attributeFilter: ['disabled']"));
});

test('resolveTranslationKey expands relative keys, t: prefixes, and ignores literals', () => {
    const dom = new JSDOM('<!DOCTYPE html><html><head></head><body></body></html>', {
        runScripts: 'dangerously',
        url: 'http://localhost/',
    });
    const studioCode = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/design-studio.js'),
        'utf8'
    );
    const script = dom.window.document.createElement('script');
    script.textContent = studioCode;
    dom.window.document.head.appendChild(script);

    const resolve = dom.window.UsimDesignStudio.resolveTranslationKey;
    assert.equal(resolve('.email.label', 'screens.auth.login'), 'screens.auth.login.email.label');
    assert.equal(resolve('t:common.save', 'screens.auth.login'), 'common.save');
    assert.equal(resolve('t:.email.label', 'screens.auth.login'), 'screens.auth.login.email.label');
    assert.equal(resolve('Hello', 'screens.auth.login'), null);
    assert.equal(resolve('', 'screens.auth.login'), null);
});

test('design-studio.css enforces display: none !important for [hidden] elements inside studio and overlay', () => {
    const css = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/css/design-studio.css'),
        'utf8'
    );

    assert.ok(css.includes('.usim-ds-shell [hidden]'));
    assert.ok(css.includes('.usim-dov-drawer [hidden]'));
    assert.match(css, /\.usim-ds-shell \[hidden\][\s\S]*?display:\s*none\s*!important/);
});

async function flushMicrotasks() {
    await new Promise((resolve) => setTimeout(resolve, 20));
}

function mountStudioWithMockFetch(initialScreen, routes) {
    const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body>
        <div id="design-studio-app" class="usim-ds-shell">
            <select id="ds-screen-select"></select>
            <input type="checkbox" id="ds-include-vendor">
            <div id="ds-toast" hidden></div>
            <span id="ds-inspector-type"></span>
            <div id="ds-inspector-body"></div>
            <div id="design-canvas-mount"></div>
            <div id="ds-palette-panel"></div>
            <div id="ds-outline-panel"></div>
            <div id="ds-slots-tabs"></div>
            <div id="ds-validation-bar" hidden></div>
        </div>
    </body></html>`, {
        runScripts: 'dangerously',
        url: 'http://localhost/_usim/design',
    });

    const calls = [];
    dom.window.fetch = async (url) => {
        calls.push(String(url));
        const body = routes(String(url));
        if (body === null || body === undefined) {
            return {
                ok: false,
                status: 404,
                json: async () => ({ error: 'Not found' }),
            };
        }
        return {
            ok: true,
            status: 200,
            json: async () => body,
        };
    };

    const studioCode = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/design-studio.js'),
        'utf8'
    );
    const script = dom.window.document.createElement('script');
    script.textContent = studioCode;
    dom.window.document.head.appendChild(script);

    const instance = dom.window.UsimDesignStudio.mount({
        initialScreen,
        token: 'tok',
        apiBase: '/_usim/design/api',
        csrfToken: 'csrf',
    });

    return { dom, calls, instance };
}

function makeDocResponse(screen) {
    return {
        screen,
        ast: {
            name: 'wrapper',
            root: { _uid: 'n1', name: 'wrapper', type: 'container', is_container: true, is_root: true, props: {}, grid: { cols: ['1fr'], gap: 'm' }, children: [] },
            slots: {},
        },
        palette: [],
        yaml: 'name: wrapper\n',
        canonical_yaml: 'name: wrapper\n',
        sync_plan: null,
        has_undo: false,
        i18n: {},
        preview_ui: {},
    };
}

test('UsimDesignStudio.mount auto-enables vendor checkbox when initialScreen starts with vendor/', async () => {
    const vendorScreen = {
        id: 'vendor/Auth/Login',
        slug: 'login',
        label: 'Auth/Login',
        screen_class: 'Idei\\Usim\\Screens\\Auth\\Login',
        editable: false,
        source: 'vendor',
    };

    const { dom, calls, instance } = mountStudioWithMockFetch('vendor/Auth/Login', (url) => {
        if (url.includes('/screens?include_vendor=1')) {
            return { screens: [vendorScreen], has_undo: false };
        }
        if (url.includes('/document?screen=vendor%2FAuth%2FLogin')) {
            return makeDocResponse(vendorScreen);
        }
        return null;
    });

    await flushMicrotasks();

    assert.equal(dom.window.document.getElementById('ds-include-vendor').checked, true);
    assert.ok(calls.some((u) => u.includes('/screens?include_vendor=1')));
    assert.ok(calls.some((u) => u.includes('/document?screen=vendor%2FAuth%2FLogin')));
    assert.equal(dom.window.document.getElementById('ds-screen-select').value, 'vendor/Auth/Login');
    instance.destroy();
});

test('UsimDesignStudio.mount falls back to loading initialScreen when screens list is empty', async () => {
    const articleScreen = {
        id: 'Editorial/ArticleManager',
        slug: 'editorial-article-manager',
        label: 'Editorial/ArticleManager',
        screen_class: 'App\\UI\\Screens\\Editorial\\ArticleManager',
        editable: true,
        source: 'app',
    };

    const { dom, calls, instance } = mountStudioWithMockFetch('Editorial/ArticleManager', (url) => {
        if (url.includes('/screens?')) {
            return { screens: [], has_undo: false };
        }
        if (url.includes('/document?screen=Editorial%2FArticleManager')) {
            return makeDocResponse(articleScreen);
        }
        return null;
    });

    await flushMicrotasks();

    assert.ok(calls.some((u) => u.includes('/document?screen=Editorial%2FArticleManager')));
    const select = dom.window.document.getElementById('ds-screen-select');
    assert.equal(select.value, 'Editorial/ArticleManager');
    assert.equal(select.options.length, 1);
    assert.equal(select.options[0].textContent, 'Editorial/ArticleManager');
    instance.destroy();
});

test('UsimDesignStudio.mount loads initialScreen missing from non-empty screens list and checks vendor toggle when source is vendor', async () => {
    const appScreen = {
        id: 'Demo/FormDemo',
        slug: 'demo-form-demo',
        label: 'Demo/FormDemo',
        screen_class: 'App\\UI\\Screens\\Demo\\FormDemo',
        editable: true,
        source: 'app',
    };
    const vendorScreen = {
        id: 'vendor/Auth/Login',
        slug: 'login',
        label: 'Auth/Login',
        screen_class: 'Idei\\Usim\\Screens\\Auth\\Login',
        editable: false,
        source: 'vendor',
    };

    const { dom, calls, instance } = mountStudioWithMockFetch('Auth/Login', (url) => {
        if (url.includes('/screens?')) {
            return { screens: [appScreen], has_undo: false };
        }
        if (url.includes('/document?screen=Auth%2FLogin')) {
            return makeDocResponse(vendorScreen);
        }
        return null;
    });

    await flushMicrotasks();

    assert.ok(calls.some((u) => u.includes('/document?screen=Auth%2FLogin')));
    assert.equal(dom.window.document.getElementById('ds-include-vendor').checked, true);
    const select = dom.window.document.getElementById('ds-screen-select');
    assert.equal(select.value, 'vendor/Auth/Login');
    assert.ok(Array.from(select.options).some((o) => o.value === 'vendor/Auth/Login'));
    instance.destroy();
});
