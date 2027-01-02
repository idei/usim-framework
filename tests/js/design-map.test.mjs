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

test('UsimDesignMapGraph computeFocusSet with transitive traces full upstream and downstream chains', () => {
    const G = loadGraphHelpers();
    const displayNodes = [{ id: 'scr' }, { id: 'req' }, { id: 'svc' }, { id: 'repo' }, { id: 'db' }, { id: 'unrelated' }];
    const displayEdges = [
        { id: 'e1', from: 'scr', to: 'req' },
        { id: 'e2', from: 'req', to: 'svc' },
        { id: 'e3', from: 'svc', to: 'repo' },
        { id: 'e4', from: 'repo', to: 'db' },
    ];

    const focus = G.computeFocusSet('svc', null, displayNodes, displayEdges, [], { transitive: true });
    assert.equal(focus.active, true);
    assert.ok(focus.upstreamNodeIds.has('req') && focus.upstreamNodeIds.has('scr'));
    assert.ok(focus.downstreamNodeIds.has('repo') && focus.downstreamNodeIds.has('db'));
    assert.ok(!focus.nodeIds.has('unrelated'));
    assert.ok(focus.upstreamEdgeIds.has('e1') && focus.upstreamEdgeIds.has('e2'));
    assert.ok(focus.downstreamEdgeIds.has('e3') && focus.downstreamEdgeIds.has('e4'));
});

test('UsimDesignMapGraph computeOrthogonalEdgePath handles forward, same-column, and backward edges', () => {
    const G = loadGraphHelpers();

    const forward = G.computeOrthogonalEdgePath({ x: 180, y: 100, width: 230, height: 82 }, { x: 600, y: 240, width: 230, height: 82 });
    assert.ok(forward.d.startsWith('M 410 141 L'));
    assert.ok(forward.d.includes('Q '));

    const sameCol = G.computeOrthogonalEdgePath({ x: 180, y: 100, width: 230, height: 82 }, { x: 180, y: 260, width: 230, height: 82 });
    assert.ok(sameCol.d.startsWith('M 410 141 L'));
    assert.ok(sameCol.mx > 410);

    const backward = G.computeOrthogonalEdgePath({ x: 1000, y: 100, width: 230, height: 82 }, { x: 180, y: 100, width: 230, height: 82 });
    assert.ok(backward.d.startsWith('M 1000 141 L'));
});

test('UsimDesignMapGraph computeLayeredMatrixLayout aligns 5 strict layers by swimlane, extracts contracts, and detects layer skips', () => {
    const G = loadGraphHelpers();
    const nodes = [
        { id: 'scr:reg', type: 'screen', origin: 'vendor', folder: 'Auth', group_id: 'g:v:scr:Auth', label: 'Register', meta: {} },
        { id: 'req:reg', type: 'request', origin: 'vendor', folder: 'Auth', group_id: 'g:v:req:Auth', label: 'RegisterRequest', meta: {} },
        { id: 'svc:reg', type: 'service', origin: 'vendor', folder: 'Auth', group_id: 'g:v:svc:Auth', label: 'RegisterService', meta: {} },
        { id: 'dto:reg', type: 'dto', origin: 'app', folder: 'Auth', group_id: 'g:a:dto:Auth', label: 'RegisterData', meta: {} },
        { id: 'dto:vendor', type: 'dto', origin: 'vendor', folder: 'DTOs', group_id: 'g:v:dto:DTOs', label: 'CardPageResult', meta: {} },
        { id: 'prov:app', type: 'provider', origin: 'app', folder: '', label: 'AppServiceProvider', meta: {} },
        { id: 'repo:user', type: 'repository', origin: 'vendor', folder: 'Eloquent', group_id: 'g:v:repo:Eloquent', label: 'EloquentUserRepository', meta: {} },
        { id: 'db:def', type: 'datastore', origin: 'app', folder: '', label: 'Database', meta: {} },
        { id: 'scr:login', type: 'screen', origin: 'vendor', folder: 'Auth', group_id: 'g:v:scr:Auth', label: 'Login', meta: {} },
    ];
    const edges = [
        { id: 'e:req', from: 'scr:reg', to: 'req:reg', kind: 'uses_request', label: 'validates' },
        { id: 'e:call', from: 'scr:reg', to: 'svc:reg', kind: 'calls', label: 'calls' },
        { id: 'e:dto1', from: 'scr:reg', to: 'dto:reg', kind: 'uses_dto', label: 'dto' },
        { id: 'e:dto2', from: 'svc:reg', to: 'dto:reg', kind: 'uses_dto', label: 'dto' },
        { id: 'e:vdto', from: 'svc:reg', to: 'dto:vendor', kind: 'uses_dto', label: 'dto' },
        { id: 'e:prov', from: 'prov:app', to: 'repo:user', kind: 'binds', label: 'binds' },
        { id: 'e:pers', from: 'svc:reg', to: 'repo:user', kind: 'persists', label: 'persists' },
        { id: 'e:db', from: 'repo:user', to: 'db:def', kind: 'queries', label: 'queries' },
        // Navigation edge must be excluded in Layered view
        { id: 'e:nav', from: 'scr:login', to: 'scr:reg', kind: 'navigates', label: 'navigates' },
        // Direct Screen -> Repository must be flagged as layer skip
        { id: 'e:skip', from: 'scr:login', to: 'repo:user', kind: 'persists', label: 'persists' },
    ];

    const res = G.computeLayeredMatrixLayout(nodes, edges, {
        groupByFolder: true,
        groupState: {},
        collapsedLanes: {},
        allNodes: nodes,
        allEdges: edges,
    });

    // DTO and Provider excluded from main execution matrix
    assert.ok(!res.displayNodes.some((n) => n.type === 'dto' || n.type === 'provider'));
    // Contracts attached to Register and RegisterService (excluding vendor DTOs)
    assert.equal(res.contracts.nodeContracts.get('scr:reg').dtos[0].label, 'RegisterData');
    assert.ok(!res.contracts.nodeContracts.get('svc:reg').dtos.some((d) => d.id === 'dto:vendor'));
    assert.equal(res.contracts.nodeContracts.get('repo:user').providers[0].label, 'AppServiceProvider');
    // Navigates edge excluded
    assert.ok(!res.displayEdges.some((e) => e.id === 'e:nav'));
    // Layer skip detected
    assert.ok(res.layerSkipEdgeIds.has('e:skip'));
    // Shared DTO attached to scr:reg -> svc:reg edge
    const callEdge = res.displayEdges.find((e) => e.id === 'e:call');
    assert.ok(callEdge && callEdge.sharedDtos.includes('RegisterData'));
    // Auth swimlane aligns Register, RegisterRequest, RegisterService in strictly increasing X columns
    const scrNode = res.displayNodes.find((n) => n.id === 'scr:reg');
    const reqNode = res.displayNodes.find((n) => n.id === 'req:reg');
    const svcNode = res.displayNodes.find((n) => n.id === 'svc:reg');
    assert.ok(scrNode.x < reqNode.x && reqNode.x < svcNode.x);
    // Zero overlapping display nodes
    for (let i = 0; i < res.displayNodes.length; i++) {
        for (let j = i + 1; j < res.displayNodes.length; j++) {
            const a = res.displayNodes[i];
            const b = res.displayNodes[j];
            const overlapX = a.x < b.x + b.width && a.x + a.width > b.x;
            const overlapY = a.y < b.y + b.height && a.y + a.height > b.y;
            assert.ok(!(overlapX && overlapY), `Nodes ${a.id} and ${b.id} overlap`);
        }
    }
});

test('UsimDesignMapGraph computeUserFlowLayout keeps only screens and navigates/modal edges', () => {
    const G = loadGraphHelpers();
    const nodes = [
        { id: 's:home', type: 'screen', label: 'Home', meta: {} },
        { id: 's:login', type: 'screen', label: 'Login', meta: {} },
        { id: 's:solo', type: 'screen', label: 'Standalone', meta: {} },
        { id: 'svc:auth', type: 'service', label: 'LoginService', meta: {} },
    ];
    const edges = [
        { id: 'e:modal', from: 's:home', to: 's:login', kind: 'modal', label: 'modal' },
        { id: 'e:call', from: 's:login', to: 'svc:auth', kind: 'calls', label: 'calls' },
    ];

    const res = G.computeUserFlowLayout(nodes, edges);
    assert.equal(res.displayNodes.length, 3);
    assert.ok(!res.displayNodes.some((n) => n.id === 'svc:auth'));
    assert.equal(res.displayEdges.length, 1);
    assert.equal(res.displayEdges[0].id, 'e:modal');
    assert.equal(res.lanes.length, 1);
    assert.equal(res.lanes[0].label, 'Standalone Screens');
    const home = res.displayNodes.find((n) => n.id === 's:home');
    const login = res.displayNodes.find((n) => n.id === 's:login');
    assert.ok(home.x < login.x);
});

test('UsimDesignMapGraph computeVerticalSliceLayout isolates pipeline plus DTO/Provider bottom rail', () => {
    const G = loadGraphHelpers();
    const nodes = [
        { id: 'scr:reg', type: 'screen', origin: 'vendor', folder: 'Auth', label: 'Register', meta: {} },
        { id: 'svc:reg', type: 'service', origin: 'vendor', folder: 'Auth', label: 'RegisterService', meta: {} },
        { id: 'dto:reg', type: 'dto', origin: 'app', folder: 'Auth', label: 'RegisterData', meta: {} },
        { id: 'dto:vendor', type: 'dto', origin: 'vendor', folder: 'DTOs', label: 'CardPageResult', meta: {} },
        { id: 'prov:app', type: 'provider', origin: 'app', folder: '', label: 'AppServiceProvider', meta: {} },
        { id: 'prov:vendor', type: 'provider', origin: 'vendor', folder: '', label: 'UsimServiceProvider', meta: {} },
        { id: 'repo:user', type: 'repository', origin: 'vendor', folder: 'Eloquent', label: 'EloquentUserRepository', meta: {} },
        { id: 'db:def', type: 'datastore', origin: 'app', folder: '', label: 'Database', meta: {} },
        { id: 'scr:other', type: 'screen', origin: 'app', folder: 'Demo', label: 'Unrelated', meta: {} },
    ];
    const edges = [
        { id: 'e1', from: 'scr:reg', to: 'svc:reg', kind: 'calls', label: 'calls' },
        { id: 'e2', from: 'svc:reg', to: 'repo:user', kind: 'persists', label: 'persists' },
        { id: 'e3', from: 'repo:user', to: 'db:def', kind: 'queries', label: 'queries' },
        { id: 'e4', from: 'svc:reg', to: 'dto:reg', kind: 'uses_dto', label: 'dto' },
        { id: 'e5', from: 'prov:app', to: 'repo:user', kind: 'binds', label: 'binds' },
        { id: 'e6', from: 'svc:reg', to: 'dto:vendor', kind: 'uses_dto', label: 'dto' },
        { id: 'e7', from: 'prov:vendor', to: 'svc:reg', kind: 'binds', label: 'binds' },
    ];

    const res = G.computeVerticalSliceLayout(nodes, edges, { kind: 'node', id: 'scr:reg' });
    const ids = new Set(res.displayNodes.map((n) => n.id));
    assert.ok(ids.has('scr:reg') && ids.has('svc:reg') && ids.has('repo:user') && ids.has('db:def'));
    assert.ok(ids.has('dto:reg') && ids.has('prov:app'));
    assert.ok(!ids.has('dto:vendor'), 'Vendor DTOs must never appear in Slice rail');
    assert.ok(!ids.has('scr:other'));
    assert.ok(res.contractsRail !== null);
    assert.equal(res.sliceStats.dtos, 1);
    assert.equal(res.sliceStats.providers, 2);

    // With vendorMode: 'hidden', vendor providers are also excluded from Slice rail and contracts
    const hiddenRes = G.computeVerticalSliceLayout(nodes, edges, { kind: 'node', id: 'scr:reg' }, { vendorMode: 'hidden' });
    const hiddenIds = new Set(hiddenRes.displayNodes.map((n) => n.id));
    assert.ok(!hiddenIds.has('prov:vendor'));
    assert.ok(!hiddenIds.has('dto:vendor'));
});

test('DesignMap panning keeps selected node highlighted and plain background click clears it', async () => {
    const html = `<!DOCTYPE html><html><head></head><body>
        <input id="dm-search"><span id="dm-dirty-badge" hidden></span>
        <div id="dm-perspective-mode"><button data-perspective="layered"></button><button data-perspective="free"></button></div>
        <div id="dm-filters"></div>
        <div id="dm-vendor-mode"></div>
        <button id="dm-toggle-folders"></button><button id="dm-collapse-all"></button><button id="dm-expand-all"></button>
        <button id="dm-toggle-testing"></button><button id="dm-toggle-spotlight"></button>
        <button id="dm-zoom-out"></button><button id="dm-zoom-in"></button><span id="dm-zoom-label"></span>
        <button id="dm-fit-btn"></button><button id="dm-autolayout-btn"></button><button id="dm-theme-toggle"></button>
        <button id="dm-refresh-btn"></button><button id="dm-save-btn"></button>
        <button id="dm-tool-select"></button><button id="dm-tool-connect"></button>
        <div id="dm-summary"></div>
        <main id="dm-stage"><div id="dm-slice-banner" hidden></div><div id="dm-world">
            <div id="dm-backdrop-layer"></div><div id="dm-groups-layer"></div>
            <svg id="dm-edges-svg"><defs></defs></svg>
            <div id="dm-nodes-layer"></div>
        </div><div id="dm-arch-bar"></div><div id="dm-hint-bar" hidden></div></main>
        <span id="dm-inspector-badge"></span><div id="dm-inspector-body"></div>
        <div id="dm-designer-modal" hidden></div><button id="dm-designer-back"></button>
        <span id="dm-designer-title"></span><a id="dm-designer-live-link"></a><iframe id="dm-designer-frame"></iframe>
        <div id="dm-scaffold-modal" hidden></div><h3 id="dm-scaffold-title"></h3>
        <button id="dm-scaffold-close"></button><button id="dm-scaffold-cancel"></button>
        <button id="dm-scaffold-submit"></button><div id="dm-scaffold-fields"></div>
        <div id="dm-toast" hidden></div>
    </body></html>`;

    const dom = new JSDOM(html, { runScripts: 'dangerously', url: 'http://localhost/design' });
    const win = dom.window;
    const doc = win.document;

    win.USIM_DESIGN_MAP_BOOT = { apiBase: '/api/map', studioUrl: '/studio', csrfToken: 't', extendTargets: [] };
    win.fetch = async () => ({
        ok: true,
        json: async () => ({
            nodes: [
                { id: 'scr:a', type: 'screen', origin: 'app', folder: 'Auth', label: 'Login', subtitle: 's', meta: {} },
                { id: 'svc:a', type: 'service', origin: 'app', folder: 'Auth', label: 'LoginService', subtitle: 's', meta: {} },
            ],
            edges: [
                { id: 'e:1', from: 'scr:a', to: 'svc:a', kind: 'calls', label: 'calls', default_label: 'calls' },
            ],
            summary: { screen: 1, service: 1, edges: 1 },
            has_saved_map: true,
            viewport: { x: 0, y: 0, zoom: 1 },
            view: { vendor_mode: 'referenced', group_by_folder: true, show_testing: false, spotlight: true },
            groups: {},
        }),
    });

    const stage = doc.getElementById('dm-stage');
    stage.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1200, height: 800 });
    stage.setPointerCapture = () => {};
    stage.releasePointerCapture = () => {};

    const code = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-map.js'), 'utf8');
    const script = doc.createElement('script');
    script.textContent = code;
    doc.head.appendChild(script);

    await new Promise((resolve) => setTimeout(resolve, 20));

    // Select Login node
    const nodeCard = doc.querySelector('[data-node-id="scr:a"]');
    assert.ok(nodeCard, 'Login node card should be rendered');
    nodeCard.dispatchEvent(new win.MouseEvent('click', { bubbles: true, button: 0 }));
    assert.ok(doc.querySelector('[data-node-id="scr:a"]').classList.contains('is-selected'));

    // Pan on empty background (> 4px): MUST preserve selection and translate viewport
    const beforeTransform = doc.getElementById('dm-world').style.transform;
    const makePointer = (type, clientX, clientY) => {
        const ev = new win.MouseEvent(type, { bubbles: true, cancelable: true, button: 0, clientX, clientY });
        Object.defineProperty(ev, 'pointerId', { value: 1 });
        return ev;
    };
    stage.dispatchEvent(makePointer('pointerdown', 100, 100));
    stage.dispatchEvent(makePointer('pointermove', 220, 160));
    stage.dispatchEvent(makePointer('pointerup', 220, 160));

    assert.ok(doc.querySelector('[data-node-id="scr:a"]').classList.contains('is-selected'), 'Panning background must NOT deselect the node');
    assert.notEqual(doc.getElementById('dm-world').style.transform, beforeTransform, 'Viewport transform must update on pan');

    // Wait for suppressNextClick timeout to reset
    await new Promise((resolve) => setTimeout(resolve, 10));

    // Pan starting directly over the other node card in Layered view: MUST NOT switch selection or deselect
    const otherCard = doc.querySelector('[data-node-id="svc:a"]');
    otherCard.dispatchEvent(makePointer('pointerdown', 600, 200));
    otherCard.dispatchEvent(makePointer('pointermove', 680, 240));
    otherCard.dispatchEvent(makePointer('pointerup', 680, 240));
    otherCard.dispatchEvent(new win.MouseEvent('click', { bubbles: true, button: 0 }));

    assert.ok(doc.querySelector('[data-node-id="scr:a"]').classList.contains('is-selected'), 'Dragging over another card must NOT switch or clear selection');
    await new Promise((resolve) => setTimeout(resolve, 10));

    // Plain click (no drag) on empty background MUST clear selection
    stage.dispatchEvent(makePointer('pointerdown', 100, 100));
    stage.dispatchEvent(makePointer('pointerup', 100, 100));
    assert.equal(doc.querySelector('.usim-dm-node.is-selected'), null, 'Plain click on background should clear selection');
});

test('Bug #3, #4, #5: default vendor_mode is hidden, filterGraph drops vendor DTOs in all modes, and CSS defines resizable panels', () => {
    const blade = fs.readFileSync(path.resolve('packages/idei/usim/resources/views/design-map.blade.php'), 'utf8');
    assert.match(blade, /class="usim-dm-seg-btn is-active"\s+data-vendor-mode="hidden"/);
    assert.ok(blade.includes('id="dm-resize-left"') && blade.includes('id="dm-resize-right"'));

    const css = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/css/design-map.css'), 'utf8');
    assert.ok(css.includes('var(--usim-dm-left-w, 205px)'));
    assert.ok(css.includes('var(--usim-dm-right-w, 310px)'));
    assert.ok(css.includes('.usim-dm-resize-handle'));

    const G = loadGraphHelpers();
    const layers = new Set(['service', 'dto']);
    const nodes = [
        { id: 'svc:app', type: 'service', origin: 'app', label: 'AppService', meta: {} },
        { id: 'dto:app', type: 'dto', origin: 'app', label: 'ArticleDTO', meta: {} },
        { id: 'dto:vendor', type: 'dto', origin: 'vendor', label: 'CardPageResult', meta: {} },
    ];
    const edges = [
        { id: 'e1', from: 'svc:app', to: 'dto:app', kind: 'uses_dto' },
        { id: 'e2', from: 'svc:app', to: 'dto:vendor', kind: 'uses_dto' },
    ];

    const filtered = G.filterGraph(nodes, edges, layers, '', { vendorMode: 'all', showTesting: true });
    assert.deepEqual(filtered.nodes.map((n) => n.id), ['svc:app', 'dto:app']);
});

test('Bug #1: DesignMap openCode shows interactive Launching toast on url fallback instead of Opened', async () => {
    const html = `<!DOCTYPE html><html><head></head><body>
        <div class="usim-dm-workspace">
            <aside class="usim-dm-left"></aside>
            <div class="usim-dm-resize-handle" id="dm-resize-left"></div>
            <main id="dm-stage"><div id="dm-slice-banner" hidden></div><div id="dm-world">
                <div id="dm-backdrop-layer"></div><div id="dm-groups-layer"></div>
                <svg id="dm-edges-svg"><defs></defs></svg>
                <div id="dm-nodes-layer"></div>
            </div><div id="dm-arch-bar"></div><div id="dm-hint-bar" hidden></div></main>
            <div class="usim-dm-resize-handle" id="dm-resize-right"></div>
            <aside class="usim-dm-right"><span id="dm-inspector-badge"></span><div id="dm-inspector-body"></div></aside>
        </div>
        <input id="dm-search"><span id="dm-dirty-badge" hidden></span>
        <div id="dm-perspective-mode"></div><div id="dm-filters"></div><div id="dm-vendor-mode"></div>
        <button id="dm-toggle-folders"></button><button id="dm-collapse-all"></button><button id="dm-expand-all"></button>
        <button id="dm-toggle-testing"></button><button id="dm-toggle-spotlight"></button>
        <button id="dm-zoom-out"></button><button id="dm-zoom-in"></button><span id="dm-zoom-label"></span>
        <button id="dm-fit-btn"></button><button id="dm-autolayout-btn"></button><button id="dm-theme-toggle"></button>
        <button id="dm-refresh-btn"></button><button id="dm-save-btn"></button>
        <button id="dm-tool-select"></button><button id="dm-tool-connect"></button>
        <div id="dm-summary"></div>
        <div id="dm-designer-modal" hidden></div><button id="dm-designer-back"></button>
        <span id="dm-designer-title"></span><a id="dm-designer-live-link"></a><iframe id="dm-designer-frame"></iframe>
        <div id="dm-scaffold-modal" hidden></div><h3 id="dm-scaffold-title"></h3>
        <button id="dm-scaffold-close"></button><button id="dm-scaffold-cancel"></button>
        <button id="dm-scaffold-submit"></button><div id="dm-scaffold-fields"></div>
        <div id="dm-toast" hidden></div>
    </body></html>`;

    const dom = new JSDOM(html, { runScripts: 'dangerously', url: 'http://localhost/design' });
    const win = dom.window;
    const doc = win.document;

    win.USIM_DESIGN_MAP_BOOT = { apiBase: '/api/map', studioUrl: '/studio', csrfToken: 't', extendTargets: [] };
    win.fetch = async (url) => {
        if (String(url).includes('/open-code')) {
            return {
                ok: true,
                json: async () => ({
                    relative_file: 'app/DTOs/Editorial/ArticleDTO.php',
                    line: 18,
                    opened_via: 'url',
                    open_url: true,
                    editor_url: 'vscode://file/C:/proj/app/DTOs/Editorial/ArticleDTO.php:18:1',
                }),
            };
        }
        return {
            ok: true,
            json: async () => ({
                nodes: [
                    { id: 'svc:a', type: 'service', origin: 'app', folder: 'Editorial', label: 'ArticleService', file: '/proj/ArticleService.php', line: 10, meta: {} },
                ],
                edges: [],
                summary: { service: 1, edges: 0 },
                has_saved_map: true,
                viewport: { x: 0, y: 0, zoom: 1 },
                view: { vendor_mode: 'hidden', group_by_folder: true, show_testing: false, spotlight: true },
                groups: {},
            }),
        };
    };

    const stage = doc.getElementById('dm-stage');
    stage.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1200, height: 800 });

    const code = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-map.js'), 'utf8');
    const script = doc.createElement('script');
    script.textContent = code;
    doc.head.appendChild(script);

    await new Promise((resolve) => setTimeout(resolve, 25));

    // Select node and click Open Code button
    doc.querySelector('[data-node-id="svc:a"]').dispatchEvent(new win.MouseEvent('click', { bubbles: true, button: 0 }));
    const openBtn = Array.from(doc.querySelectorAll('#dm-inspector-body button')).find((b) => b.textContent.includes('Open Code'));
    assert.ok(openBtn, 'Inspector should have Open Code button');
    openBtn.click();
    await new Promise((resolve) => setTimeout(resolve, 25));

    const toast = doc.getElementById('dm-toast');
    assert.equal(toast.classList.contains('is-info'), true);
    assert.equal(toast.classList.contains('is-success'), false);
    assert.ok(toast.textContent.includes('Launching vscode://'));
    assert.equal(toast.textContent.includes('Opened '), false);
    assert.ok(toast.querySelector('a.usim-dm-toast-action[href^="vscode://"]'));
    assert.ok(Array.from(toast.querySelectorAll('button.usim-dm-toast-action')).some((b) => b.textContent === 'Copy path'));
});

test('Bugs #1 & #2: resolveNodeDomain ignores hidden vendor callers, filterGraph hides vendor-only synthetic nodes, and Core is preferred for Slice', async () => {
    const G = loadGraphHelpers();
    const nodes = [
        { id: 'svc:vendor_auth', type: 'service', origin: 'vendor', folder: 'Auth', label: 'RegisterService', meta: {} },
        { id: 'repo:vendor_user', type: 'repository', origin: 'vendor', folder: 'Eloquent', label: 'EloquentUserRepository', meta: {} },
        { id: 'scr:core', type: 'screen', origin: 'app', folder: 'Core', label: 'Home', meta: {} },
        { id: 'scr:ed', type: 'screen', origin: 'app', folder: 'Editorial', label: 'ArticleManager', meta: {} },
        { id: 'prov:usim_repositories', type: 'provider', origin: 'app', folder: '', label: 'USIM Persistence Config', meta: { virtual: true, synthetic: true, vendor_only: true } },
        { id: 'datastore:db:default', type: 'datastore', origin: 'app', folder: '', label: 'Database (sqlite)', meta: { synthetic: true } },
        { id: 'datastore:store:files', type: 'datastore', origin: 'app', folder: '', label: 'File Storage', meta: { synthetic: true } },
    ];
    const edges = [
        { id: 'e1', from: 'svc:vendor_auth', to: 'datastore:db:default', kind: 'queries', label: 'users' },
        { id: 'e2', from: 'prov:usim_repositories', to: 'repo:vendor_user', kind: 'binds', label: 'users · eloquent' },
        { id: 'e3', from: 'scr:ed', to: 'datastore:store:files', kind: 'storage', label: 'files' },
    ];

    // With vendorMode: 'hidden', Database (sqlite) must NOT inherit 'Auth' from vendor caller
    assert.equal(G.resolveNodeDomain(nodes[5], nodes, edges, { vendorMode: 'all' }), 'Auth');
    assert.equal(G.resolveNodeDomain(nodes[5], nodes, edges, { vendorMode: 'hidden' }), 'Shared Infrastructure');

    // Synthetic vendor-only nodes hidden in 'hidden' mode, kept when an app node uses them or vendorMode !== 'hidden'
    assert.equal(G.isSyntheticVendorOnly(nodes[4], nodes, edges), true);
    assert.equal(G.isSyntheticVendorOnly(nodes[5], nodes, edges), true);
    assert.equal(G.isSyntheticVendorOnly(nodes[6], nodes, edges), false);

    const allLayers = new Set(['screen', 'request', 'dto', 'service', 'provider', 'repository', 'datastore']);
    const hidden = G.filterGraph(nodes, edges, allLayers, '', { vendorMode: 'hidden', showTesting: false });
    const hiddenIds = hidden.nodes.map((n) => n.id);
    assert.ok(!hiddenIds.includes('provider:usim_repositories'));
    assert.ok(!hiddenIds.includes('datastore:db:default'));
    assert.ok(hiddenIds.includes('datastore:store:files'));

    // Layered matrix must NOT create a phantom Auth lane when vendorMode is hidden
    const layered = G.computeLayeredMatrixLayout(hidden.nodes, hidden.edges, {
        vendorMode: 'hidden',
        showTesting: false,
        allNodes: nodes,
        allEdges: edges,
    });
    assert.ok(!layered.lanes.some((l) => l.key === 'Auth'));

    // Default Slice domain prioritizes Core explicitly over alphabetically earlier domains
    assert.equal(G.pickDefaultSliceDomain(['Auth', 'Core', 'Editorial']), 'Core');
    assert.equal(G.pickDefaultSliceDomain(['Alpha', 'Editorial']), 'Alpha');
    assert.equal(G.pickDefaultSliceDomain(['Shared Infrastructure']), 'Shared Infrastructure');

    // Switching vendor_mode from all -> hidden while viewing vendor Auth slice revalidates target to Core
    const html = `<!DOCTYPE html><html><head></head><body>
        <input id="dm-search"><span id="dm-dirty-badge" hidden></span>
        <div id="dm-perspective-mode">
            <button data-perspective="layered"></button>
            <button data-perspective="slice"></button>
        </div>
        <div id="dm-filters"></div>
        <div id="dm-vendor-mode">
            <button data-vendor-mode="hidden"></button>
            <button data-vendor-mode="all"></button>
        </div>
        <button id="dm-toggle-folders"></button><button id="dm-collapse-all"></button><button id="dm-expand-all"></button>
        <button id="dm-toggle-testing"></button><button id="dm-toggle-spotlight"></button>
        <button id="dm-zoom-out"></button><button id="dm-zoom-in"></button><span id="dm-zoom-label"></span>
        <button id="dm-fit-btn"></button><button id="dm-autolayout-btn"></button><button id="dm-theme-toggle"></button>
        <button id="dm-refresh-btn"></button><button id="dm-save-btn"></button>
        <button id="dm-tool-select"></button><button id="dm-tool-connect"></button>
        <div id="dm-summary"></div>
        <main id="dm-stage"><div id="dm-slice-banner" hidden></div><div id="dm-world">
            <div id="dm-backdrop-layer"></div><div id="dm-groups-layer"></div>
            <svg id="dm-edges-svg"><defs></defs></svg>
            <div id="dm-nodes-layer"></div>
        </div><div id="dm-arch-bar"></div><div id="dm-hint-bar" hidden></div></main>
        <span id="dm-inspector-badge"></span><div id="dm-inspector-body"></div>
        <div id="dm-designer-modal" hidden></div><button id="dm-designer-back"></button>
        <span id="dm-designer-title"></span><a id="dm-designer-live-link"></a><iframe id="dm-designer-frame"></iframe>
        <div id="dm-scaffold-modal" hidden></div><h3 id="dm-scaffold-title"></h3>
        <button id="dm-scaffold-close"></button><button id="dm-scaffold-cancel"></button>
        <button id="dm-scaffold-submit"></button><div id="dm-scaffold-fields"></div>
        <div id="dm-toast" hidden></div>
    </body></html>`;

    const dom = new JSDOM(html, { runScripts: 'dangerously', url: 'http://localhost/design' });
    const win = dom.window;
    const doc = win.document;
    win.USIM_DESIGN_MAP_BOOT = { apiBase: '/api/map', studioUrl: '/studio', csrfToken: 't', extendTargets: [] };
    win.fetch = async () => ({
        ok: true,
        json: async () => ({
            nodes,
            edges,
            summary: {},
            has_saved_map: true,
            viewport: { x: 0, y: 0, zoom: 1 },
            view: { vendor_mode: 'all', group_by_folder: true, show_testing: false, spotlight: true },
            groups: {},
        }),
    });
    const stage = doc.getElementById('dm-stage');
    stage.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1200, height: 800 });

    const code = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-map.js'), 'utf8');
    const script = doc.createElement('script');
    script.textContent = code;
    doc.head.appendChild(script);
    await new Promise((resolve) => setTimeout(resolve, 25));

    // Switch to Slice view (default when all visible still prefers Core if available)
    doc.querySelector('[data-perspective="slice"]').click();
    const select = doc.querySelector('.usim-dm-slice-select');
    assert.equal(select.value, 'domain:Core');

    // Select vendor Auth domain, then switch Vendor -> Hidden: must jump back to Core
    select.value = 'domain:Auth';
    select.dispatchEvent(new win.Event('change', { bubbles: true }));
    assert.equal(doc.querySelector('.usim-dm-slice-select').value, 'domain:Auth');

    doc.querySelector('[data-vendor-mode="hidden"]').click();
    assert.equal(doc.querySelector('.usim-dm-slice-select').value, 'domain:Core');
    assert.ok(!Array.from(doc.querySelectorAll('.usim-dm-slice-select option')).some((o) => o.value === 'domain:Auth'));
});

test('UX #4: Vertical Slice separates DTO/Provider panels, routes skip-column edges above cards, hides aux edges by default, and shows readable banner', async () => {
    const G = loadGraphHelpers();
    const nodes = [
        { id: 'scr:art', type: 'screen', origin: 'app', folder: 'Editorial', label: 'ArticleManager', meta: { fqcn: 'App\\UI\\Screens\\Editorial\\ArticleManager' } },
        { id: 'req:art', type: 'request', origin: 'app', folder: 'Editorial', label: 'SaveArticleManagerRequest', meta: {} },
        { id: 'svc:art', type: 'service', origin: 'app', folder: 'Editorial', label: 'ArticleService', meta: { fqcn: 'App\\Services\\Editorial\\ArticleService' } },
        { id: 'repo:art', type: 'repository', origin: 'app', folder: 'Editorial', label: 'ArticleRepository', meta: { fqcn: 'App\\Repositories\\Editorial\\ArticleRepository', implements: ['App\\Contracts\\ArticleRepositoryInterface'] } },
        { id: 'dto:art', type: 'dto', origin: 'app', folder: 'Editorial', label: 'ArticleDTO', meta: { properties: [{ name: 'id', type: 'int' }, { name: 'title', type: 'string' }] } },
        { id: 'prov:app', type: 'provider', origin: 'app', folder: '', label: 'AppServiceProvider', meta: { bindings: [{ abstract: 'App\\Contracts\\ArticleRepositoryInterface', concrete: 'App\\Repositories\\Editorial\\ArticleRepository' }, { abstract: 'App\\Contracts\\UnrelatedInterface', concrete: 'App\\Services\\UnrelatedService' }] } },
    ];
    const edges = [
        { id: 'e:val', from: 'scr:art', to: 'req:art', kind: 'validates', label: 'validates' },
        { id: 'e:call', from: 'scr:art', to: 'svc:art', kind: 'calls', label: 'calls' },
        { id: 'e:pers', from: 'svc:art', to: 'repo:art', kind: 'persists', label: 'persists via' },
        { id: 'e:dto1', from: 'req:art', to: 'dto:art', kind: 'uses_dto', label: 'uses DTO' },
        { id: 'e:dto2', from: 'svc:art', to: 'dto:art', kind: 'uses_dto', label: 'uses DTO' },
        { id: 'e:dto3', from: 'repo:art', to: 'dto:art', kind: 'uses_dto', label: 'uses DTO' },
        { id: 'e:prov', from: 'prov:app', to: 'repo:art', kind: 'binds', label: 'binds' },
    ];

    const res = G.computeVerticalSliceLayout(nodes, edges, { kind: 'domain', domain: 'Editorial' }, { vendorMode: 'hidden' });

    // Separate DTO and Provider panels
    assert.equal(res.contractsPanels.length, 2);
    assert.equal(res.contractsPanels[0].kind, 'dto');
    assert.equal(res.contractsPanels[1].kind, 'provider');
    assert.ok(res.contractsPanels[0].x + res.contractsPanels[0].width < res.contractsPanels[1].x);

    // Rich DTO fields + ordered sliceUsers footer, and filtered Provider bindings
    const dtoCard = res.displayNodes.find((n) => n.id === 'dto:art');
    assert.deepEqual(Array.from(dtoCard.sliceFields), ['int $id', 'string $title']);
    assert.deepEqual(Array.from(dtoCard.sliceUsers), ['Request', 'Service', 'Repository']);

    const provCard = res.displayNodes.find((n) => n.id === 'prov:app');
    assert.equal(provCard.sliceBindings.length, 1);
    assert.equal(provCard.sliceBindings[0].label, 'ArticleRepositoryInterface → ArticleRepository');

    // Skip-column edge (Screen -> Service) gets bypassY strictly above intermediate Request card
    const callEdge = res.displayEdges.find((e) => e.id === 'e:call');
    const reqCard = res.displayNodes.find((n) => n.id === 'req:art');
    assert.ok(Number.isFinite(callEdge.bypassY), 'Skip-column edge should have bypassY');
    assert.ok(callEdge.bypassY < reqCard.y, `bypassY (${callEdge.bypassY}) must be strictly above intermediate card (${reqCard.y})`);

    const scrCard = res.displayNodes.find((n) => n.id === 'scr:art');
    const svcCard = res.displayNodes.find((n) => n.id === 'svc:art');
    const bypassPath = G.computeOrthogonalEdgePath(scrCard, svcCard, { bypassY: callEdge.bypassY, gutterOffset: callEdge.gutterOffset });
    assert.equal(bypassPath.my, callEdge.bypassY);

    // Auxiliary edges get staggered auxLaneY
    const dtoEdges = res.displayEdges.filter((e) => e.isDtoEdge);
    assert.equal(new Set(dtoEdges.map((e) => e.auxLaneY)).size, dtoEdges.length);

    // Verify DOM rendering: separate panels, readable stats, Show DTO links toggle, aux classes
    const html = `<!DOCTYPE html><html><head></head><body>
        <input id="dm-search"><span id="dm-dirty-badge" hidden></span>
        <div id="dm-perspective-mode"><button data-perspective="layered"></button><button data-perspective="slice"></button></div>
        <div id="dm-filters"></div><div id="dm-vendor-mode"></div>
        <button id="dm-toggle-folders"></button><button id="dm-collapse-all"></button><button id="dm-expand-all"></button>
        <button id="dm-toggle-testing"></button><button id="dm-toggle-spotlight"></button>
        <button id="dm-zoom-out"></button><button id="dm-zoom-in"></button><span id="dm-zoom-label"></span>
        <button id="dm-fit-btn"></button><button id="dm-autolayout-btn"></button><button id="dm-theme-toggle"></button>
        <button id="dm-refresh-btn"></button><button id="dm-save-btn"></button>
        <button id="dm-tool-select"></button><button id="dm-tool-connect"></button>
        <div id="dm-summary"></div>
        <main id="dm-stage"><div id="dm-slice-banner" hidden></div><div id="dm-world">
            <div id="dm-backdrop-layer"></div><div id="dm-groups-layer"></div>
            <svg id="dm-edges-svg"><defs></defs></svg>
            <div id="dm-nodes-layer"></div>
        </div><div id="dm-arch-bar"></div><div id="dm-hint-bar" hidden></div></main>
        <span id="dm-inspector-badge"></span><div id="dm-inspector-body"></div>
        <div id="dm-designer-modal" hidden></div><button id="dm-designer-back"></button>
        <span id="dm-designer-title"></span><a id="dm-designer-live-link"></a><iframe id="dm-designer-frame"></iframe>
        <div id="dm-scaffold-modal" hidden></div><h3 id="dm-scaffold-title"></h3>
        <button id="dm-scaffold-close"></button><button id="dm-scaffold-cancel"></button>
        <button id="dm-scaffold-submit"></button><div id="dm-scaffold-fields"></div>
        <div id="dm-toast" hidden></div>
    </body></html>`;

    const dom = new JSDOM(html, { runScripts: 'dangerously', url: 'http://localhost/design' });
    const win = dom.window;
    const doc = win.document;
    win.USIM_DESIGN_MAP_BOOT = { apiBase: '/api/map', studioUrl: '/studio', csrfToken: 't', extendTargets: [] };
    win.fetch = async () => ({
        ok: true,
        json: async () => ({
            nodes,
            edges,
            summary: {},
            has_saved_map: true,
            viewport: { x: 0, y: 0, zoom: 1 },
            view: { vendor_mode: 'hidden', group_by_folder: true, show_testing: false, spotlight: true },
            groups: {},
        }),
    });
    const stage = doc.getElementById('dm-stage');
    stage.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1200, height: 800 });

    const code = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-map.js'), 'utf8');
    const script = doc.createElement('script');
    script.textContent = code;
    doc.head.appendChild(script);
    await new Promise((resolve) => setTimeout(resolve, 25));

    doc.querySelector('[data-perspective="slice"]').click();
    assert.ok(doc.getElementById('dm-world').classList.contains('is-perspective-slice'));
    assert.equal(doc.getElementById('dm-world').classList.contains('is-show-dto-links'), false);
    assert.equal(doc.querySelectorAll('.usim-dm-contracts-panel').length, 2);
    assert.ok(doc.querySelector('.usim-dm-contracts-panel.is-kind-dto'));
    assert.ok(doc.querySelector('.usim-dm-contracts-panel.is-kind-provider'));
    assert.ok(doc.querySelector('.usim-dm-slice-aux-footer').textContent.includes('Request · Service · Repository'));
    assert.ok(doc.querySelector('.usim-dm-slice-stats').textContent.includes('4 classes · 1 DTO · 1 provider · 3 links'));
    assert.ok(doc.querySelector('.usim-dm-slice-flow-tip'));

    // Toggle Show DTO links
    const dtoToggle = doc.getElementById('dm-slice-dto-links-toggle');
    assert.ok(dtoToggle);
    dtoToggle.click();
    assert.equal(doc.getElementById('dm-world').classList.contains('is-show-dto-links'), true);
    assert.equal(dtoToggle.classList.contains('is-active'), true);
});

test('Issue #1: Vertical Slice DTO and Provider cards size dynamically with flex-shrink: 0 CSS', async () => {
    const css = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/css/design-map.css'), 'utf8');
    const auxCardBlock = css.match(/\.usim-dm-node\.is-slice-aux-card\s*\{[^}]*\}/);
    assert.ok(auxCardBlock, 'Aux card CSS block should exist');
    assert.ok(!/[^-]height:\s*128px/.test(auxCardBlock[0]), 'Aux card must not have rigid height: 128px');
    assert.ok(auxCardBlock[0].includes('min-height: 128px'), 'Aux card should define min-height: 128px');
    assert.ok(css.includes('.usim-dm-slice-aux-item') && css.includes('flex-shrink: 0'));
    assert.ok(css.includes('.usim-dm-slice-aux-footer') && css.includes('flex-shrink: 0'));

    const G = loadGraphHelpers();
    assert.equal(G.computeSliceAuxCardHeight(0, false), 128);
    const articleHeight = G.computeSliceAuxCardHeight(7, true);
    assert.ok(articleHeight >= 180, `Expected 7-field DTO + footer height >= 180, got ${articleHeight}`);
    const providerHeight = G.computeSliceAuxCardHeight(5, false);
    assert.ok(providerHeight >= 160, `Expected 5-binding Provider height >= 160, got ${providerHeight}`);

    const nodes = [
        { id: 'scr:art', type: 'screen', origin: 'app', folder: 'Editorial', label: 'ArticleManager', meta: {} },
        { id: 'req:art', type: 'request', origin: 'app', folder: 'Editorial', label: 'ArticleRequest', meta: {} },
        { id: 'svc:art', type: 'service', origin: 'app', folder: 'Editorial', label: 'ArticleService', meta: {} },
        { id: 'repo:art', type: 'repository', origin: 'app', folder: 'Editorial', label: 'ArticleRepo', meta: { fqcn: 'App\\Repos\\ArticleRepo', implements: ['App\\Contracts\\I0', 'App\\Contracts\\I1', 'App\\Contracts\\I2', 'App\\Contracts\\I3', 'App\\Contracts\\I4'] } },
        {
            id: 'dto:art',
            type: 'dto',
            origin: 'app',
            folder: 'Editorial',
            label: 'ArticleDTO',
            meta: {
                properties: [
                    { name: 'id', type: 'int' },
                    { name: 'title', type: 'string' },
                    { name: 'slug', type: 'string' },
                    { name: 'status', type: 'string' },
                    { name: 'excerpt', type: 'string' },
                    { name: 'body', type: 'string' },
                    { name: 'publishedAt', type: '?string' },
                ],
            },
        },
        {
            id: 'prov:app',
            type: 'provider',
            origin: 'app',
            folder: '',
            label: 'AppServiceProvider',
            meta: {
                bindings: [0, 1, 2, 3, 4].map((i) => ({ abstract: `App\\Contracts\\I${i}`, concrete: `App\\Repos\\ArticleRepo` })),
            },
        },
    ];
    const edges = [
        { id: 'e1', from: 'scr:art', to: 'req:art', kind: 'validates', label: 'validates' },
        { id: 'e2', from: 'req:art', to: 'svc:art', kind: 'calls', label: 'calls' },
        { id: 'e3', from: 'svc:art', to: 'repo:art', kind: 'persists', label: 'persists' },
        { id: 'ed1', from: 'req:art', to: 'dto:art', kind: 'uses_dto', label: 'dto' },
        { id: 'ed2', from: 'svc:art', to: 'dto:art', kind: 'uses_dto', label: 'dto' },
        { id: 'ep1', from: 'prov:app', to: 'repo:art', kind: 'binds', label: 'binds' },
    ];

    const res = G.computeVerticalSliceLayout(nodes, edges, { kind: 'domain', domain: 'Editorial' }, { vendorMode: 'hidden' });
    const dtoCard = res.displayNodes.find((n) => n.id === 'dto:art');
    const provCard = res.displayNodes.find((n) => n.id === 'prov:app');
    assert.equal(dtoCard.height, articleHeight);
    assert.equal(provCard.height, providerHeight);
    assert.ok(res.contractsPanels[0].height >= 58 + articleHeight + 18);

    // Verify DOM sets explicit card.style.height
    const html = `<!DOCTYPE html><html><head></head><body>
        <input id="dm-search"><span id="dm-dirty-badge" hidden></span>
        <div id="dm-perspective-mode"><button data-perspective="slice"></button></div>
        <div id="dm-filters"></div><div id="dm-vendor-mode"></div>
        <button id="dm-toggle-folders"></button><button id="dm-collapse-all"></button><button id="dm-expand-all"></button>
        <button id="dm-toggle-testing"></button><button id="dm-toggle-spotlight"></button>
        <button id="dm-zoom-out"></button><button id="dm-zoom-in"></button><span id="dm-zoom-label"></span>
        <button id="dm-fit-btn"></button><button id="dm-autolayout-btn"></button><button id="dm-theme-toggle"></button>
        <button id="dm-refresh-btn"></button><button id="dm-save-btn"></button>
        <button id="dm-tool-select"></button><button id="dm-tool-connect"></button>
        <div id="dm-summary"></div>
        <main id="dm-stage"><div id="dm-slice-banner" hidden></div><div id="dm-world">
            <div id="dm-backdrop-layer"></div><div id="dm-groups-layer"></div>
            <svg id="dm-edges-svg"><defs></defs></svg>
            <div id="dm-nodes-layer"></div>
        </div><div id="dm-arch-bar"></div><div id="dm-hint-bar" hidden></div></main>
        <span id="dm-inspector-badge"></span><div id="dm-inspector-body"></div>
        <div id="dm-designer-modal" hidden></div><button id="dm-designer-back"></button>
        <span id="dm-designer-title"></span><a id="dm-designer-live-link"></a><iframe id="dm-designer-frame"></iframe>
        <div id="dm-scaffold-modal" hidden></div><h3 id="dm-scaffold-title"></h3>
        <button id="dm-scaffold-close"></button><button id="dm-scaffold-cancel"></button>
        <button id="dm-scaffold-submit"></button><div id="dm-scaffold-fields"></div>
        <div id="dm-toast" hidden></div>
    </body></html>`;
    const dom = new JSDOM(html, { runScripts: 'dangerously', url: 'http://localhost/design' });
    const win = dom.window;
    const doc = win.document;
    win.USIM_DESIGN_MAP_BOOT = { apiBase: '/api/map', studioUrl: '/studio', csrfToken: 't', extendTargets: [] };
    win.fetch = async () => ({
        ok: true,
        json: async () => ({
            nodes,
            edges,
            summary: {},
            has_saved_map: true,
            viewport: { x: 0, y: 0, zoom: 1 },
            view: { vendor_mode: 'hidden', group_by_folder: true, show_testing: false, spotlight: true },
            groups: {},
        }),
    });
    doc.getElementById('dm-stage').getBoundingClientRect = () => ({ left: 0, top: 0, width: 1200, height: 800 });
    const script = doc.createElement('script');
    script.textContent = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-map.js'), 'utf8');
    doc.head.appendChild(script);
    await new Promise((resolve) => setTimeout(resolve, 25));

    doc.querySelector('[data-perspective="slice"]').click();
    assert.equal(doc.querySelector('[data-node-id="dto:art"]').style.height, `${articleHeight}px`);
    assert.equal(doc.querySelector('[data-node-id="prov:app"]').style.height, `${providerHeight}px`);
});

test('Issue #2: Free mode supports 24px snap-to-grid (Alt bypass), grid sync, and 8 smart connection ports', async () => {
    const G = loadGraphHelpers();
    assert.equal(G.GRID_SIZE, 24);
    assert.equal(G.snapToGrid(13), 24);
    assert.equal(G.snapToGrid(11), 0);
    assert.equal(G.snapToGrid(59), 48);
    assert.equal(G.NODE_PORTS.length, 8);

    // Vertically stacked nodes use bottom -> top ports
    const vNodes = [
        { id: 'a', x: 120, y: 48, width: 230, height: 76 },
        { id: 'b', x: 120, y: 240, width: 230, height: 76 },
    ];
    const vAssign = G.assignEdgePorts(vNodes, [{ id: 'ev', from: 'a', to: 'b' }]);
    assert.ok(vAssign.get('ev').sourcePort.startsWith('bottom-'));
    assert.ok(vAssign.get('ev').targetPort.startsWith('top-'));

    // Side-by-side nodes with 2 edges split cleanly across right-1 and right-2
    const hNodes = [
        { id: 'src', x: 48, y: 192, width: 230, height: 76 },
        { id: 't1', x: 432, y: 72, width: 230, height: 76 },
        { id: 't2', x: 432, y: 312, width: 230, height: 76 },
    ];
    const hEdges = [
        { id: 'e1', from: 'src', to: 't1' },
        { id: 'e2', from: 'src', to: 't2' },
    ];
    const hAssign = G.assignEdgePorts(hNodes, hEdges);
    assert.equal(hAssign.get('e1').sourcePort, 'right-1');
    assert.equal(hAssign.get('e2').sourcePort, 'right-2');

    // Pinned overrides win over automatic assignment
    const pinned = G.assignEdgePorts(hNodes, hEdges, { e1: { source_port: 'top-2', target_port: 'left-2' } });
    assert.equal(pinned.get('e1').sourcePort, 'top-2');
    assert.equal(pinned.get('e1').targetPort, 'left-2');

    // Outward normal path for bottom -> top pulls cp1 downward and cp2 upward
    const portPath = G.computePortEdgePath(vNodes[0], vNodes[1], 'bottom-1', 'top-1');
    const match = portPath.d.match(/^M (\d+) (\d+) C (\d+) (\d+), (\d+) (\d+), (\d+) (\d+)$/);
    assert.ok(match, `Expected cubic Bezier path, got: ${portPath.d}`);
    assert.ok(Number(match[4]) > Number(match[2]), 'cp1y must extend downward from bottom port');
    assert.ok(Number(match[6]) < Number(match[8]), 'cp2y must extend upward from top port');

    // Interactive DOM check: 8 port dots rendered, grid synced, drag snaps to 24px and Alt bypasses snap
    const html = `<!DOCTYPE html><html><head></head><body>
        <input id="dm-search"><span id="dm-dirty-badge" hidden></span><span id="dm-save-status" hidden></span>
        <div id="dm-perspective-mode"><button data-perspective="layered"></button><button data-perspective="free"></button></div>
        <div id="dm-filters"></div><div id="dm-vendor-mode"></div>
        <button id="dm-toggle-folders"></button><button id="dm-collapse-all"></button><button id="dm-expand-all"></button>
        <button id="dm-toggle-testing"></button><button id="dm-toggle-spotlight"></button><button id="dm-toggle-snap"></button>
        <button id="dm-zoom-out"></button><button id="dm-zoom-in"></button><span id="dm-zoom-label"></span>
        <button id="dm-fit-btn"></button><button id="dm-autolayout-btn"></button><button id="dm-theme-toggle"></button>
        <button id="dm-refresh-btn"></button><button id="dm-save-btn"></button>
        <button id="dm-tool-select"></button><button id="dm-tool-connect"></button>
        <div id="dm-summary"></div>
        <main id="dm-stage"><div id="dm-slice-banner" hidden></div><div id="dm-world">
            <div id="dm-backdrop-layer"></div><div id="dm-groups-layer"></div>
            <svg id="dm-edges-svg"><defs></defs></svg>
            <div id="dm-nodes-layer"></div>
        </div><div id="dm-arch-bar"></div><div id="dm-hint-bar" hidden></div></main>
        <span id="dm-inspector-badge"></span><div id="dm-inspector-body"></div>
        <div id="dm-designer-modal" hidden></div><button id="dm-designer-back"></button>
        <span id="dm-designer-title"></span><a id="dm-designer-live-link"></a><iframe id="dm-designer-frame"></iframe>
        <div id="dm-scaffold-modal" hidden></div><h3 id="dm-scaffold-title"></h3>
        <button id="dm-scaffold-close"></button><button id="dm-scaffold-cancel"></button>
        <button id="dm-scaffold-submit"></button><div id="dm-scaffold-fields"></div>
        <div id="dm-toast" hidden></div>
    </body></html>`;
    const dom = new JSDOM(html, { runScripts: 'dangerously', url: 'http://localhost/design' });
    const win = dom.window;
    const doc = win.document;
    win.localStorage.setItem('usim_dm_perspective', 'free');
    win.USIM_DESIGN_MAP_BOOT = { apiBase: '/api/map', studioUrl: '/studio', csrfToken: 't', extendTargets: [] };
    win.fetch = async (url, opts) => {
        if (opts && opts.method === 'POST') {
            return { ok: true, json: async () => ({ saved: true, map_file: 'usim-map.yaml' }) };
        }
        return {
            ok: true,
            json: async () => ({
                nodes: [
                    { id: 'n1', type: 'screen', origin: 'app', folder: '', label: 'A', x: 96, y: 96, meta: {} },
                    { id: 'n2', type: 'service', origin: 'app', folder: '', label: 'B', x: 96, y: 288, meta: {} },
                ],
                edges: [{ id: 'e1', from: 'n1', to: 'n2', kind: 'calls', label: 'calls', default_label: 'calls' }],
                summary: {},
                has_saved_map: true,
                viewport: { x: 12, y: 18, zoom: 1 },
                view: { vendor_mode: 'hidden', group_by_folder: false, show_testing: false, spotlight: true },
                groups: {},
                edge_ports: {},
            }),
        };
    };
    const stage = doc.getElementById('dm-stage');
    stage.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1200, height: 800 });
    const script = doc.createElement('script');
    script.textContent = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-map.js'), 'utf8');
    doc.head.appendChild(script);
    await new Promise((resolve) => setTimeout(resolve, 25));

    // Grid dot background matches viewport
    assert.equal(stage.style.backgroundSize, '24px 24px');
    assert.equal(stage.style.backgroundPosition, '12px 18px');

    // 8 ports per node rendered
    const cardA = doc.querySelector('[data-node-id="n1"]');
    assert.equal(cardA.querySelectorAll('.usim-dm-node-port').length, 8);
    cardA.setPointerCapture = () => {};
    cardA.releasePointerCapture = () => {};

    const makePtr = (type, x, y, altKey = false) => {
        const ev = new win.MouseEvent(type, { bubbles: true, cancelable: true, button: 0, clientX: x, clientY: y, altKey });
        Object.defineProperty(ev, 'pointerId', { value: 7 });
        return ev;
    };

    // Normal drag by (19, 13) -> snaps from (96, 96) to (120, 120)
    cardA.dispatchEvent(makePtr('pointerdown', 100, 100));
    cardA.dispatchEvent(makePtr('pointermove', 119, 113, false));
    cardA.dispatchEvent(makePtr('pointerup', 119, 113, false));
    assert.equal(cardA.style.left, '120px');
    assert.equal(cardA.style.top, '120px');

    // Alt drag by (11, 7) -> bypasses snap from (120, 120) to (131, 127)
    cardA.dispatchEvent(makePtr('pointerdown', 100, 100));
    cardA.dispatchEvent(makePtr('pointermove', 111, 107, true));
    cardA.dispatchEvent(makePtr('pointerup', 111, 107, true));
    assert.equal(cardA.style.left, '131px');
    assert.equal(cardA.style.top, '127px');

    // Flush auto-save timer cleanly by clicking Save
    doc.getElementById('dm-save-btn').click();
    await new Promise((resolve) => setTimeout(resolve, 20));
});

test('Issue #3: 2-row topbar keeps Save sticky, auto-saves Free changes, preserves viewport, syncs manualStores, and guards unload/back', async () => {
    const blade = fs.readFileSync(path.resolve('packages/idei/usim/resources/views/design-map.blade.php'), 'utf8');
    assert.ok(blade.includes('usim-dm-topbar-row is-primary'));
    assert.ok(blade.includes('usim-dm-topbar-row is-secondary'));
    assert.ok(blade.includes('usim-dm-topbar-group is-sticky-right'));
    assert.ok(blade.includes('id="dm-save-status"'));
    assert.ok(blade.includes('id="dm-toggle-snap"'));

    const html = `<!DOCTYPE html><html><head></head><body>
        <input id="dm-search"><span id="dm-dirty-badge" hidden></span><span id="dm-save-status" hidden></span>
        <div id="dm-perspective-mode"><button data-perspective="layered"></button><button data-perspective="free"></button></div>
        <div id="dm-filters"></div><div id="dm-vendor-mode"></div>
        <button id="dm-toggle-folders"></button><button id="dm-collapse-all"></button><button id="dm-expand-all"></button>
        <button id="dm-toggle-testing"></button><button id="dm-toggle-spotlight"></button><button id="dm-toggle-snap"></button>
        <button id="dm-zoom-out"></button><button id="dm-zoom-in"></button><span id="dm-zoom-label"></span>
        <button id="dm-fit-btn"></button><button id="dm-autolayout-btn"></button><button id="dm-theme-toggle"></button>
        <button id="dm-refresh-btn"></button><button id="dm-save-btn"></button>
        <button id="dm-tool-select"></button><button id="dm-tool-connect"></button>
        <div id="dm-summary"></div>
        <main id="dm-stage"><div id="dm-slice-banner" hidden></div><div id="dm-world">
            <div id="dm-backdrop-layer"></div><div id="dm-groups-layer"></div>
            <svg id="dm-edges-svg"><defs></defs></svg>
            <div id="dm-nodes-layer"></div>
        </div><div id="dm-arch-bar"></div><div id="dm-hint-bar" hidden></div></main>
        <span id="dm-inspector-badge"></span><div id="dm-inspector-body"></div>
        <div id="dm-designer-modal" hidden></div><button id="dm-designer-back"></button>
        <span id="dm-designer-title"></span><a id="dm-designer-live-link"></a><iframe id="dm-designer-frame"></iframe>
        <div id="dm-scaffold-modal" hidden></div><h3 id="dm-scaffold-title"></h3>
        <button id="dm-scaffold-close"></button><button id="dm-scaffold-cancel"></button>
        <button id="dm-scaffold-submit"></button><div id="dm-scaffold-fields"></div>
        <div id="dm-toast" hidden></div>
    </body></html>`;
    const dom = new JSDOM(html, { runScripts: 'dangerously', url: 'http://localhost/design' });
    const win = dom.window;
    const doc = win.document;

    const savedPayloads = [];
    const callOrder = [];
    win.localStorage.setItem('usim_dm_perspective', 'layered');
    win.USIM_DESIGN_MAP_BOOT = { apiBase: '/api/map', studioUrl: '/studio', csrfToken: 't', extendTargets: [] };
    win.fetch = async (url, opts) => {
        if (opts && opts.method === 'POST' && String(url).includes('/layout')) {
            callOrder.push('save');
            savedPayloads.push(JSON.parse(opts.body));
            return { ok: true, json: async () => ({ saved: true, map_file: 'usim-map.yaml' }) };
        }
        callOrder.push('load');
        return {
            ok: true,
            json: async () => ({
                nodes: [
                    {
                        id: 'datastore:manual:erp',
                        type: 'datastore',
                        origin: 'app',
                        folder: '',
                        label: 'Legacy ERP',
                        subtitle: 'erp',
                        x: 240,
                        y: 120,
                        manual: true,
                        meta: { store_kind: 'database', connection: 'erp', offline: true, ephemeral: false, tables: [], manual: true },
                    },
                ],
                edges: [],
                summary: { datastore: 1, edges: 0 },
                has_saved_map: true,
                viewport: { x: 123, y: 45, zoom: 1.25 },
                view: { vendor_mode: 'hidden', group_by_folder: false, show_testing: false, spotlight: true },
                groups: {},
                edge_ports: {},
            }),
        };
    };

    const stage = doc.getElementById('dm-stage');
    stage.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1200, height: 800 });
    const script = doc.createElement('script');
    script.textContent = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-map.js'), 'utf8');
    doc.head.appendChild(script);
    await new Promise((resolve) => setTimeout(resolve, 25));

    // Switching Layered -> Free must restore saved viewport (123, 45, 1.25) instead of fitToView()
    doc.querySelector('[data-perspective="free"]').click();
    assert.equal(doc.getElementById('dm-world').style.transform, 'translate(123px, 45px) scale(1.25)');
    assert.equal(doc.getElementById('dm-toggle-snap').hidden, false);

    // Drag manual store node -> updates manualStores & marks dirty (beforeunload warns)
    const erpCard = doc.querySelector('[data-node-id="datastore:manual:erp"]');
    erpCard.setPointerCapture = () => {};
    erpCard.releasePointerCapture = () => {};
    const makePtr = (type, x, y) => {
        const ev = new win.MouseEvent(type, { bubbles: true, cancelable: true, button: 0, clientX: x, clientY: y });
        Object.defineProperty(ev, 'pointerId', { value: 9 });
        return ev;
    };
    erpCard.dispatchEvent(makePtr('pointerdown', 100, 100));
    erpCard.dispatchEvent(makePtr('pointermove', 160, 160));
    erpCard.dispatchEvent(makePtr('pointerup', 160, 160));

    const unloadEv = new win.Event('beforeunload', { cancelable: true });
    win.dispatchEvent(unloadEv);
    assert.equal(unloadEv.defaultPrevented, true, 'beforeunload should prevent navigation when dirty');

    // Back from Designer MUST flush pending save BEFORE reloading graph
    callOrder.length = 0;
    doc.getElementById('dm-designer-back').click();
    await new Promise((resolve) => setTimeout(resolve, 40));
    assert.deepEqual(callOrder.slice(0, 2), ['save', 'load']);
    assert.ok(savedPayloads.length >= 1);
    const savedManual = savedPayloads[0].manual_stores.find((s) => s.id === 'datastore:manual:erp');
    assert.equal(savedManual.x, savedPayloads[0].nodes['datastore:manual:erp'].x);
    assert.equal(savedManual.y, savedPayloads[0].nodes['datastore:manual:erp'].y);

    // Status shows Saved and beforeunload no longer blocks
    assert.ok(doc.getElementById('dm-save-status').textContent.includes('Saved'));
    const cleanUnloadEv = new win.Event('beforeunload', { cancelable: true });
    win.dispatchEvent(cleanUnloadEv);
    assert.equal(cleanUnloadEv.defaultPrevented, false);

    // Auto-save fires automatically after zoom pan without clicking Save
    const beforeCount = savedPayloads.length;
    doc.getElementById('dm-zoom-in').click();
    await new Promise((resolve) => setTimeout(resolve, 820));
    assert.ok(savedPayloads.length > beforeCount, 'Debounced auto-save should persist Free viewport zoom changes');
});

test('UsimDesignMapGraph folder helpers normalize StudlyCase, detect similar folders, compose names, and preview paths', () => {
    const G = loadGraphHelpers();

    assert.equal(G.normalizeFolderName('sales/order-items'), 'Sales/OrderItems');
    assert.equal(G.normalizeFolderName('  catalog \\ sub_dir '), 'Catalog/SubDir');
    assert.equal(G.normalizeFolderName('../escape'), null);
    assert.equal(G.normalizeFolderName('123bad'), null);
    assert.equal(G.normalizeFolderName(''), '');

    assert.deepEqual({ ...G.findSimilarFolder('order', ['Orders', 'Billing']) }, { kind: 'similar', match: 'Orders' });
    assert.deepEqual({ ...G.findSimilarFolder('billing', ['Orders', 'Billing']) }, { kind: 'exact', match: 'Billing' });
    assert.equal(G.findSimilarFolder('Catalog', ['Orders', 'Billing']), null);

    const folders = JSON.parse(JSON.stringify(G.collectAvailableFolders(
        [
            { id: 's1', type: 'screen', origin: 'app', folder: 'Catalog', is_testing: false },
            { id: 'e1', type: 'enum', origin: 'app', folder: 'Catalog', is_testing: false },
            { id: 't1', type: 'screen', origin: 'app', folder: 'Testing', is_testing: true },
            { id: 'v1', type: 'screen', origin: 'vendor', folder: 'Admin', is_testing: false },
        ],
        ['Billing', 'Catalog'],
        { showTesting: false },
    )));
    assert.deepEqual(folders, [
        { name: 'Billing', count: 0, declared: true },
        { name: 'Catalog', count: 2, declared: true },
    ]);

    assert.equal(G.composeArtifactName('Catalog', 'ArticleStatus'), 'Catalog/ArticleStatus');
    assert.equal(G.composeArtifactName('Catalog', 'Catalog/ArticleStatus'), 'Catalog/ArticleStatus');
    assert.equal(G.composeArtifactName('', 'ArticleStatus'), 'ArticleStatus');

    const enumPrev = G.buildArtifactPreview('enum', 'Editorial', 'ArticleStatus');
    assert.equal(enumPrev.filePath, 'app/Enums/Editorial/ArticleStatus.php');
    assert.equal(enumPrev.namespace, 'App\\Enums\\Editorial\\ArticleStatus');

    const svcPrev = G.buildArtifactPreview('service', 'Billing', 'Invoice');
    assert.equal(svcPrev.filePath, 'app/Services/Billing/InvoiceService.php');
    assert.equal(svcPrev.namespace, 'App\\Services\\Billing\\InvoiceService');

    const crudEloqPrev = G.buildArtifactPreview('crud', 'Catalog', 'ProductManager', { driver: 'eloquent' });
    assert.equal(
        crudEloqPrev.filePath,
        'app/UI/Screens/Catalog/ProductManager.php (+ Model, Migration, Seeder, DTO, Request, Service, Repo)'
    );
    assert.equal(crudEloqPrev.namespace, 'App\\UI\\Screens\\Catalog\\ProductManager');

    assert.equal(G.slugifyEnumCase('En revisión'), 'EN_REVISION');
    assert.equal(G.suggestEnumValue('EN_REVISION', 'string', 0), 'en_revision');
    assert.equal(G.suggestEnumValue('HIGH', 'int', 2), '3');
});

test('UsimDesignMapGraph attaches Enums as auxiliary domain contracts in Layered metadata and Vertical Slice panels', () => {
    const G = loadGraphHelpers();
    const nodes = [
        { id: 'scr:art', type: 'screen', origin: 'app', folder: 'Editorial', label: 'Articles', meta: {} },
        { id: 'dto:art', type: 'dto', origin: 'app', folder: 'Editorial', label: 'ArticleDTO', meta: { properties: [{ name: 'status', type: 'ArticleStatus' }] } },
        { id: 'enum:status', type: 'enum', origin: 'app', folder: 'Editorial', label: 'ArticleStatus', meta: { backing_type: 'string', cases: [{ name: 'DRAFT', value: 'draft' }, { name: 'PUBLISHED', value: 'published' }] } },
        { id: 'svc:art', type: 'service', origin: 'app', folder: 'Editorial', label: 'ArticleService', meta: {} },
    ];
    const edges = [
        { id: 'e1', from: 'scr:art', to: 'svc:art', kind: 'calls', label: 'calls' },
        { id: 'e2', from: 'svc:art', to: 'dto:art', kind: 'uses_dto', label: 'uses DTO' },
        { id: 'e3', from: 'dto:art', to: 'enum:status', kind: 'uses_enum', label: 'uses Enum' },
    ];

    const contracts = G.computeContractsMetadata(nodes, edges);
    assert.deepEqual(Array.from(contracts.nodeContracts.get('dto:art').enums.map((e) => e.id)), ['enum:status']);

    const slice = G.computeVerticalSliceLayout(nodes, edges, { kind: 'node', id: 'scr:art' }, { vendorMode: 'hidden' });
    assert.equal(slice.sliceStats.dtos, 1);
    assert.equal(slice.sliceStats.enums, 1);
    assert.ok(slice.contractsPanels.some((p) => p.kind === 'enum'));
    const enumCard = slice.displayNodes.find((n) => n.id === 'enum:status');
    assert.ok(enumCard && enumCard.isSliceAuxCard);
    assert.deepEqual(Array.from(enumCard.sliceCases), ["DRAFT = 'draft'", "PUBLISHED = 'published'"]);
});

test('UsimDesignMapGraph CRUD visual field builder helpers serialize image aspects, string bounds/pattern, enums, and relations', () => {
    const G = loadGraphHelpers();

    assert.equal(G.getCrudFieldTypeCapabilities('image').supportsAspect, true);
    assert.equal(G.getCrudFieldTypeCapabilities('image').supportsLength, false);
    assert.equal(G.getCrudFieldTypeCapabilities('string').supportsLength, true);
    assert.equal(G.getCrudFieldTypeCapabilities('string').supportsPattern, true);
    assert.equal(G.getCrudFieldTypeCapabilities('bool').supportsNullable, false);
    assert.equal(G.getCrudFieldTypeCapabilities('many').supportsNullable, false);

    assert.equal(G.suggestFieldTypeFromName('cover'), 'image');
    assert.equal(G.suggestFieldTypeFromName('contactEmail'), 'email');
    assert.equal(G.suggestFieldTypeFromName('price'), 'float');
    assert.equal(G.suggestRelationFieldName('Catalog/CategoryService', 'one'), 'categoryId');
    assert.equal(G.suggestRelationFieldName('Catalog/Tag', 'many'), 'tagIds');

    const serialized = G.serializeCrudFieldsSpec([
        { name: 'cover', type: 'image', aspect: '16:9', nullable: true },
        { name: 'avatar', type: 'image', aspect: '1:1', nullable: true },
        { name: 'sku', type: 'string', minLength: '3', maxLength: '40', pattern: '^[A-Z0-9-]+$', unique: true },
        { name: 'status', type: 'enum', enumRef: 'Editorial/ArticleStatus' },
        { name: 'categoryId', type: 'one', relationTarget: 'Catalog/CategoryService' },
        { name: 'tagIds', type: 'many', relationTarget: 'Catalog/Tag' },
        { name: 'active', type: 'bool', nullable: true },
    ]);

    assert.deepEqual(Array.from(serialized.errors), []);
    assert.equal(
        serialized.spec,
        'cover:image(16:9)?,avatar:image(1:1)?,sku:string(40):min(3):pattern(^[A-Z0-9-]+$):unique,status:enum(Editorial/ArticleStatus),categoryId:one(Catalog/CategoryService),tagIds:many(Catalog/Tag),active:bool',
    );

    const invalid = G.serializeCrudFieldsSpec([
        { name: 'sku', type: 'string', minLength: '20', maxLength: '10' },
        { name: 'tone', type: 'enum', enumRef: '' },
        { name: 'ownerId', type: 'one', relationTarget: '' },
    ]);
    assert.equal(invalid.errors.length, 3);
    assert.ok(invalid.errors[0].includes('cannot exceed max length'));
});

test('DesignMap CRUD modal visual field builder wires contextual options for image, string, enum, and relations in DOM', async () => {
    const html = `<!DOCTYPE html><html><head></head><body>
        <input id="dm-search"><span id="dm-dirty-badge" hidden></span>
        <div id="dm-perspective-mode"><button data-perspective="layered"></button></div>
        <div id="dm-filters"></div><div id="dm-vendor-mode"></div>
        <button id="dm-toggle-folders"></button><button id="dm-collapse-all"></button><button id="dm-expand-all"></button>
        <button id="dm-toggle-testing"></button><button id="dm-toggle-spotlight"></button>
        <button id="dm-zoom-out"></button><button id="dm-zoom-in"></button><span id="dm-zoom-label"></span>
        <button id="dm-fit-btn"></button><button id="dm-autolayout-btn"></button><button id="dm-theme-toggle"></button>
        <button id="dm-refresh-btn"></button><button id="dm-save-btn"></button>
        <button id="dm-tool-select"></button><button id="dm-tool-connect"></button>
        <div id="dm-summary"></div>
        <button data-create="crud"></button>
        <main id="dm-stage"><div id="dm-slice-banner" hidden></div><div id="dm-world">
            <div id="dm-backdrop-layer"></div><div id="dm-groups-layer"></div>
            <svg id="dm-edges-svg"><defs></defs></svg>
            <div id="dm-nodes-layer"></div>
        </div><div id="dm-arch-bar"></div><div id="dm-hint-bar" hidden></div></main>
        <span id="dm-inspector-badge"></span><div id="dm-inspector-body"></div>
        <div id="dm-designer-modal" hidden></div><button id="dm-designer-back"></button>
        <span id="dm-designer-title"></span><a id="dm-designer-live-link"></a><iframe id="dm-designer-frame"></iframe>
        <div id="dm-scaffold-modal" hidden><div class="usim-dm-modal">
            <h3 id="dm-scaffold-title"></h3>
            <button id="dm-scaffold-close"></button><button id="dm-scaffold-cancel"></button>
            <button id="dm-scaffold-submit"></button><div id="dm-scaffold-fields"></div>
        </div></div>
        <div id="dm-toast" hidden></div>
    </body></html>`;

    const dom = new JSDOM(html, { runScripts: 'dangerously', url: 'http://localhost/design' });
    const win = dom.window;
    const doc = win.document;
    win.USIM_DESIGN_MAP_BOOT = { apiBase: '/api/map', studioUrl: '/studio', csrfToken: 't', extendTargets: [] };
    win.fetch = async () => ({
        ok: true,
        json: async () => ({
            nodes: [
                { id: 'enum:ArticleStatus', type: 'enum', origin: 'app', folder: 'Editorial', label: 'ArticleStatus', meta: { cases: [{ name: 'DRAFT', value: 'draft' }] } },
            ],
            edges: [],
            models: [
                { fqcn: 'App\\Models\\User', name: 'User', folder: '', ref: 'User', table: 'users', service_ref: null },
                { fqcn: 'App\\Models\\Catalog\\Category', name: 'Category', folder: 'Catalog', ref: 'Catalog/Category', table: 'categories', service_ref: 'Catalog/CategoryService' },
            ],
            folders: ['Catalog'],
            summary: {},
            has_saved_map: true,
            viewport: { x: 0, y: 0, zoom: 1 },
            view: { vendor_mode: 'hidden', group_by_folder: true, show_testing: false, spotlight: true },
            groups: {},
        }),
    });

    const stage = doc.getElementById('dm-stage');
    stage.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1200, height: 800 });

    const code = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-map.js'), 'utf8');
    const script = doc.createElement('script');
    script.textContent = code;
    doc.head.appendChild(script);
    await new Promise((resolve) => setTimeout(resolve, 25));

    // Open CRUD modal
    doc.querySelector('[data-create="crud"]').click();
    assert.equal(doc.getElementById('dm-scaffold-modal').hidden, false);
    assert.ok(doc.querySelector('.usim-dm-modal').classList.contains('is-extra-wide'));

    // Add a new field row for "cover" -> auto-suggests image & opens aspect chips
    doc.getElementById('dm-crud-add-field').click();
    const rows = () => Array.from(doc.querySelectorAll('#dm-crud-field-rows .usim-dm-fb-item'));
    const coverRow = rows()[rows().length - 1];
    const coverName = coverRow.querySelector('[data-fb="name"]');
    coverName.value = 'cover';
    coverName.dispatchEvent(new win.Event('input', { bubbles: true }));
    assert.equal(coverRow.querySelector('[data-fb="type"]').value, 'image');
    coverRow.querySelector('[data-aspect-preset="16:9"]').click();

    // Add an enum row and select Editorial/ArticleStatus
    doc.getElementById('dm-crud-add-field').click();
    const enumRow = rows()[rows().length - 1];
    const enumType = enumRow.querySelector('[data-fb="type"]');
    enumType.value = 'enum';
    enumType.dispatchEvent(new win.Event('change', { bubbles: true }));
    const enumSel = enumRow.querySelector('[data-fb-opt="enum_select"]');
    enumSel.value = 'Editorial/ArticleStatus';
    enumSel.dispatchEvent(new win.Event('change', { bubbles: true }));
    assert.equal(enumRow.querySelector('[data-fb="name"]').value, 'articleStatus');

    // Add a 1:N relation row and select User model
    doc.getElementById('dm-crud-add-field').click();
    const relRow = rows()[rows().length - 1];
    const relType = relRow.querySelector('[data-fb="type"]');
    relType.value = 'one';
    relType.dispatchEvent(new win.Event('change', { bubbles: true }));
    const relSel = relRow.querySelector('[data-fb-opt="rel_select"]');
    relSel.value = 'User';
    relSel.dispatchEvent(new win.Event('change', { bubbles: true }));
    assert.equal(relRow.querySelector('[data-fb="name"]').value, 'userId');

    const dsl = doc.getElementById('dm-crud-dsl-preview').textContent;
    assert.ok(dsl.includes('cover:image(16:9)'), `Expected cover:image(16:9) in ${dsl}`);
    assert.ok(dsl.includes('articleStatus:enum(Editorial/ArticleStatus)'), `Expected enum in ${dsl}`);
    assert.ok(dsl.includes('userId:one(User)'), `Expected 1:N User relation in ${dsl}`);
});

test('UsimDesignMapGraph computes UML Class Diagram and ERD Data Model layouts cleanly', () => {
    const G = loadGraphHelpers();

    const nodes = [
        {
            id: 'service:App\\Services\\Catalog\\ProductService',
            type: 'service',
            origin: 'app',
            folder: 'Catalog',
            label: 'ProductService',
            meta: {
                fqcn: 'App\\Services\\Catalog\\ProductService',
                properties: [{ name: 'repository', type: 'ProductRepositoryInterface', visibility: 'protected' }],
                methods: [{ name: 'list', visibility: 'public', params: '$search', return_type: 'Collection' }],
            },
        },
        {
            id: 'dto:App\\DTOs\\Catalog\\ProductDTO',
            type: 'dto',
            origin: 'app',
            folder: 'Catalog',
            label: 'ProductDTO',
            meta: {
                fqcn: 'App\\DTOs\\Catalog\\ProductDTO',
                properties: [{ name: 'sku', type: 'string', visibility: 'public' }],
                methods: [],
            },
        },
    ];
    const edges = [
        { id: 'e1', from: 'service:App\\Services\\Catalog\\ProductService', to: 'dto:App\\DTOs\\Catalog\\ProductDTO', kind: 'uses_dto', label: 'uses DTO' },
    ];
    const models = [
        {
            fqcn: 'App\\Models\\Catalog\\Category',
            name: 'Category',
            folder: 'Catalog',
            ref: 'Catalog/Category',
            table: 'categories',
            fillable: ['name'],
            casts: {},
            properties: [],
            methods: [],
            relations: [],
        },
        {
            fqcn: 'App\\Models\\Catalog\\Product',
            name: 'Product',
            folder: 'Catalog',
            ref: 'Catalog/Product',
            table: 'products',
            fillable: ['sku', 'name', 'category_id'],
            casts: { price: 'float' },
            properties: [],
            methods: [{ name: 'category', visibility: 'public', params: '', return_type: 'BelongsTo' }],
            relations: [{ kind: 'belongs_to', method: 'category', target_fqcn: 'App\\Models\\Catalog\\Category', arg1: 'category_id', line: 20 }],
        },
    ];

    const cls = G.computeClassDiagramLayout(nodes, edges, models, { vendorMode: 'hidden', showTesting: false });
    assert.equal(cls.displayNodes.length, 4);
    const prodCard = cls.displayNodes.find((n) => n.id === 'model:App\\Models\\Catalog\\Product');
    assert.ok(prodCard && prodCard.isUmlClassCard && prodCard.umlStereotype === '«model»');
    assert.ok(prodCard.umlAttrs.includes('+ sku'));
    assert.ok(cls.displayEdges.some((e) => e.from === prodCard.id && e.to === 'model:App\\Models\\Catalog\\Category' && e.label.includes('N..1')));

    const erd = G.computeDataModelLayout({
        tables: [
            { id: 'table:categories', table: 'categories', model_name: 'Category', folder: 'Catalog', origin: 'app', migrated: true, is_pivot: false, is_system: false, columns: [{ name: 'id', type: 'bigint', pk: true, fk: false, nullable: false }] },
            { id: 'table:products', table: 'products', model_name: 'Product', folder: 'Catalog', origin: 'app', migrated: true, is_pivot: false, is_system: false, columns: [{ name: 'id', type: 'bigint', pk: true, fk: false, nullable: false }, { name: 'category_id', type: 'bigint', pk: false, fk: true, fk_table: 'categories', nullable: false }] },
            { id: 'table:migrations', table: 'migrations', model_name: null, folder: '', origin: 'system', migrated: true, is_pivot: false, is_system: true, columns: [{ name: 'id', type: 'int', pk: true, fk: false, nullable: false }] },
        ],
        relations: [
            { id: 'erd:products-->categories:category_id', from: 'table:products', to: 'table:categories', kind: 'many_to_one', cardinality_from: 'N', cardinality_to: '1', label: 'category_id → id' },
        ],
    }, { vendorMode: 'hidden', showSystemTables: false });

    assert.equal(erd.displayNodes.length, 2, 'System tables should be hidden by default');
    assert.equal(erd.displayEdges.length, 1);
    assert.ok(erd.displayEdges[0].label.includes('N:1'));

    const erdWithSystem = G.computeDataModelLayout({
        tables: [
            { id: 'table:products', table: 'products', model_name: 'Product', folder: 'Catalog', origin: 'app', migrated: true, is_pivot: false, is_system: false, columns: [] },
            { id: 'table:migrations', table: 'migrations', model_name: null, folder: '', origin: 'system', migrated: true, is_pivot: false, is_system: true, columns: [] },
        ],
        relations: [],
    }, { vendorMode: 'hidden', showSystemTables: true });
    assert.equal(erdWithSystem.displayNodes.length, 2);
});

test('DesignMap switches to Classes and Data Model perspectives in DOM and inspects ERD tables', async () => {
    const html = `<!DOCTYPE html><html><head></head><body>
        <input id="dm-search"><span id="dm-dirty-badge" hidden></span>
        <div id="dm-perspective-mode">
            <button data-perspective="layered"></button>
            <button data-perspective="classes"></button>
            <button data-perspective="data_model"></button>
        </div>
        <div id="dm-filters"></div><div id="dm-vendor-mode"></div>
        <button id="dm-toggle-folders"></button><button id="dm-collapse-all"></button><button id="dm-expand-all"></button>
        <button id="dm-toggle-testing"></button><button id="dm-toggle-spotlight"></button>
        <button id="dm-zoom-out"></button><button id="dm-zoom-in"></button><span id="dm-zoom-label"></span>
        <button id="dm-fit-btn"></button><button id="dm-autolayout-btn"></button><button id="dm-theme-toggle"></button>
        <button id="dm-refresh-btn"></button><button id="dm-save-btn"></button>
        <button id="dm-tool-select"></button><button id="dm-tool-connect"></button>
        <div id="dm-summary"></div>
        <main id="dm-stage"><div id="dm-slice-banner" hidden></div><div id="dm-world">
            <div id="dm-backdrop-layer"></div><div id="dm-groups-layer"></div>
            <svg id="dm-edges-svg"><defs></defs></svg>
            <div id="dm-nodes-layer"></div>
        </div><div id="dm-arch-bar"></div><div id="dm-hint-bar" hidden></div></main>
        <span id="dm-inspector-badge"></span><div id="dm-inspector-body"></div>
        <div id="dm-designer-modal" hidden></div><button id="dm-designer-back"></button>
        <span id="dm-designer-title"></span><a id="dm-designer-live-link"></a><iframe id="dm-designer-frame"></iframe>
        <div id="dm-scaffold-modal" hidden></div><h3 id="dm-scaffold-title"></h3>
        <button id="dm-scaffold-close"></button><button id="dm-scaffold-cancel"></button>
        <button id="dm-scaffold-submit"></button><div id="dm-scaffold-fields"></div>
        <div id="dm-toast" hidden></div>
    </body></html>`;

    const dom = new JSDOM(html, { runScripts: 'dangerously', url: 'http://localhost/design' });
    const win = dom.window;
    const doc = win.document;
    win.USIM_DESIGN_MAP_BOOT = { apiBase: '/api/map', studioUrl: '/studio', csrfToken: 't', extendTargets: [] };
    win.fetch = async () => ({
        ok: true,
        json: async () => ({
            nodes: [
                { id: 'dto:P', type: 'dto', origin: 'app', folder: 'Catalog', label: 'ProductDTO', meta: { fqcn: 'App\\DTOs\\Catalog\\ProductDTO', properties: [{ name: 'name', type: 'string', visibility: 'public' }], methods: [] } },
            ],
            edges: [],
            models: [
                { fqcn: 'App\\Models\\Catalog\\Product', name: 'Product', folder: 'Catalog', ref: 'Catalog/Product', table: 'products', fillable: ['name'], casts: {}, properties: [], methods: [], relations: [] },
            ],
            data_model: {
                tables: [
                    { id: 'table:products', table: 'products', model_fqcn: 'App\\Models\\Catalog\\Product', model_name: 'Product', folder: 'Catalog', origin: 'app', migrated: true, is_pivot: false, is_system: false, columns: [{ name: 'id', type: 'bigint', pk: true, fk: false, nullable: false }, { name: 'name', type: 'varchar', pk: false, fk: false, unique: true, nullable: false }] },
                ],
                relations: [],
            },
            summary: {},
            has_saved_map: true,
            viewport: { x: 0, y: 0, zoom: 1 },
            view: { vendor_mode: 'hidden', group_by_folder: true, show_testing: false, spotlight: true },
            groups: {},
        }),
    });
    const stage = doc.getElementById('dm-stage');
    stage.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1200, height: 800 });

    const code = fs.readFileSync(path.resolve('packages/idei/usim/resources/assets/js/design-map.js'), 'utf8');
    const script = doc.createElement('script');
    script.textContent = code;
    doc.head.appendChild(script);
    await new Promise((resolve) => setTimeout(resolve, 25));

    // Switch to Classes view
    doc.querySelector('[data-perspective="classes"]').click();
    assert.equal(doc.querySelectorAll('.usim-dm-node.is-uml-class-card').length, 2);

    // Switch to Data Model view & inspect products table
    doc.querySelector('[data-perspective="data_model"]').click();
    const tblCard = doc.querySelector('.usim-dm-node.is-erd-table-card[data-node-id="table:products"]');
    assert.ok(tblCard, 'ERD table card should render');
    assert.ok(tblCard.textContent.includes('PK'));
    assert.ok(doc.getElementById('dm-toggle-system-tables'));

    tblCard.dispatchEvent(new win.MouseEvent('click', { bubbles: true, button: 0 }));
    assert.equal(doc.getElementById('dm-inspector-badge').textContent, 'table');
    assert.ok(doc.getElementById('dm-inspector-body').textContent.includes('name: varchar'));
});
