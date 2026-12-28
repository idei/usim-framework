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

test('Bug #1: openCodeTarget shows honest Launching toast with link and copy button on url fallback, and Opened on cli', async () => {
    const screen = {
        id: 'Editorial/ArticleManager',
        slug: 'editorial-article-manager',
        label: 'Editorial/ArticleManager',
        screen_class: 'App\\UI\\Screens\\Editorial\\ArticleManager',
        editable: true,
        source: 'app',
    };
    let nextOpenMode = 'url';
    const doc = {
        screen,
        ast: {
            name: 'wrapper',
            root: {
                _uid: 'n1',
                name: 'wrapper',
                type: 'container',
                is_container: true,
                is_root: true,
                props: {},
                grid: { cols: ['1fr'], gap: 'm' },
                children: [
                    { _uid: 'n2', name: 'btn_save', type: 'button', is_container: false, is_root: false, props: { label: 'Save', action: 'save' }, grid: null, children: [] },
                ],
            },
            slots: {},
        },
        palette: [{ type: 'button', label: 'Button', inspector: [{ key: 'label', label: 'Label', control: 'text' }] }],
        yaml: 'name: wrapper\n',
        canonical_yaml: 'name: wrapper\n',
        sync_plan: null,
        has_undo: false,
        i18n: { prefix: 'screens.editorial.article_manager', locales: [], translatable_props: ['label'], entries: {} },
        preview_ui: {},
    };

    const { dom, instance } = mountStudioWithMockFetch('Editorial/ArticleManager', (url) => {
        if (url.includes('/screens?')) return { screens: [screen], has_undo: false };
        if (url.includes('/document?')) return doc;
        if (url.includes('/code-target')) {
            return {
                relative_file: 'app/UI/Screens/Editorial/ArticleManager.php',
                line: 42,
                opened_via: nextOpenMode,
                open_url: nextOpenMode === 'url',
                editor_url: 'vscode://file/C:/proj/app/UI/Screens/Editorial/ArticleManager.php:42:1',
                created: false,
            };
        }
        return null;
    });

    await flushMicrotasks();

    // Select non-root node btn_save from outline and trigger its handler code jump button
    const outlineItem = Array.from(dom.window.document.querySelectorAll('#ds-outline-panel div'))
        .find((el) => el.textContent?.includes('btn_save'));
    assert.ok(outlineItem, 'btn_save should be rendered in outline');
    outlineItem.click();
    await flushMicrotasks();

    const inspectorBtns = Array.from(dom.window.document.querySelectorAll('#ds-inspector-body button'));
    const codeBtn = inspectorBtns.find((b) => b.textContent.includes('onSave()'));
    assert.ok(codeBtn, 'Inspector should render onSave() code jump button');

    // URL fallback: must NOT say "Opened", must show interactive link and Copy path button
    codeBtn.click();
    await flushMicrotasks();
    const toast = dom.window.document.getElementById('ds-toast');
    assert.equal(toast.classList.contains('is-info'), true);
    assert.equal(toast.classList.contains('is-success'), false);
    assert.ok(toast.textContent.includes('Launching vscode://'));
    assert.equal(toast.textContent.includes('Opened '), false);
    assert.ok(toast.querySelector('a.usim-ds-toast-action[href^="vscode://"]'));
    assert.ok(Array.from(toast.querySelectorAll('button.usim-ds-toast-action')).some((b) => b.textContent === 'Copy path'));

    // CLI success: shows green "Opened ... via editor CLI"
    nextOpenMode = 'cli';
    codeBtn.click();
    await flushMicrotasks();
    assert.equal(toast.classList.contains('is-success'), true);
    assert.ok(toast.textContent.includes('Opened app/UI/Screens/Editorial/ArticleManager.php:42 via editor CLI'));
    instance.destroy();
});

test('Bug #2: Inspector renders auto i18n editor for omitted props and + Bind translation key for empty unmapped props', async () => {
    const screen = {
        id: 'Editorial/ArticleManager',
        slug: 'editorial-article-manager',
        label: 'Editorial/ArticleManager',
        screen_class: 'App\\UI\\Screens\\Editorial\\ArticleManager',
        editable: true,
        source: 'app',
    };
    const doc = {
        screen,
        ast: {
            name: 'wrapper',
            i18n: 'auto',
            root: {
                _uid: 'n1',
                name: 'wrapper',
                type: 'container',
                is_container: true,
                is_root: true,
                props: {},
                grid: { cols: ['1fr'], gap: 'm' },
                children: [
                    { _uid: 'n2', name: 'btn_save', type: 'button', is_container: false, is_root: false, props: { action: 'save' }, grid: null, children: [] },
                ],
            },
            slots: {},
        },
        palette: [
            {
                type: 'button',
                label: 'Button',
                inspector: [
                    { key: 'label', label: 'Label', control: 'text' },
                    { key: 'tooltip', label: 'Tooltip', control: 'text' },
                ],
            },
        ],
        yaml: 'name: wrapper\ni18n: auto\n',
        canonical_yaml: 'name: wrapper\ni18n: auto\n',
        sync_plan: null,
        has_undo: false,
        i18n: {
            prefix: 'screens.editorial.article_manager',
            locales: [{ code: 'en', name: 'English' }, { code: 'es', name: 'Español' }],
            active_locale: 'es',
            translatable_props: ['label', 'tooltip'],
            auto_mode: true,
            auto_keys: {
                btn_save: {
                    label: 'screens.editorial.article_manager.actions.save',
                },
            },
            entries: {
                'screens.editorial.article_manager.actions.save': {
                    full_key: 'screens.editorial.article_manager.actions.save',
                    relative: '.actions.save',
                    values: { en: 'Save', es: 'Guardar' },
                    files: {},
                    missing: [],
                    usage: { count: 1, files: [] },
                },
            },
        },
        preview_ui: {},
    };

    const { dom, instance } = mountStudioWithMockFetch('Editorial/ArticleManager', (url) => {
        if (url.includes('/screens?')) return { screens: [screen], has_undo: false };
        if (url.includes('/document?')) return doc;
        return null;
    });

    await flushMicrotasks();

    // Select btn_save from outline
    const outlineItem = Array.from(dom.window.document.querySelectorAll('#ds-outline-panel [data-uid], #ds-outline-panel button, #ds-outline-panel div'))
        .find((el) => el.textContent?.includes('btn_save'));
    assert.ok(outlineItem, 'btn_save should be rendered in outline');
    outlineItem.click();
    await flushMicrotasks();

    const inspector = dom.window.document.getElementById('ds-inspector-body');
    const autoBadge = inspector.querySelector('.usim-ds-i18n-badge.is-auto');
    assert.ok(autoBadge && autoBadge.textContent === 'auto', 'auto-hydrated field should show auto badge');
    assert.ok(inspector.textContent.includes('screens.editorial.article_manager.actions.save'));

    const localeValues = Array.from(inspector.querySelectorAll('.usim-ds-i18n-locale-row input')).map((i) => i.value);
    assert.deepEqual(localeValues, ['Save', 'Guardar']);

    const bindBtn = Array.from(inspector.querySelectorAll('button')).find((b) => b.textContent.includes('+ Bind translation key'));
    assert.ok(bindBtn, 'Empty unmapped translatable field (tooltip) should offer + Bind translation key');
    instance.destroy();
});

test('Bug #3: Studio CSS uses resizable grid variables and resize handles update CSS vars and localStorage', () => {
    const css = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/css/design-studio.css'),
        'utf8'
    );
    assert.ok(css.includes('var(--usim-ds-left-w, 260px)'));
    assert.ok(css.includes('var(--usim-ds-right-w, 310px)'));
    assert.ok(css.includes('.usim-ds-resize-handle'));

    const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body>
        <div id="design-studio-app" class="usim-ds-shell">
            <div class="usim-ds-workspace">
                <aside class="usim-ds-left"></aside>
                <div class="usim-ds-resize-handle" id="ds-resize-left"></div>
                <main class="usim-ds-stage"></main>
                <div class="usim-ds-resize-handle" id="ds-resize-right"></div>
                <aside class="usim-ds-right"></aside>
            </div>
        </div>
    </body></html>`, { runScripts: 'dangerously', url: 'http://localhost/_usim/design' });

    const win = dom.window;
    const doc = win.document;
    const leftPanel = doc.querySelector('.usim-ds-left');
    leftPanel.getBoundingClientRect = () => ({ width: 260 });
    const leftHandle = doc.getElementById('ds-resize-left');
    leftHandle.setPointerCapture = () => {};
    leftHandle.releasePointerCapture = () => {};

    const studioCode = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-studio.js'), 'utf8');
    const script = doc.createElement('script');
    script.textContent = studioCode;
    doc.head.appendChild(script);

    const instance = win.UsimDesignStudio.mount({ initialScreen: '', token: '', apiBase: '/_usim/design/api', csrfToken: '' });

    const mkPtr = (type, clientX) => {
        const ev = new win.MouseEvent(type, { bubbles: true, cancelable: true, clientX });
        Object.defineProperty(ev, 'pointerId', { value: 1 });
        return ev;
    };
    leftHandle.dispatchEvent(mkPtr('pointerdown', 260));
    leftHandle.dispatchEvent(mkPtr('pointermove', 340));
    leftHandle.dispatchEvent(mkPtr('pointerup', 340));

    const workspace = doc.querySelector('.usim-ds-workspace');
    assert.equal(workspace.style.getPropertyValue('--usim-ds-left-w'), '340px');
    assert.equal(win.localStorage.getItem('usim_ds_left_w'), '340');

    leftHandle.dispatchEvent(new win.MouseEvent('dblclick', { bubbles: true }));
    assert.equal(workspace.style.getPropertyValue('--usim-ds-left-w'), '260px');
    assert.equal(win.localStorage.getItem('usim_ds_left_w'), null);
    instance.destroy();
});

test('Bug #6: performSave clears undo/redo stacks and disk rollback requires confirm()', async () => {
    const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body>
        <div id="design-studio-app" class="usim-ds-shell">
            <select id="ds-screen-select"></select>
            <input type="checkbox" id="ds-include-vendor">
            <button id="ds-undo-btn" disabled></button>
            <button id="ds-redo-btn" disabled></button>
            <button id="ds-disk-undo-btn" disabled></button>
            <button id="ds-save-btn" disabled></button>
            <button id="ds-modal-save-btn" disabled></button>
            <input type="checkbox" id="ds-sync-props" checked>
            <input type="checkbox" id="ds-sync-handlers" checked>
            <input type="checkbox" id="ds-sync-request" checked>
            <div id="ds-diff-modal" hidden></div>
            <div id="ds-toast" hidden></div>
            <span id="ds-inspector-type"></span>
            <div id="ds-inspector-body"></div>
            <div id="design-canvas-mount"></div>
            <div id="ds-palette-panel"></div>
            <div id="ds-outline-panel"></div>
            <div id="ds-slots-tabs"></div>
            <div id="ds-validation-bar" hidden></div>
        </div>
    </body></html>`, { runScripts: 'dangerously', url: 'http://localhost/_usim/design' });

    const win = dom.window;
    const doc = win.document;
    const screen = {
        id: 'Demo/Sample',
        slug: 'demo-sample',
        label: 'Demo/Sample',
        screen_class: 'App\\UI\\Screens\\Demo\\Sample',
        editable: true,
        source: 'app',
    };
    const calls = [];
    win.fetch = async (url, opts) => {
        calls.push({ url: String(url), method: opts?.method || 'GET' });
        if (String(url).includes('/screens?')) {
            return { ok: true, status: 200, json: async () => ({ screens: [screen], has_undo: false }) };
        }
        if (String(url).includes('/document?')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    screen,
                    ast: {
                        name: 'wrapper',
                        root: {
                            _uid: 'n1',
                            name: 'wrapper',
                            type: 'container',
                            is_container: true,
                            is_root: true,
                            props: {},
                            grid: { cols: ['1fr'], gap: 'm' },
                            children: [
                                { _uid: 'n2', name: 'btn_ok', type: 'button', is_container: false, is_root: false, props: { label: 'OK' }, grid: null, children: [] },
                            ],
                        },
                        slots: {},
                    },
                    palette: [{ type: 'button', label: 'Button', inspector: [{ key: 'label', label: 'Label', control: 'text' }] }],
                    yaml: 'name: wrapper\n',
                    canonical_yaml: 'name: wrapper\n',
                    sync_plan: null,
                    has_undo: false,
                    i18n: { prefix: 'screens.demo.sample', locales: [], translatable_props: [], entries: {} },
                    preview_ui: {},
                }),
            };
        }
        if (String(url).includes('/preview')) {
            return { ok: true, status: 200, json: async () => ({ preview_ui: {}, yaml: 'name: wrapper\n', validation_errors: [] }) };
        }
        if (String(url).includes('/save')) {
            return { ok: true, status: 200, json: async () => ({ saved: true, history_id: 'h1', updated_files: ['a.yaml'], yaml: 'name: wrapper\n', has_undo: true }) };
        }
        if (String(url).includes('/undo')) {
            return { ok: true, status: 200, json: async () => ({ reverted: true, message: 'Reverted' }) };
        }
        return { ok: false, status: 404, json: async () => ({ error: 'Not found' }) };
    };

    let confirmResult = false;
    let confirmCalls = 0;
    win.confirm = () => {
        confirmCalls += 1;
        return confirmResult;
    };

    const studioCode = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-studio.js'), 'utf8');
    const script = doc.createElement('script');
    script.textContent = studioCode;
    doc.head.appendChild(script);

    const instance = win.UsimDesignStudio.mount({
        initialScreen: 'Demo/Sample',
        token: 'tok',
        apiBase: '/_usim/design/api',
        csrfToken: 'csrf',
    });

    await flushMicrotasks();

    // Edit a field to push onto undoStack
    const outlineItem = Array.from(doc.querySelectorAll('#ds-outline-panel [data-uid], #ds-outline-panel button, #ds-outline-panel div'))
        .find((el) => el.textContent?.includes('btn_ok'));
    outlineItem.click();
    await flushMicrotasks();

    const nameInput = doc.querySelector('#ds-inspector-body input[type="text"]');
    nameInput.value = 'btn_confirm';
    nameInput.dispatchEvent(new win.Event('change', { bubbles: true }));
    await flushMicrotasks();

    assert.equal(doc.getElementById('ds-undo-btn').disabled, false, 'Undo should be enabled after an unsaved edit');

    // Save: undo and redo must be cleared & disabled, disk rollback enabled
    doc.getElementById('ds-modal-save-btn').click();
    await flushMicrotasks();

    assert.equal(doc.getElementById('ds-undo-btn').disabled, true, 'Undo MUST be disabled after saving');
    assert.equal(doc.getElementById('ds-redo-btn').disabled, true, 'Redo MUST be disabled after saving');
    assert.equal(doc.getElementById('ds-disk-undo-btn').disabled, false, 'Rollback MUST be enabled after saving');

    // Cancelling confirm() must NOT call POST /undo
    confirmResult = false;
    doc.getElementById('ds-disk-undo-btn').click();
    await flushMicrotasks();
    assert.equal(confirmCalls, 1);
    assert.equal(calls.some((c) => c.url.includes('/undo')), false);

    // Accepting confirm() calls POST /undo
    confirmResult = true;
    doc.getElementById('ds-disk-undo-btn').click();
    await flushMicrotasks();
    assert.equal(confirmCalls, 2);
    assert.equal(calls.some((c) => c.url.includes('/undo')), true);
    instance.destroy();
});

test('Bug #3: performSave refreshes preview after clearing drafts, stale preview responses are ignored, and Ctrl+S blurs active inspector input', async () => {
    const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body>
        <div id="design-studio-app" class="usim-ds-shell">
            <select id="ds-screen-select"></select>
            <input type="checkbox" id="ds-include-vendor">
            <button id="ds-undo-btn" disabled></button>
            <button id="ds-redo-btn" disabled></button>
            <button id="ds-disk-undo-btn" disabled></button>
            <button id="ds-save-btn" disabled></button>
            <button id="ds-modal-save-btn" disabled></button>
            <input type="checkbox" id="ds-sync-props" checked>
            <input type="checkbox" id="ds-sync-handlers" checked>
            <input type="checkbox" id="ds-sync-request" checked>
            <div id="ds-diff-modal" hidden></div>
            <div id="ds-diff-lines"></div>
            <div id="ds-sync-summary"></div>
            <div id="ds-toast" hidden></div>
            <span id="ds-inspector-type"></span>
            <div id="ds-inspector-body"></div>
            <div id="design-canvas-mount"></div>
            <div id="ds-palette-panel"></div>
            <div id="ds-outline-panel"></div>
            <div id="ds-slots-tabs"></div>
            <div id="ds-validation-bar" hidden></div>
        </div>
    </body></html>`, { runScripts: 'dangerously', url: 'http://localhost/_usim/design' });

    const win = dom.window;
    const doc = win.document;
    const renderedLabels = [];
    win.UIRenderer = class MockRenderer {
        constructor(ui) {
            this.ui = ui;
        }
        render() {
            renderedLabels.push(this.ui?.btn?.label || '');
        }
        destroy() {}
    };

    const screen = {
        id: 'Demo/Sample',
        slug: 'demo-sample',
        label: 'Demo/Sample',
        screen_class: 'App\\UI\\Screens\\Demo\\Sample',
        editable: true,
        source: 'app',
    };

    let previewCalls = [];
    let diskLabel = 'Old Label';
    win.fetch = async (url, opts) => {
        const u = String(url);
        if (u.includes('/screens?')) {
            return { ok: true, status: 200, json: async () => ({ screens: [screen], has_undo: false }) };
        }
        if (u.includes('/document?')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    screen,
                    ast: {
                        name: 'wrapper',
                        root: {
                            _uid: 'n1',
                            name: 'wrapper',
                            type: 'container',
                            is_container: true,
                            is_root: true,
                            props: {},
                            grid: { cols: ['1fr'], gap: 'm' },
                            children: [
                                { _uid: 'n2', name: 'btn_ok', type: 'button', is_container: false, is_root: false, props: { label: '.ok.label' }, grid: null, children: [] },
                            ],
                        },
                        slots: {},
                    },
                    palette: [{ type: 'button', label: 'Button', inspector: [{ key: 'label', label: 'Label', control: 'text' }] }],
                    yaml: 'name: wrapper\n',
                    canonical_yaml: 'name: wrapper\n',
                    sync_plan: null,
                    has_undo: false,
                    i18n: {
                        prefix: 'screens.demo.sample',
                        locales: [{ code: 'en', name: 'English' }],
                        active_locale: 'en',
                        translatable_props: ['label'],
                        entries: {
                            'screens.demo.sample.ok.label': {
                                full_key: 'screens.demo.sample.ok.label',
                                relative: '.ok.label',
                                values: { en: diskLabel },
                                files: { en: 'lang/en/screens/demo/sample.php' },
                                missing: [],
                                usage: { count: 1, files: [] },
                            },
                        },
                    },
                    preview_ui: { btn: { label: diskLabel } },
                }),
            };
        }
        if (u.includes('/preview')) {
            const payload = JSON.parse(opts.body);
            const draft = payload.translations?.['screens.demo.sample.ok.label']?.en;
            const label = draft ?? diskLabel;
            previewCalls.push({ label, draft, translations: payload.translations });
            return { ok: true, status: 200, json: async () => ({ preview_ui: { btn: { label } }, yaml: 'name: wrapper\n', validation_errors: [] }) };
        }
        if (u.includes('/save')) {
            const payload = JSON.parse(opts.body);
            if (payload.translations?.['screens.demo.sample.ok.label']?.en) {
                diskLabel = payload.translations['screens.demo.sample.ok.label'].en;
            }
            return { ok: true, status: 200, json: async () => ({ saved: true, history_id: 'h1', updated_files: ['sample.php'], yaml: 'name: wrapper\n', has_undo: true }) };
        }
        return { ok: false, status: 404, json: async () => ({ error: 'Not found' }) };
    };

    const studioCode = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-studio.js'), 'utf8');
    const script = doc.createElement('script');
    script.textContent = studioCode;
    doc.head.appendChild(script);

    const instance = win.UsimDesignStudio.mount({
        initialScreen: 'Demo/Sample',
        token: 'tok',
        apiBase: '/_usim/design/api',
        csrfToken: 'csrf',
    });
    await flushMicrotasks();

    // Select btn_ok and type a new translation value WITHOUT manually blurring first
    const outlineItem = Array.from(doc.querySelectorAll('#ds-outline-panel [data-uid], #ds-outline-panel button, #ds-outline-panel div'))
        .find((el) => el.textContent?.includes('btn_ok'));
    outlineItem.click();
    await flushMicrotasks();

    const localeInput = doc.querySelector('.usim-ds-i18n-locale-row input[type="text"]');
    assert.ok(localeInput);
    localeInput.focus();
    localeInput.value = 'Saved Label';

    // Override focus/change timing in jsdom: blur() alone in jsdom doesn't always fire 'change' unless dispatched,
    // so verify Ctrl+S actually invokes blur() on the active inspector input.
    let blurred = false;
    const origBlur = localeInput.blur.bind(localeInput);
    localeInput.blur = () => {
        blurred = true;
        localeInput.dispatchEvent(new win.Event('change', { bubbles: true }));
        origBlur();
    };

    doc.dispatchEvent(new win.KeyboardEvent('keydown', { key: 's', ctrlKey: true, bubbles: true, cancelable: true }));
    await flushMicrotasks();
    assert.equal(blurred, true, 'Ctrl+S must blur the focused inspector input to commit edits');
    assert.equal(doc.getElementById('ds-diff-modal').hidden, false, 'Ctrl+S should open Diff modal after committing edit');

    const previewCountBeforeSave = previewCalls.length;
    doc.getElementById('ds-modal-save-btn').click();
    await flushMicrotasks();

    assert.ok(previewCalls.length > previewCountBeforeSave, 'performSave must trigger a fresh /preview refresh');
    const lastPreview = previewCalls[previewCalls.length - 1];
    assert.deepEqual(lastPreview.translations, {}, 'Post-save preview should send empty translationDrafts');
    assert.equal(lastPreview.label, 'Saved Label', 'Post-save preview must render the newly saved disk label');
    assert.equal(renderedLabels[renderedLabels.length - 1], 'Saved Label');

    // Verify stale out-of-order /preview responses are discarded
    let resolveSlow;
    let callIdx = 0;
    win.fetch = async (url) => {
        if (String(url).includes('/preview')) {
            callIdx += 1;
            if (callIdx === 1) {
                return await new Promise((resolve) => { resolveSlow = resolve; });
            }
            return { ok: true, status: 200, json: async () => ({ preview_ui: { btn: { label: 'Newer' } }, yaml: 'name: wrapper\n', validation_errors: [] }) };
        }
        return { ok: true, status: 200, json: async () => ({}) };
    };

    // Trigger first (slow) preview
    localeInput.value = 'Slow Old';
    localeInput.dispatchEvent(new win.Event('change', { bubbles: true }));
    await new Promise((r) => setTimeout(r, 110));
    assert.equal(callIdx, 1, 'First slow preview should be in-flight');

    // Trigger second (fast) preview while first is still pending
    localeInput.value = 'Newer';
    localeInput.dispatchEvent(new win.Event('change', { bubbles: true }));
    await new Promise((r) => setTimeout(r, 120));
    assert.equal(callIdx, 2, 'Second newer preview should have fired');
    assert.equal(renderedLabels[renderedLabels.length - 1], 'Newer');

    // Resolve the stale first response AFTER the newer response already rendered
    resolveSlow({ ok: true, status: 200, json: async () => ({ preview_ui: { btn: { label: 'Stale Old' } }, yaml: 'name: wrapper\n', validation_errors: [] }) });
    await flushMicrotasks();
    assert.equal(renderedLabels[renderedLabels.length - 1], 'Newer', 'Out-of-order stale preview must not overwrite canvas');
    instance.destroy();
});
