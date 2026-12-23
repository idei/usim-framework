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
