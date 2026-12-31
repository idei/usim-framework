import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';

function createDomEnvironment() {
    const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><div id="main"></div></body></html>', {
        runScripts: 'dangerously',
        url: 'http://localhost/',
    });

    dom.window.fetch = async () => ({
        ok: true,
        status: 200,
        headers: { get: () => 'application/json' },
        json: async () => ([]),
    });

    const scriptFiles = [
        'packages/idei/usim/resources/assets/js/component-registry.js',
        'packages/idei/usim/resources/assets/js/ui-renderer.js',
        'packages/idei/usim/resources/assets/js/components/shared/ui-event.js',
        'packages/idei/usim/resources/assets/js/components/shared/content-render.js',
        'packages/idei/usim/resources/assets/js/components/button/index.js',
        'packages/idei/usim/resources/assets/js/components/item-list/index.js',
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

test('ItemList: renders vertical rows, handles multiple selection, and syncs hidden form inputs for Button collectContextValues', async () => {
    const dom = createDomEnvironment();
    let lastEvent = null;

    dom.window.USIM_COMPONENT_HELPERS.sendUiEvent = async (payload) => {
        lastEvent = payload;
        return { ok: true, result: {} };
    };

    const container = dom.window.document.createElement('div');
    container.className = 'ui-container';
    dom.window.document.body.appendChild(container);

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 401, {
        name: 'movies_list',
        title: 'Películas',
        selection_mode: 'multiple',
        selected_items: [1],
        items: [
            { id: 1, label: 'Inception (2010)', subtitle: 'Sci-Fi', icon: '🚀', badge: 'Sci-Fi' },
            { id: 2, label: 'The Dark Knight (2008)', subtitle: 'Action', icon: '💥', badge: 'Action' },
            { id: 3, label: 'The Matrix (1999)', subtitle: 'Sci-Fi', icon: '🚀', badge: 'Sci-Fi' },
        ],
        on_select: { action: 'movie_selected', parameters: {} },
    });

    const el = listComp.render();
    container.appendChild(el);

    const buttonComp = dom.window.USIM_COMPONENTS.create('button', 402, {
        label: 'Confirmar',
        action: 'confirm_marathon',
    });
    container.appendChild(buttonComp.render());

    const rows = el.querySelectorAll('.usim-item-list-row');
    assert.equal(rows.length, 3);
    assert.ok(rows[0].classList.contains('is-selected'));
    assert.equal(rows[1].classList.contains('is-selected'), false);

    // Click second row to select it in multiple mode
    rows[1].click();
    await new Promise((r) => setTimeout(r, 10));

    assert.ok(lastEvent, 'on_select event should have been sent');
    assert.equal(lastEvent.action, 'movie_selected');
    assert.deepEqual(Array.from(lastEvent.parameters.selected), [1, 2]);

    // Verify UsimButtonComponent.collectContextValues() collects ['1', '2'] without internal search/edit inputs polluting
    const collected = buttonComp.collectContextValues();
    assert.deepEqual(Array.from(collected.movies_list), ['1', '2']);
});

test('ItemList: queries GET /api/ui-data on search with loading state and keeps selected items visible across searches', async () => {
    const dom = createDomEnvironment();
    let fetchedQueries = [];

    dom.window.USIM_COMPONENT_HELPERS.fetchUiData = async ({ componentId, action, parameters }) => {
        fetchedQueries.push({ componentId, action, parameters });
        const search = (parameters?.search || '').toLowerCase();

        const all = [
            { id: 10, label: 'Ana Gómez', subtitle: 'ana@example.com' },
            { id: 25, label: 'Carlos Ruiz', subtitle: 'carlos@example.com' },
        ];

        const data = search
            ? all.filter((u) => u.label.toLowerCase().includes(search))
            : all;

        return { ok: true, status: 200, data };
    };

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 501, {
        name: 'invite_users',
        action: 'search_users',
        auto_fetch: false,
        searchable: true,
        debounce: 20,
        selection_mode: 'multiple',
        keep_selected_visible: true,
        items: [],
    });

    const el = listComp.render();
    dom.window.document.body.appendChild(el);

    const searchInput = el.querySelector('.usim-item-list-search-input');
    assert.ok(searchInput, 'Search input must exist');

    // Step 1: Search "ana"
    searchInput.value = 'ana';
    searchInput.dispatchEvent(new dom.window.Event('input'));
    await new Promise((r) => setTimeout(r, 50));

    assert.equal(fetchedQueries.length, 1);
    assert.equal(fetchedQueries[0].action, 'search_users');
    assert.equal(fetchedQueries[0].parameters.search, 'ana');

    let rows = el.querySelectorAll('.usim-item-list-row');
    assert.equal(rows.length, 1);
    assert.ok(rows[0].textContent.includes('Ana Gómez'));

    // Select Ana Gómez
    rows[0].click();

    // Step 2: Search "carlos" (Ana is not in the server response for "carlos", but must remain pinned!)
    searchInput.value = 'carlos';
    searchInput.dispatchEvent(new dom.window.Event('input'));
    await new Promise((r) => setTimeout(r, 50));

    assert.equal(fetchedQueries.length, 2);
    assert.equal(fetchedQueries[1].parameters.search, 'carlos');

    rows = el.querySelectorAll('.usim-item-list-row');
    assert.equal(rows.length, 2, 'Both pinned Ana and search result Carlos must be visible');
    assert.ok(rows[0].classList.contains('is-pinned-selection'));
    assert.ok(rows[0].textContent.includes('Ana Gómez'));
    assert.ok(rows[1].textContent.includes('Carlos Ruiz'));
});

test('ItemList: supports inline Create, inline Update, and direct Delete events', async () => {
    const dom = createDomEnvironment();
    const events = [];

    dom.window.USIM_COMPONENT_HELPERS.sendUiEvent = async (payload) => {
        events.push(payload);
        return { ok: true, result: {} };
    };

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 601, {
        name: 'movies_list',
        creatable: true,
        create_inline: true,
        editable: true,
        edit_inline: true,
        deletable: true,
        items: [
            { id: 1, label: 'Interstellar' },
        ],
        on_create: { action: 'movie_created', parameters: {} },
        on_update: { action: 'movie_updated', parameters: {} },
        on_delete: { action: 'movie_deleted', parameters: {} },
    });

    const el = listComp.render();
    dom.window.document.body.appendChild(el);

    // 1. Inline Create
    const createInput = el.querySelector('.usim-item-list-create-input');
    const createBtn = el.querySelector('.usim-item-list-create-btn');
    createInput.value = 'Dune: Part Two';
    createBtn.click();
    await new Promise((r) => setTimeout(r, 10));

    assert.equal(events.length, 1);
    assert.equal(events[0].action, 'movie_created');
    assert.equal(events[0].parameters.value, 'Dune: Part Two');
    assert.equal(createInput.value, '');

    // 2. Inline Edit
    const editBtn = el.querySelector('.usim-item-list-action-btn.edit');
    editBtn.click();

    const editInput = el.querySelector('.usim-item-list-edit-input');
    assert.ok(editInput, 'Row should enter inline edit mode');
    assert.equal(editInput.value, 'Interstellar');

    editInput.value = 'Interstellar (2014)';
    const saveBtn = el.querySelector('.usim-item-list-action-btn.save');
    saveBtn.click();
    await new Promise((r) => setTimeout(r, 10));

    assert.equal(events.length, 2);
    assert.equal(events[1].action, 'movie_updated');
    assert.equal(events[1].parameters.id, 1);
    assert.equal(events[1].parameters.value, 'Interstellar (2014)');

    // 3. Direct Delete
    const deleteBtn = el.querySelector('.usim-item-list-action-btn.delete');
    deleteBtn.click();
    await new Promise((r) => setTimeout(r, 10));

    assert.equal(events.length, 3);
    assert.equal(events[2].action, 'movie_deleted');
    assert.equal(events[2].parameters.id, 1);
});

test('ItemList: renders row edit and delete buttons with standard SVG icons when USIM_ICONS manifest is available', () => {
    const dom = createDomEnvironment();
    dom.window.USIM_ICONS = {
        edit: '/vendor/idei/usim/icons/edit.svg',
        trash: '/vendor/idei/usim/icons/trash.svg',
    };

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 701, {
        name: 'movies_list',
        editable: true,
        deletable: true,
        items: [
            { id: 1, label: 'Interstellar' },
        ],
    });

    const el = listComp.render();
    const editIcon = el.querySelector('.usim-item-list-action-btn.edit .usim-item-list-action-icon');
    const deleteIcon = el.querySelector('.usim-item-list-action-btn.delete .usim-item-list-action-icon');

    assert.ok(editIcon, 'Edit action icon must exist');
    assert.ok(deleteIcon, 'Delete action icon must exist');
    assert.ok(editIcon.classList.contains('ui-icon-svg'));
    assert.ok(deleteIcon.classList.contains('ui-icon-svg'));
    assert.match(editIcon.style.maskImage, /edit\.svg/);
    assert.match(deleteIcon.style.maskImage, /trash\.svg/);
    assert.equal(editIcon.textContent, '');
    assert.equal(deleteIcon.textContent, '');
});

test('ItemList: applies semantic row style-* classes independently from disabled state', () => {
    const dom = createDomEnvironment();

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 702, {
        name: 'styled_list',
        selection_mode: 'multiple',
        items: [
            { id: 1, label: 'Normal row', style: 'default', disabled: false },
            { id: 2, label: 'Critical disabled row', style: 'danger', disabled: true, badge: 'Locked', badge_style: 'warning' },
            { id: 3, label: 'Muted active row', style: 'muted', disabled: false },
            { id: 4, label: 'Success row', style: 'success', disabled: false },
        ],
    });

    const el = listComp.render();
    const rows = el.querySelectorAll('.usim-item-list-row');

    assert.equal(rows.length, 4);
    assert.equal(rows[0].classList.contains('style-default'), false);
    assert.ok(rows[1].classList.contains('style-danger'));
    assert.ok(rows[1].classList.contains('is-disabled'));
    assert.ok(rows[2].classList.contains('style-muted'));
    assert.equal(rows[2].classList.contains('is-disabled'), false);
    assert.ok(rows[3].classList.contains('style-success'));
});

test('ItemList: renders row icon as SVG with data-usim-icon-name when available in manifest', () => {
    const dom = createDomEnvironment();

    dom.window.USIM_ICONS = {
        sparkles: '/vendor/idei/usim/icons/sparkles.svg',
        loader: '/vendor/idei/usim/icons/loader.svg',
    };

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 703, {
        name: 'icon_list',
        items: [
            { id: 1, label: 'Generative AI task', icon: 'sparkles' },
            { id: 2, label: 'Processing row', icon: 'loader' },
        ],
    });

    const el = listComp.render();
    const rows = el.querySelectorAll('.usim-item-list-row');
    assert.equal(rows.length, 2);

    const sparklesIcon = rows[0].querySelector('.usim-item-list-row-icon');
    assert.ok(sparklesIcon, 'First row must contain row icon');
    assert.ok(sparklesIcon.classList.contains('ui-icon-svg'), 'Should be ui-icon-svg span');
    assert.match(sparklesIcon.style.maskImage, /sparkles\.svg/);
    assert.equal(sparklesIcon.getAttribute('data-usim-icon-name'), 'sparkles');
    assert.equal(sparklesIcon.textContent, '');

    const loaderIcon = rows[1].querySelector('.usim-item-list-row-icon');
    assert.ok(loaderIcon, 'Second row must contain row icon');
    assert.ok(loaderIcon.classList.contains('ui-icon-svg'), 'Should be ui-icon-svg span');
    assert.match(loaderIcon.style.maskImage, /loader\.svg/);
    assert.equal(loaderIcon.getAttribute('data-usim-icon-name'), 'loader');
    assert.equal(loaderIcon.textContent, '');
});

test('ItemList: falls back to named Unicode icon or plain text when manifest is missing', () => {
    const dom = createDomEnvironment();
    // No USIM_ICONS manifest defined
    dom.window.USIM_ICONS = null;

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 704, {
        name: 'fallback_icon_list',
        items: [
            { id: 1, label: 'Loading row', icon: 'loader' },
            { id: 2, label: 'Warning row', icon: 'alert-circle' },
            { id: 3, label: 'Done row', icon: 'check-circle' },
            { id: 4, label: 'Rocket row', icon: '🚀' },
        ],
    });

    const el = listComp.render();
    const rows = el.querySelectorAll('.usim-item-list-row');

    const loaderIcon = rows[0].querySelector('.usim-item-list-row-icon');
    assert.ok(loaderIcon.classList.contains('ui-icon-text'));
    assert.equal(loaderIcon.textContent, '⏳');

    const alertIcon = rows[1].querySelector('.usim-item-list-row-icon');
    assert.ok(alertIcon.classList.contains('ui-icon-text'));
    assert.equal(alertIcon.textContent, '⚠️');

    const checkIcon = rows[2].querySelector('.usim-item-list-row-icon');
    assert.ok(checkIcon.classList.contains('ui-icon-text'));
    assert.equal(checkIcon.textContent, '✅');

    const rocketIcon = rows[3].querySelector('.usim-item-list-row-icon');
    assert.ok(rocketIcon.classList.contains('ui-icon-text'));
    assert.equal(rocketIcon.textContent, '🚀');
});

test('ItemList: applies max_height and min_height only to scrollable body, never clipping outer wrapper', () => {
    const dom = createDomEnvironment();

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 705, {
        name: 'lst_permissions',
        title: 'Role permissions',
        searchable: true,
        max_height: '440px',
        min_height: '120px',
        items: [
            { id: 1, label: 'First item' },
            { id: 2, label: 'Last item' },
        ],
    });

    const el = listComp.render();
    const body = el.querySelector('.usim-item-list-body');

    assert.equal(el.style.maxHeight, '', 'Outer wrapper must not inherit max_height over header/toolbar');
    assert.equal(el.style.minHeight, '', 'Outer wrapper must not inherit min_height');
    assert.equal(body.style.maxHeight, '440px');
    assert.equal(body.style.minHeight, '120px');

    // Incremental update must also keep height bounds exclusively on the scrollable body
    listComp.update({
        max_height: '320px',
        items: [{ id: 1, label: 'Updated item' }],
    });

    assert.equal(el.style.maxHeight, '');
    assert.equal(el.style.minHeight, '');
    assert.equal(body.style.maxHeight, '320px');
});

test('ItemList: selected_first orders selected items before unselected items on initial render and live clicks', () => {
    const dom = createDomEnvironment();

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 706, {
        name: 'lst_selected_first',
        selection_mode: 'multiple',
        selected_first: true,
        selected_items: [4, 2],
        items: [
            { id: 1, label: 'Alpha' },
            { id: 2, label: 'Beta' },
            { id: 3, label: 'Gamma' },
            { id: 4, label: 'Delta' },
            { id: 5, label: 'Epsilon' },
        ],
    });

    const el = listComp.render();
    const getIds = () => Array.from(el.querySelectorAll('.usim-item-list-row')).map((r) => r.getAttribute('data-item-id'));

    // Initial render preserves original relative order within selected [2, 4] and unselected [1, 3, 5]
    assert.deepEqual(getIds(), ['2', '4', '1', '3', '5']);

    // Live click on unselected row '5' moves it to the end of the selected group
    el.querySelector('.usim-item-list-row[data-item-id="5"]').click();
    assert.deepEqual(getIds(), ['2', '4', '5', '1', '3']);

    // Live click on selected row '2' returns it to its relative position among unselected items
    el.querySelector('.usim-item-list-row[data-item-id="2"]').click();
    assert.deepEqual(getIds(), ['4', '5', '1', '2', '3']);

    // Disabling selected_first dynamically restores original order
    listComp.update({ selected_first: false });
    assert.deepEqual(getIds(), ['1', '2', '3', '4', '5']);
});

test('ItemList: selected_first combined with keep_selected_visible keeps pinned and matching selected items first during search', () => {
    const dom = createDomEnvironment();

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 707, {
        name: 'lst_search_selected_first',
        searchable: true,
        selection_mode: 'multiple',
        selected_first: true,
        keep_selected_visible: true,
        selected_items: [1, 4],
        items: [
            { id: 1, label: 'Pinned Only' },
            { id: 2, label: 'Perm Alpha' },
            { id: 3, label: 'Perm Beta' },
            { id: 4, label: 'Perm Gamma' },
        ],
    });

    const el = listComp.render();
    const searchInput = el.querySelector('.usim-item-list-search-input');
    searchInput.value = 'perm';
    searchInput.dispatchEvent(new dom.window.Event('input'));

    const rows = Array.from(el.querySelectorAll('.usim-item-list-row'));
    const ids = rows.map((r) => r.getAttribute('data-item-id'));

    assert.deepEqual(ids, ['1', '4', '2', '3']);
    assert.ok(rows[0].classList.contains('is-pinned-selection'));
    assert.equal(rows[1].classList.contains('is-pinned-selection'), false);
    assert.ok(rows[1].classList.contains('is-selected'));
});

test('ItemList: default behavior without selected_first does not reorder items', () => {
    const dom = createDomEnvironment();

    const listComp = dom.window.USIM_COMPONENTS.create('item_list', 708, {
        name: 'lst_default_order',
        selection_mode: 'multiple',
        selected_items: [3],
        items: [
            { id: 1, label: 'One' },
            { id: 2, label: 'Two' },
            { id: 3, label: 'Three' },
        ],
    });

    const el = listComp.render();
    const getIds = () => Array.from(el.querySelectorAll('.usim-item-list-row')).map((r) => r.getAttribute('data-item-id'));
    assert.deepEqual(getIds(), ['1', '2', '3']);
});
