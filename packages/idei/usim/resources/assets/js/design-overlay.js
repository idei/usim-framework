(function (globalScope) {
    'use strict';

    if (typeof document === 'undefined' || !globalScope.USIM_DESIGN_OVERLAY || !globalScope.UsimDesignStudio) {
        return;
    }

    const config = globalScope.USIM_DESIGN_OVERLAY;
    const WIDTH_KEY = 'usim.dov.width';
    const TOP_KEY = 'usim.dov.topHeight';
    const DEFAULT_WIDTH = 380;
    const MIN_WIDTH = 280;
    const MIN_TOP = 100;
    let catalogCache = null;
    let activeSession = null;

    function readStorage(key) {
        try {
            const raw = globalScope.localStorage?.getItem(key);
            if (raw === null || raw === undefined || raw === '') return null;
            const parsed = Number(raw);
            return Number.isFinite(parsed) ? parsed : null;
        } catch (_err) {
            return null;
        }
    }

    function writeStorage(key, value) {
        try {
            globalScope.localStorage?.setItem(key, String(Math.round(value)));
        } catch (_err) {
            // ignore storage errors
        }
    }

    function removeStorage(key) {
        try {
            globalScope.localStorage?.removeItem(key);
        } catch (_err) {
            // ignore storage errors
        }
    }

    function clampWidth(px) {
        const max = Math.max(MIN_WIDTH, (globalScope.innerWidth || 1200) - 240);
        return Math.min(max, Math.max(MIN_WIDTH, Math.round(px)));
    }

    function applyWidth(px) {
        document.documentElement.style.setProperty('--usim-dov-width', `${px}px`);
    }

    function applyTopHeight(drawer, px) {
        const bodyEl = drawer.querySelector('.usim-dov-body');
        const bodyHeight = bodyEl ? bodyEl.clientHeight : 0;
        const max = Math.max(MIN_TOP, bodyHeight > 0 ? bodyHeight - 120 : px);
        const clamped = Math.min(max, Math.max(MIN_TOP, Math.round(px)));
        drawer.style.setProperty('--usim-dov-top-height', `${clamped}px`);
        return clamped;
    }

    function wireResizers(drawer) {
        const savedWidth = readStorage(WIDTH_KEY);
        applyWidth(clampWidth(savedWidth !== null ? savedWidth : DEFAULT_WIDTH));

        const savedTop = readStorage(TOP_KEY);
        if (savedTop !== null) {
            applyTopHeight(drawer, savedTop);
        }

        const handleX = drawer.querySelector('.usim-dov-resize-x');
        if (handleX) {
            let dragX = null;
            handleX.addEventListener('pointerdown', (e) => {
                e.preventDefault();
                handleX.setPointerCapture(e.pointerId);
                dragX = { pointerId: e.pointerId, startX: e.clientX, startW: drawer.getBoundingClientRect().width };
                handleX.classList.add('is-dragging');
                document.body.classList.add('usim-dov-resizing', 'is-col');
            });
            handleX.addEventListener('pointermove', (e) => {
                if (!dragX || e.pointerId !== dragX.pointerId) return;
                applyWidth(clampWidth(dragX.startW + (dragX.startX - e.clientX)));
            });
            const endX = (e) => {
                if (!dragX || e.pointerId !== dragX.pointerId) return;
                try {
                    handleX.releasePointerCapture(e.pointerId);
                } catch (_err) {
                    // ignore
                }
                dragX = null;
                handleX.classList.remove('is-dragging');
                document.body.classList.remove('usim-dov-resizing', 'is-col');
                writeStorage(WIDTH_KEY, drawer.getBoundingClientRect().width);
            };
            handleX.addEventListener('pointerup', endX);
            handleX.addEventListener('pointercancel', endX);
            handleX.addEventListener('dblclick', () => {
                applyWidth(DEFAULT_WIDTH);
                removeStorage(WIDTH_KEY);
            });
        }

        const handleY = drawer.querySelector('.usim-dov-resize-y');
        const topPane = drawer.querySelector('.usim-dov-top-pane');
        if (handleY && topPane) {
            let dragY = null;
            let lastHeight = null;
            handleY.addEventListener('pointerdown', (e) => {
                e.preventDefault();
                handleY.setPointerCapture(e.pointerId);
                dragY = { pointerId: e.pointerId, startY: e.clientY, startH: topPane.getBoundingClientRect().height };
                handleY.classList.add('is-dragging');
                document.body.classList.add('usim-dov-resizing', 'is-row');
            });
            handleY.addEventListener('pointermove', (e) => {
                if (!dragY || e.pointerId !== dragY.pointerId) return;
                lastHeight = applyTopHeight(drawer, dragY.startH + (e.clientY - dragY.startY));
            });
            const endY = (e) => {
                if (!dragY || e.pointerId !== dragY.pointerId) return;
                try {
                    handleY.releasePointerCapture(e.pointerId);
                } catch (_err) {
                    // ignore
                }
                dragY = null;
                handleY.classList.remove('is-dragging');
                document.body.classList.remove('usim-dov-resizing', 'is-row');
                if (lastHeight !== null) {
                    writeStorage(TOP_KEY, lastHeight);
                }
            };
            handleY.addEventListener('pointerup', endY);
            handleY.addEventListener('pointercancel', endY);
            handleY.addEventListener('dblclick', () => {
                lastHeight = null;
                drawer.style.removeProperty('--usim-dov-top-height');
                removeStorage(TOP_KEY);
            });
        }
    }

    const toggleBtn = document.createElement('button');
    toggleBtn.type = 'button';
    toggleBtn.id = 'usim-dov-toggle';
    toggleBtn.textContent = '⚡ Design';
    toggleBtn.title = 'Design mode (Alt+Shift+D)';
    document.body.appendChild(toggleBtn);

    function showQuickToast(message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = `usim-ds-toast usim-dov-toast is-${type}`;
        toast.textContent = message;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3600);
    }

    async function fetchCatalog() {
        if (catalogCache) return catalogCache;
        const response = await fetch(`${config.apiBase}/screens?include_vendor=1`, {
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) {
            throw new Error(`Could not load design screen catalog (${response.status}).`);
        }
        const data = await response.json();
        catalogCache = Array.isArray(data.screens) ? data.screens : [];
        return catalogCache;
    }

    function getDomDepth(el) {
        let depth = 0;
        let current = el;
        while (current && current.parentElement) {
            depth++;
            current = current.parentElement;
        }
        return depth;
    }

    async function detectTargets() {
        const screens = await fetchCatalog();
        const byClass = new Map();
        screens.forEach((screen) => {
            if (typeof screen.screen_class === 'string') {
                byClass.set(screen.screen_class.toLowerCase(), screen);
            }
        });

        const visibleModals = Array.from(document.querySelectorAll('.modal-overlay:not(.hidden)'));
        let scope = document.getElementById('main') || document.body;
        if (visibleModals.length > 0) {
            const topModal = visibleModals[visibleModals.length - 1];
            scope = topModal.querySelector('.modal-container') || topModal;
        }

        const marked = Array.from(scope.querySelectorAll('[data-usim-screen]'));
        const candidates = [];
        marked.forEach((element, docOrder) => {
            const attr = element.getAttribute('data-usim-screen');
            if (!attr) return;
            const screenMeta = byClass.get(attr.toLowerCase());
            if (!screenMeta) return;
            candidates.push({
                element,
                screenMeta,
                depth: getDomDepth(element),
                docOrder,
            });
        });

        candidates.sort((a, b) => {
            const editDiff = Number(Boolean(b.screenMeta.editable)) - Number(Boolean(a.screenMeta.editable));
            if (editDiff !== 0) return editDiff;
            if (b.depth !== a.depth) return b.depth - a.depth;
            return b.docOrder - a.docOrder;
        });

        return candidates;
    }

    function buildDrawerMarkup(candidates, activeTarget) {
        const drawer = document.createElement('aside');
        drawer.className = 'usim-dov-drawer';

        const optionsHtml = candidates.map((cand) => {
            const label = cand.screenMeta.editable
                ? cand.screenMeta.label
                : `${cand.screenMeta.label} [vendor · read-only]`;
            const selected = cand.screenMeta.screen_class === activeTarget.screenMeta.screen_class ? ' selected' : '';
            return `<option value="${cand.screenMeta.screen_class.replace(/"/g, '&quot;')}"${selected}>${label}</option>`;
        }).join('');

        drawer.innerHTML = `
            <div class="usim-dov-resize-x" title="Drag to resize · double-click to reset"></div>
            <div class="usim-dov-header">
                <div class="usim-dov-header-title">
                    <span>⚡ Design</span>
                    <span id="ds-readonly-badge" class="usim-ds-pill is-warning" hidden>Read-only</span>
                    <span id="ds-dirty-badge" class="usim-ds-pill is-dirty" hidden>● Unsaved</span>
                </div>
                <button type="button" id="usim-dov-exit-btn" class="usim-ds-btn is-ghost" title="Exit design mode (Alt+Shift+D)">✕ Exit</button>
            </div>
            <div class="usim-dov-toolbar">
                <select class="usim-dov-target" id="usim-dov-target-select" aria-label="Target screen">${optionsHtml}</select>
                <div class="usim-dov-toolbar-row">
                    <button type="button" id="ds-new-screen-btn" class="usim-ds-btn" title="Create a new declarative screen">+ New</button>
                    <select id="ds-locale-select" class="usim-ds-select is-compact" title="Preview language" aria-label="Preview language" hidden></select>
                    <button type="button" id="ds-undo-btn" class="usim-ds-btn" title="Undo unsaved edit (Ctrl+Z)" disabled>↩</button>
                    <button type="button" id="ds-redo-btn" class="usim-ds-btn" title="Redo unsaved edit (Ctrl+Y)" disabled>↪</button>
                    <button type="button" id="ds-disk-undo-btn" class="usim-ds-btn" title="Rollback last saved files on disk" disabled>⟲ Rollback</button>
                    <button type="button" id="ds-diff-btn" class="usim-ds-btn">Diff</button>
                    <button type="button" id="ds-save-btn" class="usim-ds-btn is-primary" disabled>💾 Save</button>
                </div>
            </div>
            <div id="ds-validation-bar" class="usim-ds-validation-bar" hidden></div>
            <div id="ds-selection-bar" class="usim-ds-selection-bar" hidden>
                <span id="ds-selection-tag" class="usim-ds-selection-tag"></span>
                <button type="button" data-sel-act="up" title="Move up">↑</button>
                <button type="button" data-sel-act="down" title="Move down">↓</button>
                <button type="button" data-sel-act="span-dec" title="Decrease span">−span</button>
                <button type="button" data-sel-act="span-inc" title="Increase span">+span</button>
                <button type="button" data-sel-act="duplicate" title="Duplicate">⧉</button>
                <button type="button" data-sel-act="delete" title="Delete" class="is-danger">🗑</button>
            </div>
            <div class="usim-dov-body">
                <div class="usim-dov-top-pane">
                    <div class="usim-ds-pane-tabs">
                        <button type="button" class="usim-ds-pane-tab is-active" data-left-tab="palette">Palette</button>
                        <button type="button" class="usim-ds-pane-tab" data-left-tab="outline">Outline</button>
                    </div>
                    <div id="ds-palette-panel" class="usim-ds-pane-body"></div>
                    <div id="ds-outline-panel" class="usim-ds-pane-body" hidden></div>
                </div>
                <div class="usim-dov-resize-y" title="Drag to resize · double-click to reset"></div>
                <div class="usim-dov-bottom-pane">
                    <div class="usim-ds-pane-header">
                        <span>Inspector</span>
                        <span id="ds-inspector-type" class="usim-ds-pill"></span>
                    </div>
                    <div id="ds-inspector-body" class="usim-ds-pane-body">
                        <div class="usim-ds-empty-hint">Select any component on the canvas or outline to edit its properties.</div>
                    </div>
                </div>
            </div>
        `;

        const modal = document.createElement('div');
        modal.id = 'ds-diff-modal';
        modal.className = 'usim-ds-modal-overlay usim-dov-modal-overlay';
        modal.hidden = true;
        modal.innerHTML = `
            <div class="usim-ds-modal">
                <div class="usim-ds-modal-header">
                    <h3>YAML Diff &amp; Code Synchronization</h3>
                    <button type="button" id="ds-diff-close" class="usim-ds-btn is-ghost">✕</button>
                </div>
                <div class="usim-ds-modal-body">
                    <div id="ds-sync-summary" class="usim-ds-sync-box"></div>
                    <div id="ds-diff-lines" class="usim-ds-diff-view"></div>
                </div>
                <div class="usim-ds-modal-footer">
                    <div class="usim-ds-sync-toggles">
                        <label class="usim-ds-inline-check">
                            <input type="checkbox" id="ds-sync-props" checked>
                            <span>Sync Screen PHP properties</span>
                        </label>
                        <label class="usim-ds-inline-check">
                            <input type="checkbox" id="ds-sync-handlers" checked>
                            <span>Sync button <code>onXxx()</code> stubs</span>
                        </label>
                        <label class="usim-ds-inline-check" id="ds-sync-remove-orphans-wrap">
                            <input type="checkbox" id="ds-sync-remove-orphans" checked>
                            <span>Remove unused orphaned PHP properties</span>
                        </label>
                        <label class="usim-ds-inline-check" id="ds-sync-request-wrap">
                            <input type="checkbox" id="ds-sync-request" checked>
                            <span>Sync linked <code>UIRequest</code> rules</span>
                        </label>
                    </div>
                    <div class="usim-ds-modal-actions">
                        <button type="button" id="ds-diff-cancel" class="usim-ds-btn">Close</button>
                        <button type="button" id="ds-modal-save-btn" class="usim-ds-btn is-primary">💾 Confirm &amp; Save</button>
                    </div>
                </div>
            </div>
        `;

        const newScreenModal = document.createElement('div');
        newScreenModal.id = 'ds-new-screen-modal';
        newScreenModal.className = 'usim-ds-modal-overlay usim-dov-modal-overlay';
        newScreenModal.hidden = true;
        newScreenModal.innerHTML = `
            <div class="usim-ds-modal is-compact">
                <div class="usim-ds-modal-header">
                    <h3>New Declarative Screen</h3>
                    <button type="button" id="ds-new-screen-close" class="usim-ds-btn is-ghost">✕</button>
                </div>
                <div class="usim-ds-modal-body">
                    <div class="usim-ds-prop-row">
                        <label for="ds-new-screen-name">Screen Name</label>
                        <input type="text" id="ds-new-screen-name" placeholder="Orders/OrderSummary">
                    </div>
                    <div class="usim-ds-prop-row">
                        <label for="ds-new-screen-type">Preset</label>
                        <select id="ds-new-screen-type">
                            <option value="basic">basic</option>
                            <option value="workspace">workspace</option>
                            <option value="modal">modal</option>
                            <option value="kiosk">kiosk</option>
                        </select>
                    </div>
                    <div class="usim-ds-prop-row">
                        <label for="ds-new-screen-visibility">Visibility</label>
                        <select id="ds-new-screen-visibility">
                            <option value="public">public</option>
                            <option value="authenticated">authenticated</option>
                            <option value="guest">guest</option>
                        </select>
                    </div>
                    <label class="usim-ds-prop-check">
                        <input type="checkbox" id="ds-new-screen-request">
                        <span>Scaffold matching <code>UIRequest</code></span>
                    </label>
                    <label class="usim-ds-prop-check">
                        <input type="checkbox" id="ds-new-screen-i18n" checked>
                        <span>Generate EN/ES lang files (<code>--i18n</code>)</span>
                    </label>
                </div>
                <div class="usim-ds-modal-footer">
                    <div class="usim-ds-modal-actions">
                        <button type="button" id="ds-new-screen-cancel" class="usim-ds-btn">Cancel</button>
                        <button type="button" id="ds-new-screen-submit" class="usim-ds-btn is-primary">✨ Create Screen</button>
                    </div>
                </div>
            </div>
        `;

        const toast = document.createElement('div');
        toast.id = 'ds-toast';
        toast.className = 'usim-ds-toast usim-dov-toast';
        toast.hidden = true;

        return { drawer, modal, newScreenModal, toast };
    }

    function enter(candidates, target) {
        const rootEl = target.element;
        const savedFragment = document.createDocumentFragment();
        while (rootEl.firstChild) {
            savedFragment.appendChild(rootEl.firstChild);
        }

        const canvasMount = document.createElement('div');
        canvasMount.id = 'design-canvas-mount';
        canvasMount.className = 'usim-ds-canvas-mount usim-dov-canvas';
        rootEl.appendChild(canvasMount);

        const { drawer, modal, newScreenModal, toast } = buildDrawerMarkup(candidates, target);
        document.body.append(drawer, modal, newScreenModal, toast);
        wireResizers(drawer);
        document.body.classList.add('usim-dov-active');
        toggleBtn.classList.add('is-active');

        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') || '' : '';

        let savedOnce = false;
        const controller = globalScope.UsimDesignStudio.mount({
            mode: 'overlay',
            manual: true,
            apiBase: config.apiBase,
            csrfToken,
            token: '',
            initialScreen: target.screenMeta.screen_class,
            canvasMount,
            isolateIds: true,
            onSaved: () => {
                savedOnce = true;
            },
            onScreenCreated: (data) => {
                const slug = data?.screen?.slug || '/';
                exit(true);
                globalScope.location.href = `${slug}?usim_design=1`;
            },
            onExit: () => exit(),
        });

        activeSession = {
            rootEl,
            savedFragment,
            canvasMount,
            drawer,
            modal,
            newScreenModal,
            toast,
            controller,
            candidates,
            isSavedOnce: () => savedOnce,
        };

        drawer.querySelector('#usim-dov-exit-btn')?.addEventListener('click', () => exit());
        drawer.querySelector('#usim-dov-target-select')?.addEventListener('change', (e) => {
            const nextClass = e.target.value;
            const nextTarget = candidates.find((c) => c.screenMeta.screen_class === nextClass);
            if (!nextTarget || !activeSession) return;
            const currentCandidates = activeSession.candidates;
            if (!exit(true)) {
                e.target.value = target.screenMeta.screen_class;
                return;
            }
            enter(currentCandidates, nextTarget);
        });
    }

    function exit(skipReload = false) {
        if (!activeSession) return true;
        const session = activeSession;
        if (session.controller.isDirty() && !globalScope.confirm('Discard unsaved design changes?')) {
            return false;
        }

        let shouldReload = !skipReload && session.isSavedOnce();
        session.controller.destroy();
        session.drawer.remove();
        session.modal.remove();
        session.newScreenModal?.remove();
        session.toast.remove();
        session.canvasMount.remove();

        if (session.rootEl.isConnected) {
            session.rootEl.appendChild(session.savedFragment);
        } else {
            shouldReload = !skipReload;
        }

        document.body.classList.remove('usim-dov-active', 'usim-dov-resizing', 'is-col', 'is-row');
        toggleBtn.classList.remove('is-active');
        activeSession = null;

        if (shouldReload) {
            globalScope.location.reload();
        }

        return true;
    }

    async function toggleOverlay() {
        if (activeSession) {
            exit();
            return;
        }
        try {
            const candidates = await detectTargets();
            if (candidates.length === 0) {
                showQuickToast('This screen has no .layout.yaml to design', 'error');
                return;
            }
            enter(candidates, candidates[0]);
        } catch (err) {
            showQuickToast(err.message || 'Could not enter design mode.', 'error');
        }
    }

    toggleBtn.addEventListener('click', () => toggleOverlay());
    document.addEventListener('keydown', (e) => {
        if (e.altKey && e.shiftKey && e.code === 'KeyD') {
            e.preventDefault();
            toggleOverlay();
        }
    });

    // Auto-enter overlay when navigated from `+ New` screen creation (`?usim_design=1`)
    try {
        const params = new URLSearchParams(globalScope.location.search);
        if (params.get('usim_design') === '1') {
            let attempts = 0;
            const timer = globalScope.setInterval(() => {
                attempts++;
                const ready = document.querySelector('[data-usim-screen]');
                if (ready || attempts >= 25) {
                    globalScope.clearInterval(timer);
                    params.delete('usim_design');
                    const query = params.toString();
                    const cleanUrl = `${globalScope.location.pathname}${query ? `?${query}` : ''}${globalScope.location.hash}`;
                    globalScope.history?.replaceState?.(null, '', cleanUrl);
                    if (ready && !activeSession) {
                        toggleOverlay();
                    }
                }
            }, 120);
        }
    } catch (_err) {
        // ignore URL/history errors
    }
})(window);
