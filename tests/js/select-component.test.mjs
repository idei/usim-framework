import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';

function createDomEnvironment() {
    const dom = new JSDOM(
        '<!DOCTYPE html><html><head><meta name="csrf-token" content="test-csrf"></head><body><main id="main"></main></body></html>',
        {
            runScripts: 'dangerously',
            url: 'http://localhost/',
        }
    );

    dom.window.fetch = async () => ({
        ok: true,
        status: 200,
        headers: { get: () => 'application/json' },
        json: async () => ({}),
    });

    const scriptFiles = [
        'packages/idei/usim/resources/assets/js/component-registry.js',
        'packages/idei/usim/resources/assets/js/ui-renderer.js',
        'packages/idei/usim/resources/assets/js/components/shared/ui-event.js',
        'packages/idei/usim/resources/assets/js/components/shared/content-render.js',
        'packages/idei/usim/resources/assets/js/components/container/index.js',
        'packages/idei/usim/resources/assets/js/components/select/index.js',
    ];

    for (const file of scriptFiles) {
        const code = fs.readFileSync(path.resolve(file), 'utf8');
        const scriptEl = dom.window.document.createElement('script');
        scriptEl.textContent = code;
        dom.window.document.head.appendChild(scriptEl);
    }

    return dom;
}

const STATUS_OPTIONS = [
    { value: 'draft', label: 'Borrador' },
    { value: 'review', label: 'En revisión' },
    { value: 'published', label: 'Publicado' },
    { value: 'archived', label: 'Archivado' },
];

test('UsimSelectComponent keeps explicit value when incremental diff sends options and value together', () => {
    const dom = createDomEnvironment();
    const { document, UIRenderer } = dom.window;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        10: {
            type: 'container',
            parent: 'main',
            name: 'cnt_detail_form',
            _order: 1,
        },
        11: {
            type: 'select',
            parent: 10,
            name: 'sel_status',
            label: 'Status',
            placeholder: 'Seleccionar Status...',
            options: STATUS_OPTIONS,
            _order: 1,
        },
    });

    const select = document.querySelector('[data-component-id="11"] select');
    assert.ok(select, 'Select element must render');
    assert.equal(select.value, '', 'Initial value with placeholder should be empty');

    // Exact Master-Detail item_selected incremental diff
    renderer.handleUIUpdate({
        11: {
            value: 'published',
            error_message: null,
            options: STATUS_OPTIONS,
            type: 'select',
        },
    });

    assert.equal(select.value, 'published', 'Select must keep value="published" and not reset to first option ("draft")');
    assert.equal(select.selectedOptions[0]?.textContent, 'Publicado');
});

test('UsimSelectComponent preserves manual DOM selection when incremental diff refreshes options without value', () => {
    const dom = createDomEnvironment();
    const { document, Event, UIRenderer } = dom.window;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        20: {
            type: 'select',
            parent: 'main',
            name: 'sel_status',
            label: 'Status',
            placeholder: 'Seleccionar Status...',
            options: STATUS_OPTIONS,
            value: 'draft',
            _order: 1,
        },
    });

    const select = document.querySelector('[data-component-id="20"] select');
    assert.ok(select);
    assert.equal(select.value, 'draft');

    // Case 1: User changes value firing native change event (no on_change configured)
    select.value = 'review';
    select.dispatchEvent(new Event('change', { bubbles: true }));

    renderer.handleUIUpdate({
        20: {
            options: STATUS_OPTIONS,
            type: 'select',
        },
    });

    assert.equal(select.value, 'review', 'Select must preserve user-selected value after options-only refresh');

    // Case 2: DOM selection mutated without firing change event, followed by options refresh with new item
    select.value = 'archived';

    renderer.handleUIUpdate({
        20: {
            options: [...STATUS_OPTIONS, { value: 'scheduled', label: 'Programado' }],
            type: 'select',
        },
    });

    assert.equal(select.value, 'archived', 'Select must preserve current DOM selection when options update without value');
    assert.equal(select.options.length, 6, 'Placeholder + 5 options must be rendered');
});

test('UsimSelectComponent resets back to disabled placeholder when create mode sends empty or null value', () => {
    const dom = createDomEnvironment();
    const { document, UIRenderer } = dom.window;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        30: {
            type: 'select',
            parent: 'main',
            name: 'sel_status',
            placeholder: 'Seleccionar Status...',
            options: STATUS_OPTIONS,
            value: 'published',
            _order: 1,
        },
    });

    const select = document.querySelector('[data-component-id="30"] select');
    assert.ok(select);
    assert.equal(select.value, 'published');

    // onStartCreate sends value: ''
    renderer.handleUIUpdate({
        30: {
            value: '',
            type: 'select',
        },
    });

    assert.equal(select.value, '', 'Empty value diff must re-select disabled placeholder');
    const placeholder = select.querySelector('option[disabled][value=""]');
    assert.ok(placeholder?.selected, 'Disabled placeholder option must be marked selected');

    // Select another value, then reset with value: null
    renderer.handleUIUpdate({
        30: {
            value: 'review',
            type: 'select',
        },
    });
    assert.equal(select.value, 'review');

    renderer.handleUIUpdate({
        30: {
            value: null,
            type: 'select',
        },
    });
    assert.equal(select.value, '', 'Null value diff must re-select disabled placeholder');
    assert.ok(placeholder?.selected, 'Disabled placeholder option must be marked selected after null value');
});

test('UsimSelectComponent updates placeholder without options and preserves active selection', () => {
    const dom = createDomEnvironment();
    const { document, UIRenderer } = dom.window;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        40: {
            type: 'select',
            parent: 'main',
            name: 'sel_status',
            placeholder: 'Old placeholder...',
            options: STATUS_OPTIONS,
            value: 'published',
            _order: 1,
        },
    });

    const select = document.querySelector('[data-component-id="40"] select');
    assert.ok(select);
    assert.equal(select.value, 'published');

    renderer.handleUIUpdate({
        40: {
            placeholder: 'Choose a status...',
            type: 'select',
        },
    });

    const placeholder = select.querySelector('option[disabled][value=""]');
    assert.equal(placeholder?.textContent, 'Choose a status...');
    assert.equal(select.value, 'published', 'Updating placeholder text must not reset active value');

    // Removing placeholder text removes the placeholder option without altering selection
    renderer.handleUIUpdate({
        40: {
            placeholder: '',
            type: 'select',
        },
    });
    assert.equal(select.querySelector('option[disabled][value=""]'), null);
    assert.equal(select.value, 'published');

    // Adding placeholder back while a value is selected must not clobber the active selection
    renderer.handleUIUpdate({
        40: {
            placeholder: 'Re-added placeholder...',
            type: 'select',
        },
    });
    const readded = select.querySelector('option[disabled][value=""]');
    assert.equal(readded?.textContent, 'Re-added placeholder...');
    assert.equal(select.value, 'published', 'Adding placeholder while value is selected must preserve selection');
});

test('UsimSelectComponent handles multiple selection mode across options and value diffs', () => {
    const dom = createDomEnvironment();
    const { document, UIRenderer } = dom.window;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        50: {
            type: 'select',
            parent: 'main',
            name: 'sel_tags',
            multiple: true,
            options: STATUS_OPTIONS,
            value: ['review', 'archived'],
            _order: 1,
        },
    });

    const select = document.querySelector('[data-component-id="50"] select');
    assert.ok(select);
    assert.equal(select.multiple, true);
    assert.deepEqual(
        Array.from(select.selectedOptions).map((opt) => opt.value),
        ['review', 'archived']
    );

    // Options refresh without value preserves multi-selection
    renderer.handleUIUpdate({
        50: {
            options: [...STATUS_OPTIONS, { value: 'scheduled', label: 'Programado' }],
            type: 'select',
        },
    });
    assert.deepEqual(
        Array.from(select.selectedOptions).map((opt) => opt.value),
        ['review', 'archived']
    );

    // Clearing multiple selection with null/empty array deselects all options
    renderer.handleUIUpdate({
        50: {
            value: null,
            type: 'select',
        },
    });
    assert.deepEqual(
        Array.from(select.selectedOptions).map((opt) => opt.value),
        []
    );
});

test('UIRenderer legacy select fallback preserves value and placeholder when component has no update()', () => {
    const dom = createDomEnvironment();
    const { document, UIRenderer } = dom.window;

    const renderer = new UIRenderer();

    // Manually mount a raw <select> element without registering a modular component with update()
    const wrapper = document.createElement('div');
    wrapper.setAttribute('data-component-id', '999');
    const select = document.createElement('select');
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = 'Select...';
    placeholder.disabled = true;
    placeholder.selected = true;
    select.appendChild(placeholder);
    wrapper.appendChild(select);
    document.getElementById('main').appendChild(wrapper);

    // Update options + value via legacy fallback
    renderer.updateComponent(wrapper, {
        options: STATUS_OPTIONS,
        value: 'published',
    });
    assert.equal(select.value, 'published', 'Legacy fallback must apply changes.value after rebuilding options');

    // Update options without value preserves current DOM value
    renderer.updateComponent(wrapper, {
        options: [...STATUS_OPTIONS, { value: 'scheduled', label: 'Programado' }],
    });
    assert.equal(select.value, 'published', 'Legacy fallback must preserve previous DOM selection when value is omitted');

    // Placeholder update does not override existing selection
    renderer.updateComponent(wrapper, {
        placeholder: 'Pick one...',
    });
    assert.equal(select.querySelector('option[disabled][value=""]')?.textContent, 'Pick one...');
    assert.equal(select.value, 'published');
});
