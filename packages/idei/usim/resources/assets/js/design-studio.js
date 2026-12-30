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

    // ─── Disabled Control Neutralizer (preview only) ─────────────────────────
    function neutralizeDisabledControls(root) {
        if (!root || typeof root.querySelectorAll !== 'function') return 0;
        let count = 0;
        root.querySelectorAll('button[disabled], input[disabled], select[disabled], textarea[disabled], fieldset[disabled]').forEach((node) => {
            node.removeAttribute('disabled');
            node.setAttribute('aria-disabled', 'true');
            node.setAttribute('data-design-disabled', '1');
            count++;
        });
        return count;
    }

    // ─── Translation Key Resolver (pure helper) ──────────────────────────────
    function resolveTranslationKey(value, prefix) {
        if (typeof value !== 'string') return null;
        const trimmed = value.trim();
        if (trimmed === '') return null;

        if (trimmed.startsWith('t:')) {
            const raw = trimmed.slice(2).trim();
            if (raw === '') return null;
            const resolved = raw.startsWith('.')
                ? (prefix ? `${prefix}${raw}` : raw)
                : raw;
            return resolved.includes('.') ? resolved : null;
        }

        if (/^\.[a-zA-Z_][a-zA-Z0-9_.-]*$/.test(trimmed)) {
            if (!prefix) return null;
            const resolved = `${prefix}${trimmed}`;
            return resolved.includes('.') ? resolved : null;
        }

        return null;
    }

    const PRIMARY_TEXT_PROP_BY_TYPE = {
        button: 'label',
        new_label: 'text',
        label: 'text',
        input: 'label',
        textarea: 'label',
        select: 'label',
        checkbox: 'label',
        rich_text: 'label',
        uploader: 'label',
        item_list: 'title',
        table: 'title',
        card_grid: 'title',
    };

    // ─── Safe Editor URL Helpers ─────────────────────────────────────────────
    function parseSafeEditorScheme(url) {
        if (typeof url !== 'string') return null;
        const match = url.trim().match(/^([a-z][a-z0-9+.-]*):\/\//i);
        if (!match) return null;
        const scheme = match[1].toLowerCase();
        if (scheme === 'javascript' || scheme === 'data' || scheme === 'vbscript') return null;
        return scheme;
    }

    function launchEditorUrl(url) {
        if (!parseSafeEditorScheme(url)) return false;
        if (globalScope.parent && globalScope.parent !== globalScope) {
            try {
                globalScope.parent.postMessage(
                    { type: 'usim:open-editor-url', url },
                    globalScope.location.origin,
                );
                return true;
            } catch (_err) {
                // Fall through to local anchor click
            }
        }
        const link = document.createElement('a');
        link.href = url;
        link.style.display = 'none';
        document.body.appendChild(link);
        link.click();
        setTimeout(() => {
            link.remove();
        }, 1500);
        return true;
    }

    // ─── Mountable Studio Controller (browser only) ──────────────────────────
    function mountStudio(boot) {
        const abortController = new AbortController();
        const { signal } = abortController;
        const isOverlay = boot.mode === 'overlay';
        const isolateIds = Boolean(boot.isolateIds);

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
            orientation: 'landscape',
            dirty: false,
            hasDiskUndo: false,
            undoStack: [],
            redoStack: [],
            dragPayload: null,
            previewTimer: null,
            previewSeq: 0,
            previewAbortController: null,
            previewRenderer: null,
            imageAssetsCache: {},
            i18n: {
                prefix: null,
                locales: [],
                previewLocale: 'en',
                translatableProps: [],
                autoMode: false,
                autoKeys: {},
                entries: {},
            },
            translationDrafts: {},
            copiedLocales: {},
            translationChanges: [],
            translationWarnings: [],
        };

        let activeComboboxMenu = null;
        let contextMenuEl = null;
        let inlineEditorEl = null;
        const pendingLookups = new Set();

        function closeInlineEditor() {
            if (inlineEditorEl) {
                inlineEditorEl.remove();
                inlineEditorEl = null;
            }
        }

        function hideContextMenu() {
            if (contextMenuEl) {
                contextMenuEl.remove();
                contextMenuEl = null;
            }
        }

        document.addEventListener('click', (e) => {
            if (activeComboboxMenu) {
                const container = e.target.closest?.('.usim-ds-combobox');
                if (!container || !container.contains(activeComboboxMenu)) {
                    activeComboboxMenu.hidden = true;
                    activeComboboxMenu = null;
                }
            }
            if (contextMenuEl && !contextMenuEl.contains(e.target)) {
                hideContextMenu();
            }
        }, { signal });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && contextMenuEl) {
                hideContextMenu();
            }
        }, { signal });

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
            extendScreenBtn: document.getElementById('ds-extend-screen-btn'),
            dirtyBadge: document.getElementById('ds-dirty-badge'),
            viewportGroup: document.getElementById('ds-viewport-group'),
            viewportWrap: document.getElementById('ds-viewport-wrap'),
            orientationBtn: document.getElementById('ds-orientation-btn'),
            viewportMeta: document.getElementById('ds-viewport-meta'),
            showHidden: document.getElementById('ds-show-hidden'),
            localeSelect: document.getElementById('ds-locale-select'),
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
            canvasMount: boot.canvasMount || document.getElementById('design-canvas-mount'),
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
            newScreenBtn: document.getElementById('ds-new-screen-btn'),
            newScreenModal: document.getElementById('ds-new-screen-modal'),
            newScreenClose: document.getElementById('ds-new-screen-close'),
            newScreenCancel: document.getElementById('ds-new-screen-cancel'),
            newScreenSubmit: document.getElementById('ds-new-screen-submit'),
            newScreenName: document.getElementById('ds-new-screen-name'),
            newScreenType: document.getElementById('ds-new-screen-type'),
            newScreenVisibility: document.getElementById('ds-new-screen-visibility'),
            newScreenRequest: document.getElementById('ds-new-screen-request'),
            newScreenI18n: document.getElementById('ds-new-screen-i18n'),
            toast: document.getElementById('ds-toast'),
        };

        let disabledObserver = null;
        if (el.canvasMount && typeof MutationObserver !== 'undefined') {
            disabledObserver = new MutationObserver((mutations) => {
                mutations.forEach((m) => {
                    const t = m.target;
                    if (t && t.nodeType === 1 && t.hasAttribute('disabled') && el.canvasMount.contains(t)) {
                        t.removeAttribute('disabled');
                        t.setAttribute('aria-disabled', 'true');
                        t.setAttribute('data-design-disabled', '1');
                    }
                });
            });
            disabledObserver.observe(el.canvasMount, { subtree: true, attributes: true, attributeFilter: ['disabled'] });
        }

    let toastTimer = null;
    function showToast(message, type = 'info', durationMs = 3800) {
        if (!el.toast) return;
        el.toast.textContent = message;
        el.toast.className = `usim-ds-toast is-${type}`;
        el.toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            el.toast.hidden = true;
        }, durationMs);
    }

    function showEditorLaunchToast(message, editorUrl, targetPath) {
        if (!el.toast) return;
        el.toast.innerHTML = '';
        el.toast.className = 'usim-ds-toast is-info';

        const textSpan = document.createElement('span');
        textSpan.textContent = message;
        el.toast.appendChild(textSpan);

        if (parseSafeEditorScheme(editorUrl)) {
            const openLink = document.createElement('a');
            openLink.href = editorUrl;
            openLink.className = 'usim-ds-toast-action';
            openLink.textContent = 'Open in IDE';
            el.toast.appendChild(openLink);
        }

        const copyBtn = document.createElement('button');
        copyBtn.type = 'button';
        copyBtn.className = 'usim-ds-toast-action';
        copyBtn.textContent = 'Copy path';
        copyBtn.addEventListener('click', () => {
            navigator.clipboard?.writeText(targetPath).catch(() => {});
            copyBtn.textContent = 'Copied';
            setTimeout(() => {
                copyBtn.textContent = 'Copy path';
            }, 1500);
        });
        el.toast.appendChild(copyBtn);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'usim-ds-toast-close';
        closeBtn.setAttribute('aria-label', 'Dismiss');
        closeBtn.textContent = '✕';
        closeBtn.addEventListener('click', () => {
            clearTimeout(toastTimer);
            el.toast.hidden = true;
        });
        el.toast.appendChild(closeBtn);

        el.toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            el.toast.hidden = true;
        }, 7500);
    }

    async function apiFetch(endpoint, options = {}) {
        const headers = {
            Accept: 'application/json',
            ...(boot.token ? { 'X-USIM-Design-Token': boot.token } : {}),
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

    function takeSnapshot() {
        return {
            ast: deepClone(state.ast),
            drafts: deepClone(state.translationDrafts),
            copiedLocales: deepClone(state.copiedLocales),
        };
    }

    function restoreSnapshot(snap) {
        if (!snap) return;
        if (snap.ast) {
            state.ast = snap.ast;
            state.translationDrafts = snap.drafts || {};
            state.copiedLocales = snap.copiedLocales || {};
        } else {
            state.ast = snap;
        }
    }

    function pushUndoSnapshot() {
        if (!state.ast) return;
        state.undoStack.push(takeSnapshot());
        if (state.undoStack.length > 60) state.undoStack.shift();
        state.redoStack = [];
        state.dirty = true;
        syncToolbarButtons();
    }

    function resolveNodePropTranslationKey(node, prop) {
        const rawVal = node?.props?.[prop] ?? '';
        const rawStr = rawVal === undefined || rawVal === null ? '' : String(rawVal);
        const explicitKey = resolveTranslationKey(rawStr, state.i18n.prefix);
        if (explicitKey) {
            return { fullKey: explicitKey, isAuto: false };
        }
        if (rawStr.trim() === '' && node?.name) {
            const autoKey = state.i18n.autoKeys?.[node.name]?.[prop] || null;
            if (autoKey) {
                return { fullKey: autoKey, isAuto: true };
            }
        }
        return { fullKey: null, isAuto: false };
    }

    function getEffectiveLocaleTextForKey(fullKey, locale) {
        if (!fullKey) return '';
        const targetLocale = locale || state.i18n.previewLocale;
        const draftVal = state.translationDrafts[fullKey]?.[targetLocale];
        if (draftVal !== undefined) return draftVal;
        const entryVal = state.i18n.entries[fullKey]?.values?.[targetLocale];
        return entryVal !== undefined && entryVal !== null ? String(entryVal) : '';
    }

    function getEffectiveLocaleText(rawVal, locale) {
        const fullKey = resolveTranslationKey(rawVal, state.i18n.prefix);
        if (!fullKey) return rawVal === undefined || rawVal === null ? '' : String(rawVal);
        return getEffectiveLocaleTextForKey(fullKey, locale);
    }

    function setTranslationDraft(fullKey, locale, value) {
        if (!state.translationDrafts[fullKey]) {
            state.translationDrafts[fullKey] = {};
        }
        state.translationDrafts[fullKey][locale] = value;
        if (Array.isArray(state.copiedLocales[fullKey])) {
            state.copiedLocales[fullKey] = state.copiedLocales[fullKey].filter((loc) => loc !== locale);
        }
    }

    async function ensureTranslationEntry(rawOrFullKey) {
        const fullKey = resolveTranslationKey(rawOrFullKey, state.i18n.prefix) || rawOrFullKey;
        if (!fullKey || !fullKey.includes('.') || state.i18n.entries[fullKey] || pendingLookups.has(fullKey) || !state.currentScreen) {
            return;
        }
        pendingLookups.add(fullKey);
        try {
            const data = await apiFetch('/translations/lookup', {
                method: 'POST',
                body: JSON.stringify({ screen: state.currentScreen.id, keys: [fullKey] }),
            });
            if (data.entries && typeof data.entries === 'object') {
                Object.assign(state.i18n.entries, data.entries);
                renderInspector();
            }
        } catch (_err) {
            // ignore transient lookup failures
        } finally {
            pendingLookups.delete(fullKey);
        }
    }

    function renderLocaleSelect() {
        if (!el.localeSelect) return;
        el.localeSelect.innerHTML = '';
        const locales = state.i18n.locales || [];
        if (locales.length === 0) {
            el.localeSelect.hidden = true;
            return;
        }
        el.localeSelect.hidden = false;
        locales.forEach((loc) => {
            const opt = document.createElement('option');
            opt.value = loc.code;
            opt.textContent = loc.code.toUpperCase();
            opt.title = loc.name || loc.code;
            el.localeSelect.appendChild(opt);
        });
        el.localeSelect.value = state.i18n.previewLocale || locales[0].code;
    }

    function syncToolbarButtons() {
        const editable = Boolean(state.currentScreen?.editable);
        if (el.undoBtn) el.undoBtn.disabled = state.undoStack.length === 0;
        if (el.redoBtn) el.redoBtn.disabled = state.redoStack.length === 0;
        if (el.diskUndoBtn) el.diskUndoBtn.disabled = !state.hasDiskUndo;
        if (el.saveBtn) el.saveBtn.disabled = !editable || !state.dirty || state.validationErrors.length > 0;
        if (el.modalSaveBtn) el.modalSaveBtn.disabled = !editable || state.validationErrors.length > 0;
        if (el.dirtyBadge) el.dirtyBadge.hidden = !state.dirty;
        if (el.readonlyBadge) el.readonlyBadge.hidden = editable || !state.currentScreen;
        if (el.extendScreenBtn) {
            el.extendScreenBtn.hidden = !state.currentScreen || editable || state.currentScreen.source !== 'vendor';
        }
    }

    function renderValidationBar() {
        if (!el.validationBar) return;
        if (state.validationErrors.length === 0) {
            el.validationBar.hidden = true;
            el.validationBar.textContent = '';
            return;
        }
        el.validationBar.hidden = false;
        el.validationBar.textContent = state.validationErrors.join(' • ');
    }

    function buildScreenOption(screen) {
        const opt = document.createElement('option');
        opt.value = screen.id;
        opt.textContent = screen.editable ? screen.label : `${screen.label} [vendor · read-only]`;
        return opt;
    }

    async function loadScreensList() {
        if (!el.screenSelect) return;
        const includeVendor = el.includeVendor?.checked ? '1' : '0';
        const data = await apiFetch(`/screens?include_vendor=${includeVendor}`);
        state.screens = data.screens || [];
        state.hasDiskUndo = Boolean(data.has_undo);

        el.screenSelect.innerHTML = '';
        if (state.screens.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'No .layout.yaml screens found';
            el.screenSelect.appendChild(opt);

            if (!state.currentScreen && boot.initialScreen) {
                try {
                    await loadDocument(boot.initialScreen);
                    if (state.currentScreen) {
                        el.screenSelect.innerHTML = '';
                        el.screenSelect.appendChild(buildScreenOption(state.currentScreen));
                        el.screenSelect.value = state.currentScreen.id;
                        if (state.currentScreen.source === 'vendor' && el.includeVendor) {
                            el.includeVendor.checked = true;
                        }
                    }
                } catch (err) {
                    showToast(err.message, 'error');
                }
            }
            return;
        }

        state.screens.forEach((screen) => {
            el.screenSelect.appendChild(buildScreenOption(screen));
        });

        const targetId = state.currentScreen?.id || boot.initialScreen || state.screens[0].id;
        const targetLower = String(targetId).toLowerCase();
        const match = state.screens.find((s) =>
            String(s.id).toLowerCase() === targetLower
            || String(s.slug || '').toLowerCase() === targetLower
            || String(s.screen_class || '').toLowerCase() === targetLower
        );

        if (!match && !state.currentScreen && boot.initialScreen) {
            try {
                await loadDocument(boot.initialScreen);
                if (state.currentScreen) {
                    const hasOpt = Array.from(el.screenSelect.options).some((o) => o.value === state.currentScreen.id);
                    if (!hasOpt) {
                        el.screenSelect.appendChild(buildScreenOption(state.currentScreen));
                    }
                    el.screenSelect.value = state.currentScreen.id;
                    if (state.currentScreen.source === 'vendor' && el.includeVendor) {
                        el.includeVendor.checked = true;
                    }
                    return;
                }
            } catch (err) {
                showToast(err.message, 'error');
            }
        }

        el.screenSelect.value = match ? match.id : state.screens[0].id;
        await loadDocument(el.screenSelect.value);
    }

    async function loadDocument(screenId) {
        if (!screenId) return;
        cancelPendingPreview();
        const isolateQuery = isolateIds ? '&isolate_ids=1' : '';
        const data = await apiFetch(`/document?screen=${encodeURIComponent(screenId)}&slot=main&show_hidden=${state.showHidden ? '1' : '0'}${isolateQuery}`);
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
        const i18nData = data.i18n || {};
        state.i18n = {
            prefix: i18nData.prefix || null,
            locales: Array.isArray(i18nData.locales) ? i18nData.locales : [],
            previewLocale: i18nData.active_locale || (i18nData.locales?.[0]?.code) || 'en',
            translatableProps: Array.isArray(i18nData.translatable_props) ? i18nData.translatable_props : [],
            autoMode: Boolean(i18nData.auto_mode),
            autoKeys: i18nData.auto_keys && typeof i18nData.auto_keys === 'object' ? i18nData.auto_keys : {},
            entries: i18nData.entries && typeof i18nData.entries === 'object' ? i18nData.entries : {},
        };
        state.translationDrafts = {};
        state.copiedLocales = {};
        state.translationChanges = [];
        state.translationWarnings = [];
        renderLocaleSelect();

        if (el.metaInfo) {
            el.metaInfo.textContent = state.currentScreen.request_class
                ? `UIRequest: ${state.currentScreen.request_class.split('\\').pop()}`
                : 'No linked UIRequest';
        }
        if (el.syncRequestWrap) {
            el.syncRequestWrap.style.display = state.currentScreen.request_path ? '' : 'none';
        }

        renderPalette();
        renderSlotTabs();
        renderOutline();
        renderCanvasPreview(data.preview_ui || {});
        renderInspector();
        renderValidationBar();
        syncToolbarButtons();
    }

    function cancelPendingPreview() {
        clearTimeout(state.previewTimer);
        state.previewTimer = null;
        state.previewSeq += 1;
        if (state.previewAbortController) {
            try {
                state.previewAbortController.abort();
            } catch (_err) {
                // ignore abort errors
            }
            state.previewAbortController = null;
        }
    }

    function commitActiveInspectorInput() {
        const active = document.activeElement;
        if (active && el.inspectorBody && el.inspectorBody.contains(active) && typeof active.blur === 'function') {
            active.blur();
        }
    }

    function schedulePreviewRefresh() {
        clearTimeout(state.previewTimer);
        state.previewTimer = setTimeout(refreshPreviewNow, 90);
    }

    async function refreshPreviewNow() {
        if (!state.currentScreen || !state.ast) return;
        clearTimeout(state.previewTimer);
        state.previewTimer = null;

        if (state.previewAbortController) {
            try {
                state.previewAbortController.abort();
            } catch (_err) {
                // ignore abort errors
            }
            state.previewAbortController = null;
        }

        const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        state.previewAbortController = controller;
        const seq = ++state.previewSeq;

        try {
            const payload = {
                screen: state.currentScreen.id,
                ast: state.ast,
                slot: state.activeSlot,
                show_hidden: state.showHidden,
                locale: state.i18n.previewLocale,
                translations: state.translationDrafts,
                client_context: buildSimulatedClientContext(),
            };
            if (isolateIds) {
                payload.isolate_ids = true;
            }
            const data = await apiFetch('/preview', {
                method: 'POST',
                body: JSON.stringify(payload),
                ...(controller ? { signal: controller.signal } : {}),
            });
            if (seq !== state.previewSeq) return;
            state.draftYaml = data.yaml || '';
            state.diff = data.diff || null;
            state.syncPlan = data.sync_plan || null;
            state.validationErrors = data.validation_errors || [];
            state.translationChanges = Array.isArray(data.translation_changes) ? data.translation_changes : [];
            state.translationWarnings = Array.isArray(data.translation_warnings) ? data.translation_warnings : [];

            renderCanvasPreview(data.preview_ui || {});
            renderValidationBar();
            syncToolbarButtons();
        } catch (err) {
            if (err?.name === 'AbortError' || seq !== state.previewSeq) return;
            showToast(err.message, 'error');
        } finally {
            if (state.previewAbortController === controller) {
                state.previewAbortController = null;
            }
        }
    }

    function buildSimulatedClientContext() {
        const presets = {
            desktop: { portrait: { w: 1280, h: 800, input: 'pointer' }, landscape: { w: 1280, h: 800, input: 'pointer' } },
            tablet: { portrait: { w: 768, h: 1024, input: 'touch' }, landscape: { w: 1024, h: 768, input: 'touch' } },
            mobile: { portrait: { w: 390, h: 844, input: 'touch' }, landscape: { w: 844, h: 390, input: 'touch' } },
        };
        const vp = presets[state.viewport] || presets.desktop;
        const ori = state.viewport === 'desktop' ? 'landscape' : state.orientation;
        const dims = vp[ori] || vp.landscape;
        const widthClass = dims.w < 600 ? 'compact' : (dims.w <= 840 ? 'medium' : 'expanded');
        const heightClass = dims.h < 480 ? 'compact' : (dims.h <= 900 ? 'medium' : 'expanded');

        return {
            platform: 'web',
            width_class: widthClass,
            viewport_class: widthClass,
            height_class: heightClass,
            orientation: ori,
            input_mode: dims.input,
            locale: state.i18n.previewLocale || 'en',
            capabilities: {
                color_scheme: document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark',
                hover: dims.input === 'pointer',
                dynamic_orientation: state.viewport !== 'desktop',
            },
        };
    }

    function syncViewportPresentation() {
        const ctx = buildSimulatedClientContext();
        el.viewportWrap?.setAttribute('data-viewport', state.viewport);
        el.viewportWrap?.setAttribute('data-orientation', ctx.orientation);

        if (el.orientationBtn) {
            el.orientationBtn.disabled = state.viewport === 'desktop';
            el.orientationBtn.textContent = ctx.orientation === 'portrait' ? '↻ Portrait' : '↻ Landscape';
        }
        if (el.viewportMeta) {
            el.viewportMeta.textContent = `${ctx.width_class} · ${ctx.height_class}-h · ${ctx.orientation}`;
        }
    }

    function renderCanvasPreview(previewUi) {
        if (!el.canvasMount) return;
        if (state.previewRenderer && typeof state.previewRenderer.destroy === 'function') {
            try {
                state.previewRenderer.destroy();
            } catch (_err) {
                // ignore teardown errors
            }
            state.previewRenderer = null;
        }
        el.canvasMount.innerHTML = '';
        if (!previewUi || Object.keys(previewUi).length === 0) {
            el.canvasMount.innerHTML = '<div class="usim-ds-empty-hint">Empty slot — drag components from the Palette here.</div>';
            updateSelectionHighlight();
            return;
        }
        try {
            state.previewRenderer = new window.UIRenderer(previewUi);
            state.previewRenderer.render();
            neutralizeDisabledControls(el.canvasMount);
        } catch (err) {
            el.canvasMount.innerHTML = `<div class="usim-ds-empty-hint">Preview error: ${err.message}</div>`;
        }
        wireCanvasInteractions();
        updateSelectionHighlight();
    }

    function wireCanvasInteractions() {
        if (!el.canvasMount) return;
        const nodes = el.canvasMount.querySelectorAll('[data-design-uid]');
        nodes.forEach((domNode) => {
            const uid = domNode.getAttribute('data-design-uid');
            const isRoot = domNode.getAttribute('data-design-root') === '1';
            domNode.setAttribute('draggable', isRoot ? 'false' : 'true');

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

    function toStudlyAction(action) {
        return String(action || '')
            .split(/[_\-\s]+/)
            .filter(Boolean)
            .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
            .join('');
    }

    function getCodeActionsForNode(node) {
        if (!node) return [];
        const actions = [];
        const paletteEntry = state.palette.find((p) => p.type === node.type);
        const buttonAction = typeof node.props?.action === 'string' ? node.props.action.trim() : '';

        if (node.type === 'button' && buttonAction !== '') {
            actions.push({
                label: `→ on${toStudlyAction(buttonAction)}()`,
                target: 'handler',
                component: node.name,
                action: buttonAction,
            });
        }
        if (!node.is_container && !node.is_root) {
            actions.push({
                label: `→ $${node.name} (Screen property)`,
                target: 'property',
                component: node.name,
            });
        }
        if (state.currentScreen?.request_path && paletteEntry?.is_input) {
            actions.push({
                label: '→ UIRequest rule',
                target: 'request_rule',
                component: node.name,
            });
        }
        if (node.is_root) {
            actions.push({
                label: '→ Screen class',
                target: 'screen',
                component: node.name,
            });
        }
        actions.push({
            label: '→ YAML line',
            target: 'yaml',
            component: node.name,
        });
        return actions;
    }

    async function openCodeTarget({ target, component, action }) {
        if (!state.currentScreen) return;
        try {
            const payload = {
                screen: state.currentScreen.id,
                target,
                component: component || '',
                create_if_missing: true,
            };
            if (action) payload.action = action;
            const data = await apiFetch('/code-target', {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            const targetPath = `${data.relative_file}:${data.line}`;
            if (data.opened_via === 'none') {
                navigator.clipboard?.writeText(targetPath).catch(() => {});
                showToast(`Couldn't reach the editor automatically — path copied: ${targetPath}`, 'error');
                if (data.created) {
                    await refreshPreviewNow();
                }
                return;
            }

            let suffix = '';
            if (data.created) {
                const handlerLabel = action ? `on${toStudlyAction(action)}()` : 'handler';
                suffix += ` · created ${handlerLabel}`;
            }
            if (data.worker_reload === 'requested') {
                suffix += ' (reloading Octane workers)';
            }

            const shouldOpenUrl = data.open_url !== undefined ? data.open_url === true : data.opened_via === 'url';
            if (shouldOpenUrl && data.editor_url) {
                const scheme = parseSafeEditorScheme(data.editor_url) || 'editor';
                launchEditorUrl(data.editor_url);
                showEditorLaunchToast(`Launching ${scheme}:// for ${targetPath}${suffix}`, data.editor_url, targetPath);
            } else {
                const via = data.opened_via === 'cli' ? ' via editor CLI' : '';
                showToast(`Opened ${targetPath}${via}${suffix}`, 'success');
            }

            if (data.created) {
                await refreshPreviewNow();
            }
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    function openCodeForNode(uid, mode = 'auto') {
        const root = getSlotRootNode(state.ast, state.activeSlot);
        const info = uid ? findNodeAndParent(root, uid) : null;
        if (!info) return;
        const node = info.node;
        const buttonAction = typeof node.props?.action === 'string' ? node.props.action.trim() : '';

        if (mode === 'auto') {
            if (node.type === 'button' && buttonAction !== '') {
                openCodeTarget({ target: 'handler', component: node.name, action: buttonAction });
            } else if (node.is_container) {
                openCodeTarget({ target: 'yaml', component: node.name });
            } else {
                openCodeTarget({ target: 'property', component: node.name });
            }
            return;
        }
        openCodeTarget({ target: mode, component: node.name, action: buttonAction });
    }

    function openInlineTextEditor(uid) {
        closeInlineEditor();
        if (!state.currentScreen?.editable || !el.canvasMount) return;
        const root = getSlotRootNode(state.ast, state.activeSlot);
        const info = uid ? findNodeAndParent(root, uid) : null;
        if (!info) return;
        const node = info.node;
        const primaryProp = PRIMARY_TEXT_PROP_BY_TYPE[node.type];
        if (!primaryProp) return;

        const domNode = el.canvasMount.querySelector(`[data-design-uid="${node._uid}"]`);
        if (!domNode) return;

        const rect = domNode.getBoundingClientRect();
        const rawVal = node.props?.[primaryProp] ?? '';
        const { fullKey, isAuto } = resolveNodePropTranslationKey(node, primaryProp);
        const initialValue = fullKey
            ? getEffectiveLocaleTextForKey(fullKey, state.i18n.previewLocale)
            : (rawVal === undefined || rawVal === null ? '' : String(rawVal));

        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'usim-ds-inline-editor';
        input.value = initialValue;
        input.title = fullKey
            ? `Editing ${fullKey}${isAuto ? ' (auto)' : ''} [${state.i18n.previewLocale}] · Enter to apply, Esc to cancel`
            : `Editing ${node.name}.${primaryProp} · Enter to apply, Esc to cancel`;
        input.style.left = `${Math.max(8, Math.min(window.innerWidth - 180, rect.left))}px`;
        input.style.top = `${Math.max(8, Math.min(window.innerHeight - 40, rect.top))}px`;
        input.style.width = `${Math.max(160, rect.width)}px`;

        let settled = false;
        const commit = (shouldSave) => {
            if (settled) return;
            settled = true;
            const nextVal = input.value;
            closeInlineEditor();
            if (!shouldSave || nextVal === initialValue) return;

            pushUndoSnapshot();
            if (fullKey) {
                setTranslationDraft(fullKey, state.i18n.previewLocale, nextVal);
            } else {
                updateNodeProp(state.ast, state.activeSlot, node._uid, primaryProp, nextVal);
            }
            renderInspector();
            schedulePreviewRefresh();
        };

        input.addEventListener('keydown', (e) => {
            e.stopPropagation();
            if (e.key === 'Enter') {
                e.preventDefault();
                commit(true);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                commit(false);
            }
        });
        input.addEventListener('blur', () => commit(true));

        document.body.appendChild(input);
        inlineEditorEl = input;
        input.focus();
        input.select();
    }

    function showContextMenu(node, clientX, clientY) {
        hideContextMenu();
        const actions = getCodeActionsForNode(node);
        const menuItems = [];
        if (state.currentScreen?.editable && PRIMARY_TEXT_PROP_BY_TYPE[node.type]) {
            menuItems.push({
                label: '✎ Edit text',
                run: () => openInlineTextEditor(node._uid),
            });
        }
        actions.forEach((act) => {
            menuItems.push({
                label: act.label,
                run: () => openCodeTarget(act),
            });
        });
        if (menuItems.length === 0) return;

        const menu = document.createElement('div');
        menu.className = 'usim-ds-context-menu';
        menuItems.forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'usim-ds-context-item';
            btn.textContent = item.label;
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                hideContextMenu();
                item.run();
            });
            menu.appendChild(btn);
        });

        document.body.appendChild(menu);
        const maxLeft = Math.max(8, window.innerWidth - menu.offsetWidth - 8);
        const maxTop = Math.max(8, window.innerHeight - menu.offsetHeight - 8);
        menu.style.left = `${Math.min(clientX, maxLeft)}px`;
        menu.style.top = `${Math.min(clientY, maxTop)}px`;
        contextMenuEl = menu;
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
        if (!el.canvasMount) return;
        el.canvasMount.querySelectorAll('.is-design-selected').forEach((n) => n.classList.remove('is-design-selected'));
        const root = getSlotRootNode(state.ast, state.activeSlot);
        const info = state.selectedUid ? findNodeAndParent(root, state.selectedUid) : null;

        if (!info) {
            if (el.selectionBar) el.selectionBar.hidden = true;
            return;
        }

        const domNode = el.canvasMount.querySelector(`[data-design-uid="${info.node._uid}"]`);
        if (domNode) {
            domNode.classList.add('is-design-selected');
        }

        if (!el.selectionBar) return;
        if (info.node.is_root || !state.currentScreen?.editable) {
            el.selectionBar.hidden = true;
            return;
        }

        const spanText = info.node.props?.span ? ` · span ${info.node.props.span}` : '';
        if (el.selectionTag) el.selectionTag.textContent = `${info.node.name}${spanText}`;
        el.selectionBar.hidden = false;
    }

    function renderSlotTabs() {
        if (!el.slotsTabs) return;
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

        // 0. Code Navigation (non-root)
        if (!node.is_root) {
            const codeActions = getCodeActionsForNode(node);
            if (codeActions.length > 0) {
                const secCode = createSection('Code');
                const btnWrap = document.createElement('div');
                btnWrap.className = 'usim-ds-presets';
                codeActions.forEach((act) => {
                    const cBtn = document.createElement('button');
                    cBtn.type = 'button';
                    cBtn.className = 'usim-ds-preset-btn';
                    cBtn.textContent = act.label;
                    cBtn.addEventListener('click', () => openCodeTarget(act));
                    btnWrap.appendChild(cBtn);
                });
                secCode.appendChild(btnWrap);
                el.inspectorBody.appendChild(secCode);
            }
        }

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
                } else if (field.control === 'text' && state.i18n.translatableProps.includes(field.key)) {
                    secWidget.appendChild(createTranslatableField(field, node, editable));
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

    function createTranslatableField(field, node, editable) {
        const wrap = document.createElement('div');
        wrap.className = 'usim-ds-i18n-field';

        const rawVal = node.props?.[field.key] ?? '';
        const rawStr = rawVal === undefined || rawVal === null ? '' : String(rawVal);
        const { fullKey, isAuto } = resolveNodePropTranslationKey(node, field.key);

        wrap.appendChild(createTextField(field.label, rawStr, !editable, (val) => {
            pushUndoSnapshot();
            updateNodeProp(state.ast, state.activeSlot, node._uid, field.key, val);
            renderInspector();
            schedulePreviewRefresh();
        }, isAuto ? '(i18n: auto)' : ''));

        if (fullKey) {
            const entry = state.i18n.entries[fullKey] || null;
            if (!entry) {
                ensureTranslationEntry(fullKey);
            }

            const keyRow = document.createElement('div');
            keyRow.className = 'usim-ds-i18n-key';
            if (isAuto) {
                const autoBadge = document.createElement('span');
                autoBadge.className = 'usim-ds-i18n-badge is-auto';
                autoBadge.textContent = 'auto';
                autoBadge.title = 'Resolved automatically via i18n: auto';
                keyRow.appendChild(autoBadge);
            }
            const keySpan = document.createElement('span');
            keySpan.className = 'usim-ds-i18n-key-text';
            keySpan.textContent = fullKey;
            keySpan.title = fullKey;

            const copyBtn = document.createElement('button');
            copyBtn.type = 'button';
            copyBtn.className = 'usim-ds-preset-btn';
            copyBtn.textContent = '⧉';
            copyBtn.title = 'Copy translation key';
            copyBtn.addEventListener('click', () => {
                navigator.clipboard?.writeText(fullKey).catch(() => {});
                showToast(`Copied ${fullKey}`, 'info');
            });
            keyRow.append(keySpan, copyBtn);
            wrap.appendChild(keyRow);

            const usageCount = entry?.usage?.count || 0;
            if (usageCount > 1) {
                const usageRow = document.createElement('div');
                usageRow.className = 'usim-ds-i18n-usage';
                const badge = document.createElement('span');
                badge.className = 'usim-ds-i18n-badge';
                badge.textContent = `used in ${usageCount} places`;
                badge.title = (entry.usage.files || []).join('\n');
                usageRow.appendChild(badge);

                if (editable) {
                    const localBtn = document.createElement('button');
                    localBtn.type = 'button';
                    localBtn.className = 'usim-ds-preset-btn';
                    localBtn.textContent = 'Make local copy';
                    localBtn.addEventListener('click', async () => {
                        try {
                            const currentText = getEffectiveLocaleTextForKey(fullKey, state.i18n.previewLocale);
                            const resp = await apiFetch('/translations/suggest-key', {
                                method: 'POST',
                                body: JSON.stringify({
                                    screen: state.currentScreen.id,
                                    component: node.name,
                                    prop: field.key,
                                    text: currentText,
                                }),
                            });
                            pushUndoSnapshot();
                            updateNodeProp(state.ast, state.activeSlot, node._uid, field.key, resp.relative);
                            state.i18n.entries[resp.full_key] = resp.entry;
                            state.i18n.locales.forEach((loc) => {
                                const val = getEffectiveLocaleTextForKey(fullKey, loc.code);
                                setTranslationDraft(resp.full_key, loc.code, val);
                            });
                            renderInspector();
                            schedulePreviewRefresh();
                            showToast(`Created local key ${resp.relative}`, 'success');
                        } catch (err) {
                            showToast(err.message, 'error');
                        }
                    });
                    usageRow.appendChild(localBtn);
                }
                wrap.appendChild(usageRow);
            }

            const copiedForKey = Array.isArray(state.copiedLocales[fullKey]) ? state.copiedLocales[fullKey] : [];
            (state.i18n.locales || []).forEach((loc) => {
                const lRow = document.createElement('div');
                lRow.className = 'usim-ds-i18n-locale-row';

                const lLabel = document.createElement('span');
                lLabel.className = 'usim-ds-i18n-locale-code';
                lLabel.textContent = loc.code;
                lLabel.title = loc.name || loc.code;

                const lInput = document.createElement('input');
                lInput.type = 'text';
                const draftVal = state.translationDrafts[fullKey]?.[loc.code];
                const diskVal = entry?.values?.[loc.code];
                const effectiveVal = draftVal !== undefined ? draftVal : (diskVal ?? '');
                lInput.value = effectiveVal;
                lInput.disabled = !editable;
                if (effectiveVal === '') {
                    lInput.classList.add('is-missing');
                    lInput.placeholder = '⚠ missing';
                }
                lInput.addEventListener('change', () => {
                    pushUndoSnapshot();
                    setTranslationDraft(fullKey, loc.code, lInput.value);
                    lInput.classList.toggle('is-missing', lInput.value === '');
                    lInput.placeholder = lInput.value === '' ? '⚠ missing' : '';
                    schedulePreviewRefresh();
                });

                lRow.append(lLabel, lInput);

                if (copiedForKey.includes(loc.code)) {
                    const cBadge = document.createElement('span');
                    cBadge.className = 'usim-ds-i18n-badge is-copied';
                    cBadge.textContent = 'copied';
                    lRow.appendChild(cBadge);
                }

                wrap.appendChild(lRow);
            });
        } else if (editable && state.i18n.prefix) {
            const hasLiteral = rawStr.trim() !== '';
            const actRow = document.createElement('div');
            actRow.className = 'usim-ds-i18n-usage';
            const convertBtn = document.createElement('button');
            convertBtn.type = 'button';
            convertBtn.className = 'usim-ds-preset-btn';
            convertBtn.textContent = hasLiteral ? 'Convert to translation' : '+ Bind translation key';
            convertBtn.addEventListener('click', async () => {
                try {
                    const resp = await apiFetch('/translations/suggest-key', {
                        method: 'POST',
                        body: JSON.stringify({
                            screen: state.currentScreen.id,
                            component: node.name,
                            prop: field.key,
                            text: hasLiteral ? rawStr : '',
                        }),
                    });
                    pushUndoSnapshot();
                    updateNodeProp(state.ast, state.activeSlot, node._uid, field.key, resp.relative);
                    state.i18n.entries[resp.full_key] = resp.entry;
                    if (hasLiteral) {
                        const copied = [];
                        state.i18n.locales.forEach((loc) => {
                            setTranslationDraft(resp.full_key, loc.code, rawStr);
                            if (loc.code !== state.i18n.previewLocale) {
                                copied.push(loc.code);
                            }
                        });
                        state.copiedLocales[resp.full_key] = copied;
                    }
                    renderInspector();
                    schedulePreviewRefresh();
                    showToast(
                        hasLiteral ? `Converted to ${resp.relative}` : `Bound to ${resp.relative}`,
                        'success',
                    );
                } catch (err) {
                    showToast(err.message, 'error');
                }
            });
            actRow.appendChild(convertBtn);
            wrap.appendChild(actRow);
        }

        return wrap;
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
        commitActiveInspectorInput();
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
        const tChanges = state.translationChanges || [];
        const tWarnings = state.translationWarnings || [];
        if (tChanges.length > 0) {
            summaryParts.push(`<strong>Translations (${tChanges.length}):</strong>`);
        }
        el.syncSummary.innerHTML = summaryParts.length > 0
            ? summaryParts.join('<br>')
            : 'Layout-only YAML update (no new Screen PHP properties, handlers, UIRequest fields, or translations needed).';

        if (tChanges.length > 0) {
            const list = document.createElement('ul');
            list.className = 'usim-ds-i18n-diff-list';
            tChanges.forEach((ch) => {
                const li = document.createElement('li');
                const oldText = ch.old === null || ch.old === undefined ? '∅' : `"${ch.old}"`;
                li.textContent = `${ch.file} · ${ch.key} [${ch.locale}]: ${oldText} → "${ch.new}"`;
                list.appendChild(li);
            });
            el.syncSummary.appendChild(list);
        }

        if (tWarnings.length > 0) {
            const warn = document.createElement('div');
            warn.className = 'usim-ds-sync-warning';
            const title = document.createElement('strong');
            title.textContent = 'Translation warnings: ';
            warn.appendChild(title);
            warn.appendChild(document.createTextNode(tWarnings.join(' • ')));
            el.syncSummary.appendChild(warn);
        }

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
        commitActiveInspectorInput();
        cancelPendingPreview();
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
                    translations: state.translationDrafts,
                }),
            });
            Object.entries(state.translationDrafts).forEach(([fullKey, locMap]) => {
                if (!state.i18n.entries[fullKey]) {
                    state.i18n.entries[fullKey] = {
                        full_key: fullKey,
                        relative: null,
                        values: {},
                        files: {},
                        missing: [],
                        usage: { count: 0, files: [] },
                    };
                }
                Object.entries(locMap).forEach(([loc, val]) => {
                    state.i18n.entries[fullKey].values[loc] = val;
                });
                state.i18n.entries[fullKey].missing = state.i18n.locales
                    .map((l) => l.code)
                    .filter((code) => !state.i18n.entries[fullKey].values[code]);
            });
            state.translationDrafts = {};
            state.copiedLocales = {};
            state.translationChanges = [];
            state.translationWarnings = [];
            state.undoStack = [];
            state.redoStack = [];
            state.dirty = false;
            state.originalYaml = data.yaml || state.draftYaml;
            state.hasDiskUndo = Boolean(data.has_undo);
            if (el.diffModal) el.diffModal.hidden = true;
            syncToolbarButtons();
            renderInspector();
            await refreshPreviewNow();
            const count = (data.updated_files || []).length;
            let message = count > 0 ? `Saved ${count} file(s) successfully (${data.history_id}).` : 'No file changes to save.';
            if (data.worker_reload === 'requested') {
                message += ' (reloading Octane workers)';
            }
            showToast(message, 'success');
            if (typeof boot.onSaved === 'function') {
                boot.onSaved(data);
            }
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    async function performDiskUndo() {
        if (typeof globalScope.confirm === 'function') {
            const confirmed = globalScope.confirm('Revert the last saved design on disk? This will restore all files written in the last save.');
            if (!confirmed) return;
        }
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

    function wirePanelResizers() {
        if (isOverlay) return;
        const workspace = document.querySelector('.usim-ds-workspace');
        if (!workspace) return;

        const configs = [
            { id: 'ds-resize-left', side: 'left', cssVar: '--usim-ds-left-w', key: 'usim_ds_left_w', defaultW: 260 },
            { id: 'ds-resize-right', side: 'right', cssVar: '--usim-ds-right-w', key: 'usim_ds_right_w', defaultW: 310 },
        ];
        const minW = 180;
        const maxW = 540;

        const clamp = (px) => {
            const vwMax = globalScope.innerWidth > 0 ? Math.max(minW, globalScope.innerWidth - 360) : maxW;
            return Math.min(Math.min(maxW, vwMax), Math.max(minW, Math.round(px)));
        };

        const readWidth = (key) => {
            try {
                const raw = globalScope.localStorage?.getItem(key);
                if (raw === null || raw === undefined) return null;
                const num = Number(raw);
                return Number.isFinite(num) ? num : null;
            } catch (_err) {
                return null;
            }
        };

        const writeWidth = (key, val) => {
            try {
                globalScope.localStorage?.setItem(key, String(Math.round(val)));
            } catch (_err) { /* ignore */ }
        };

        const removeWidth = (key) => {
            try {
                globalScope.localStorage?.removeItem(key);
            } catch (_err) { /* ignore */ }
        };

        configs.forEach(({ id, side, cssVar, key, defaultW }) => {
            const saved = readWidth(key);
            if (saved !== null) {
                workspace.style.setProperty(cssVar, `${clamp(saved)}px`);
            }

            const handle = document.getElementById(id);
            if (!handle) return;

            const panel = workspace.querySelector(side === 'left' ? '.usim-ds-left' : '.usim-ds-right');
            let drag = null;
            let lastW = null;

            handle.addEventListener('pointerdown', (e) => {
                e.preventDefault();
                handle.setPointerCapture?.(e.pointerId);
                const startW = panel ? panel.getBoundingClientRect().width : defaultW;
                drag = { pointerId: e.pointerId, startX: e.clientX, startW };
                lastW = startW;
                handle.classList.add('is-dragging');
                document.body.classList.add('usim-ds-resizing');
            }, { signal });

            handle.addEventListener('pointermove', (e) => {
                if (!drag || e.pointerId !== drag.pointerId) return;
                const delta = side === 'left' ? (e.clientX - drag.startX) : (drag.startX - e.clientX);
                lastW = clamp(drag.startW + delta);
                workspace.style.setProperty(cssVar, `${lastW}px`);
            }, { signal });

            const finish = (e) => {
                if (!drag || e.pointerId !== drag.pointerId) return;
                try {
                    handle.releasePointerCapture?.(e.pointerId);
                } catch (_err) { /* ignore */ }
                drag = null;
                handle.classList.remove('is-dragging');
                document.body.classList.remove('usim-ds-resizing');
                if (lastW !== null) {
                    writeWidth(key, lastW);
                }
            };

            handle.addEventListener('pointerup', finish, { signal });
            handle.addEventListener('pointercancel', finish, { signal });
            handle.addEventListener('dblclick', () => {
                workspace.style.setProperty(cssVar, `${defaultW}px`);
                removeWidth(key);
            }, { signal });
        });
    }

    // ─── Event Wiring ────────────────────────────────────────────────────────
    el.screenSelect?.addEventListener('change', () => loadDocument(el.screenSelect.value), { signal });
    el.includeVendor?.addEventListener('change', () => loadScreensList(), { signal });
    el.showHidden?.addEventListener('change', () => {
        state.showHidden = el.showHidden.checked;
        refreshPreviewNow();
    }, { signal });
    el.localeSelect?.addEventListener('change', () => {
        state.i18n.previewLocale = el.localeSelect.value;
        renderInspector();
        refreshPreviewNow();
    }, { signal });

    el.viewportGroup?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-viewport]');
        if (!btn) return;
        state.viewport = btn.getAttribute('data-viewport');
        state.orientation = state.viewport === 'desktop' ? 'landscape' : 'portrait';
        el.viewportGroup.querySelectorAll('.usim-ds-seg-btn').forEach((b) => b.classList.toggle('is-active', b === btn));
        syncViewportPresentation();
        if (state.currentScreen) {
            refreshPreviewNow();
        }
    }, { signal });

    el.orientationBtn?.addEventListener('click', () => {
        if (state.viewport === 'desktop') return;
        state.orientation = state.orientation === 'portrait' ? 'landscape' : 'portrait';
        syncViewportPresentation();
        if (state.currentScreen) {
            refreshPreviewNow();
        }
    }, { signal });

    syncViewportPresentation();

    el.themeToggle?.addEventListener('click', () => {
        const html = document.documentElement;
        const next = html.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        html.setAttribute('data-theme', next);
        el.themeToggle.textContent = next === 'light' ? '☀️' : '🌙';
    }, { signal });

    document.querySelectorAll('[data-left-tab]').forEach((tabBtn) => {
        tabBtn.addEventListener('click', () => {
            const tab = tabBtn.getAttribute('data-left-tab');
            document.querySelectorAll('[data-left-tab]').forEach((b) => b.classList.toggle('is-active', b === tabBtn));
            if (el.palettePanel) el.palettePanel.hidden = tab !== 'palette';
            if (el.outlinePanel) el.outlinePanel.hidden = tab !== 'outline';
        }, { signal });
    });

    el.addSlotSelect?.addEventListener('change', () => {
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
    }, { signal });

    // Delegated capture-phase interactions on the preview canvas (prevents live UI actions)
    if (el.canvasMount) {
        const findDesignUid = (target) => {
            if (!target || typeof target.closest !== 'function') return null;
            const match = target.closest('[data-design-uid]');
            if (!match || !el.canvasMount.contains(match)) return null;
            return match.getAttribute('data-design-uid');
        };

        el.canvasMount.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const uid = findDesignUid(e.target);
            if (uid) selectNode(uid);
        }, { capture: true, signal });

        el.canvasMount.addEventListener('dblclick', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const uid = findDesignUid(e.target);
            if (uid) {
                selectNode(uid);
                openCodeForNode(uid, 'auto');
            }
        }, { capture: true, signal });

        el.canvasMount.addEventListener('contextmenu', (e) => {
            const uid = findDesignUid(e.target);
            if (!uid) return;
            e.preventDefault();
            e.stopPropagation();
            selectNode(uid);
            const root = getSlotRootNode(state.ast, state.activeSlot);
            const info = findNodeAndParent(root, uid);
            if (info) {
                showContextMenu(info.node, e.clientX, e.clientY);
            }
        }, { capture: true, signal });

        ['submit', 'input', 'change', 'keyup', 'paste'].forEach((evtName) => {
            el.canvasMount.addEventListener(evtName, (e) => {
                if (evtName === 'submit') e.preventDefault();
                e.stopPropagation();
            }, { capture: true, signal });
        });

        el.canvasMount.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') e.preventDefault();
            e.stopPropagation();
        }, { capture: true, signal });
    }

    el.selectionBar?.addEventListener('click', (e) => {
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
    }, { signal });

    el.undoBtn?.addEventListener('click', () => {
        if (state.undoStack.length === 0) return;
        state.redoStack.push(takeSnapshot());
        restoreSnapshot(state.undoStack.pop());
        state.dirty = true;
        renderSlotTabs();
        renderOutline();
        renderInspector();
        schedulePreviewRefresh();
        syncToolbarButtons();
    }, { signal });

    el.redoBtn?.addEventListener('click', () => {
        if (state.redoStack.length === 0) return;
        state.undoStack.push(takeSnapshot());
        restoreSnapshot(state.redoStack.pop());
        state.dirty = true;
        renderSlotTabs();
        renderOutline();
        renderInspector();
        schedulePreviewRefresh();
        syncToolbarButtons();
    }, { signal });

    el.diskUndoBtn?.addEventListener('click', () => performDiskUndo(), { signal });
    el.diffBtn?.addEventListener('click', () => openDiffModal(), { signal });
    el.saveBtn?.addEventListener('click', () => openDiffModal(), { signal });
    el.diffClose?.addEventListener('click', () => { if (el.diffModal) el.diffModal.hidden = true; }, { signal });
    el.diffCancel?.addEventListener('click', () => { if (el.diffModal) el.diffModal.hidden = true; }, { signal });
    el.modalSaveBtn?.addEventListener('click', () => performSave(), { signal });

    async function performCreateScreen() {
        const name = (el.newScreenName?.value || '').trim();
        if (!name) {
            showToast('Please enter a screen name (e.g. Orders/OrderSummary).', 'error');
            el.newScreenName?.focus();
            return;
        }
        if (el.newScreenSubmit) el.newScreenSubmit.disabled = true;
        try {
            const data = await apiFetch('/screens', {
                method: 'POST',
                body: JSON.stringify({
                    name,
                    type: el.newScreenType?.value || 'basic',
                    visibility: el.newScreenVisibility?.value || 'public',
                    request: Boolean(el.newScreenRequest?.checked),
                    i18n: el.newScreenI18n ? Boolean(el.newScreenI18n.checked) : true,
                }),
            });
            if (el.newScreenModal) el.newScreenModal.hidden = true;
            if (el.newScreenName) el.newScreenName.value = '';
            showToast(`Created ${data.screen?.id || name}.`, 'success');

            if (typeof boot.onScreenCreated === 'function') {
                boot.onScreenCreated(data);
            } else if (data.screen?.id) {
                await loadScreensList();
                if (el.screenSelect) el.screenSelect.value = data.screen.id;
                await loadDocument(data.screen.id);
            }
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            if (el.newScreenSubmit) el.newScreenSubmit.disabled = false;
        }
    }

    el.extendScreenBtn?.addEventListener('click', async () => {
        if (!state.currentScreen || state.currentScreen.source !== 'vendor') return;
        const targetId = state.currentScreen.id;
        el.extendScreenBtn.disabled = true;
        try {
            const data = await apiFetch('/extend-screen', {
                method: 'POST',
                body: JSON.stringify({ screen: targetId }),
            });
            showToast(`Extended ${data.screen?.id || targetId} into app/`, 'success');
            if (data.screen?.id) {
                state.currentScreen = data.screen;
                await loadScreensList();
            }
        } catch (err) {
            showToast(err.message || 'Failed to extend vendor screen.', 'error');
        } finally {
            el.extendScreenBtn.disabled = false;
        }
    }, { signal });

    el.newScreenBtn?.addEventListener('click', () => {
        if (!el.newScreenModal) return;
        el.newScreenModal.hidden = false;
        el.newScreenName?.focus();
    }, { signal });
    el.newScreenClose?.addEventListener('click', () => { if (el.newScreenModal) el.newScreenModal.hidden = true; }, { signal });
    el.newScreenCancel?.addEventListener('click', () => { if (el.newScreenModal) el.newScreenModal.hidden = true; }, { signal });
    el.newScreenSubmit?.addEventListener('click', () => performCreateScreen(), { signal });
    el.newScreenName?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            performCreateScreen();
        }
    }, { signal });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'F2' && state.selectedUid && state.currentScreen?.editable) {
            const tag = document.activeElement?.tagName;
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
            e.preventDefault();
            openInlineTextEditor(state.selectedUid);
            return;
        }
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !e.shiftKey) {
            if (document.activeElement?.tagName === 'INPUT' || document.activeElement?.tagName === 'TEXTAREA') return;
            e.preventDefault();
            el.undoBtn?.click();
        } else if ((e.ctrlKey || e.metaKey) && (e.key.toLowerCase() === 'y' || (e.key.toLowerCase() === 'z' && e.shiftKey))) {
            if (document.activeElement?.tagName === 'INPUT' || document.activeElement?.tagName === 'TEXTAREA') return;
            e.preventDefault();
            el.redoBtn?.click();
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            commitActiveInspectorInput();
            if (el.saveBtn && !el.saveBtn.disabled) openDiffModal();
        }
    }, { signal });

    function destroy() {
        abortController.abort();
        disabledObserver?.disconnect();
        closeInlineEditor();
        cancelPendingPreview();
        clearTimeout(toastTimer);
        if (state.previewRenderer && typeof state.previewRenderer.destroy === 'function') {
            try {
                state.previewRenderer.destroy();
            } catch (_err) {
                // ignore teardown errors
            }
            state.previewRenderer = null;
        }
        hideContextMenu();
        if (el.selectionBar) el.selectionBar.hidden = true;
    }

    // Boot Studio
    wirePanelResizers();
    if (isOverlay) {
        if (boot.initialScreen) {
            loadDocument(boot.initialScreen).catch((err) => showToast(err.message, 'error'));
        }
    } else {
        if (boot.initialScreen && boot.initialScreen.toLowerCase().startsWith('vendor/') && el.includeVendor) {
            el.includeVendor.checked = true;
        }
        loadScreensList().catch((err) => showToast(err.message, 'error'));
    }

    return {
        destroy,
        isDirty: () => state.dirty,
        loadDocument,
    };
}

globalScope.UsimDesignStudio = { mount: mountStudio, neutralizeDisabledControls, resolveTranslationKey };

if (typeof document !== 'undefined' && globalScope.USIM_DESIGN_BOOT && !globalScope.USIM_DESIGN_BOOT.manual) {
    mountStudio(globalScope.USIM_DESIGN_BOOT);
}
})(window);
