import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';

function createDomEnvironment(viewportWidth = 1280) {
    const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><div id="main"></div></body></html>', {
        runScripts: 'dangerously',
        url: 'http://localhost/',
    });

    Object.defineProperty(dom.window, 'innerWidth', {
        writable: true,
        configurable: true,
        value: viewportWidth,
    });

    dom.window.fetch = async () => ({
        ok: true,
        json: async () => ({}),
    });

    const scriptFiles = [
        'packages/idei/usim/resources/assets/js/component-registry.js',
        'packages/idei/usim/resources/assets/js/ui-renderer.js',
        'packages/idei/usim/resources/assets/js/components/shared/ui-event.js',
        'packages/idei/usim/resources/assets/js/components/split/index.js',
    ];

    for (const file of scriptFiles) {
        const fullPath = path.resolve(file);
        const code = fs.readFileSync(fullPath, 'utf8');
        const scriptEl = dom.window.document.createElement('script');
        scriptEl.textContent = code;
        dom.window.document.head.appendChild(scriptEl);
    }

    return dom;
}

function mockElementWidth(el, width, height = 700) {
    el.getBoundingClientRect = () => ({
        width,
        height,
        top: 0,
        left: 0,
        right: width,
        bottom: height,
        x: 0,
        y: 0,
        toJSON: () => ({}),
    });
}

test('Split: stays side-by-side on desktop widths', () => {
    const dom = createDomEnvironment(1280);
    const split = dom.window.USIM_COMPONENTS.create('split', 1, {
        split_orientation: 'horizontal',
        split_size: '320px',
        min_first_size: '180px',
        min_second_size: '320px',
        collapsible: true,
        collapse_target: 'first',
        collapsed_panel: null,
        hide_divider_when_collapsed: true,
    });

    const el = split.render();
    mockElementWidth(el, 1200);
    dom.window.document.body.appendChild(el);
    split._applyConfig();

    assert.equal(el.classList.contains('ui-split--compact-drawer'), false);
    assert.equal(el.classList.contains('ui-split--compact-stacked'), false);
    assert.equal(split.firstPaneEl.style.flex, '0 0 320px');
    assert.equal(split.dividerEl.classList.contains('is-hidden'), false);
});

test('Split: enters compact-drawer mode on mobile and auto-collapses when selecting a Master ItemList row', () => {
    const dom = createDomEnvironment(375);
    const split = dom.window.USIM_COMPONENTS.create('split', 2, {
        split_orientation: 'horizontal',
        split_size: '320px',
        min_first_size: '180px',
        min_second_size: '320px',
        collapsible: true,
        collapse_target: 'first',
        collapsed_panel: null,
        hide_divider_when_collapsed: true,
    });

    const el = split.render();
    mockElementWidth(el, 331);
    dom.window.document.body.appendChild(el);
    split._applyConfig();

    assert.equal(el.classList.contains('ui-split--compact-drawer'), true);
    assert.equal(el.classList.contains('ui-split--drawer-open'), true);
    assert.equal(split.firstPaneEl.classList.contains('is-collapsed'), false);
    assert.equal(split.dividerEl.classList.contains('is-hidden'), false);

    // Search input click must keep the drawer open
    const searchBox = dom.window.document.createElement('div');
    searchBox.className = 'usim-item-list-search-box';
    const searchInput = dom.window.document.createElement('input');
    searchBox.appendChild(searchInput);
    split.firstPaneEl.appendChild(searchBox);
    searchInput.click();

    assert.equal(el.classList.contains('ui-split--drawer-open'), true);
    assert.equal(split.firstPaneEl.classList.contains('is-collapsed'), false);

    // Clicking a single-select ItemList row collapses the drawer while keeping toggle visible
    const listBody = dom.window.document.createElement('div');
    listBody.className = 'usim-item-list-body';
    const row = dom.window.document.createElement('div');
    row.className = 'usim-item-list-row';
    const label = dom.window.document.createElement('span');
    label.textContent = 'Julia Terancia';
    row.appendChild(label);
    listBody.appendChild(row);
    split.firstPaneEl.appendChild(listBody);

    label.click();

    assert.equal(el.classList.contains('ui-split--drawer-closed'), true);
    assert.equal(split.firstPaneEl.classList.contains('is-collapsed'), true);
    assert.equal(split.dividerEl.classList.contains('is-hidden'), false);

    // Clicking the edge toggle reopens the drawer
    split.collapseButtonEl.click();
    assert.equal(el.classList.contains('ui-split--drawer-open'), true);
    assert.equal(split.firstPaneEl.classList.contains('is-collapsed'), false);

    // Server collapsing the slot hides both drawer and edge toggle
    split.update({ collapsed_panel: 'first' });
    assert.equal(el.classList.contains('ui-split--drawer-closed'), true);
    assert.equal(split.dividerEl.classList.contains('is-hidden'), true);
});

test('Split: non-collapsible horizontal Split stacks vertically on narrow viewports', () => {
    const dom = createDomEnvironment(375);
    const split = dom.window.USIM_COMPONENTS.create('split', 3, {
        split_orientation: 'horizontal',
        split_size: '50%',
        min_first_size: '220px',
        min_second_size: '220px',
        collapsible: false,
    });

    const el = split.render();
    mockElementWidth(el, 340);
    dom.window.document.body.appendChild(el);
    split._applyConfig();

    assert.equal(el.classList.contains('ui-split--compact-stacked'), true);
    assert.equal(el.classList.contains('ui-split--compact-drawer'), false);
    assert.equal(split.firstPaneEl.style.minWidth, '');
    assert.equal(split.secondPaneEl.style.minWidth, '');
});

test('Split: keeps divider visible on local collapse and hides it only when server collapses', () => {
    const dom = createDomEnvironment(1280);
    const split = dom.window.USIM_COMPONENTS.create('split', 4, {
        split_orientation: 'horizontal',
        split_size: '320px',
        min_first_size: '180px',
        min_second_size: '320px',
        collapsible: true,
        collapse_target: 'first',
        collapsed_panel: null,
        hide_divider_when_collapsed: true,
    });

    const el = split.render();
    mockElementWidth(el, 1200);
    mockElementWidth(split.firstPaneEl, 320);
    dom.window.document.body.appendChild(el);
    split._applyConfig();

    assert.equal(split.dividerEl.classList.contains('is-hidden'), false);
    assert.equal(split.collapseButtonEl.dataset.state, 'expanded');

    // Local click collapses panel while keeping divider and restore handle visible
    split.collapseButtonEl.click();
    assert.equal(split.firstPaneEl.classList.contains('is-collapsed'), true);
    assert.equal(split.firstPaneEl.style.flex, '0 0 0px');
    assert.equal(split.dividerEl.classList.contains('is-hidden'), false);
    assert.equal(split.collapseButtonEl.dataset.state, 'collapsed');

    // Clicking handle again restores the panel to its expanded width
    split.collapseButtonEl.click();
    assert.equal(split.firstPaneEl.classList.contains('is-collapsed'), false);
    assert.equal(split.firstPaneEl.style.flex, '0 0 320px');
    assert.equal(split.dividerEl.classList.contains('is-hidden'), false);
    assert.equal(split.collapseButtonEl.dataset.state, 'expanded');

    // Server-initiated collapse still hides the divider completely
    split.update({ collapsed_panel: 'first' });
    assert.equal(split.firstPaneEl.classList.contains('is-collapsed'), true);
    assert.equal(split.dividerEl.classList.contains('is-hidden'), true);
});
