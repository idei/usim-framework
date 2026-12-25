import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';

function loadGraphHelpers() {
    const dom = new JSDOM('<!DOCTYPE html><html><head></head><body></body></html>', {
        runScripts: 'dangerously',
        url: 'http://localhost/',
    });
    const code = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/design-map.js'),
        'utf8'
    );
    const script = dom.window.document.createElement('script');
    script.textContent = code;
    dom.window.document.head.appendChild(script);
    return dom.window.UsimDesignMapGraph;
}

test('UsimDesignMapGraph computes Bezier edge paths forward and backward', () => {
    const G = loadGraphHelpers();

    const forward = G.computeEdgePath({ x: 100, y: 100 }, { x: 500, y: 200 });
    assert.ok(forward.d.startsWith('M 330 138 C'));
    assert.equal(forward.mx, 415);
    assert.equal(forward.my, 188);

    const backward = G.computeEdgePath({ x: 600, y: 100 }, { x: 100, y: 100 });
    assert.ok(backward.d.startsWith('M 600 138 C'));
});

test('UsimDesignMapGraph filters by layer and search term and prunes dangling edges', () => {
    const G = loadGraphHelpers();
    const nodes = [
        { id: 'n1', type: 'screen', label: 'Login', subtitle: '/auth/login', relative_file: 'app/UI/Screens/Auth/Login.php', meta: {} },
        { id: 'n2', type: 'service', label: 'LoginService', subtitle: 'app/Services/Auth', relative_file: 'app/Services/Auth/LoginService.php', meta: {} },
        { id: 'n3', type: 'datastore', label: 'Database', subtitle: 'sqlite', relative_file: 'config/database.php', meta: { tables: ['users'] } },
    ];
    const edges = [
        { id: 'e1', from: 'n1', to: 'n2' },
        { id: 'e2', from: 'n2', to: 'n3' },
    ];

    const byLayer = G.filterGraph(nodes, edges, new Set(['screen', 'service']), '');
    assert.equal(byLayer.nodes.length, 2);
    assert.equal(byLayer.edges.length, 1);

    const byTable = G.filterGraph(nodes, edges, new Set(['screen', 'service', 'datastore']), 'users');
    assert.equal(byTable.nodes.length, 1);
    assert.equal(byTable.nodes[0].id, 'n3');
});

test('UsimDesignMapGraph applyAutoLayout places nodes in layer columns', () => {
    const G = loadGraphHelpers();
    const laidOut = G.applyAutoLayout([
        { id: 's1', type: 'screen', x: 999, y: 999 },
        { id: 's2', type: 'screen', x: 999, y: 999 },
        { id: 'db', type: 'datastore', x: 0, y: 0 },
    ]);

    assert.equal(laidOut[0].x, 60);
    assert.equal(laidOut[1].x, 60);
    assert.ok(laidOut[1].y > laidOut[0].y);
    assert.equal(laidOut[2].x, 1760);
});

test('UsimDesignMapGraph filterGraph enforces vendor modes and Testing filter', () => {
    const G = loadGraphHelpers();
    const layers = new Set(['screen', 'service', 'repository', 'datastore']);
    const nodes = [
        { id: 'app:s1', type: 'screen', origin: 'app', folder: 'Auth', is_testing: false, label: 'Login', meta: {} },
        { id: 'app:test', type: 'screen', origin: 'app', folder: 'Testing', is_testing: true, label: 'Sandbox', meta: {} },
        { id: 'vendor:ref', type: 'service', origin: 'vendor', folder: 'Auth', is_testing: false, label: 'BaseAuth', meta: {} },
        { id: 'vendor:unused', type: 'repository', origin: 'vendor', folder: 'Eloquent', is_testing: false, label: 'UnusedRepo', meta: {} },
        { id: 'db', type: 'datastore', origin: 'app', folder: '', is_testing: false, label: 'DB', meta: {} },
    ];
    const edges = [
        { id: 'e1', from: 'app:s1', to: 'vendor:ref', kind: 'calls' },
        // Datastore link must NOT pull unused vendor repos in 'referenced' mode
        { id: 'e2', from: 'vendor:unused', to: 'db', kind: 'driver' },
    ];

    const hidden = G.filterGraph(nodes, edges, layers, '', { vendorMode: 'hidden', showTesting: false });
    assert.deepEqual(hidden.nodes.map((n) => n.id), ['app:s1', 'db']);

    const referenced = G.filterGraph(nodes, edges, layers, '', { vendorMode: 'referenced', showTesting: false });
    assert.deepEqual(referenced.nodes.map((n) => n.id), ['app:s1', 'vendor:ref', 'db']);
    assert.equal(referenced.edges.length, 1);

    const all = G.filterGraph(nodes, edges, layers, '', { vendorMode: 'all', showTesting: true });
    assert.equal(all.nodes.length, 5);
});

test('UsimDesignMapGraph buildDisplayGraph auto-collapses folders > 1 node and bundles edges', () => {
    const G = loadGraphHelpers();
    const nodes = [
        { id: 's1', type: 'screen', origin: 'app', folder: 'Auth', group_id: 'g:auth', x: 60, y: 80 },
        { id: 's2', type: 'screen', origin: 'app', folder: 'Auth', group_id: 'g:auth', x: 60, y: 200 },
        { id: 'v1', type: 'service', origin: 'app', folder: 'Billing', group_id: 'g:billing', x: 500, y: 80 },
    ];
    const edges = [
        { id: 'internal', from: 's1', to: 's2', kind: 'navigates', label: 'navigates' },
        { id: 'ext1', from: 's1', to: 'v1', kind: 'calls', label: 'calls' },
        { id: 'ext2', from: 's2', to: 'v1', kind: 'calls', label: 'calls' },
    ];

    const res = G.buildDisplayGraph(nodes, edges, { groupByFolder: true, groupState: {}, autoCollapseMin: 2 });
    const authPkg = res.displayNodes.find((n) => n.id === 'g:auth');
    const billingNode = res.displayNodes.find((n) => n.id === 'v1');
    const billingFrame = res.groups.find((g) => g.id === 'g:billing');

    assert.ok(authPkg && authPkg.isGroup && authPkg.collapsed);
    assert.ok(billingNode && !billingNode.isGroup);
    assert.ok(billingFrame && !billingFrame.collapsed);
    // Internal self-edge suppressed; 2 external edges bundled into 1
    assert.equal(res.displayEdges.length, 1);
    assert.equal(res.displayEdges[0].bundled, true);
    assert.equal(res.displayEdges[0].count, 2);
    assert.equal(res.displayEdges[0].label, 'calls (2)');
});

test('UsimDesignMapGraph computeFocusSet highlights 1-hop node and package neighbors', () => {
    const G = loadGraphHelpers();
    const displayNodes = [{ id: 'a' }, { id: 'b' }, { id: 'c' }];
    const displayEdges = [{ id: 'e1', from: 'a', to: 'b' }, { id: 'e2', from: 'b', to: 'c' }];
    const groups = [{ id: 'g1', collapsed: false, memberIds: ['a'] }];

    const fNode = G.computeFocusSet('a', null, displayNodes, displayEdges, groups);
    assert.equal(fNode.active, true);
    assert.ok(fNode.nodeIds.has('a') && fNode.nodeIds.has('b') && !fNode.nodeIds.has('c'));
    assert.ok(fNode.groupIds.has('g1'));
    assert.ok(fNode.edgeIds.has('e1') && !fNode.edgeIds.has('e2'));

    const fGroup = G.computeFocusSet(null, 'g1', displayNodes, displayEdges, groups);
    assert.equal(fGroup.active, true);
    assert.ok(fGroup.groupIds.has('g1') && fGroup.nodeIds.has('b'));
});
