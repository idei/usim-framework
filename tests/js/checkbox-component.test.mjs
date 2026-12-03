import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';

function createDomEnvironment() {
    const dom = new JSDOM('<!DOCTYPE html><html><head><meta name="csrf-token" content="test-csrf"></head><body><main id="main"></main></body></html>', {
        runScripts: 'dangerously',
        url: 'http://localhost/',
    });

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
        'packages/idei/usim/resources/assets/js/components/checkbox/index.js',
    ];

    for (const file of scriptFiles) {
        const code = fs.readFileSync(path.resolve(file), 'utf8');
        const scriptEl = dom.window.document.createElement('script');
        scriptEl.textContent = code;
        dom.window.document.head.appendChild(scriptEl);
    }

    return dom;
}

test('UsimCheckboxComponent preserves checkbox group items when label, selected_values, options, or error_message change via incremental diff', () => {
    const dom = createDomEnvironment();
    const { document, UIRenderer } = dom.window;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        10: {
            type: 'container',
            parent: 'main',
            name: 'cnt_roles_box',
            _order: 1,
        },
        11: {
            type: 'checkbox',
            parent: 10,
            name: 'chk_roles',
            label: 'Assigned roles',
            required: true,
            layout: 'vertical',
            options: [
                { value: 'admin', label: 'Administrator' },
                { value: 'member', label: 'Member' },
                { value: 'guest', label: 'Guest' },
            ],
            selected_values: ['member'],
            _order: 1,
        },
    });

    const wrapper = document.querySelector('[data-component-id="11"]');
    assert.ok(wrapper, 'Checkbox group wrapper must render');
    assert.equal(wrapper.querySelector('.ui-checkbox-group-title')?.textContent, 'Assigned roles');
    assert.equal(wrapper.querySelectorAll('input[type="checkbox"]').length, 3);

    // Incremental diff changing label + selected_values must NOT wipe checkboxes
    renderer.handleUIUpdate({
        11: {
            label: 'Roles in Institute of Informatics',
            selected_values: ['admin', 'guest'],
        },
    });

    assert.equal(
        wrapper.querySelector('.ui-checkbox-group-title')?.textContent,
        'Roles in Institute of Informatics'
    );
    const checkboxes = Array.from(wrapper.querySelectorAll('input[type="checkbox"]'));
    assert.equal(checkboxes.length, 3, 'All checkbox inputs must remain in DOM after label diff');
    assert.deepEqual(
        checkboxes.map((cb) => [cb.value, cb.checked]),
        [
            ['admin', true],
            ['member', false],
            ['guest', true],
        ]
    );

    // Incremental diff setting and clearing error_message
    renderer.handleUIUpdate({
        11: { error_message: 'At least one role is required.' },
    });
    assert.equal(wrapper.querySelector('.ui-checkbox-error')?.textContent, 'At least one role is required.');

    renderer.handleUIUpdate({
        11: { error_message: null },
    });
    assert.equal(wrapper.querySelector('.ui-checkbox-error'), null);

    // Incremental diff updating options rebuilds items while preserving label
    renderer.handleUIUpdate({
        11: {
            options: [
                { value: 'root', label: 'Root' },
                { value: 'editor', label: 'Editor' },
            ],
            selected_values: ['editor'],
        },
    });
    const updatedCheckboxes = Array.from(wrapper.querySelectorAll('input[type="checkbox"]'));
    assert.equal(
        wrapper.querySelector('.ui-checkbox-group-title')?.textContent,
        'Roles in Institute of Informatics'
    );
    assert.deepEqual(
        updatedCheckboxes.map((cb) => [cb.value, cb.checked]),
        [
            ['root', false],
            ['editor', true],
        ]
    );
});

test('UsimCheckboxComponent preserves single checkbox input when label or checked changes via incremental diff', () => {
    const dom = createDomEnvironment();
    const { document, UIRenderer } = dom.window;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        20: {
            type: 'checkbox',
            parent: 'main',
            name: 'chk_send_reset_email',
            label: 'Send password reset email',
            checked: false,
            _order: 1,
        },
    });

    const wrapper = document.querySelector('[data-component-id="20"]');
    assert.ok(wrapper);

    renderer.handleUIUpdate({
        20: {
            label: 'Send password reset link',
            checked: true,
        },
    });

    const checkbox = wrapper.querySelector('input[type="checkbox"]');
    const label = wrapper.querySelector('.ui-checkbox-label');
    assert.ok(checkbox, 'Single checkbox input must remain in DOM after label diff');
    assert.equal(checkbox.checked, true);
    assert.equal(label?.textContent, 'Send password reset link');
});
