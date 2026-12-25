(function (globalScope) {
    'use strict';

    const NODE_WIDTH = 230;
    const NODE_HEIGHT = 76;
    const GROUP_CARD_WIDTH = 240;
    const GROUP_CARD_HEIGHT = 82;
    const COLUMN_X = {
        screen: 60,
        request: 430,
        dto: 430,
        service: 810,
        provider: 1180,
        repository: 1560,
        datastore: 1940,
    };
    const LEGACY_COLUMN_X = {
        screen: 60,
        request: 400,
        dto: 400,
        service: 740,
        provider: 1080,
        repository: 1420,
        datastore: 1760,
    };

    function isVendorNode(node) {
        return Boolean(node && (node.origin === 'vendor' || node.meta?.origin === 'vendor'));
    }

    function computeEdgePath(fromNode, toNode) {
        const w1 = Number(fromNode.width) || NODE_WIDTH;
        const h1 = Number(fromNode.height) || NODE_HEIGHT;
        const w2 = Number(toNode.width) || NODE_WIDTH;
        const h2 = Number(toNode.height) || NODE_HEIGHT;

        const x1 = Number(fromNode.x) + w1;
        const y1 = Number(fromNode.y) + h1 / 2;
        const x2 = Number(toNode.x);
        const y2 = Number(toNode.y) + h2 / 2;

        if (x2 < x1 - 40) {
            const lx1 = Number(fromNode.x);
            const lx2 = Number(toNode.x) + w2;
            const dx = Math.max(60, Math.abs(lx2 - lx1) * 0.45);
            const d = `M ${lx1} ${y1} C ${lx1 - dx} ${y1}, ${lx2 + dx} ${y2}, ${lx2} ${y2}`;
            return {
                d,
                mx: (lx1 + lx2) / 2,
                my: (y1 + y2) / 2,
            };
        }

        const dx = Math.max(60, Math.abs(x2 - x1) * 0.45);
        const d = `M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}`;
        return {
            d,
            mx: (x1 + x2) / 2,
            my: (y1 + y2) / 2,
        };
    }

    function filterGraph(nodes, edges, activeLayers, searchTerm, options = {}) {
        const opts = options || {};
        const vendorMode = opts.vendorMode || 'all';
        const showTesting = opts.showTesting !== undefined ? Boolean(opts.showTesting) : true;
        const query = String(searchTerm || '').trim().toLowerCase();

        const allNodes = nodes || [];
        const allEdges = edges || [];
        const byId = new Map(allNodes.map((n) => [n.id, n]));

        // Determine vendor nodes referenced directly by non-vendor, non-datastore app nodes.
        const referencedVendorIds = new Set();
        if (vendorMode === 'referenced') {
            allEdges.forEach((e) => {
                const a = byId.get(e.from);
                const b = byId.get(e.to);
                if (!a || !b) return;
                if (!showTesting && (a.is_testing || b.is_testing)) return;
                const aVendor = isVendorNode(a);
                const bVendor = isVendorNode(b);
                if (!aVendor && bVendor && a.type !== 'datastore') {
                    referencedVendorIds.add(b.id);
                } else if (aVendor && !bVendor && b.type !== 'datastore') {
                    referencedVendorIds.add(a.id);
                }
            });
        }

        const visibleNodes = allNodes.filter((n) => {
            if (!showTesting && n.is_testing) return false;
            if (activeLayers && !activeLayers.has(n.type)) return false;

            if (isVendorNode(n)) {
                if (vendorMode === 'hidden') return false;
                if (vendorMode === 'referenced' && !referencedVendorIds.has(n.id)) return false;
            }

            if (!query) return true;
            const haystack = [
                n.label,
                n.subtitle,
                n.relative_file,
                n.type,
                n.folder,
                n.origin,
                ...(n.meta?.tables || []),
            ].filter(Boolean).join(' ').toLowerCase();
            return haystack.includes(query);
        });

        const visibleIds = new Set(visibleNodes.map((n) => n.id));
        const visibleEdges = allEdges.filter((e) => visibleIds.has(e.from) && visibleIds.has(e.to));
        return { nodes: visibleNodes, edges: visibleEdges };
    }

    function summarizeBundleLabel(bucket) {
        const labels = [];
        bucket.forEach((e) => {
            const lbl = String(e.label || e.kind || 'uses').trim();
            if (lbl && !labels.includes(lbl)) {
                labels.push(lbl);
            }
        });
        if (labels.length === 0) return `${bucket.length} relations`;
        const head = labels.slice(0, 2).join(', ');
        return `${head} (${bucket.length})`;
    }

    function buildDisplayGraph(nodes, edges, options = {}) {
        const opts = options || {};
        const groupByFolder = opts.groupByFolder !== undefined ? Boolean(opts.groupByFolder) : true;
        const groupState = opts.groupState || {};
        const autoCollapseMin = Number.isFinite(opts.autoCollapseMin) ? Number(opts.autoCollapseMin) : 2;

        const inputNodes = nodes || [];
        const inputEdges = edges || [];
        const nodeById = new Map(inputNodes.map((n) => [n.id, n]));
        const nodeToDisplayId = new Map();

        if (!groupByFolder) {
            inputNodes.forEach((n) => nodeToDisplayId.set(n.id, n.id));
            const displayEdges = inputEdges.map((e) => ({
                ...e,
                bundled: false,
                count: 1,
                underlyingEdges: [e],
                involvesVendor: isVendorNode(nodeById.get(e.from)) || isVendorNode(nodeById.get(e.to)),
            }));
            return {
                displayNodes: inputNodes.map((n) => ({ ...n })),
                displayEdges,
                groups: [],
                nodeToDisplayId,
            };
        }

        const buckets = new Map();
        const ungrouped = [];

        inputNodes.forEach((n) => {
            if (n.folder && n.group_id) {
                if (!buckets.has(n.group_id)) {
                    buckets.set(n.group_id, []);
                }
                buckets.get(n.group_id).push(n);
            } else {
                ungrouped.push(n);
            }
        });

        const displayNodes = [];
        const groups = [];
        const displayById = new Map();

        ungrouped.forEach((n) => {
            const copy = { ...n };
            displayNodes.push(copy);
            displayById.set(copy.id, copy);
            nodeToDisplayId.set(n.id, n.id);
        });

        buckets.forEach((members, groupId) => {
            const first = members[0];
            const explicit = groupState[groupId];
            const collapsed = typeof explicit?.collapsed === 'boolean'
                ? explicit.collapsed
                : members.length >= autoCollapseMin;
            const origin = first.origin || 'app';
            const type = first.type;
            const folder = first.folder;
            const memberIds = members.map((m) => m.id);

            let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
            members.forEach((m) => {
                minX = Math.min(minX, Number(m.x) || 0);
                minY = Math.min(minY, Number(m.y) || 0);
                maxX = Math.max(maxX, Number(m.x) || 0);
                maxY = Math.max(maxY, Number(m.y) || 0);
            });

            if (collapsed) {
                const gx = Number.isFinite(explicit?.x) ? Number(explicit.x) : minX;
                const gy = Number.isFinite(explicit?.y) ? Number(explicit.y) : minY;
                const plural = members.length === 1 ? type : `${type}s`;
                const pkgNode = {
                    id: groupId,
                    isGroup: true,
                    collapsed: true,
                    type,
                    origin,
                    folder,
                    label: folder,
                    subtitle: `${members.length} ${plural}`,
                    memberIds,
                    members,
                    x: gx,
                    y: gy,
                    width: GROUP_CARD_WIDTH,
                    height: GROUP_CARD_HEIGHT,
                    meta: {
                        origin,
                        folder,
                        count: members.length,
                    },
                };
                displayNodes.push(pkgNode);
                displayById.set(groupId, pkgNode);
                members.forEach((m) => nodeToDisplayId.set(m.id, groupId));
                groups.push({
                    id: groupId,
                    type,
                    origin,
                    folder,
                    collapsed: true,
                    memberIds,
                    members,
                    x: gx,
                    y: gy,
                    width: GROUP_CARD_WIDTH,
                    height: GROUP_CARD_HEIGHT,
                });
            } else {
                members.forEach((m) => {
                    const copy = { ...m };
                    displayNodes.push(copy);
                    displayById.set(copy.id, copy);
                    nodeToDisplayId.set(m.id, m.id);
                });
                const padX = 22;
                const padTop = 36;
                const padBottom = 18;
                groups.push({
                    id: groupId,
                    type,
                    origin,
                    folder,
                    collapsed: false,
                    memberIds,
                    members,
                    x: minX - padX,
                    y: minY - padTop,
                    width: (maxX + NODE_WIDTH) - minX + padX * 2,
                    height: (maxY + NODE_HEIGHT) - minY + padTop + padBottom,
                });
            }
        });

        const edgeBuckets = new Map();
        inputEdges.forEach((e) => {
            const from = nodeToDisplayId.get(e.from) || e.from;
            const to = nodeToDisplayId.get(e.to) || e.to;
            if (from === to) return;
            const key = `${from}-->${to}`;
            if (!edgeBuckets.has(key)) {
                edgeBuckets.set(key, []);
            }
            edgeBuckets.get(key).push(e);
        });

        const displayEdges = [];
        edgeBuckets.forEach((bucket, key) => {
            const first = bucket[0];
            const from = nodeToDisplayId.get(first.from) || first.from;
            const to = nodeToDisplayId.get(first.to) || first.to;
            const involvesVendor = isVendorNode(displayById.get(from))
                || isVendorNode(displayById.get(to))
                || bucket.some((e) => isVendorNode(nodeById.get(e.from)) || isVendorNode(nodeById.get(e.to)));

            if (bucket.length === 1) {
                displayEdges.push({
                    ...first,
                    from,
                    to,
                    bundled: false,
                    count: 1,
                    underlyingEdges: bucket,
                    involvesVendor,
                });
            } else {
                displayEdges.push({
                    id: `bundle:${key}`,
                    from,
                    to,
                    kind: 'bundle',
                    bundled: true,
                    count: bucket.length,
                    label: summarizeBundleLabel(bucket),
                    default_label: summarizeBundleLabel(bucket),
                    manual: bucket.some((e) => e.manual),
                    underlyingEdges: bucket,
                    involvesVendor,
                });
            }
        });

        return { displayNodes, displayEdges, groups, nodeToDisplayId };
    }

    function computeFocusSet(selectedNodeId, selectedGroupId, displayNodes, displayEdges, groups) {
        const nodeIds = new Set();
        const groupIds = new Set();
        const edgeIds = new Set();

        if (!selectedNodeId && !selectedGroupId) {
            return { active: false, nodeIds, groupIds, edgeIds };
        }

        const groupById = new Map((groups || []).map((g) => [g.id, g]));
        const memberToGroupId = new Map();
        (groups || []).forEach((g) => {
            (g.memberIds || []).forEach((mid) => memberToGroupId.set(mid, g.id));
        });

        if (selectedGroupId) {
            const group = groupById.get(selectedGroupId);
            groupIds.add(selectedGroupId);
            if (group && group.collapsed) {
                nodeIds.add(selectedGroupId);
            } else if (group) {
                group.memberIds.forEach((mid) => nodeIds.add(mid));
            }
        } else if (selectedNodeId) {
            nodeIds.add(selectedNodeId);
            const gId = memberToGroupId.get(selectedNodeId);
            if (gId) groupIds.add(gId);
            if (groupById.has(selectedNodeId)) groupIds.add(selectedNodeId);
        }

        const seedNodes = new Set(nodeIds);
        (displayEdges || []).forEach((e) => {
            if (seedNodes.has(e.from) || seedNodes.has(e.to)) {
                edgeIds.add(e.id);
                nodeIds.add(e.from);
                nodeIds.add(e.to);
            }
        });

        nodeIds.forEach((nid) => {
            const gId = memberToGroupId.get(nid);
            if (gId) groupIds.add(gId);
            if (groupById.has(nid)) groupIds.add(nid);
        });

        return { active: true, nodeIds, groupIds, edgeIds };
    }

    function applyAutoLayout(nodes, options = {}) {
        const input = nodes || [];
        if (!options || !options.groupByFolder) {
            const rowCounts = {};
            return input.map((n) => {
                const col = n.type === 'dto' ? 'dto' : n.type;
                const x = LEGACY_COLUMN_X[col] !== undefined ? LEGACY_COLUMN_X[col] : 740;
                const idx = rowCounts[col] || 0;
                rowCounts[col] = idx + 1;
                return {
                    ...n,
                    x,
                    y: 80 + idx * 130,
                };
            });
        }

        const groupState = options.groupState || {};
        const autoCollapseMin = Number.isFinite(options.autoCollapseMin) ? Number(options.autoCollapseMin) : 2;
        const onGroupPositions = typeof options.onGroupPositions === 'function' ? options.onGroupPositions : null;
        const colBuckets = {};

        input.forEach((n) => {
            const col = n.type === 'dto' ? 'dto' : n.type;
            if (!colBuckets[col]) colBuckets[col] = { ungrouped: [], groups: new Map() };
            if (n.folder && n.group_id) {
                if (!colBuckets[col].groups.has(n.group_id)) {
                    colBuckets[col].groups.set(n.group_id, []);
                }
                colBuckets[col].groups.get(n.group_id).push(n);
            } else {
                colBuckets[col].ungrouped.push(n);
            }
        });

        const posById = new Map();
        const groupPositions = {};

        Object.keys(colBuckets).forEach((col) => {
            const baseX = COLUMN_X[col] !== undefined ? COLUMN_X[col] : 810;
            let cursorY = 80;

            const bucket = colBuckets[col];
            bucket.ungrouped.forEach((n) => {
                posById.set(n.id, { x: baseX, y: cursorY });
                cursorY += 108;
            });

            bucket.groups.forEach((members, groupId) => {
                const explicit = groupState[groupId];
                const collapsed = typeof explicit?.collapsed === 'boolean'
                    ? explicit.collapsed
                    : members.length >= autoCollapseMin;

                if (collapsed) {
                    groupPositions[groupId] = { x: baseX, y: cursorY };
                    members.forEach((m, idx) => {
                        posById.set(m.id, { x: baseX, y: cursorY + idx * 2 });
                    });
                    cursorY += 126;
                } else {
                    const useTwoCols = members.length >= 4;
                    const cols = useTwoCols ? 2 : 1;
                    const topPad = 42;
                    members.forEach((m, idx) => {
                        const r = Math.floor(idx / cols);
                        const c = idx % cols;
                        posById.set(m.id, {
                            x: baseX + 20 + c * (NODE_WIDTH + 20),
                            y: cursorY + topPad + r * (NODE_HEIGHT + 22),
                        });
                    });
                    const rows = Math.ceil(members.length / cols);
                    groupPositions[groupId] = { x: baseX, y: cursorY };
                    cursorY += topPad + rows * (NODE_HEIGHT + 22) + 42;
                }
            });
        });

        if (onGroupPositions) {
            onGroupPositions(groupPositions);
        }

        return input.map((n) => {
            const pos = posById.get(n.id);
            return pos ? { ...n, x: pos.x, y: pos.y } : { ...n };
        });
    }

    globalScope.UsimDesignMapGraph = {
        computeEdgePath,
        filterGraph,
        buildDisplayGraph,
        computeFocusSet,
        applyAutoLayout,
    };

    if (typeof document === 'undefined' || !globalScope.USIM_DESIGN_MAP_BOOT) {
        return;
    }

    const boot = globalScope.USIM_DESIGN_MAP_BOOT;
    const SVG_NS = 'http://www.w3.org/2000/svg';

    const state = {
        nodes: [],
        edges: [],
        edgeLabelOverrides: {},
        manualEdges: [],
        manualStores: [],
        viewport: { x: 40, y: 40, zoom: 0.9 },
        view: {
            vendor_mode: 'referenced',
            group_by_folder: true,
            show_testing: false,
            spotlight: true,
        },
        groups: {},
        activeLayers: new Set(['screen', 'request', 'dto', 'service', 'provider', 'repository', 'datastore']),
        search: '',
        selectedNodeId: null,
        selectedGroupId: null,
        selectedEdgeId: null,
        lastDisplay: { displayNodes: [], displayEdges: [], groups: [], nodeToDisplayId: new Map() },
        tool: 'select',
        connectFromId: null,
        dirty: false,
        activeScaffoldKind: null,
        hasSavedMap: false,
    };

    const el = {
        search: document.getElementById('dm-search'),
        dirtyBadge: document.getElementById('dm-dirty-badge'),
        filters: document.getElementById('dm-filters'),
        vendorMode: document.getElementById('dm-vendor-mode'),
        toggleFolders: document.getElementById('dm-toggle-folders'),
        collapseAll: document.getElementById('dm-collapse-all'),
        expandAll: document.getElementById('dm-expand-all'),
        toggleTesting: document.getElementById('dm-toggle-testing'),
        toggleSpotlight: document.getElementById('dm-toggle-spotlight'),
        zoomOut: document.getElementById('dm-zoom-out'),
        zoomIn: document.getElementById('dm-zoom-in'),
        zoomLabel: document.getElementById('dm-zoom-label'),
        fitBtn: document.getElementById('dm-fit-btn'),
        autoLayoutBtn: document.getElementById('dm-autolayout-btn'),
        themeToggle: document.getElementById('dm-theme-toggle'),
        refreshBtn: document.getElementById('dm-refresh-btn'),
        saveBtn: document.getElementById('dm-save-btn'),
        toolSelect: document.getElementById('dm-tool-select'),
        toolConnect: document.getElementById('dm-tool-connect'),
        summary: document.getElementById('dm-summary'),
        stage: document.getElementById('dm-stage'),
        world: document.getElementById('dm-world'),
        groupsLayer: document.getElementById('dm-groups-layer'),
        edgesSvg: document.getElementById('dm-edges-svg'),
        nodesLayer: document.getElementById('dm-nodes-layer'),
        hintBar: document.getElementById('dm-hint-bar'),
        inspectorBadge: document.getElementById('dm-inspector-badge'),
        inspectorBody: document.getElementById('dm-inspector-body'),
        designerModal: document.getElementById('dm-designer-modal'),
        designerBack: document.getElementById('dm-designer-back'),
        designerTitle: document.getElementById('dm-designer-title'),
        designerLiveLink: document.getElementById('dm-designer-live-link'),
        designerFrame: document.getElementById('dm-designer-frame'),
        scaffoldModal: document.getElementById('dm-scaffold-modal'),
        scaffoldTitle: document.getElementById('dm-scaffold-title'),
        scaffoldClose: document.getElementById('dm-scaffold-close'),
        scaffoldCancel: document.getElementById('dm-scaffold-cancel'),
        scaffoldSubmit: document.getElementById('dm-scaffold-submit'),
        scaffoldFields: document.getElementById('dm-scaffold-fields'),
        toast: document.getElementById('dm-toast'),
    };

    let toastTimer = null;
    function showToast(msg, type = 'info') {
        if (!el.toast) return;
        el.toast.textContent = msg;
        el.toast.className = `usim-dm-toast is-${type}`;
        el.toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { el.toast.hidden = true; }, 3800);
    }

    function markDirty() {
        state.dirty = true;
        el.dirtyBadge.hidden = false;
        el.saveBtn.disabled = false;
    }

    function clearDirty() {
        state.dirty = false;
        el.dirtyBadge.hidden = true;
        el.saveBtn.disabled = true;
    }

    async function apiFetch(path, options = {}) {
        const headers = {
            Accept: 'application/json',
            ...(options.body ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': boot.csrfToken } : {}),
            ...(options.headers || {}),
        };
        const resp = await fetch(`${boot.apiBase}${path}`, { ...options, headers });
        const data = await resp.json().catch(() => ({}));
        if (!resp.ok) {
            throw new Error(data.error || `Request failed (${resp.status})`);
        }
        return data;
    }

    function syncViewControls() {
        el.vendorMode?.querySelectorAll('[data-vendor-mode]').forEach((btn) => {
            btn.classList.toggle('is-active', btn.getAttribute('data-vendor-mode') === state.view.vendor_mode);
        });
        el.toggleFolders?.classList.toggle('is-active', Boolean(state.view.group_by_folder));
        el.toggleTesting?.classList.toggle('is-active', Boolean(state.view.show_testing));
        el.toggleSpotlight?.classList.toggle('is-active', Boolean(state.view.spotlight));
    }

    function runFolderAutoLayout() {
        const updatedGroupPos = {};
        state.nodes = applyAutoLayout(state.nodes, {
            groupByFolder: state.view.group_by_folder,
            groupState: state.groups,
            autoCollapseMin: 2,
            onGroupPositions: (positions) => {
                Object.assign(updatedGroupPos, positions);
            },
        });
        Object.entries(updatedGroupPos).forEach(([gid, pos]) => {
            state.groups[gid] = { ...(state.groups[gid] || {}), x: pos.x, y: pos.y };
        });
    }

    function applyGraphData(data, preserveViewport = false) {
        state.nodes = Array.isArray(data.nodes) ? data.nodes : [];
        state.edges = Array.isArray(data.edges) ? data.edges : [];
        state.hasSavedMap = Boolean(data.has_saved_map);

        if (data.view && typeof data.view === 'object') {
            state.view = {
                vendor_mode: ['hidden', 'referenced', 'all'].includes(data.view.vendor_mode) ? data.view.vendor_mode : 'referenced',
                group_by_folder: data.view.group_by_folder !== undefined ? Boolean(data.view.group_by_folder) : true,
                show_testing: Boolean(data.view.show_testing),
                spotlight: data.view.spotlight !== undefined ? Boolean(data.view.spotlight) : true,
            };
        }
        state.groups = data.groups && typeof data.groups === 'object' ? { ...data.groups } : {};

        state.manualEdges = state.edges.filter((e) => e.manual).map((e) => ({
            id: e.id,
            from: e.from,
            to: e.to,
            label: e.default_label || e.label,
            kind: e.kind || 'manual',
        }));
        state.manualStores = state.nodes.filter((n) => n.manual).map((n) => ({
            id: n.id,
            label: n.label,
            subtitle: n.subtitle || '',
            store_kind: n.meta?.store_kind || 'external',
            connection: n.meta?.connection || '',
            offline: Boolean(n.meta?.offline),
            ephemeral: Boolean(n.meta?.ephemeral),
            x: n.x,
            y: n.y,
        }));
        state.edgeLabelOverrides = {};
        state.edges.forEach((e) => {
            if (!e.manual && e.label && e.label !== e.default_label) {
                state.edgeLabelOverrides[e.id] = e.label;
            }
        });

        if (!state.hasSavedMap) {
            runFolderAutoLayout();
        }

        if (!preserveViewport && data.viewport) {
            state.viewport = {
                x: Number(data.viewport.x) || 0,
                y: Number(data.viewport.y) || 0,
                zoom: Number(data.viewport.zoom) || 1,
            };
        }

        syncViewControls();
        renderSummary(data.summary || {});
        applyViewportTransform();
        renderGraph();
        renderInspector();
    }

    async function loadGraph(preserveViewport = false) {
        const data = await apiFetch('');
        applyGraphData(data, preserveViewport);
        clearDirty();
        if (!data.has_saved_map && !preserveViewport) {
            fitToView();
        }
    }

    function renderSummary(summary) {
        const rows = [
            ['Screens', summary.screen || 0],
            ['Requests', summary.request || 0],
            ['DTOs', summary.dto || 0],
            ['Services', summary.service || 0],
            ['Providers', summary.provider || 0],
            ['Repositories', summary.repository || 0],
            ['Data Stores', summary.datastore || 0],
            ['Vendor', summary.vendor || 0],
            ['Testing', summary.testing || 0],
            ['Relations', summary.edges || 0],
        ];
        el.summary.innerHTML = rows.map(([k, v]) => `<div>${k}: <strong>${v}</strong></div>`).join('');
    }

    function applyViewportTransform() {
        const zoom = state.viewport.zoom;
        el.world.style.transform = `translate(${state.viewport.x}px, ${state.viewport.y}px) scale(${zoom})`;
        el.world.classList.toggle('is-lod-low', zoom < 0.58);
        el.world.classList.toggle('is-lod-far', zoom < 0.35);
        el.zoomLabel.textContent = `${Math.round(zoom * 100)}%`;
    }

    function fitToView() {
        const items = state.lastDisplay.displayNodes.length > 0 ? state.lastDisplay.displayNodes : state.nodes;
        if (items.length === 0) return;
        let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
        items.forEach((n) => {
            const w = Number(n.width) || NODE_WIDTH;
            const h = Number(n.height) || NODE_HEIGHT;
            minX = Math.min(minX, n.x);
            minY = Math.min(minY, n.y);
            maxX = Math.max(maxX, n.x + w);
            maxY = Math.max(maxY, n.y + h);
        });
        const pad = 70;
        const rect = el.stage.getBoundingClientRect();
        const w = Math.max(100, maxX - minX + pad * 2);
        const h = Math.max(100, maxY - minY + pad * 2);
        const zoom = Math.max(0.25, Math.min(1.25, Math.min(rect.width / w, rect.height / h)));
        state.viewport.zoom = zoom;
        state.viewport.x = (rect.width - w * zoom) / 2 - (minX - pad) * zoom;
        state.viewport.y = (rect.height - h * zoom) / 2 - (minY - pad) * zoom;
        applyViewportTransform();
    }

    function toggleGroupCollapse(groupId, nextCollapsed) {
        const group = state.lastDisplay.groups.find((g) => g.id === groupId);
        if (!group) return;

        const entry = { ...(state.groups[groupId] || {}) };
        if (nextCollapsed) {
            entry.collapsed = true;
            entry.x = Math.round(group.x + (group.collapsed ? 0 : 22));
            entry.y = Math.round(group.y + (group.collapsed ? 0 : 36));
        } else {
            entry.collapsed = false;
            // Arrange members cleanly in a mini-grid near the collapsed card position
            const members = state.nodes.filter((n) => n.group_id === groupId);
            const originX = Number.isFinite(entry.x) ? Number(entry.x) : group.x;
            const originY = Number.isFinite(entry.y) ? Number(entry.y) : group.y;
            const xs = new Set(members.map((m) => Math.round(m.x)));
            const ys = new Set(members.map((m) => Math.round(m.y)));
            if (members.length > 1 && (xs.size === 1 && ys.size <= 2 || Math.abs(Math.max(...ys) - Math.min(...ys)) < 16)) {
                const cols = members.length >= 4 ? 2 : 1;
                members.forEach((m, idx) => {
                    const r = Math.floor(idx / cols);
                    const c = idx % cols;
                    m.x = Math.round(originX + 20 + c * (NODE_WIDTH + 20));
                    m.y = Math.round(originY + 36 + r * (NODE_HEIGHT + 22));
                });
            }
        }
        state.groups[groupId] = entry;
        if (nextCollapsed && state.selectedNodeId && group.memberIds.includes(state.selectedNodeId)) {
            state.selectedNodeId = null;
            state.selectedGroupId = groupId;
        }
        markDirty();
        renderGraph();
        renderInspector();
    }

    function setAllGroupsCollapsed(collapsed) {
        const filtered = filterGraph(state.nodes, state.edges, state.activeLayers, state.search, {
            vendorMode: state.view.vendor_mode,
            showTesting: state.view.show_testing,
        });
        const seen = new Set();
        filtered.nodes.forEach((n) => {
            if (n.group_id && !seen.has(n.group_id)) {
                seen.add(n.group_id);
                state.groups[n.group_id] = { ...(state.groups[n.group_id] || {}), collapsed };
            }
        });
        if (collapsed && state.selectedNodeId) {
            state.selectedNodeId = null;
        }
        markDirty();
        renderGraph();
        renderInspector();
    }

    function renderGraph() {
        const filtered = filterGraph(state.nodes, state.edges, state.activeLayers, state.search, {
            vendorMode: state.view.vendor_mode,
            showTesting: state.view.show_testing,
        });
        const display = buildDisplayGraph(filtered.nodes, filtered.edges, {
            groupByFolder: state.view.group_by_folder,
            groupState: state.groups,
            autoCollapseMin: 2,
        });
        state.lastDisplay = display;

        const nodeMap = new Map(display.displayNodes.map((n) => [n.id, n]));
        const focus = computeFocusSet(
            state.selectedNodeId,
            state.selectedGroupId,
            display.displayNodes,
            display.displayEdges,
            display.groups,
        );
        const spotlightActive = Boolean(state.view.spotlight && focus.active);
        el.world.classList.toggle('is-spotlight-mode', spotlightActive);

        // Expanded UML Package Frames
        el.groupsLayer.innerHTML = '';
        display.groups.forEach((group) => {
            if (group.collapsed) return;
            const frame = document.createElement('div');
            frame.className = `usim-dm-group-frame is-type-${group.type}`;
            if (group.origin === 'vendor') frame.classList.add('is-vendor');
            if (state.selectedGroupId === group.id) frame.classList.add('is-selected');
            if (focus.groupIds.has(group.id)) frame.classList.add('is-focused');
            frame.dataset.groupId = group.id;
            frame.style.left = `${group.x}px`;
            frame.style.top = `${group.y}px`;
            frame.style.width = `${group.width}px`;
            frame.style.height = `${group.height}px`;

            const tab = document.createElement('div');
            tab.className = 'usim-dm-group-tab';
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'usim-dm-pkg-toggle';
            toggle.title = 'Collapse package';
            toggle.textContent = '▾';
            toggle.addEventListener('pointerdown', (ev) => ev.stopPropagation());
            toggle.addEventListener('click', (ev) => {
                ev.stopPropagation();
                toggleGroupCollapse(group.id, true);
            });

            const nameSpan = document.createElement('span');
            nameSpan.textContent = `📁 ${group.folder}`;
            const countSpan = document.createElement('span');
            countSpan.className = 'usim-dm-group-count';
            countSpan.textContent = `(${group.memberIds.length})`;

            tab.append(toggle, nameSpan, countSpan);
            if (group.origin === 'vendor') {
                const pill = document.createElement('span');
                pill.className = 'usim-dm-pill is-vendor-pill';
                pill.textContent = '«vendor»';
                tab.appendChild(pill);
            }

            wireExpandedGroupDrag(tab, frame, group);
            frame.appendChild(tab);
            el.groupsLayer.appendChild(frame);
        });

        // Edges
        Array.from(el.edgesSvg.querySelectorAll('.usim-dm-edge-group')).forEach((g) => g.remove());
        display.displayEdges.forEach((edge) => {
            const fromNode = nodeMap.get(edge.from);
            const toNode = nodeMap.get(edge.to);
            if (!fromNode || !toNode) return;

            const g = document.createElementNS(SVG_NS, 'g');
            g.setAttribute('class', 'usim-dm-edge-group');
            g.dataset.edgeId = edge.id;
            if (edge.manual) g.classList.add('is-manual');
            if (edge.involvesVendor) g.classList.add('is-vendor-edge');
            if (edge.bundled) g.classList.add('is-bundled');
            if (state.selectedEdgeId === edge.id) g.classList.add('is-selected');
            if (focus.edgeIds.has(edge.id)) {
                g.classList.add('is-highlighted', 'is-focused');
            }

            const { d, mx, my } = computeEdgePath(fromNode, toNode);
            const hit = document.createElementNS(SVG_NS, 'path');
            hit.setAttribute('class', 'usim-dm-edge-hit');
            hit.setAttribute('d', d);

            const path = document.createElementNS(SVG_NS, 'path');
            path.setAttribute('class', 'usim-dm-edge-path');
            path.setAttribute('d', d);

            const label = edge.label || '';
            g.append(hit, path);

            if (label) {
                const bgW = Math.max(40, label.length * 6.6 + 12);
                const rect = document.createElementNS(SVG_NS, 'rect');
                rect.setAttribute('class', 'usim-dm-edge-label-bg');
                rect.setAttribute('x', String(mx - bgW / 2));
                rect.setAttribute('y', String(my - 9));
                rect.setAttribute('width', String(bgW));
                rect.setAttribute('height', '18');
                rect.setAttribute('rx', '9');

                const text = document.createElementNS(SVG_NS, 'text');
                text.setAttribute('class', 'usim-dm-edge-label-text');
                text.setAttribute('x', String(mx));
                text.setAttribute('y', String(my + 3.5));
                text.setAttribute('text-anchor', 'middle');
                text.textContent = label;
                g.append(rect, text);
            }

            g.addEventListener('click', (ev) => {
                ev.stopPropagation();
                state.selectedEdgeId = edge.id;
                state.selectedNodeId = null;
                state.selectedGroupId = null;
                renderGraph();
                renderInspector();
            });

            el.edgesSvg.appendChild(g);
        });

        // Nodes & Collapsed Package Cards
        el.nodesLayer.innerHTML = '';
        display.displayNodes.forEach((node) => {
            const card = document.createElement('div');
            card.className = `usim-dm-node is-type-${node.type}`;
            if (isVendorNode(node)) card.classList.add('is-vendor');
            if (node.isGroup && node.collapsed) card.classList.add('is-group-collapsed');
            if (node.meta?.ephemeral) card.classList.add('is-ephemeral');
            if (node.meta?.offline) card.classList.add('is-offline');
            if (state.selectedNodeId === node.id || (node.isGroup && state.selectedGroupId === node.id)) {
                card.classList.add('is-selected');
            }
            if (focus.nodeIds.has(node.id)) card.classList.add('is-focused');
            card.dataset.nodeId = node.id;
            card.style.left = `${node.x}px`;
            card.style.top = `${node.y}px`;

            if (node.isGroup && node.collapsed) {
                const pkgTab = document.createElement('div');
                pkgTab.className = 'usim-dm-node-pkg-tab';
                pkgTab.textContent = `📁 ${node.type}`;

                const head = document.createElement('div');
                head.className = 'usim-dm-node-head';
                const left = document.createElement('span');
                left.className = 'usim-dm-node-type';
                left.textContent = 'package';
                head.appendChild(left);

                const right = document.createElement('span');
                right.style.display = 'inline-flex';
                right.style.alignItems = 'center';
                right.style.gap = '4px';
                if (isVendorNode(node)) {
                    const vp = document.createElement('span');
                    vp.className = 'usim-dm-pill is-vendor-pill';
                    vp.textContent = '«vendor»';
                    right.appendChild(vp);
                }
                const toggleBtn = document.createElement('button');
                toggleBtn.type = 'button';
                toggleBtn.className = 'usim-dm-pkg-toggle';
                toggleBtn.title = 'Expand package';
                toggleBtn.textContent = '▸';
                toggleBtn.addEventListener('pointerdown', (ev) => ev.stopPropagation());
                toggleBtn.addEventListener('click', (ev) => {
                    ev.stopPropagation();
                    toggleGroupCollapse(node.id, false);
                });
                right.appendChild(toggleBtn);
                head.appendChild(right);

                const title = document.createElement('div');
                title.className = 'usim-dm-node-title';
                title.textContent = node.label;

                const sub = document.createElement('div');
                sub.className = 'usim-dm-node-sub';
                sub.textContent = node.subtitle || '';

                card.append(pkgTab, head, title, sub);
                wireCollapsedGroupEvents(card, node);
            } else {
                const pills = [];
                if (isVendorNode(node)) pills.push('<span class="usim-dm-pill is-vendor-pill">«vendor»</span>');
                if (node.meta?.offline) pills.push('<span class="usim-dm-pill">offline</span>');
                else if (node.meta?.ephemeral) pills.push('<span class="usim-dm-pill">ephemeral</span>');
                else if (node.meta?.overridden_by) pills.push('<span class="usim-dm-pill">overridden</span>');

                card.innerHTML = `
                    <div class="usim-dm-node-head">
                        <span class="usim-dm-node-type">${node.type}</span>
                        <span style="display:inline-flex;gap:4px">${pills.join('')}</span>
                    </div>
                    <div class="usim-dm-node-title"></div>
                    <div class="usim-dm-node-sub"></div>
                `;
                card.querySelector('.usim-dm-node-title').textContent = node.label;
                card.querySelector('.usim-dm-node-sub').textContent = node.subtitle || '';
                wireNodeEvents(card, node);
            }

            el.nodesLayer.appendChild(card);
        });
    }

    function wireExpandedGroupDrag(tab, frame, group) {
        let drag = null;
        tab.addEventListener('pointerdown', (e) => {
            if (e.button !== 0 || e.target.closest('button')) return;
            e.stopPropagation();
            tab.setPointerCapture(e.pointerId);
            const memberSnapshots = state.nodes
                .filter((n) => group.memberIds.includes(n.id))
                .map((n) => ({ node: n, origX: n.x, origY: n.y }));
            drag = {
                pointerId: e.pointerId,
                startX: e.clientX,
                startY: e.clientY,
                origX: group.x,
                origY: group.y,
                memberSnapshots,
                moved: false,
            };
        });

        tab.addEventListener('pointermove', (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            const dx = (e.clientX - drag.startX) / state.viewport.zoom;
            const dy = (e.clientY - drag.startY) / state.viewport.zoom;
            if (Math.abs(dx) > 3 || Math.abs(dy) > 3) drag.moved = true;
            if (!drag.moved) return;

            frame.style.left = `${Math.round(drag.origX + dx)}px`;
            frame.style.top = `${Math.round(drag.origY + dy)}px`;
            drag.memberSnapshots.forEach((snap) => {
                snap.node.x = Math.round(snap.origX + dx);
                snap.node.y = Math.round(snap.origY + dy);
                const card = el.nodesLayer.querySelector(`[data-node-id="${CSS.escape(snap.node.id)}"]`);
                if (card) {
                    card.style.left = `${snap.node.x}px`;
                    card.style.top = `${snap.node.y}px`;
                }
            });
            updateEdgesForDisplayIds(new Set(group.memberIds));
        });

        const end = (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            try { tab.releasePointerCapture(e.pointerId); } catch (_err) { /* ignore */ }
            const wasMoved = drag.moved;
            drag = null;
            if (wasMoved) {
                markDirty();
                renderGraph();
            } else {
                state.selectedGroupId = group.id;
                state.selectedNodeId = null;
                state.selectedEdgeId = null;
                renderGraph();
                renderInspector();
            }
        };
        tab.addEventListener('pointerup', end);
        tab.addEventListener('pointercancel', end);
        tab.addEventListener('dblclick', (e) => {
            e.stopPropagation();
            toggleGroupCollapse(group.id, true);
        });
    }

    function wireCollapsedGroupEvents(card, pkgNode) {
        let drag = null;
        card.addEventListener('pointerdown', (e) => {
            if (e.button !== 0 || e.target.closest('button')) return;
            e.stopPropagation();
            card.setPointerCapture(e.pointerId);
            drag = {
                pointerId: e.pointerId,
                startX: e.clientX,
                startY: e.clientY,
                origX: pkgNode.x,
                origY: pkgNode.y,
                moved: false,
            };
        });

        card.addEventListener('pointermove', (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            const dx = (e.clientX - drag.startX) / state.viewport.zoom;
            const dy = (e.clientY - drag.startY) / state.viewport.zoom;
            if (Math.abs(dx) > 3 || Math.abs(dy) > 3) drag.moved = true;
            if (!drag.moved) return;

            pkgNode.x = Math.round(drag.origX + dx);
            pkgNode.y = Math.round(drag.origY + dy);
            card.style.left = `${pkgNode.x}px`;
            card.style.top = `${pkgNode.y}px`;
            updateEdgesForDisplayIds(new Set([pkgNode.id]));
        });

        const end = (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            try { card.releasePointerCapture(e.pointerId); } catch (_err) { /* ignore */ }
            const wasMoved = drag.moved;
            drag = null;
            if (wasMoved) {
                state.groups[pkgNode.id] = {
                    ...(state.groups[pkgNode.id] || {}),
                    collapsed: true,
                    x: pkgNode.x,
                    y: pkgNode.y,
                };
                markDirty();
            } else {
                state.selectedGroupId = pkgNode.id;
                state.selectedNodeId = null;
                state.selectedEdgeId = null;
                renderGraph();
                renderInspector();
            }
        };
        card.addEventListener('pointerup', end);
        card.addEventListener('pointercancel', end);
        card.addEventListener('dblclick', (e) => {
            e.stopPropagation();
            toggleGroupCollapse(pkgNode.id, false);
        });
    }

    function wireNodeEvents(card, node) {
        let drag = null;
        card.addEventListener('pointerdown', (e) => {
            if (e.button !== 0) return;
            e.stopPropagation();

            if (state.tool === 'connect') {
                handleConnectClick(node);
                return;
            }

            card.setPointerCapture(e.pointerId);
            drag = {
                pointerId: e.pointerId,
                startX: e.clientX,
                startY: e.clientY,
                origX: node.x,
                origY: node.y,
                moved: false,
            };
        });

        card.addEventListener('pointermove', (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            const dx = (e.clientX - drag.startX) / state.viewport.zoom;
            const dy = (e.clientY - drag.startY) / state.viewport.zoom;
            if (Math.abs(dx) > 3 || Math.abs(dy) > 3) {
                drag.moved = true;
            }
            if (drag.moved) {
                const origNode = state.nodes.find((n) => n.id === node.id);
                node.x = Math.round(drag.origX + dx);
                node.y = Math.round(drag.origY + dy);
                if (origNode) {
                    origNode.x = node.x;
                    origNode.y = node.y;
                }
                card.style.left = `${node.x}px`;
                card.style.top = `${node.y}px`;
                updateEdgesForDisplayIds(new Set([node.id]));
            }
        });

        const endDrag = (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            try { card.releasePointerCapture(e.pointerId); } catch (_err) { /* ignore */ }
            const wasMoved = drag.moved;
            drag = null;
            if (wasMoved) {
                markDirty();
                if (node.group_id) renderGraph();
            } else {
                state.selectedNodeId = node.id;
                state.selectedGroupId = null;
                state.selectedEdgeId = null;
                renderGraph();
                renderInspector();
            }
        };
        card.addEventListener('pointerup', endDrag);
        card.addEventListener('pointercancel', endDrag);

        card.addEventListener('dblclick', (e) => {
            e.stopPropagation();
            if (node.type === 'screen' && node.meta?.has_layout && node.meta?.editable !== false && !isVendorNode(node)) {
                openScreenDesigner(node);
            } else if (node.file) {
                openCode({ file: node.file, line: node.line || 1 });
            }
        });
    }

    function updateEdgesForDisplayIds(touchedIds) {
        const displayMap = new Map(state.lastDisplay.displayNodes.map((n) => [n.id, n]));
        state.nodes.forEach((n) => {
            if (displayMap.has(n.id)) {
                const d = displayMap.get(n.id);
                d.x = n.x;
                d.y = n.y;
            }
        });
        el.edgesSvg.querySelectorAll('.usim-dm-edge-group').forEach((g) => {
            const edge = state.lastDisplay.displayEdges.find((e) => e.id === g.dataset.edgeId);
            if (!edge || (!touchedIds.has(edge.from) && !touchedIds.has(edge.to))) return;
            const fromNode = displayMap.get(edge.from);
            const toNode = displayMap.get(edge.to);
            if (!fromNode || !toNode) return;
            const { d, mx, my } = computeEdgePath(fromNode, toNode);
            const hit = g.querySelector('.usim-dm-edge-hit');
            const path = g.querySelector('.usim-dm-edge-path');
            if (hit) hit.setAttribute('d', d);
            if (path) path.setAttribute('d', d);
            const rect = g.querySelector('.usim-dm-edge-label-bg');
            const text = g.querySelector('.usim-dm-edge-label-text');
            if (rect && text) {
                const bgW = Number(rect.getAttribute('width')) || 40;
                rect.setAttribute('x', String(mx - bgW / 2));
                rect.setAttribute('y', String(my - 9));
                text.setAttribute('x', String(mx));
                text.setAttribute('y', String(my + 3.5));
            }
        });
    }

    function handleConnectClick(node) {
        if (!state.connectFromId) {
            state.connectFromId = node.id;
            el.hintBar.textContent = `Source: ${node.label} — click a target node to connect (Esc to cancel)`;
            el.hintBar.hidden = false;
            return;
        }
        if (state.connectFromId === node.id) {
            state.connectFromId = null;
            el.hintBar.hidden = true;
            return;
        }
        const label = globalScope.prompt('Relation label:', 'uses');
        if (label !== null) {
            const edgeId = `manual:${Date.now()}`;
            const cleanLabel = label.trim() || 'uses';
            const manualEdge = {
                id: edgeId,
                from: state.connectFromId,
                to: node.id,
                label: cleanLabel,
                default_label: cleanLabel,
                kind: 'manual',
                manual: true,
            };
            state.manualEdges.push({ id: edgeId, from: manualEdge.from, to: manualEdge.to, label: cleanLabel, kind: 'manual' });
            state.edges.push(manualEdge);
            markDirty();
            state.selectedEdgeId = edgeId;
            state.selectedNodeId = null;
            state.selectedGroupId = null;
        }
        state.connectFromId = null;
        setTool('select');
        renderGraph();
        renderInspector();
    }

    function setTool(tool) {
        state.tool = tool;
        el.toolSelect.classList.toggle('is-active', tool === 'select');
        el.toolConnect.classList.toggle('is-active', tool === 'connect');
        el.stage.classList.toggle('is-connect-mode', tool === 'connect');
        if (tool === 'connect') {
            el.hintBar.textContent = 'Connect mode: click a source node';
            el.hintBar.hidden = false;
        } else {
            state.connectFromId = null;
            el.hintBar.hidden = true;
        }
    }

    async function openCode({ file, method, property, line }) {
        try {
            const payload = { file };
            if (method) payload.method = method;
            if (property) payload.property = property;
            if (line) payload.line = line;
            const data = await apiFetch('/open-code', {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            if (data.opened_via === 'none') {
                const text = `${data.relative_file}:${data.line}`;
                navigator.clipboard?.writeText(text).catch(() => {});
                showToast(`Couldn't reach editor — copied ${text}`, 'error');
                return;
            }
            if (data.open_url && data.editor_url) {
                const a = document.createElement('a');
                a.href = data.editor_url;
                a.style.display = 'none';
                document.body.appendChild(a);
                a.click();
                a.remove();
            }
            showToast(`Opened ${data.relative_file}:${data.line}${data.opened_via === 'cli' ? ' via VS Code CLI' : ''}`, 'success');
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    function openScreenDesigner(node) {
        const screenId = node.meta?.screen_id || node.label;
        el.designerTitle.textContent = `Designing ${screenId}`;
        el.designerLiveLink.href = node.meta?.slug || '/';
        el.designerFrame.src = `${boot.studioUrl}?screen=${encodeURIComponent(screenId)}`;
        el.designerModal.hidden = false;
    }

    function renderInspector() {
        el.inspectorBody.innerHTML = '';

        // Package Inspector
        if (state.selectedGroupId) {
            const group = state.lastDisplay.groups.find((g) => g.id === state.selectedGroupId);
            if (!group) return;
            el.inspectorBadge.textContent = group.origin === 'vendor' ? 'vendor pkg' : 'package';

            const head = document.createElement('div');
            head.className = 'usim-dm-detail-block';
            head.innerHTML = '<div class="usim-dm-detail-title"></div><div class="usim-dm-detail-path"></div>';
            head.querySelector('.usim-dm-detail-title').textContent = `📁 ${group.folder}`;
            head.querySelector('.usim-dm-detail-path').textContent = `${group.origin} · ${group.type} · ${group.memberIds.length} node(s)`;

            const actions = document.createElement('div');
            actions.className = 'usim-dm-actions';
            const toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.className = 'usim-dm-btn is-primary';
            toggleBtn.textContent = group.collapsed ? '▸ Expand Package' : '▾ Collapse Package';
            toggleBtn.addEventListener('click', () => toggleGroupCollapse(group.id, !group.collapsed));
            actions.appendChild(toggleBtn);
            head.appendChild(actions);
            el.inspectorBody.appendChild(head);

            const sec = createDetailSection(`Members (${group.members.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            group.members.forEach((m) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                item.firstChild.textContent = m.label;
                item.lastChild.textContent = m.subtitle || m.relative_file || '';
                item.addEventListener('click', () => {
                    if (group.collapsed) toggleGroupCollapse(group.id, false);
                    state.selectedNodeId = m.id;
                    state.selectedGroupId = null;
                    renderGraph();
                    renderInspector();
                });
                item.addEventListener('dblclick', () => {
                    if (m.type === 'screen' && m.meta?.has_layout && m.meta?.editable !== false && !isVendorNode(m)) {
                        openScreenDesigner(m);
                    } else if (m.file) {
                        openCode({ file: m.file, line: m.line || 1 });
                    }
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
            return;
        }

        // Edge / Bundled Edge Inspector
        if (state.selectedEdgeId) {
            const displayEdge = state.lastDisplay.displayEdges.find((e) => e.id === state.selectedEdgeId)
                || state.edges.find((e) => e.id === state.selectedEdgeId);
            if (!displayEdge) return;

            if (displayEdge.bundled) {
                el.inspectorBadge.textContent = `${displayEdge.count} bundled`;
                const block = document.createElement('div');
                block.className = 'usim-dm-detail-block';
                block.innerHTML = '<div class="usim-dm-detail-title"></div><div class="usim-dm-detail-path">Aggregated relations</div>';
                const fromLbl = state.lastDisplay.displayNodes.find((n) => n.id === displayEdge.from)?.label || displayEdge.from;
                const toLbl = state.lastDisplay.displayNodes.find((n) => n.id === displayEdge.to)?.label || displayEdge.to;
                block.querySelector('.usim-dm-detail-title').textContent = `${fromLbl} → ${toLbl}`;
                el.inspectorBody.appendChild(block);

                const sec = createDetailSection(`Underlying Edges (${displayEdge.underlyingEdges.length})`);
                const list = document.createElement('div');
                list.className = 'usim-dm-list';
                displayEdge.underlyingEdges.forEach((ue) => {
                    const fn = state.nodes.find((n) => n.id === ue.from)?.label || ue.from;
                    const tn = state.nodes.find((n) => n.id === ue.to)?.label || ue.to;
                    const item = document.createElement('div');
                    item.className = 'usim-dm-list-item';
                    item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                    item.firstChild.textContent = `${fn} → ${tn}`;
                    item.lastChild.textContent = `${ue.kind} · ${ue.label}`;
                    list.appendChild(item);
                });
                sec.appendChild(list);
                el.inspectorBody.appendChild(sec);
                return;
            }

            const edge = state.edges.find((e) => e.id === displayEdge.id) || displayEdge;
            const fromNode = state.nodes.find((n) => n.id === edge.from);
            const toNode = state.nodes.find((n) => n.id === edge.to);
            el.inspectorBadge.textContent = edge.manual ? 'manual edge' : 'edge';

            const block = document.createElement('div');
            block.className = 'usim-dm-detail-block';
            block.innerHTML = `<div class="usim-dm-detail-title"></div><div class="usim-dm-detail-path">${edge.kind}</div>`;
            block.querySelector('.usim-dm-detail-title').textContent = `${fromNode?.label || edge.from} → ${toNode?.label || edge.to}`;
            el.inspectorBody.appendChild(block);

            const field = document.createElement('div');
            field.className = 'usim-dm-field';
            field.innerHTML = '<label>Relation Label</label><input type="text" id="dm-edge-label-input">';
            const input = field.querySelector('input');
            input.value = edge.label || '';
            input.addEventListener('change', () => {
                const next = input.value.trim();
                edge.label = next || edge.default_label;
                if (edge.manual) {
                    const m = state.manualEdges.find((x) => x.id === edge.id);
                    if (m) m.label = edge.label;
                } else if (next && next !== edge.default_label) {
                    state.edgeLabelOverrides[edge.id] = next;
                } else {
                    delete state.edgeLabelOverrides[edge.id];
                }
                markDirty();
                renderGraph();
            });
            el.inspectorBody.appendChild(field);

            if (edge.manual) {
                const del = document.createElement('button');
                del.type = 'button';
                del.className = 'usim-dm-btn is-danger';
                del.textContent = 'Delete Manual Edge';
                del.addEventListener('click', () => {
                    state.edges = state.edges.filter((e) => e.id !== edge.id);
                    state.manualEdges = state.manualEdges.filter((e) => e.id !== edge.id);
                    state.selectedEdgeId = null;
                    markDirty();
                    renderGraph();
                    renderInspector();
                });
                el.inspectorBody.appendChild(del);
            }
            return;
        }

        const node = state.nodes.find((n) => n.id === state.selectedNodeId);
        if (!node) {
            el.inspectorBadge.textContent = '';
            el.inspectorBody.innerHTML = '<div class="usim-dm-empty">Click any node, package, or edge to inspect details. Double-click a Screen to open the Designer, a package header to collapse/expand, or any Service/method to jump to code.</div>';
            return;
        }

        el.inspectorBadge.textContent = isVendorNode(node) ? `«vendor» ${node.type}` : node.type;

        const head = document.createElement('div');
        head.className = 'usim-dm-detail-block';
        head.innerHTML = '<div class="usim-dm-detail-title"></div><div class="usim-dm-detail-path"></div>';
        head.querySelector('.usim-dm-detail-title').textContent = node.label;
        head.querySelector('.usim-dm-detail-path').textContent = node.relative_file || node.id;

        if (isVendorNode(node)) {
            const note = document.createElement('div');
            note.className = 'usim-dm-field-hint';
            note.textContent = node.meta?.overridden_by
                ? 'Vendor class (read-only) — overridden by your app.'
                : 'Framework vendor class (read-only). Double-click to inspect source.';
            head.appendChild(note);
        }

        const actions = document.createElement('div');
        actions.className = 'usim-dm-actions';
        if (node.type === 'screen' && node.meta?.has_layout && node.meta?.editable !== false && !isVendorNode(node)) {
            const btnD = document.createElement('button');
            btnD.type = 'button';
            btnD.className = 'usim-dm-btn is-primary';
            btnD.textContent = '⚡ Open Designer';
            btnD.addEventListener('click', () => openScreenDesigner(node));
            actions.appendChild(btnD);
        }
        if (node.type === 'screen' && isVendorNode(node) && !node.meta?.overridden_by) {
            const btnExt = document.createElement('button');
            btnExt.type = 'button';
            btnExt.className = 'usim-dm-btn is-primary';
            btnExt.textContent = '✨ Extend in App';
            btnExt.addEventListener('click', async () => {
                const rel = String(node.relative_file || node.id || '')
                    .replace(/^.*Screens\//, '')
                    .replace(/\.php$/i, '');
                if (!rel) return;
                btnExt.disabled = true;
                try {
                    const data = await apiFetch('/scaffold', {
                        method: 'POST',
                        body: JSON.stringify({
                            kind: 'extend',
                            params: { target: `screen:${rel}` },
                        }),
                    });
                    if (data.graph) {
                        applyGraphData(data.graph, true);
                    }
                    showToast(data.message || `Extended ${rel} into app/.`, 'success');
                } catch (err) {
                    showToast(err.message || 'Failed to extend vendor screen.', 'error');
                } finally {
                    btnExt.disabled = false;
                }
            });
            actions.appendChild(btnExt);
        }
        if (node.type === 'screen' && node.meta?.slug) {
            const linkL = document.createElement('a');
            linkL.className = 'usim-dm-btn';
            linkL.href = node.meta.slug;
            linkL.target = '_blank';
            linkL.rel = 'noopener';
            linkL.textContent = '↗ Live';
            actions.appendChild(linkL);
        }
        if (node.file) {
            const btnC = document.createElement('button');
            btnC.type = 'button';
            btnC.className = 'usim-dm-btn';
            btnC.textContent = '</> Open Code';
            btnC.addEventListener('click', () => openCode({ file: node.file, line: node.line || 1 }));
            actions.appendChild(btnC);
        }
        if (node.meta?.layout_path) {
            const btnY = document.createElement('button');
            btnY.type = 'button';
            btnY.className = 'usim-dm-btn';
            btnY.textContent = '📄 YAML';
            btnY.addEventListener('click', () => openCode({ file: node.meta.layout_path, line: 1 }));
            actions.appendChild(btnY);
        }
        head.appendChild(actions);
        el.inspectorBody.appendChild(head);

        // Bindings (ServiceProviders / USIM Config)
        if (Array.isArray(node.meta?.bindings) && node.meta.bindings.length > 0) {
            const sec = createDetailSection(`Bindings (${node.meta.bindings.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            node.meta.bindings.forEach((b) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                const abs = String(b.abstract || '').split('\\').pop();
                const con = String(b.concrete || '').split('\\').pop();
                item.textContent = `${abs} → ${con}`;
                if (node.file && b.line) {
                    item.addEventListener('dblclick', () => openCode({ file: node.file, line: b.line }));
                }
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }

        // Tables / Files / Models (Data Stores)
        if (Array.isArray(node.meta?.tables) && node.meta.tables.length > 0) {
            const label = node.meta?.store_kind === 'file' ? 'Files / Disks' : 'Tables';
            const sec = createDetailSection(`${label} (${node.meta.tables.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            node.meta.tables.forEach((tbl) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.textContent = tbl;
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }

        // Methods
        if (Array.isArray(node.meta?.methods) && node.meta.methods.length > 0) {
            const sec = createDetailSection(`Methods (${node.meta.methods.length}) · dblclick → code`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            node.meta.methods.forEach((m) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                const ret = m.return_type ? `: ${m.return_type}` : '';
                item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                item.firstChild.textContent = `${m.name}(${m.params || ''})${ret}`;
                item.lastChild.textContent = `${m.visibility} · line ${m.line}`;
                item.addEventListener('dblclick', () => {
                    if (node.file) openCode({ file: node.file, method: m.name, line: m.line });
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }

        // Properties / DTO fields
        if (Array.isArray(node.meta?.properties) && node.meta.properties.length > 0) {
            const sec = createDetailSection(`Properties (${node.meta.properties.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            node.meta.properties.forEach((p) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.textContent = `${p.type ? p.type + ' ' : ''}$${p.name}`;
                item.addEventListener('dblclick', () => {
                    if (node.file) openCode({ file: node.file, property: p.name, line: p.line });
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }

        // Connected edges
        const relEdges = state.edges.filter((e) => e.from === node.id || e.to === node.id);
        if (relEdges.length > 0) {
            const sec = createDetailSection(`Relations (${relEdges.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            relEdges.forEach((e) => {
                const otherId = e.from === node.id ? e.to : e.from;
                const other = state.nodes.find((n) => n.id === otherId);
                const dir = e.from === node.id ? '→' : '←';
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.textContent = `${dir} ${other?.label || otherId} (${e.label})`;
                item.addEventListener('click', () => {
                    state.selectedEdgeId = e.id;
                    state.selectedNodeId = null;
                    state.selectedGroupId = null;
                    renderGraph();
                    renderInspector();
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }
    }

    function createDetailSection(title) {
        const sec = document.createElement('div');
        sec.className = 'usim-dm-detail-block';
        const h = document.createElement('div');
        h.className = 'usim-dm-section-title';
        h.textContent = title;
        sec.appendChild(h);
        return sec;
    }

    async function saveMapLayout() {
        const positions = {};
        state.nodes.forEach((n) => {
            positions[n.id] = { x: Math.round(n.x), y: Math.round(n.y) };
        });
        try {
            const data = await apiFetch('/layout', {
                method: 'POST',
                body: JSON.stringify({
                    viewport: state.viewport,
                    view: state.view,
                    groups: state.groups,
                    nodes: positions,
                    edge_labels: state.edgeLabelOverrides,
                    manual_edges: state.manualEdges,
                    manual_stores: state.manualStores,
                }),
            });
            state.hasSavedMap = true;
            clearDirty();
            showToast(`Saved ${data.map_file || 'usim-map.yaml'}.`, 'success');
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    function openScaffoldModal(kind) {
        state.activeScaffoldKind = kind;
        el.scaffoldFields.innerHTML = '';

        const titles = {
            screen: 'New Screen',
            crud: 'New Master-Detail CRUD',
            extend: 'Extend Feature (usim:extend)',
            dto: 'New DTO',
            request: 'New UIRequest',
            service: 'New Service',
            repository: 'New Repository',
            external_store: 'Add External / Legacy Data Store',
        };
        el.scaffoldTitle.textContent = titles[kind] || 'Create Artifact';

        if (kind === 'extend') {
            const targets = Array.isArray(boot.extendTargets) && boot.extendTargets.length > 0
                ? boot.extendTargets
                : [{ id: 'user', label: 'User Profile (1:1)', description: 'Decoupled user_profiles extension.', default_fields: 'document_number:string?,birth_date:date?,phone:tel?', supports_admin_crud: true, supports_onboarding: true }];
            const optionsHtml = targets.map((t) => `<option value="${t.id}">${t.label} (${t.id})</option>`).join('')
                + '<option value="__custom__">Custom target…</option>';

            el.scaffoldFields.innerHTML = `
                <div class="usim-dm-field"><label>Feature Target</label><select data-f="target_select">${optionsHtml}</select></div>
                <div class="usim-dm-field-hint" id="dm-extend-desc"></div>
                <div class="usim-dm-field" id="dm-extend-custom-wrap" hidden><label>Custom Target Slug</label><input type="text" data-f="custom_target" placeholder="screen:Auth/Register"></div>
                <div class="usim-dm-field" id="dm-extend-fields-wrap"><label>Fields Specification</label><input type="text" data-f="fields" placeholder="field:type,optional_field:type?"></div>
                <label class="usim-dm-check" id="dm-extend-admin-crud-wrap"><input type="checkbox" data-f="admin_crud"> Also scaffold Admin CRUD (--admin-crud)</label>
                <label class="usim-dm-check" id="dm-extend-onboarding-wrap"><input type="checkbox" data-f="onboarding"> Generate Onboarding Guard (--onboarding)</label>
                <label class="usim-dm-check" id="dm-extend-service-wrap"><input type="checkbox" data-f="with_service"> Also subclass Service (--with-service)</label>
                <label class="usim-dm-check" id="dm-extend-i18n-wrap"><input type="checkbox" data-f="i18n" checked> Generate EN/ES lang files</label>
                <label class="usim-dm-check" id="dm-extend-test-wrap"><input type="checkbox" data-f="test"> Generate Pest feature test (--test)</label>
            `;
            const selectEl = el.scaffoldFields.querySelector('[data-f="target_select"]');
            const descEl = el.scaffoldFields.querySelector('#dm-extend-desc');
            const customWrap = el.scaffoldFields.querySelector('#dm-extend-custom-wrap');
            const fieldsWrap = el.scaffoldFields.querySelector('#dm-extend-fields-wrap');
            const adminCrudWrap = el.scaffoldFields.querySelector('#dm-extend-admin-crud-wrap');
            const onboardingWrap = el.scaffoldFields.querySelector('#dm-extend-onboarding-wrap');
            const serviceWrap = el.scaffoldFields.querySelector('#dm-extend-service-wrap');
            const i18nWrap = el.scaffoldFields.querySelector('#dm-extend-i18n-wrap');
            const testWrap = el.scaffoldFields.querySelector('#dm-extend-test-wrap');
            const fieldsEl = el.scaffoldFields.querySelector('[data-f="fields"]');
            const syncExtendTarget = () => {
                const val = selectEl.value;
                if (val === '__custom__') {
                    customWrap.hidden = false;
                    fieldsWrap.hidden = false;
                    adminCrudWrap.hidden = false;
                    onboardingWrap.hidden = false;
                    serviceWrap.hidden = false;
                    i18nWrap.hidden = false;
                    testWrap.hidden = false;
                    descEl.textContent = 'Future or custom on-demand feature target registered for usim:extend.';
                    return;
                }
                customWrap.hidden = true;
                const match = targets.find((t) => t.id === val);
                if (match) {
                    descEl.textContent = match.description || '';
                    const isFieldsTarget = match.supports_fields !== false;
                    fieldsWrap.hidden = !isFieldsTarget;
                    adminCrudWrap.hidden = !match.supports_admin_crud;
                    onboardingWrap.hidden = !match.supports_onboarding;
                    serviceWrap.hidden = !match.supports_service;
                    i18nWrap.hidden = !isFieldsTarget;
                    testWrap.hidden = !isFieldsTarget;
                    if (isFieldsTarget && !fieldsEl.value) fieldsEl.value = match.default_fields || '';
                }
            };
            selectEl.addEventListener('change', syncExtendTarget);
            syncExtendTarget();
        } else if (kind === 'external_store') {
            el.scaffoldFields.innerHTML = `
                <div class="usim-dm-field"><label>Label</label><input type="text" data-f="label" placeholder="Legacy ERP DB"></div>
                <div class="usim-dm-field"><label>Connection / Identifier</label><input type="text" data-f="connection" placeholder="legacy_erp"></div>
                <div class="usim-dm-field"><label>Store Type</label><select data-f="store_kind"><option value="database">database (external/legacy)</option><option value="api">api / http</option><option value="file">file / json</option><option value="session">session</option><option value="memory">memory (ephemeral)</option></select></div>
                <label class="usim-dm-check"><input type="checkbox" data-f="offline" checked> Mark as offline / external</label>
            `;
        } else {
            let html = '<div class="usim-dm-field"><label>Name</label><input type="text" data-f="name" placeholder="Catalog/Product"></div>';
            if (kind === 'screen') {
                html += `
                    <div class="usim-dm-field"><label>Preset</label><select data-f="type"><option value="basic">basic</option><option value="workspace">workspace</option><option value="modal">modal</option><option value="kiosk">kiosk</option></select></div>
                    <div class="usim-dm-field"><label>Visibility</label><select data-f="visibility"><option value="public">public</option><option value="authenticated">authenticated</option><option value="guest">guest</option></select></div>
                    <label class="usim-dm-check"><input type="checkbox" data-f="request"> Also create UIRequest</label>
                    <label class="usim-dm-check"><input type="checkbox" data-f="i18n" checked> Generate EN/ES lang files</label>
                `;
            } else if (kind === 'crud') {
                html += `
                    <div class="usim-dm-field"><label>Eloquent Model (optional)</label><input type="text" data-f="model" placeholder="Product"></div>
                    <div class="usim-dm-field"><label>Stack driver (if no model)</label><select data-f="driver"><option value="json">json</option><option value="session">session</option><option value="memory">memory</option></select></div>
                    <div class="usim-dm-field"><label>Fields</label><input type="text" data-f="fields" value="name:string:required"></div>
                    <div class="usim-dm-field"><label>List mode</label><select data-f="list"><option value="panel">panel</option><option value="grid">grid</option><option value="table">table</option></select></div>
                `;
            } else if (kind === 'dto') {
                html += `
                    <div class="usim-dm-field"><label>Fields</label><input type="text" data-f="fields" value="id:int,name:string"></div>
                    <div class="usim-dm-field"><label>Model (optional)</label><input type="text" data-f="model" placeholder="Product"></div>
                `;
            } else if (kind === 'request') {
                html += '<label class="usim-dm-check"><input type="checkbox" data-f="i18n"> Generate lang files</label>';
            } else if (kind === 'repository') {
                html += `
                    <div class="usim-dm-field"><label>Driver</label><select data-f="driver"><option value="eloquent">eloquent</option><option value="file">file (json/php)</option><option value="session">session</option><option value="memory">memory</option></select></div>
                    <div class="usim-dm-field"><label>DB Connection (optional, for legacy DBs)</label><input type="text" data-f="connection" placeholder="default"></div>
                `;
            }
            el.scaffoldFields.innerHTML = html;
        }

        el.scaffoldModal.hidden = false;
        el.scaffoldFields.querySelector('input:not([hidden]), select')?.focus();
    }

    async function submitScaffold() {
        const kind = state.activeScaffoldKind;
        if (!kind) return;
        const params = {};
        el.scaffoldFields.querySelectorAll('[data-f]').forEach((input) => {
            const key = input.getAttribute('data-f');
            params[key] = input.type === 'checkbox' ? input.checked : input.value.trim();
        });

        if (kind === 'extend') {
            params.target = params.target_select === '__custom__' ? (params.custom_target || '') : (params.target_select || '');
            delete params.target_select;
            delete params.custom_target;
        }

        if (kind === 'external_store') {
            if (!params.label) {
                showToast('Label is required.', 'error');
                return;
            }
            const slug = (params.connection || params.label).toLowerCase().replace(/[^a-z0-9_]+/g, '_');
            const id = `datastore:manual:${slug}_${Date.now()}`;
            const store = {
                id,
                label: params.label,
                subtitle: params.connection || params.store_kind,
                store_kind: params.store_kind || 'database',
                connection: params.connection || '',
                offline: Boolean(params.offline),
                ephemeral: params.store_kind === 'memory',
                x: COLUMN_X.datastore,
                y: 80 + state.nodes.filter((n) => n.type === 'datastore').length * 130,
            };
            state.manualStores.push(store);
            state.nodes.push({
                id: store.id,
                type: 'datastore',
                label: store.label,
                subtitle: store.subtitle,
                file: '',
                relative_file: 'usim-map.yaml',
                line: 1,
                origin: 'app',
                folder: '',
                group_id: null,
                is_testing: false,
                x: store.x,
                y: store.y,
                manual: true,
                meta: {
                    store_kind: store.store_kind,
                    connection: store.connection,
                    driver: store.store_kind,
                    offline: store.offline,
                    ephemeral: store.ephemeral,
                    tables: [],
                    manual: true,
                },
            });
            el.scaffoldModal.hidden = true;
            markDirty();
            renderGraph();
            showToast(`Added ${store.label}. Save usim-map.yaml to persist.`, 'success');
            return;
        }

        el.scaffoldSubmit.disabled = true;
        try {
            const data = await apiFetch('/scaffold', {
                method: 'POST',
                body: JSON.stringify({ kind, params }),
            });
            el.scaffoldModal.hidden = true;
            applyGraphData(data.graph, true);
            showToast(data.message || `Created ${kind}.`, 'success');
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            el.scaffoldSubmit.disabled = false;
        }
    }

    // ─── Pan & Zoom Stage Wiring ─────────────────────────────────────────────
    let panState = null;
    el.stage.addEventListener('pointerdown', (e) => {
        if (
            e.button !== 0
            || e.target.closest('.usim-dm-node')
            || e.target.closest('.usim-dm-edge-group')
            || e.target.closest('.usim-dm-group-tab')
        ) return;
        state.selectedNodeId = null;
        state.selectedGroupId = null;
        state.selectedEdgeId = null;
        renderGraph();
        renderInspector();
        el.stage.setPointerCapture(e.pointerId);
        panState = { pointerId: e.pointerId, startX: e.clientX, startY: e.clientY, origX: state.viewport.x, origY: state.viewport.y };
        el.stage.classList.add('is-panning');
    });
    el.stage.addEventListener('pointermove', (e) => {
        if (!panState || e.pointerId !== panState.pointerId) return;
        state.viewport.x = panState.origX + (e.clientX - panState.startX);
        state.viewport.y = panState.origY + (e.clientY - panState.startY);
        applyViewportTransform();
    });
    const endPan = (e) => {
        if (!panState || e.pointerId !== panState.pointerId) return;
        try { el.stage.releasePointerCapture(e.pointerId); } catch (_err) { /* ignore */ }
        panState = null;
        el.stage.classList.remove('is-panning');
    };
    el.stage.addEventListener('pointerup', endPan);
    el.stage.addEventListener('pointercancel', endPan);

    el.stage.addEventListener('wheel', (e) => {
        e.preventDefault();
        const rect = el.stage.getBoundingClientRect();
        const mouseX = e.clientX - rect.left;
        const mouseY = e.clientY - rect.top;
        const factor = e.deltaY < 0 ? 1.1 : 0.9;
        const nextZoom = Math.max(0.25, Math.min(2.2, state.viewport.zoom * factor));
        const ratio = nextZoom / state.viewport.zoom;
        state.viewport.x = mouseX - (mouseX - state.viewport.x) * ratio;
        state.viewport.y = mouseY - (mouseY - state.viewport.y) * ratio;
        state.viewport.zoom = nextZoom;
        applyViewportTransform();
    }, { passive: false });

    // ─── Toolbar & Modal Wiring ──────────────────────────────────────────────
    el.search.addEventListener('input', () => { state.search = el.search.value; renderGraph(); });
    el.filters.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-layer]');
        if (!btn) return;
        const layer = btn.getAttribute('data-layer');
        if (state.activeLayers.has(layer)) {
            state.activeLayers.delete(layer);
            btn.classList.remove('is-active');
        } else {
            state.activeLayers.add(layer);
            btn.classList.add('is-active');
        }
        renderGraph();
    });
    el.vendorMode?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-vendor-mode]');
        if (!btn) return;
        state.view.vendor_mode = btn.getAttribute('data-vendor-mode');
        syncViewControls();
        markDirty();
        renderGraph();
    });
    el.toggleFolders?.addEventListener('click', () => {
        state.view.group_by_folder = !state.view.group_by_folder;
        if (!state.view.group_by_folder) state.selectedGroupId = null;
        syncViewControls();
        markDirty();
        renderGraph();
        renderInspector();
    });
    el.collapseAll?.addEventListener('click', () => setAllGroupsCollapsed(true));
    el.expandAll?.addEventListener('click', () => setAllGroupsCollapsed(false));
    el.toggleTesting?.addEventListener('click', () => {
        state.view.show_testing = !state.view.show_testing;
        syncViewControls();
        markDirty();
        renderGraph();
    });
    el.toggleSpotlight?.addEventListener('click', () => {
        state.view.spotlight = !state.view.spotlight;
        syncViewControls();
        markDirty();
        renderGraph();
    });

    el.zoomIn.addEventListener('click', () => { state.viewport.zoom = Math.min(2.2, state.viewport.zoom * 1.15); applyViewportTransform(); });
    el.zoomOut.addEventListener('click', () => { state.viewport.zoom = Math.max(0.25, state.viewport.zoom / 1.15); applyViewportTransform(); });
    el.fitBtn.addEventListener('click', () => fitToView());
    el.autoLayoutBtn.addEventListener('click', () => {
        runFolderAutoLayout();
        markDirty();
        renderGraph();
        fitToView();
    });
    el.themeToggle.addEventListener('click', () => {
        const html = document.documentElement;
        const next = html.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        html.setAttribute('data-theme', next);
        el.themeToggle.textContent = next === 'light' ? '☀️' : '🌙';
    });
    el.refreshBtn.addEventListener('click', () => loadGraph(true).catch((err) => showToast(err.message, 'error')));
    el.saveBtn.addEventListener('click', () => saveMapLayout());
    el.toolSelect.addEventListener('click', () => setTool('select'));
    el.toolConnect.addEventListener('click', () => setTool('connect'));
    document.querySelectorAll('[data-create]').forEach((btn) => {
        btn.addEventListener('click', () => openScaffoldModal(btn.getAttribute('data-create')));
    });

    el.designerBack.addEventListener('click', () => {
        el.designerModal.hidden = true;
        el.designerFrame.src = 'about:blank';
        loadGraph(true).catch(() => {});
    });
    el.scaffoldClose.addEventListener('click', () => { el.scaffoldModal.hidden = true; });
    el.scaffoldCancel.addEventListener('click', () => { el.scaffoldModal.hidden = true; });
    el.scaffoldSubmit.addEventListener('click', () => submitScaffold());

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && state.tool === 'connect') {
            setTool('select');
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            if (!el.saveBtn.disabled) saveMapLayout();
        }
    });

    loadGraph(false).catch((err) => showToast(err.message, 'error'));
})(window);
