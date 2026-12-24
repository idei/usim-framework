/**
 * USIM Layout Studio — Pure AST Engine (`window.UsimDesignAst`) + Interactive 3-Pane IDE Controller.
 */
(function (globalScope) {
    'use strict';

    let clientUidCounter = 10000;

    function deepClone(value) {
        return JSON.parse(JSON.stringify(value));
    }

    function nextUid() {
        clientUidCounter += 1;
        return `node_c_${clientUidCounter}`;
    }

    function getSlotRootNode(ast, slotName) {
        if (!ast) return null;
        if (!slotName || slotName === 'main') {
            return ast.root || null;
        }
        const slotEntry = ast.slots && ast.slots[slotName];
        if (!slotEntry) return null;
        return slotEntry.node || slotEntry;
    }

    function collectAllNames(ast) {
        const names = new Set();
        const walk = (node) => {
            if (!node || typeof node !== 'object') return;
            if (typeof node.name === 'string' && node.name.trim() !== '') {
                names.add(node.name.trim());
            }
            if (Array.isArray(node.children)) {
                node.children.forEach(walk);
            }
        };
        if (ast?.root) walk(ast.root);
        if (ast?.slots && typeof ast.slots === 'object') {
            Object.values(ast.slots).forEach((slotData) => {
                walk(slotData?.node || slotData);
            });
        }
        return names;
    }

    function generateUniqueName(ast, prefix) {
        const existing = collectAllNames(ast);
        const cleanPrefix = (prefix || 'el_').replace(/[^a-zA-Z0-9_]/g, '');
        let index = 1;
        while (existing.has(`${cleanPrefix}${index}`)) {
            index += 1;
        }
        return `${cleanPrefix}${index}`;
    }

    function findNodeAndParent(rootNode, targetUid, parent = null) {
        if (!rootNode) return null;
        if (rootNode._uid === targetUid) {
            return { node: rootNode, parent, index: parent ? parent.children.indexOf(rootNode) : -1 };
        }
        if (Array.isArray(rootNode.children)) {
            for (let i = 0; i < rootNode.children.length; i += 1) {
                const found = findNodeAndParent(rootNode.children[i], targetUid, rootNode);
                if (found) return found;
            }
        }
        return null;
    }

    function containsUid(ancestorNode, candidateUid) {
        if (!ancestorNode) return false;
        if (ancestorNode._uid === candidateUid) return true;
        if (Array.isArray(ancestorNode.children)) {
            return ancestorNode.children.some((child) => containsUid(child, candidateUid));
        }
        return false;
    }

    function createNodeFromPalette(ast, paletteEntry) {
        const name = generateUniqueName(ast, paletteEntry.name_prefix || 'el_');
        const props = deepClone(paletteEntry.default_props || {});
        if (paletteEntry.type === 'button' && props.action === 'handle_action') {
            const suffix = name.replace(/^btn_/, '');
            props.action = suffix || 'handle_action';
        }
        return {
            _uid: nextUid(),
            name,
            type: paletteEntry.type === 'grid_row' ? 'container' : paletteEntry.type,
            is_container: Boolean(paletteEntry.is_container),
            is_root: false,
            props,
            grid: paletteEntry.is_container ? deepClone(paletteEntry.default_grid || { cols: ['1fr'], gap: 'm' }) : null,
            children: [],
        };
    }

    function cloneNodeWithFreshUids(ast, sourceNode) {
        const cloned = deepClone(sourceNode);
        const assignFresh = (node) => {
            node._uid = nextUid();
            node.is_root = false;
            node.name = generateUniqueName(ast, `${node.name}_copy_`);
            if (Array.isArray(node.children)) {
                node.children.forEach(assignFresh);
            }
        };
        assignFresh(cloned);
        return cloned;
    }

    function insertNode(ast, slotName, newNode, targetUid, position = 'inside') {
        const root = getSlotRootNode(ast, slotName);
        if (!root) return false;

        if (!targetUid) {
            if (!Array.isArray(root.children)) root.children = [];
            root.children.push(newNode);
            return true;
        }

        const targetInfo = findNodeAndParent(root, targetUid);
        if (!targetInfo) {
            if (!Array.isArray(root.children)) root.children = [];
            root.children.push(newNode);
            return true;
        }

        if (position === 'inside' && targetInfo.node.is_container) {
            if (!Array.isArray(targetInfo.node.children)) targetInfo.node.children = [];
            targetInfo.node.children.push(newNode);
            return true;
        }

        const parent = targetInfo.parent || root;
        if (!Array.isArray(parent.children)) parent.children = [];
        const idx = parent.children.indexOf(targetInfo.node);
        if (idx === -1) {
            parent.children.push(newNode);
            return true;
        }

        const insertIdx = position === 'before' ? idx : idx + 1;
        parent.children.splice(insertIdx, 0, newNode);
        return true;
    }

    function moveNode(ast, slotName, draggedUid, targetUid, position = 'after') {
        if (!draggedUid || !targetUid || draggedUid === targetUid) return false;
        const root = getSlotRootNode(ast, slotName);
        if (!root) return false;

        const draggedInfo = findNodeAndParent(root, draggedUid);
        if (!draggedInfo || !draggedInfo.parent || draggedInfo.node.is_root) return false;
        if (containsUid(draggedInfo.node, targetUid)) return false;

        const targetInfo = findNodeAndParent(root, targetUid);
        if (!targetInfo) return false;

        // Detach dragged node first
        const [detached] = draggedInfo.parent.children.splice(draggedInfo.index, 1);
        if (!detached) return false;

        // Re-resolve target after detachment
        return insertNode(ast, slotName, detached, targetUid, position);
    }

    function reorderNodeByOffset(ast, slotName, uid, delta) {
        const root = getSlotRootNode(ast, slotName);
        if (!root) return false;
        const info = findNodeAndParent(root, uid);
        if (!info || !info.parent) return false;

        const siblings = info.parent.children;
        const nextIdx = info.index + delta;
        if (nextIdx < 0 || nextIdx >= siblings.length) return false;

        const [moved] = siblings.splice(info.index, 1);
        siblings.splice(nextIdx, 0, moved);
        return true;
    }

    function removeNode(ast, slotName, uid) {
        const root = getSlotRootNode(ast, slotName);
        if (!root) return false;
        const info = findNodeAndParent(root, uid);
        if (!info || !info.parent || info.node.is_root) return false;
        info.parent.children.splice(info.index, 1);
        return true;
    }

    function duplicateNode(ast, slotName, uid) {
        const root = getSlotRootNode(ast, slotName);
        if (!root) return null;
        const info = findNodeAndParent(root, uid);
        if (!info || !info.parent || info.node.is_root) return null;

        const copy = cloneNodeWithFreshUids(ast, info.node);
        info.parent.children.splice(info.index + 1, 0, copy);
        return copy;
    }

    function updateNodeProp(ast, slotName, uid, key, value) {
        const root = getSlotRootNode(ast, slotName);
        const info = findNodeAndParent(root, uid);
        if (!info) return false;
        if (!info.node.props || typeof info.node.props !== 'object') {
            info.node.props = {};
        }
        if (value === undefined || value === null || value === '') {
            delete info.node.props[key];
        } else {
            info.node.props[key] = value;
        }
        return true;
    }

    function updateNodeGrid(ast, slotName, uid, key, value) {
        const root = getSlotRootNode(ast, slotName);
        const info = findNodeAndParent(root, uid);
        if (!info || !info.node.is_container) return false;
        if (!info.node.grid || typeof info.node.grid !== 'object') {
            info.node.grid = { cols: ['1fr'], gap: 'm' };
        }
        if (value === undefined || value === null || value === '') {
            delete info.node.grid[key];
        } else {
            info.node.grid[key] = value;
        }
        return true;
    }

    function renameNode(ast, slotName, uid, newName) {
        const trimmed = String(newName || '').trim();
        if (!/^[a-zA-Z_][a-zA-Z0-9_]*$/.test(trimmed)) return false;
        const root = getSlotRootNode(ast, slotName);
        const info = findNodeAndParent(root, uid);
        if (!info) return false;
        info.node.name = trimmed;
        if (info.node.is_root && slotName === 'main') {
            ast.name = trimmed;
        }
        return true;
    }

    function addSlot(ast, slotName) {
        if (!slotName || slotName === 'main') return false;
        if (!ast.slots || typeof ast.slots !== 'object') ast.slots = {};
        if (ast.slots[slotName]) return false;

        const defaults = {
            top_bar: { open: true, fallback: 'inline_top', cols: ['1fr', 'auto'] },
            left_panel: { open: true, size: '320px', fallback: 'inline_top', cols: ['1fr'] },
            right_panel: { open: true, size: '300px', fallback: 'inline_bottom', cols: ['1fr'] },
            bottom_panel: { open: true, size: '220px', fallback: 'inline_bottom', cols: ['1fr'] },
            status_bar: { cols: ['1fr'] },
        };
        const cfg = defaults[slotName] || { open: true, cols: ['1fr'] };
        const meta = {};
        if (cfg.open !== undefined) meta.open = cfg.open;
        if (cfg.size !== undefined) meta.size = cfg.size;
        if (cfg.fallback !== undefined) meta.fallback = cfg.fallback;

        ast.slots[slotName] = {
            slot: slotName,
            meta,
            node: {
                _uid: nextUid(),
                name: `slot_${slotName}`,
                type: 'container',
                is_container: true,
                is_root: true,
                props: { appearance: slotName.endsWith('_panel') ? 'subtle' : 'plain', padding: 's' },
                grid: { cols: cfg.cols, gap: 's' },
                children: [],
            },
        };
        return true;
    }

    function removeSlot(ast, slotName) {
        if (!slotName || slotName === 'main' || !ast.slots || !ast.slots[slotName]) return false;
        delete ast.slots[slotName];
        return true;
    }

    const UsimDesignAst = {
        deepClone,
        getSlotRootNode,
        collectAllNames,
        generateUniqueName,
        findNodeAndParent,
        createNodeFromPalette,
        insertNode,
        moveNode,
        reorderNodeByOffset,
        removeNode,
        duplicateNode,
        updateNodeProp,
        updateNodeGrid,
        renameNode,
        addSlot,
        removeSlot,
    };

    globalScope.UsimDesignAst = UsimDesignAst;

    // ─── Interactive Studio Controller (browser only) ────────────────────────
    if (typeof document === 'undefined' || !globalScope.USIM_DESIGN_BOOT) {
        return;
    }

    const boot = globalScope.USIM_DESIGN_BOOT;

    const state = {
        screens: [],
        currentScreen: null,
        ast: null,
        originalYaml: '',
        draftYaml: '',
        diff: null,
        syncPlan: null,
        validationErrors: [],
        palette: [],
        activeSlot: 'main',
        selectedUid: null,
        showHidden: true,
        viewport: 'desktop',
        dirty: false,
        hasDiskUndo: false,
        undoStack: [],
        redoStack: [],
        dragPayload: null,
        previewTimer: null,
        imageAssetsCache: {},
    };

    let activeComboboxMenu = null;
    document.addEventListener('click', (e) => {
        if (!activeComboboxMenu) return;
        const container = e.target.closest('.usim-ds-combobox');
        if (!container || !container.contains(activeComboboxMenu)) {
            activeComboboxMenu.hidden = true;
            activeComboboxMenu = null;
        }
    });

    async function fetchImageAssets(storageDir = '', forceRefresh = false) {
        const normalizedStorage = String(storageDir || '').trim();
        const cacheKey = normalizedStorage || '__public__';
        if (!forceRefresh && Array.isArray(state.imageAssetsCache[cacheKey])) {
            return state.imageAssetsCache[cacheKey];
        }
        const query = normalizedStorage ? `?storage=${encodeURIComponent(normalizedStorage)}` : '';
        const data = await apiFetch(`/assets/images${query}`);
        const images = Array.isArray(data.images) ? data.images : [];
        state.imageAssetsCache[cacheKey] = images;
        return images;
    }

    const el = {
        screenSelect: document.getElementById('ds-screen-select'),
        includeVendor: document.getElementById('ds-include-vendor'),
        readonlyBadge: document.getElementById('ds-readonly-badge'),
        dirtyBadge: document.getElementById('ds-dirty-badge'),
        viewportGroup: document.getElementById('ds-viewport-group'),
        viewportWrap: document.getElementById('ds-viewport-wrap'),
        showHidden: document.getElementById('ds-show-hidden'),
        themeToggle: document.getElementById('ds-theme-toggle'),
        undoBtn: document.getElementById('ds-undo-btn'),
        redoBtn: document.getElementById('ds-redo-btn'),
        diskUndoBtn: document.getElementById('ds-disk-undo-btn'),
        diffBtn: document.getElementById('ds-diff-btn'),
        saveBtn: document.getElementById('ds-save-btn'),
        slotsTabs: document.getElementById('ds-slots-tabs'),
        addSlotSelect: document.getElementById('ds-add-slot-select'),
        metaInfo: document.getElementById('ds-meta-info'),
        palettePanel: document.getElementById('ds-palette-panel'),
        outlinePanel: document.getElementById('ds-outline-panel'),
        canvasMount: document.getElementById('design-canvas-mount'),
        selectionBar: document.getElementById('ds-selection-bar'),
        selectionTag: document.getElementById('ds-selection-tag'),
        validationBar: document.getElementById('ds-validation-bar'),
        inspectorType: document.getElementById('ds-inspector-type'),
        inspectorBody: document.getElementById('ds-inspector-body'),
        diffModal: document.getElementById('ds-diff-modal'),
        diffClose: document.getElementById('ds-diff-close'),
        diffCancel: document.getElementById('ds-diff-cancel'),
        diffLines: document.getElementById('ds-diff-lines'),
        syncSummary: document.getElementById('ds-sync-summary'),
        syncProps: document.getElementById('ds-sync-props'),
        syncHandlers: document.getElementById('ds-sync-handlers'),
        syncRemoveOrphans: document.getElementById('ds-sync-remove-orphans'),
        syncRemoveOrphansWrap: document.getElementById('ds-sync-remove-orphans-wrap'),
        syncRequest: document.getElementById('ds-sync-request'),
        syncRequestWrap: document.getElementById('ds-sync-request-wrap'),
        modalSaveBtn: document.getElementById('ds-modal-save-btn'),
        toast: document.getElementById('ds-toast'),
    };

    let toastTimer = null;
    function showToast(message, type = 'info') {
        if (!el.toast) return;
        el.toast.textContent = message;
        el.toast.className = `usim-ds-toast is-${type}`;
        el.toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            el.toast.hidden = true;
        }, 3800);
    }

    async function apiFetch(endpoint, options = {}) {
        const headers = {
            Accept: 'application/json',
            'X-USIM-Design-Token': boot.token,
            ...(options.body ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': boot.csrfToken } : {}),
            ...(options.headers || {}),
        };
        const response = await fetch(`${boot.apiBase}${endpoint}`, {
            ...options,
            headers,
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(data.error || `Request failed (${response.status})`);
        }
        return data;
    }

    function pushUndoSnapshot() {
        if (!state.ast) return;
        state.undoStack.push(deepClone(state.ast));
        if (state.undoStack.length > 60) state.undoStack.shift();
        state.redoStack = [];
        state.dirty = true;
        syncToolbarButtons();
    }

    function syncToolbarButtons() {
        const editable = Boolean(state.currentScreen?.editable);
        el.undoBtn.disabled = state.undoStack.length === 0;
        el.redoBtn.disabled = state.redoStack.length === 0;
        el.diskUndoBtn.disabled = !state.hasDiskUndo;
        el.saveBtn.disabled = !editable || !state.dirty || state.validationErrors.length > 0;
        el.modalSaveBtn.disabled = !editable || state.validationErrors.length > 0;
        el.dirtyBadge.hidden = !state.dirty;
        el.readonlyBadge.hidden = editable || !state.currentScreen;
    }

    function renderValidationBar() {
        if (state.validationErrors.length === 0) {
            el.validationBar.hidden = true;
            el.validationBar.textContent = '';
            return;
        }
        el.validationBar.hidden = false;
        el.validationBar.textContent = state.validationErrors.join(' • ');
    }

    async function loadScreensList() {
        const includeVendor = el.includeVendor.checked ? '1' : '0';
        const data = await apiFetch(`/screens?include_vendor=${includeVendor}`);
        state.screens = data.screens || [];
        state.hasDiskUndo = Boolean(data.has_undo);

        el.screenSelect.innerHTML = '';
        if (state.screens.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'No .layout.yaml screens found';
            el.screenSelect.appendChild(opt);
            return;
        }

        state.screens.forEach((screen) => {
            const opt = document.createElement('option');
            opt.value = screen.id;
            opt.textContent = screen.editable ? screen.label : `${screen.label} [vendor · read-only]`;
            el.screenSelect.appendChild(opt);
        });

        const targetId = state.currentScreen?.id || boot.initialScreen || state.screens[0].id;
        const match = state.screens.find((s) => s.id === targetId || s.slug === targetId);
        el.screenSelect.value = match ? match.id : state.screens[0].id;
        await loadDocument(el.screenSelect.value);
    }

    async function loadDocument(screenId) {
        if (!screenId) return;
        const data = await apiFetch(`/document?screen=${encodeURIComponent(screenId)}&slot=main&show_hidden=${state.showHidden ? '1' : '0'}`);
        state.currentScreen = data.screen;
        state.ast = data.ast;
        state.palette = data.palette || [];
        state.originalYaml = data.yaml || '';
        state.draftYaml = data.canonical_yaml || data.yaml || '';
        state.syncPlan = data.sync_plan || null;
        state.hasDiskUndo = Boolean(data.has_undo);
        state.activeSlot = 'main';
        state.selectedUid = state.ast?.root?._uid || null;
        state.undoStack = [];
        state.redoStack = [];
        state.dirty = false;
        state.validationErrors = [];

        el.metaInfo.textContent = state.currentScreen.request_class
            ? `UIRequest: ${state.currentScreen.request_class.split('\\').pop()}`
            : 'No linked UIRequest';
        el.syncRequestWrap.style.display = state.currentScreen.request_path ? '' : 'none';

        renderPalette();
        renderSlotTabs();
        renderOutline();
        renderCanvasPreview(data.preview_ui || {});
        renderInspector();
        renderValidationBar();
        syncToolbarButtons();
    }

    function schedulePreviewRefresh() {
        clearTimeout(state.previewTimer);
        state.previewTimer = setTimeout(refreshPreviewNow, 90);
    }

    async function refreshPreviewNow() {
        if (!state.currentScreen || !state.ast) return;
        try {
            const data = await apiFetch('/preview', {
                method: 'POST',
                body: JSON.stringify({
                    screen: state.currentScreen.id,
                    ast: state.ast,
                    slot: state.activeSlot,
                    show_hidden: state.showHidden,
                }),
            });
            state.draftYaml = data.yaml || '';
            state.diff = data.diff || null;
            state.syncPlan = data.sync_plan || null;
            state.validationErrors = data.validation_errors || [];

            renderCanvasPreview(data.preview_ui || {});
            renderValidationBar();
            syncToolbarButtons();
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    function renderCanvasPreview(previewUi) {
        el.canvasMount.innerHTML = '';
        if (!previewUi || Object.keys(previewUi).length === 0) {
            el.canvasMount.innerHTML = '<div class="usim-ds-empty-hint">Empty slot — drag components from the Palette here.</div>';
            updateSelectionHighlight();
            return;
        }
        try {
            const renderer = new window.UIRenderer(previewUi);
            renderer.render();
        } catch (err) {
            el.canvasMount.innerHTML = `<div class="usim-ds-empty-hint">Preview error: ${err.message}</div>`;
        }
        wireCanvasInteractions();
        updateSelectionHighlight();
    }

    function wireCanvasInteractions() {
        const nodes = el.canvasMount.querySelectorAll('[data-design-uid]');
        nodes.forEach((domNode) => {
            const uid = domNode.getAttribute('data-design-uid');
            const isRoot = domNode.getAttribute('data-design-root') === '1';
            domNode.setAttribute('draggable', isRoot ? 'false' : 'true');

            domNode.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();
                selectNode(uid);
            });

            if (!isRoot) {
                domNode.addEventListener('dragstart', (event) => {
                    event.stopPropagation();
                    state.dragPayload = { source: 'node', uid };
                    event.dataTransfer?.setData('text/plain', uid);
                });
            }

            domNode.addEventListener('dragover', (event) => {
                if (!state.dragPayload || !state.currentScreen?.editable) return;
                event.preventDefault();
                event.stopPropagation();
                clearDropMarkers();
                const pos = computeDropPosition(domNode, event);
                domNode.classList.add(`is-drop-${pos}`);
            });

            domNode.addEventListener('dragleave', (event) => {
                event.stopPropagation();
                domNode.classList.remove('is-drop-before', 'is-drop-after', 'is-drop-inside');
            });

            domNode.addEventListener('drop', (event) => {
                if (!state.dragPayload || !state.currentScreen?.editable) return;
                event.preventDefault();
                event.stopPropagation();
                const pos = computeDropPosition(domNode, event);
                clearDropMarkers();
                applyDrop(uid, pos);
            });
        });
    }

    function computeDropPosition(domNode, event) {
        const isContainer = domNode.getAttribute('data-design-container') === '1';
        const isRoot = domNode.getAttribute('data-design-root') === '1';
        if (isRoot) return 'inside';

        const rect = domNode.getBoundingClientRect();
        const relY = rect.height > 0 ? (event.clientY - rect.top) / rect.height : 0.5;
        if (isContainer && relY > 0.25 && relY < 0.75) {
            return 'inside';
        }
        return relY < 0.5 ? 'before' : 'after';
    }

    function clearDropMarkers() {
        document.querySelectorAll('.is-drop-before, .is-drop-after, .is-drop-inside').forEach((n) => {
            n.classList.remove('is-drop-before', 'is-drop-after', 'is-drop-inside');
        });
    }

    function applyDrop(targetUid, position) {
        const payload = state.dragPayload;
        state.dragPayload = null;
        if (!payload || !state.ast) return;

        if (payload.source === 'palette') {
            const entry = state.palette.find((p) => p.type === payload.type);
            if (!entry) return;
            pushUndoSnapshot();
            const created = createNodeFromPalette(state.ast, entry);
            insertNode(state.ast, state.activeSlot, created, targetUid, position);
            state.selectedUid = created._uid;
        } else if (payload.source === 'node') {
            if (payload.uid === targetUid) return;
            pushUndoSnapshot();
            const moved = moveNode(state.ast, state.activeSlot, payload.uid, targetUid, position);
            if (!moved) {
                state.undoStack.pop();
                return;
            }
            state.selectedUid = payload.uid;
        }

        renderOutline();
        renderInspector();
        schedulePreviewRefresh();
    }

    function selectNode(uid) {
        state.selectedUid = uid;
        updateSelectionHighlight();
        renderOutline();
        renderInspector();
    }

    function updateSelectionHighlight() {
        el.canvasMount.querySelectorAll('.is-design-selected').forEach((n) => n.classList.remove('is-design-selected'));
        const root = getSlotRootNode(state.ast, state.activeSlot);
        const info = state.selectedUid ? findNodeAndParent(root, state.selectedUid) : null;

        if (!info) {
            el.selectionBar.hidden = true;
            return;
        }

        const domNode = el.canvasMount.querySelector(`[data-design-uid="${info.node._uid}"]`);
        if (domNode) {
            domNode.classList.add('is-design-selected');
        }

        if (info.node.is_root || !state.currentScreen?.editable) {
            el.selectionBar.hidden = true;
            return;
        }

        const spanText = info.node.props?.span ? ` · span ${info.node.props.span}` : '';
        el.selectionTag.textContent = `${info.node.name}${spanText}`;
        el.selectionBar.hidden = false;
    }

    function renderSlotTabs() {
        el.slotsTabs.innerHTML = '';
        const slotNames = ['main', ...Object.keys(state.ast?.slots || {})];
        slotNames.forEach((slotName) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `usim-ds-slot-tab${state.activeSlot === slotName ? ' is-active' : ''}`;
            btn.textContent = slotName;
            btn.addEventListener('click', () => {
                state.activeSlot = slotName;
                const slotRoot = getSlotRootNode(state.ast, slotName);
                state.selectedUid = slotRoot?._uid || null;
                renderSlotTabs();
                renderOutline();
                renderInspector();
                refreshPreviewNow();
            });

            if (slotName !== 'main' && state.currentScreen?.editable) {
                const rm = document.createElement('span');
                rm.className = 'usim-ds-slot-remove';
                rm.textContent = '×';
                rm.title = `Remove ${slotName} slot`;
                rm.addEventListener('click', (e) => {
                    e.stopPropagation();
                    pushUndoSnapshot();
                    removeSlot(state.ast, slotName);
                    if (state.activeSlot === slotName) {
                        state.activeSlot = 'main';
                        state.selectedUid = state.ast.root?._uid || null;
                    }
                    renderSlotTabs();
                    renderOutline();
                    renderInspector();
                    refreshPreviewNow();
                });
                btn.appendChild(rm);
            }

            el.slotsTabs.appendChild(btn);
        });
    }

    function renderPalette() {
        el.palettePanel.innerHTML = '';
        const categories = [
            { id: 'layout', title: 'Layout & Containers' },
            { id: 'forms', title: 'Form Inputs' },
            { id: 'actions', title: 'Actions' },
            { id: 'display', title: 'Display' },
            { id: 'collections', title: 'Collections' },
        ];

        categories.forEach((cat) => {
            const entries = state.palette.filter((p) => p.category === cat.id);
            if (entries.length === 0) return;

            const group = document.createElement('div');
            group.className = 'usim-ds-palette-group';
            const title = document.createElement('div');
            title.className = 'usim-ds-palette-group-title';
            title.textContent = cat.title;
            group.appendChild(title);

            const grid = document.createElement('div');
            grid.className = 'usim-ds-palette-grid';

            entries.forEach((entry) => {
                const item = document.createElement('div');
                item.className = 'usim-ds-palette-item';
                item.draggable = Boolean(state.currentScreen?.editable);
                item.innerHTML = `<span class="usim-ds-palette-item-left"><span>${entry.icon}</span><span>${entry.label}</span></span>`;

                const addBtn = document.createElement('button');
                addBtn.type = 'button';
                addBtn.className = 'usim-ds-palette-add';
                addBtn.textContent = '+';
                addBtn.title = `Add ${entry.label}`;
                addBtn.disabled = !state.currentScreen?.editable;
                addBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (!state.currentScreen?.editable) return;
                    pushUndoSnapshot();
                    const created = createNodeFromPalette(state.ast, entry);
                    const root = getSlotRootNode(state.ast, state.activeSlot);
                    const selInfo = state.selectedUid ? findNodeAndParent(root, state.selectedUid) : null;
                    const targetUid = selInfo?.node?.is_container ? selInfo.node._uid : (selInfo?.parent?._uid || root?._uid);
                    insertNode(state.ast, state.activeSlot, created, targetUid, 'inside');
                    state.selectedUid = created._uid;
                    renderOutline();
                    renderInspector();
                    schedulePreviewRefresh();
                });
                item.appendChild(addBtn);

                item.addEventListener('dragstart', (e) => {
                    state.dragPayload = { source: 'palette', type: entry.type };
                    e.dataTransfer?.setData('text/plain', entry.type);
                });

                grid.appendChild(item);
            });

            group.appendChild(grid);
            el.palettePanel.appendChild(group);
        });
    }

    function renderOutline() {
        el.outlinePanel.innerHTML = '';
        const root = getSlotRootNode(state.ast, state.activeSlot);
        if (!root) return;

        const renderTreeNode = (node, depth) => {
            const row = document.createElement('div');
            row.className = `usim-ds-outline-row${state.selectedUid === node._uid ? ' is-selected' : ''}`;
            row.style.paddingLeft = `${8 + depth * 14}px`;
            row.draggable = !node.is_root && Boolean(state.currentScreen?.editable);

            const nameSpan = document.createElement('span');
            nameSpan.className = 'usim-ds-outline-name';
            nameSpan.textContent = `${node.is_container ? '▾ ' : '• '}${node.name}`;
            row.appendChild(nameSpan);

            const badge = document.createElement('span');
            badge.className = 'usim-ds-outline-badge';
            badge.textContent = node.props?.visible === false ? `${node.type} · hidden` : node.type;
            row.appendChild(badge);

            row.addEventListener('click', () => selectNode(node._uid));

            if (!node.is_root) {
                row.addEventListener('dragstart', (e) => {
                    state.dragPayload = { source: 'node', uid: node._uid };
                    e.dataTransfer?.setData('text/plain', node._uid);
                });
            }

            row.addEventListener('dragover', (e) => {
                if (!state.dragPayload || !state.currentScreen?.editable) return;
                e.preventDefault();
                clearDropMarkers();
                const rect = row.getBoundingClientRect();
                const relY = (e.clientY - rect.top) / (rect.height || 1);
                const pos = node.is_root || (node.is_container && relY > 0.28 && relY < 0.72)
                    ? 'inside'
                    : (relY < 0.5 ? 'before' : 'after');
                row.classList.add(`is-drop-${pos}`);
            });

            row.addEventListener('drop', (e) => {
                if (!state.dragPayload || !state.currentScreen?.editable) return;
                e.preventDefault();
                const pos = row.classList.contains('is-drop-inside')
                    ? 'inside'
                    : (row.classList.contains('is-drop-before') ? 'before' : 'after');
                clearDropMarkers();
                applyDrop(node._uid, pos);
            });

            el.outlinePanel.appendChild(row);
            if (Array.isArray(node.children)) {
                node.children.forEach((child) => renderTreeNode(child, depth + 1));
            }
        };

        renderTreeNode(root, 0);
    }

    function renderInspector() {
        el.inspectorBody.innerHTML = '';
        const root = getSlotRootNode(state.ast, state.activeSlot);
        const info = state.selectedUid ? findNodeAndParent(root, state.selectedUid) : null;
        if (!info) {
            el.inspectorType.textContent = '';
            el.inspectorBody.innerHTML = '<div class="usim-ds-empty-hint">Select any component to edit its properties.</div>';
            return;
        }

        const node = info.node;
        const editable = Boolean(state.currentScreen?.editable);
        el.inspectorType.textContent = node.type;

        // 1. Identity
        const secId = createSection('Identity');
        secId.appendChild(createTextField('Component Name', node.name, !editable, (val) => {
            if (!val || val === node.name) return;
            pushUndoSnapshot();
            if (!renameNode(state.ast, state.activeSlot, node._uid, val)) {
                state.undoStack.pop();
                showToast('Name must be a valid PHP identifier (e.g. input_notes).', 'error');
                return;
            }
            renderOutline();
            schedulePreviewRefresh();
        }));
        if (!node.is_root) {
            secId.appendChild(createBoolField('Visible by default', node.props?.visible !== false, !editable, (checked) => {
                pushUndoSnapshot();
                updateNodeProp(state.ast, state.activeSlot, node._uid, 'visible', checked ? undefined : false);
                renderOutline();
                schedulePreviewRefresh();
            }));
        }
        el.inspectorBody.appendChild(secId);

        // 2. Grid & Placement (non-root)
        if (!node.is_root) {
            const secPlace = createSection('Grid & Placement');
            secPlace.appendChild(createNumberField('Column Span', node.props?.span ?? '', !editable, (val) => {
                pushUndoSnapshot();
                updateNodeProp(state.ast, state.activeSlot, node._uid, 'span', val === '' ? undefined : Number(val));
                schedulePreviewRefresh();
            }));
            secPlace.appendChild(createTextField('Width', node.props?.width ?? '', !editable, (val) => {
                pushUndoSnapshot();
                updateNodeProp(state.ast, state.activeSlot, node._uid, 'width', val);
                schedulePreviewRefresh();
            }, 'full, auto, 240px, min(400px, 92vw)'));
            secPlace.appendChild(createSelectField('Align', node.props?.align ?? '', ['', 'start', 'center', 'end', 'stretch'], !editable, (val) => {
                pushUndoSnapshot();
                updateNodeProp(state.ast, state.activeSlot, node._uid, 'align', val);
                schedulePreviewRefresh();
            }));
            secPlace.appendChild(createSelectField('Justify', node.props?.justify ?? '', ['', 'start', 'center', 'end', 'space-between'], !editable, (val) => {
                pushUndoSnapshot();
                updateNodeProp(state.ast, state.activeSlot, node._uid, 'justify', val);
                schedulePreviewRefresh();
            }));
            el.inspectorBody.appendChild(secPlace);
        }

        // 3. Container Grid Settings
        if (node.is_container) {
            const secGrid = createSection('Container Grid');
            const currentCols = Array.isArray(node.grid?.cols) ? node.grid.cols.join(', ') : (node.grid?.cols || '1fr');

            const presetsWrap = document.createElement('div');
            presetsWrap.className = 'usim-ds-presets';
            ['1fr', '1fr, 1fr', '1fr, 1fr, 1fr', '1fr, auto', '2fr, 1fr', 'auto, auto'].forEach((preset) => {
                const pBtn = document.createElement('button');
                pBtn.type = 'button';
                pBtn.className = 'usim-ds-preset-btn';
                pBtn.textContent = `[${preset}]`;
                pBtn.disabled = !editable;
                pBtn.addEventListener('click', () => {
                    pushUndoSnapshot();
                    updateNodeGrid(state.ast, state.activeSlot, node._uid, 'cols', preset.split(',').map((s) => s.trim()));
                    renderInspector();
                    schedulePreviewRefresh();
                });
                presetsWrap.appendChild(pBtn);
            });
            secGrid.appendChild(presetsWrap);

            secGrid.appendChild(createTextField('Grid Columns (comma-separated)', currentCols, !editable, (val) => {
                const cols = val.split(',').map((s) => s.trim()).filter(Boolean);
                pushUndoSnapshot();
                updateNodeGrid(state.ast, state.activeSlot, node._uid, 'cols', cols.length ? cols : ['1fr']);
                schedulePreviewRefresh();
            }));
            secGrid.appendChild(createSelectField('Gap', node.grid?.gap ?? '', ['', 'none', 'xs', 's', 'm', 'l', 'xl'], !editable, (val) => {
                pushUndoSnapshot();
                updateNodeGrid(state.ast, state.activeSlot, node._uid, 'gap', val);
                schedulePreviewRefresh();
            }));
            secGrid.appendChild(createNumberField('Default Span', node.grid?.default_span ?? '', !editable, (val) => {
                pushUndoSnapshot();
                updateNodeGrid(state.ast, state.activeSlot, node._uid, 'default_span', val === '' ? undefined : Number(val));
                schedulePreviewRefresh();
            }));
            secGrid.appendChild(createSelectField('Grid Align', node.grid?.align ?? '', ['', 'start', 'center', 'end', 'stretch'], !editable, (val) => {
                pushUndoSnapshot();
                updateNodeGrid(state.ast, state.activeSlot, node._uid, 'align', val);
                schedulePreviewRefresh();
            }));
            secGrid.appendChild(createSelectField('Grid Justify', node.grid?.justify ?? '', ['', 'start', 'center', 'end', 'space-between'], !editable, (val) => {
                pushUndoSnapshot();
                updateNodeGrid(state.ast, state.activeSlot, node._uid, 'justify', val);
                schedulePreviewRefresh();
            }));
            el.inspectorBody.appendChild(secGrid);
        }

        // 4. Component-Specific Properties from Palette schema
        const paletteEntry = state.palette.find((p) => p.type === node.type)
            || (node.is_container ? state.palette.find((p) => p.type === 'container') : null);
        if (paletteEntry && Array.isArray(paletteEntry.inspector)) {
            const secWidget = createSection(`${paletteEntry.label} Properties`);
            paletteEntry.inspector.forEach((field) => {
                const currentVal = node.props?.[field.key];
                if (field.control === 'image_src') {
                    secWidget.appendChild(createImageSrcField(field.label, currentVal ?? '', node.props?.storage ?? '', !editable, (val) => {
                        pushUndoSnapshot();
                        updateNodeProp(state.ast, state.activeSlot, node._uid, field.key, val);
                        schedulePreviewRefresh();
                    }));
                } else if (field.control === 'boolean') {
                    secWidget.appendChild(createBoolField(field.label, Boolean(currentVal), !editable, (checked) => {
                        pushUndoSnapshot();
                        updateNodeProp(state.ast, state.activeSlot, node._uid, field.key, checked ? true : undefined);
                        schedulePreviewRefresh();
                    }));
                } else if (field.control === 'select') {
                    secWidget.appendChild(createSelectField(field.label, currentVal ?? '', field.options || [], !editable, (val) => {
                        pushUndoSnapshot();
                        updateNodeProp(state.ast, state.activeSlot, node._uid, field.key, val);
                        schedulePreviewRefresh();
                    }));
                } else if (field.control === 'number') {
                    secWidget.appendChild(createNumberField(field.label, currentVal ?? '', !editable, (val) => {
                        pushUndoSnapshot();
                        updateNodeProp(state.ast, state.activeSlot, node._uid, field.key, val === '' ? undefined : Number(val));
                        schedulePreviewRefresh();
                    }));
                } else {
                    secWidget.appendChild(createTextField(field.label, currentVal ?? '', !editable, (val) => {
                        pushUndoSnapshot();
                        updateNodeProp(state.ast, state.activeSlot, node._uid, field.key, val);
                        if (node.type === 'image' && field.key === 'storage') {
                            renderInspector();
                        }
                        schedulePreviewRefresh();
                    }));
                }
            });
            el.inspectorBody.appendChild(secWidget);
        }
    }

    function createSection(title) {
        const sec = document.createElement('div');
        sec.className = 'usim-ds-prop-section';
        const h = document.createElement('div');
        h.className = 'usim-ds-prop-section-title';
        h.textContent = title;
        sec.appendChild(h);
        return sec;
    }

    function createTextField(labelText, value, disabled, onChange, placeholder = '') {
        const row = document.createElement('div');
        row.className = 'usim-ds-prop-row';
        const label = document.createElement('label');
        label.textContent = labelText;
        const input = document.createElement('input');
        input.type = 'text';
        input.value = value === undefined || value === null ? '' : String(value);
        input.placeholder = placeholder;
        input.disabled = disabled;
        input.addEventListener('change', () => onChange(input.value));
        row.append(label, input);
        return row;
    }

    function createNumberField(labelText, value, disabled, onChange) {
        const row = document.createElement('div');
        row.className = 'usim-ds-prop-row';
        const label = document.createElement('label');
        label.textContent = labelText;
        const input = document.createElement('input');
        input.type = 'number';
        input.value = value === undefined || value === null ? '' : String(value);
        input.disabled = disabled;
        input.addEventListener('change', () => onChange(input.value));
        row.append(label, input);
        return row;
    }

    function createSelectField(labelText, value, options, disabled, onChange) {
        const row = document.createElement('div');
        row.className = 'usim-ds-prop-row';
        const label = document.createElement('label');
        label.textContent = labelText;
        const select = document.createElement('select');
        select.disabled = disabled;
        options.forEach((optVal) => {
            const opt = document.createElement('option');
            opt.value = optVal;
            opt.textContent = optVal === '' ? '— default —' : optVal;
            select.appendChild(opt);
        });
        select.value = value === undefined || value === null ? '' : String(value);
        select.addEventListener('change', () => onChange(select.value));
        row.append(label, select);
        return row;
    }

    function createBoolField(labelText, checked, disabled, onChange) {
        const label = document.createElement('label');
        label.className = 'usim-ds-prop-check';
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.checked = Boolean(checked);
        input.disabled = disabled;
        input.addEventListener('change', () => onChange(input.checked));
        const span = document.createElement('span');
        span.textContent = labelText;
        label.append(input, span);
        return label;
    }

    function createImageSrcField(labelText, value, storageDir, disabled, onChange) {
        const row = document.createElement('div');
        row.className = 'usim-ds-prop-row usim-ds-combobox';

        const label = document.createElement('label');
        label.textContent = labelText;

        const inputWrap = document.createElement('div');
        inputWrap.className = 'usim-ds-combobox-input-wrap';

        const input = document.createElement('input');
        input.type = 'text';
        input.value = value === undefined || value === null ? '' : String(value);
        input.placeholder = '/images/... or https://...';
        input.disabled = disabled;

        const toggleBtn = document.createElement('button');
        toggleBtn.type = 'button';
        toggleBtn.className = 'usim-ds-combobox-toggle';
        toggleBtn.title = 'Browse project images';
        toggleBtn.textContent = '▾';
        toggleBtn.disabled = disabled;

        const menu = document.createElement('div');
        menu.className = 'usim-ds-combobox-menu';
        menu.hidden = true;

        let loadedItems = null;

        function closeMenu() {
            menu.hidden = true;
            if (activeComboboxMenu === menu) {
                activeComboboxMenu = null;
            }
        }

        function renderMenuItems(items, filterText) {
            menu.innerHTML = '';
            const query = String(filterText || '').trim().toLowerCase();
            const filtered = query === ''
                ? items
                : items.filter((item) => (
                    String(item.label || '').toLowerCase().includes(query)
                    || String(item.value || '').toLowerCase().includes(query)
                ));

            if (filtered.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'usim-ds-combobox-empty';
                empty.textContent = 'No matching local images — you can also type any URL.';
                menu.appendChild(empty);
                return;
            }

            filtered.forEach((item) => {
                const opt = document.createElement('button');
                opt.type = 'button';
                opt.className = 'usim-ds-combobox-item';
                if (input.value === item.value) {
                    opt.classList.add('is-selected');
                }

                const thumb = document.createElement('img');
                thumb.className = 'usim-ds-combobox-thumb';
                thumb.src = item.preview_url || item.value;
                thumb.alt = '';
                thumb.loading = 'lazy';

                const text = document.createElement('span');
                text.className = 'usim-ds-combobox-label';
                text.textContent = item.label || item.value;
                text.title = item.value;

                const badge = document.createElement('span');
                badge.className = `usim-ds-combobox-badge is-${item.source || 'public'}`;
                badge.textContent = item.source === 'storage' ? 'storage' : 'public';

                opt.append(thumb, text, badge);

                const selectItem = (e) => {
                    e.preventDefault();
                    input.value = item.value;
                    closeMenu();
                    onChange(item.value);
                };
                opt.addEventListener('mousedown', selectItem);
                opt.addEventListener('click', (e) => e.preventDefault());

                menu.appendChild(opt);
            });
        }

        async function openMenu(forceRefresh = false) {
            if (disabled) return;
            if (activeComboboxMenu && activeComboboxMenu !== menu) {
                activeComboboxMenu.hidden = true;
            }
            activeComboboxMenu = menu;
            menu.hidden = false;

            const cacheKey = String(storageDir || '').trim() || '__public__';
            if (forceRefresh || !Array.isArray(state.imageAssetsCache[cacheKey])) {
                menu.innerHTML = '<div class="usim-ds-combobox-empty">Loading images…</div>';
            }

            try {
                loadedItems = await fetchImageAssets(storageDir, forceRefresh);
                if (!menu.hidden) {
                    renderMenuItems(loadedItems, input.value);
                }
            } catch (err) {
                if (!menu.hidden) {
                    menu.innerHTML = '';
                    const empty = document.createElement('div');
                    empty.className = 'usim-ds-combobox-empty';
                    empty.textContent = err.message || 'Could not load image list.';
                    menu.appendChild(empty);
                }
            }
        }

        input.addEventListener('focus', () => openMenu(false));
        input.addEventListener('input', () => {
            if (!menu.hidden && Array.isArray(loadedItems)) {
                renderMenuItems(loadedItems, input.value);
            }
        });
        input.addEventListener('change', () => onChange(input.value));
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeMenu();
            }
        });

        toggleBtn.addEventListener('click', () => {
            if (menu.hidden) {
                input.focus();
                openMenu(true);
            } else {
                closeMenu();
            }
        });

        inputWrap.append(input, toggleBtn);
        row.append(label, inputWrap, menu);
        return row;
    }

    async function openDiffModal() {
        await refreshPreviewNow();
        el.diffLines.innerHTML = '';

        const plan = state.syncPlan || {
            missing_properties: [],
            removable_properties: [],
            referenced_orphan_properties: [],
            missing_handlers: [],
            missing_request_fields: [],
        };
        const removable = plan.removable_properties || [];
        const referenced = plan.referenced_orphan_properties || [];
        const summaryParts = [];
        if (plan.missing_properties.length > 0) {
            summaryParts.push(`<strong>Screen PHP properties (+${plan.missing_properties.length}):</strong> ${plan.missing_properties.map((p) => `<code>$${p.name}</code>`).join(', ')}`);
        }
        if (removable.length > 0) {
            summaryParts.push(`<strong>Orphaned Screen PHP properties (−${removable.length}):</strong> ${removable.map((p) => `<code>$${p.name}</code>`).join(', ')}`);
        }
        if (plan.missing_handlers.length > 0) {
            summaryParts.push(`<strong>Button handler stubs (+${plan.missing_handlers.length}):</strong> ${plan.missing_handlers.map((h) => `<code>${h.method}()</code>`).join(', ')}`);
        }
        if (plan.missing_request_fields.length > 0) {
            summaryParts.push(`<strong>UIRequest validation rules (+${plan.missing_request_fields.length}):</strong> ${plan.missing_request_fields.map((f) => `<code>${f.field_key}</code>`).join(', ')}`);
        }
        el.syncSummary.innerHTML = summaryParts.length > 0
            ? summaryParts.join('<br>')
            : 'Layout-only YAML update (no new Screen PHP properties, handlers, or UIRequest fields needed).';

        if (referenced.length > 0) {
            const warning = document.createElement('div');
            warning.className = 'usim-ds-sync-warning';
            const details = referenced.map((p) => {
                const methods = (p.methods || []).map((m) => `<code>${m}()</code>`).join(', ');
                return `<code>$${p.name}</code> (referenced in ${methods})`;
            }).join(', ');
            warning.innerHTML = `<strong>Warning — referenced orphaned properties kept:</strong> ${details}. Update those methods or make the property nullable to avoid runtime errors.`;
            el.syncSummary.appendChild(warning);
        }

        if (el.syncRemoveOrphansWrap) {
            el.syncRemoveOrphansWrap.style.display = removable.length > 0 ? '' : 'none';
        }

        const lines = state.diff?.lines || [];
        if (lines.length === 0) {
            el.diffLines.innerHTML = '<div class="usim-ds-empty-hint">No YAML changes detected.</div>';
        } else {
            lines.forEach((line) => {
                const row = document.createElement('div');
                row.className = `usim-ds-diff-line is-${line.type}`;
                const symbol = line.type === 'add' ? '+' : (line.type === 'remove' ? '−' : ' ');
                row.innerHTML = `<span class="usim-ds-diff-num">${line.old_line ?? ''}</span><span class="usim-ds-diff-num">${line.new_line ?? ''}</span><span>${symbol}</span><span></span>`;
                row.lastChild.textContent = line.text;
                el.diffLines.appendChild(row);
            });
        }

        el.diffModal.hidden = false;
    }

    async function performSave() {
        if (!state.currentScreen?.editable) return;
        try {
            const data = await apiFetch('/save', {
                method: 'POST',
                body: JSON.stringify({
                    screen: state.currentScreen.id,
                    ast: state.ast,
                    sync_php_properties: el.syncProps.checked,
                    sync_php_handlers: el.syncHandlers.checked,
                    sync_remove_orphaned_properties: el.syncRemoveOrphans ? el.syncRemoveOrphans.checked : true,
                    sync_ui_request: el.syncRequest.checked,
                }),
            });
            state.dirty = false;
            state.originalYaml = data.yaml || state.draftYaml;
            state.hasDiskUndo = Boolean(data.has_undo);
            el.diffModal.hidden = true;
            syncToolbarButtons();
            const count = (data.updated_files || []).length;
            showToast(count > 0 ? `Saved ${count} file(s) successfully (${data.history_id}).` : 'No file changes to save.', 'success');
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    async function performDiskUndo() {
        try {
            const data = await apiFetch('/undo', {
                method: 'POST',
                body: JSON.stringify({ force: false }),
            });
            showToast(data.message || 'Reverted last save.', 'success');
            await loadDocument(state.currentScreen.id);
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    // ─── Event Wiring ────────────────────────────────────────────────────────
    el.screenSelect.addEventListener('change', () => loadDocument(el.screenSelect.value));
    el.includeVendor.addEventListener('change', () => loadScreensList());
    el.showHidden.addEventListener('change', () => {
        state.showHidden = el.showHidden.checked;
        refreshPreviewNow();
    });

    el.viewportGroup.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-viewport]');
        if (!btn) return;
        state.viewport = btn.getAttribute('data-viewport');
        el.viewportWrap.setAttribute('data-viewport', state.viewport);
        el.viewportGroup.querySelectorAll('.usim-ds-seg-btn').forEach((b) => b.classList.toggle('is-active', b === btn));
    });

    el.themeToggle.addEventListener('click', () => {
        const html = document.documentElement;
        const next = html.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        html.setAttribute('data-theme', next);
        el.themeToggle.textContent = next === 'light' ? '☀️' : '🌙';
    });

    document.querySelectorAll('[data-left-tab]').forEach((tabBtn) => {
        tabBtn.addEventListener('click', () => {
            const tab = tabBtn.getAttribute('data-left-tab');
            document.querySelectorAll('[data-left-tab]').forEach((b) => b.classList.toggle('is-active', b === tabBtn));
            el.palettePanel.hidden = tab !== 'palette';
            el.outlinePanel.hidden = tab !== 'outline';
        });
    });

    el.addSlotSelect.addEventListener('change', () => {
        const slotName = el.addSlotSelect.value;
        el.addSlotSelect.value = '';
        if (!slotName || !state.currentScreen?.editable) return;
        pushUndoSnapshot();
        if (!addSlot(state.ast, slotName)) {
            state.undoStack.pop();
            showToast(`Slot '${slotName}' already exists.`, 'error');
            return;
        }
        state.activeSlot = slotName;
        state.selectedUid = getSlotRootNode(state.ast, slotName)?._uid || null;
        renderSlotTabs();
        renderOutline();
        renderInspector();
        refreshPreviewNow();
    });

    el.selectionBar.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-sel-act]');
        if (!btn || !state.selectedUid || !state.currentScreen?.editable) return;
        const act = btn.getAttribute('data-sel-act');
        const root = getSlotRootNode(state.ast, state.activeSlot);
        const info = findNodeAndParent(root, state.selectedUid);
        if (!info || info.node.is_root) return;

        pushUndoSnapshot();
        if (act === 'up') {
            if (!reorderNodeByOffset(state.ast, state.activeSlot, state.selectedUid, -1)) state.undoStack.pop();
        } else if (act === 'down') {
            if (!reorderNodeByOffset(state.ast, state.activeSlot, state.selectedUid, 1)) state.undoStack.pop();
        } else if (act === 'span-inc') {
            const current = Number(info.node.props?.span || 1);
            updateNodeProp(state.ast, state.activeSlot, state.selectedUid, 'span', current + 1);
        } else if (act === 'span-dec') {
            const current = Number(info.node.props?.span || 1);
            updateNodeProp(state.ast, state.activeSlot, state.selectedUid, 'span', current > 1 ? current - 1 : undefined);
        } else if (act === 'duplicate') {
            const copy = duplicateNode(state.ast, state.activeSlot, state.selectedUid);
            if (copy) state.selectedUid = copy._uid;
        } else if (act === 'delete') {
            const parentUid = info.parent?._uid || root?._uid;
            removeNode(state.ast, state.activeSlot, state.selectedUid);
            state.selectedUid = parentUid;
        }

        renderOutline();
        renderInspector();
        schedulePreviewRefresh();
    });

    el.undoBtn.addEventListener('click', () => {
        if (state.undoStack.length === 0) return;
        state.redoStack.push(deepClone(state.ast));
        state.ast = state.undoStack.pop();
        state.dirty = true;
        renderSlotTabs();
        renderOutline();
        renderInspector();
        schedulePreviewRefresh();
        syncToolbarButtons();
    });

    el.redoBtn.addEventListener('click', () => {
        if (state.redoStack.length === 0) return;
        state.undoStack.push(deepClone(state.ast));
        state.ast = state.redoStack.pop();
        state.dirty = true;
        renderSlotTabs();
        renderOutline();
        renderInspector();
        schedulePreviewRefresh();
        syncToolbarButtons();
    });

    el.diskUndoBtn.addEventListener('click', () => performDiskUndo());
    el.diffBtn.addEventListener('click', () => openDiffModal());
    el.saveBtn.addEventListener('click', () => openDiffModal());
    el.diffClose.addEventListener('click', () => { el.diffModal.hidden = true; });
    el.diffCancel.addEventListener('click', () => { el.diffModal.hidden = true; });
    el.modalSaveBtn.addEventListener('click', () => performSave());

    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !e.shiftKey) {
            if (document.activeElement?.tagName === 'INPUT' || document.activeElement?.tagName === 'TEXTAREA') return;
            e.preventDefault();
            el.undoBtn.click();
        } else if ((e.ctrlKey || e.metaKey) && (e.key.toLowerCase() === 'y' || (e.key.toLowerCase() === 'z' && e.shiftKey))) {
            if (document.activeElement?.tagName === 'INPUT' || document.activeElement?.tagName === 'TEXTAREA') return;
            e.preventDefault();
            el.redoBtn.click();
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            if (!el.saveBtn.disabled) openDiffModal();
        }
    });

    // Boot Studio
    loadScreensList().catch((err) => showToast(err.message, 'error'));
})(window);
