const SPLIT_CONTROLS_HIDE_DELAY_MS = 2000;
const activeSplitInstances = new Set();
let splitActivityTimer = null;
let splitPointerListenerBound = false;
let lastSplitPointerX = null;
let lastSplitPointerY = null;

function setAllSplitControlsVisible(visible) {
    for (const instance of activeSplitInstances) {
        instance._setControlsVisible(visible);
    }
}

function handleGlobalSplitMouseMove(event) {
    if (event.clientX === lastSplitPointerX && event.clientY === lastSplitPointerY) {
        return;
    }

    lastSplitPointerX = event.clientX;
    lastSplitPointerY = event.clientY;

    setAllSplitControlsVisible(true);

    if (splitActivityTimer !== null) {
        window.clearTimeout(splitActivityTimer);
    }

    splitActivityTimer = window.setTimeout(() => {
        splitActivityTimer = null;
        setAllSplitControlsVisible(false);
    }, SPLIT_CONTROLS_HIDE_DELAY_MS);
}

function registerSplitInstance(instance) {
    activeSplitInstances.add(instance);
    instance._setControlsVisible(false);

    if (!splitPointerListenerBound) {
        window.addEventListener('mousemove', handleGlobalSplitMouseMove, { passive: true });
        splitPointerListenerBound = true;
    }
}

function unregisterSplitInstance(instance) {
    activeSplitInstances.delete(instance);

    if (activeSplitInstances.size === 0) {
        if (splitPointerListenerBound) {
            window.removeEventListener('mousemove', handleGlobalSplitMouseMove);
            splitPointerListenerBound = false;
        }
        if (splitActivityTimer !== null) {
            window.clearTimeout(splitActivityTimer);
            splitActivityTimer = null;
        }
        lastSplitPointerX = null;
        lastSplitPointerY = null;
    }
}

class UsimSplitComponent extends UIComponent {
    constructor(id, config) {
        super(id, config);
        this.firstPaneEl = null;
        this.secondPaneEl = null;
        this.dividerEl = null;
        this.handleEl = null;
        this.collapseButtonEl = null;
        this.titleEl = null;
        this.dragState = null;
        this.lastExpandedSize = null;
        this.observer = null;
        this.resizeObserver = null;
        this._lastObservedSize = null;
        this._serverCollapsedPanel = config?.collapsed_panel ?? null;
        this._localCompactCollapsed = false;
        this._compactMode = null;
        this._boundWindowResize = null;
    }

    render() {
        const root = document.createElement('div');
        root.className = 'ui-container ui-container-card ui-split ui-split--horizontal';

        this.titleEl = document.createElement('div');
        this.titleEl.className = 'title';
        this.titleEl.style.display = 'none';
        root.appendChild(this.titleEl);

        this.firstPaneEl = document.createElement('div');
        this.firstPaneEl.className = 'ui-split-pane ui-split-pane--first';

        this.dividerEl = document.createElement('div');
        this.dividerEl.className = 'ui-split-divider';

        this.handleEl = document.createElement('span');
        this.handleEl.className = 'ui-split-divider-handle';
        this.handleEl.setAttribute('aria-hidden', 'true');
        this._appendDots(this.handleEl);
        this.dividerEl.appendChild(this.handleEl);

        this.collapseButtonEl = document.createElement('button');
        this.collapseButtonEl.type = 'button';
        this.collapseButtonEl.className = 'ui-split-collapse-button';
        this.collapseButtonEl.setAttribute('aria-label', 'Toggle split collapse');
        this._appendDots(this.collapseButtonEl);
        this.dividerEl.appendChild(this.collapseButtonEl);

        this.secondPaneEl = document.createElement('div');
        this.secondPaneEl.className = 'ui-split-pane ui-split-pane--second';

        root.appendChild(this.firstPaneEl);
        root.appendChild(this.dividerEl);
        root.appendChild(this.secondPaneEl);

        this._bindSplitBehavior();
        registerSplitInstance(this);
        this._observeAndRouteChildContainers(root);
        this._observeResize(root);
        this._bindWindowResize();

        this.element = this.applyCommonAttributes(root);
        this._applyConfig();

        return this.element;
    }

    destroy() {
        unregisterSplitInstance(this);

        if (this.observer) {
            this.observer.disconnect();
            this.observer = null;
        }

        if (this.resizeObserver) {
            this.resizeObserver.disconnect();
            this.resizeObserver = null;
        }

        if (this._boundWindowResize && typeof window !== 'undefined') {
            window.removeEventListener('resize', this._boundWindowResize);
            window.removeEventListener('usim:client-context-changed', this._boundWindowResize);
            this._boundWindowResize = null;
        }

        super.destroy();
    }

    _appendDots(containerEl) {
        for (let i = 0; i < 3; i += 1) {
            const dot = document.createElement('span');
            dot.className = 'ui-split-dot';
            dot.setAttribute('aria-hidden', 'true');
            containerEl.appendChild(dot);
        }
    }

    _setControlsVisible(visible) {
        if (!this.dividerEl) {
            return;
        }
        this.dividerEl.classList.toggle('is-controls-visible', visible);
    }

    update(newConfig) {
        const oldSplitSize = this.config?.split_size;
        const oldSplitSizeTarget = this.config?.split_size_target;
        const hasServerCollapsedUpdate = newConfig && Object.prototype.hasOwnProperty.call(newConfig, 'collapsed_panel');

        this.config = {
            ...this.config,
            ...newConfig,
        };

        if (hasServerCollapsedUpdate) {
            this._serverCollapsedPanel = newConfig.collapsed_panel ?? null;
            this._localCompactCollapsed = false;
        }

        if (!this.element) {
            return;
        }

        if (
            (newConfig?.split_size !== undefined && newConfig.split_size !== oldSplitSize) ||
            (newConfig?.split_size_target !== undefined && newConfig.split_size_target !== oldSplitSizeTarget)
        ) {
            this.lastExpandedSize = null;
        }

        this.applyCommonAttributes(this.element);
        this._applyConfig();
    }

    _applyConfig() {
        if (!this.element || !this.firstPaneEl || !this.secondPaneEl || !this.dividerEl || !this.collapseButtonEl) {
            return;
        }

        const orientation = this._normalizeOrientation(this.config.split_orientation);
        const appearance = this._normalizeAppearance(this.config.appearance);

        this.element.classList.remove(
            'ui-container-plain',
            'ui-container-subtle',
            'ui-container-card',
            'ui-container-elevated',
            'ui-container-highlight',
            'ui-container-contrast',
            'ui-split--horizontal',
            'ui-split--vertical'
        );
        this.element.classList.add(`ui-container-${appearance}`);
        this.element.classList.add(`ui-split--${orientation}`);

        if (this.config.border_radius !== undefined && this.config.border_radius !== null && this.config.border_radius !== '') {
            const radiusValue = typeof this.config.border_radius === 'number' ? `${this.config.border_radius}px` : this.config.border_radius;
            this.element.style.setProperty('--split-radius', radiusValue);
        } else if (appearance === 'plain') {
            this.element.style.setProperty('--split-radius', '0px');
        } else {
            this.element.style.setProperty('--split-radius', '12px');
        }

        if (this.config.title) {
            this.titleEl.textContent = this.config.title;
            this.titleEl.style.display = '';
        } else {
            this.titleEl.textContent = '';
            this.titleEl.style.display = 'none';
        }

        const splitterSize = this._normalizeCssSize(this.config.splitter_size || '8px');
        this.dividerEl.style.setProperty('--splitter-size', splitterSize);

        const isCollapsible = this.config.collapsible === true;
        const isDraggable = this.config.draggable !== false;
        this.collapseButtonEl.style.display = isCollapsible ? '' : 'none';
        this.collapseButtonEl.disabled = !isCollapsible;
        if (this.handleEl) {
            this.handleEl.style.display = !isCollapsible && isDraggable ? '' : 'none';
        }

        if (orientation === 'horizontal') {
            this.dividerEl.style.width = splitterSize;
            this.dividerEl.style.height = '100%';
        } else {
            this.dividerEl.style.width = '100%';
            this.dividerEl.style.height = splitterSize;
        }

        this._applySplitSizeFromConfig();
        this._updateCollapseButtonIcon();
        this._syncDraggableState();
        this._syncDividerVisibility();
    }

    _bindSplitBehavior() {
        this.dividerEl.addEventListener('pointerdown', (event) => {
            if (this.config.draggable === false || this._compactMode !== null) {
                return;
            }

            if (this.collapseButtonEl.contains(event.target)) {
                return;
            }

            event.preventDefault();
            this._startDrag(event);
        });

        this.collapseButtonEl.addEventListener('click', (event) => {
            event.preventDefault();
            this._toggleCollapsed();
        });

        this.firstPaneEl.addEventListener('click', (event) => {
            if (this._compactMode !== 'drawer') {
                return;
            }

            if (this._normalizeCollapseTarget(this.config.collapse_target) !== 'first') {
                return;
            }

            if (this._isServerCollapsed() || this._localCompactCollapsed) {
                return;
            }

            const target = event.target;
            if (!target || typeof target.closest !== 'function') {
                return;
            }

            if (target.closest('input, textarea, select, .usim-item-list-search-box, .usim-item-list-row-checkbox, .usim-item-list-action-btn')) {
                return;
            }

            const listRow = target.closest('.usim-item-list-row');
            if (listRow && !listRow.closest('[aria-multiselectable="true"]')) {
                this._localCompactCollapsed = true;
                this._applySplitSizeFromConfig();
                this._updateCollapseButtonIcon();
                this._syncDividerVisibility();
                return;
            }

            if (target.closest('.ui-button.primary')) {
                this._localCompactCollapsed = true;
                this._applySplitSizeFromConfig();
                this._updateCollapseButtonIcon();
                this._syncDividerVisibility();
            }
        });
    }

    _bindWindowResize() {
        if (typeof window === 'undefined' || typeof window.addEventListener !== 'function') {
            return;
        }

        this._boundWindowResize = () => {
            if (!this.element || this.dragState) {
                return;
            }
            this._applySplitSizeFromConfig();
            this._updateCollapseButtonIcon();
            this._syncDividerVisibility();
        };

        window.addEventListener('resize', this._boundWindowResize, { passive: true });
        window.addEventListener('usim:client-context-changed', this._boundWindowResize);
    }

    _observeAndRouteChildContainers(root) {
        this.observer = new MutationObserver(() => {
            this._routeUnmanagedChildren();
        });

        this.observer.observe(root, { childList: true });
    }

    _observeResize(root) {
        if (typeof ResizeObserver === 'undefined') {
            return;
        }

        this.resizeObserver = new ResizeObserver((entries) => {
            for (const entry of entries) {
                const { width, height } = entry.contentRect;
                if (width <= 0 && height <= 0) {
                    continue;
                }

                if (this.dragState) {
                    continue;
                }

                const orientation = this._normalizeOrientation(this.config?.split_orientation);
                const currentSize = orientation === 'horizontal' ? width : height;

                if (this._lastObservedSize !== null && Math.abs(currentSize - this._lastObservedSize) < 1) {
                    continue;
                }

                this._lastObservedSize = currentSize;
                this._applySplitSizeFromConfig();
                this._updateCollapseButtonIcon();
                this._syncDividerVisibility();
            }
        });

        this.resizeObserver.observe(root);
    }

    _routeUnmanagedChildren() {
        if (!this.element || !this.firstPaneEl || !this.secondPaneEl || !this.dividerEl || !this.titleEl) {
            return;
        }

        const children = Array.from(this.element.children);
        for (const child of children) {
            if (child === this.titleEl || child === this.firstPaneEl || child === this.dividerEl || child === this.secondPaneEl) {
                continue;
            }

            const explicitPane = child.getAttribute?.('data-split-pane');
            let targetPane;
            if (explicitPane === 'first') {
                targetPane = this.firstPaneEl;
            } else if (explicitPane === 'second') {
                targetPane = this.secondPaneEl;
            } else {
                targetPane = this.firstPaneEl.children.length === 0 ? this.firstPaneEl : this.secondPaneEl;
            }
            targetPane.appendChild(child);
        }
    }

    _startDrag(event) {
        if (this.config.collapsed_panel === 'first' || this.config.collapsed_panel === 'second') {
            this.config.collapsed_panel = null;
            this.firstPaneEl.classList.remove('is-collapsed');
            this.secondPaneEl.classList.remove('is-collapsed');
            this._updateCollapseButtonIcon();
            this._syncDividerVisibility();
        }

        const orientation = this._normalizeOrientation(this.config.split_orientation);
        const rect = this.element.getBoundingClientRect();

        this.dragState = {
            orientation,
            pointerId: event.pointerId,
            startFirstPx: this._getFirstPaneSizePx(),
            startClient: orientation === 'horizontal' ? event.clientX : event.clientY,
            totalPx: orientation === 'horizontal' ? rect.width : rect.height,
        };

        this.dividerEl.setPointerCapture(event.pointerId);
        this.dividerEl.classList.add('is-dragging');

        const onMove = (moveEvent) => {
            if (!this.dragState || moveEvent.pointerId !== this.dragState.pointerId) {
                return;
            }

            const currentClient = this.dragState.orientation === 'horizontal' ? moveEvent.clientX : moveEvent.clientY;
            const delta = currentClient - this.dragState.startClient;
            const nextFirstPx = this.dragState.startFirstPx + delta;
            this._setSplitFromFirstPx(nextFirstPx);
        };

        const onEnd = (endEvent) => {
            if (!this.dragState || endEvent.pointerId !== this.dragState.pointerId) {
                return;
            }

            this.dividerEl.releasePointerCapture(endEvent.pointerId);
            this.dividerEl.classList.remove('is-dragging');
            const endFirstPx = this._getFirstPaneSizePx();
            if (this.config.split_size_target === 'second') {
                const orientation = this._normalizeOrientation(this.config.split_orientation);
                const rect = this.element.getBoundingClientRect();
                const rawTotal = orientation === 'horizontal' ? rect.width : rect.height;
                const dividerPx = this._sizeToPx(this.config.splitter_size || '8px', rawTotal);
                const totalPx = Math.max(rawTotal - dividerPx, 0);
                this.lastExpandedSize = `${Math.max(0, totalPx - endFirstPx)}px`;
            } else {
                this.lastExpandedSize = `${endFirstPx}px`;
            }
            this.dragState = null;

            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onEnd);
            window.removeEventListener('pointercancel', onEnd);
        };

        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', onEnd);
        window.addEventListener('pointercancel', onEnd);
    }

    _toggleCollapsed() {
        if (this._compactMode === 'drawer' && !this._isServerCollapsed()) {
            this._localCompactCollapsed = !this._localCompactCollapsed;
            this._applySplitSizeFromConfig();
            this._updateCollapseButtonIcon();
            this._syncDividerVisibility();
            return;
        }

        const current = this.config.collapsed_panel ?? null;
        if (current === 'first' || current === 'second') {
            this.config.collapsed_panel = null;
            this._applySplitSizeFromConfig();
            this._updateCollapseButtonIcon();
            this._syncDividerVisibility();
            return;
        }

        const currentFirstPx = this._getFirstPaneSizePx();
        if (this.config.split_size_target === 'second') {
            const orientation = this._normalizeOrientation(this.config.split_orientation);
            const rect = this.element.getBoundingClientRect();
            const rawTotal = orientation === 'horizontal' ? rect.width : rect.height;
            const dividerPx = this._sizeToPx(this.config.splitter_size || '8px', rawTotal);
            const totalPx = Math.max(rawTotal - dividerPx, 0);
            const currentSecondPx = Math.max(0, totalPx - currentFirstPx);
            if (currentSecondPx > 0) {
                this.lastExpandedSize = `${currentSecondPx}px`;
            }
        } else if (currentFirstPx > 0) {
            this.lastExpandedSize = `${currentFirstPx}px`;
        }
        this.config.collapsed_panel = this._normalizeCollapseTarget(this.config.collapse_target);
        this._applySplitSizeFromConfig();
        this._updateCollapseButtonIcon();
        this._syncDividerVisibility();
    }

    _resolveCompactMode(orientation) {
        if (orientation !== 'horizontal') {
            return null;
        }

        const rect = this.element?.getBoundingClientRect ? this.element.getBoundingClientRect() : null;
        const containerWidth = rect && Number.isFinite(rect.width) ? rect.width : 0;
        const simViewport = typeof window !== 'undefined' && window.USIM_CLIENT_CONTEXT?.getEffectiveViewportSize
            ? window.USIM_CLIENT_CONTEXT.getEffectiveViewportSize()
            : null;
        const viewportWidth = simViewport && Number.isFinite(simViewport.width)
            ? simViewport.width
            : (typeof window !== 'undefined' && Number.isFinite(window.innerWidth) ? window.innerWidth : 0);

        if (containerWidth <= 0) {
            if (viewportWidth > 0 && viewportWidth <= 768) {
                return this.config.collapsible === true ? 'drawer' : 'stacked';
            }
            return null;
        }

        const minFirstPx = this._sizeToPx(this.config.min_first_size || '120px', containerWidth);
        const minSecondPx = this._sizeToPx(this.config.min_second_size || '120px', containerWidth);
        const dividerPx = this._sizeToPx(this.config.splitter_size || '8px', containerWidth);
        const requiredMinPx = minFirstPx + minSecondPx + dividerPx;
        const isNarrow = containerWidth < requiredMinPx || (viewportWidth > 0 && viewportWidth <= 768 && containerWidth <= 680);

        if (!isNarrow) {
            return null;
        }

        return this.config.collapsible === true ? 'drawer' : 'stacked';
    }

    _isServerCollapsed() {
        return this._serverCollapsedPanel === 'first' || this._serverCollapsedPanel === 'second';
    }

    _getEffectiveCollapsedPanel() {
        if (this._compactMode === 'drawer') {
            if (this._isServerCollapsed()) {
                return this._serverCollapsedPanel;
            }
            if (this._localCompactCollapsed) {
                return this._normalizeCollapseTarget(this.config.collapse_target);
            }
            return null;
        }

        return this.config.collapsed_panel ?? null;
    }

    _clearCompactClasses() {
        this.element.classList.remove(
            'ui-split--compact-drawer',
            'ui-split--compact-stacked',
            'ui-split--drawer-first',
            'ui-split--drawer-second',
            'ui-split--drawer-open',
            'ui-split--drawer-closed'
        );
        this.firstPaneEl.classList.remove('ui-split-pane--drawer', 'ui-split-pane--content');
        this.secondPaneEl.classList.remove('ui-split-pane--drawer', 'ui-split-pane--content');
    }

    _clearInlinePaneSizing() {
        for (const pane of [this.firstPaneEl, this.secondPaneEl]) {
            pane.style.flex = '';
            pane.style.minWidth = '';
            pane.style.minHeight = '';
            pane.style.display = '';
        }
    }

    _applySplitSizeFromConfig() {
        const orientation = this._normalizeOrientation(this.config.split_orientation);
        const previousCompactMode = this._compactMode;
        const nextCompactMode = this._resolveCompactMode(orientation);
        this._compactMode = nextCompactMode;

        if (previousCompactMode === 'drawer' && nextCompactMode !== 'drawer') {
            this._localCompactCollapsed = false;
        }

        this._clearCompactClasses();

        if (nextCompactMode === 'drawer') {
            this._applyCompactDrawerLayout();
            return;
        }

        if (nextCompactMode === 'stacked') {
            this._applyCompactStackedLayout();
            return;
        }

        const collapsedPanel = this.config.collapsed_panel;
        const collapseSize = this._normalizeCssSize(this.config.collapse_size || '0px');

        if (collapsedPanel === 'first') {
            this._applyCollapsedLayout('first', collapseSize);
            return;
        }

        if (collapsedPanel === 'second') {
            this._applyCollapsedLayout('second', collapseSize);
            return;
        }

        this.firstPaneEl.classList.remove('is-collapsed');
        this.secondPaneEl.classList.remove('is-collapsed');
        this.secondPaneEl.style.display = '';
        this.firstPaneEl.style.display = '';

        const preferredSize = this.lastExpandedSize || this.config.split_size || '50%';
        this._applySize(preferredSize);
    }

    _applyCompactDrawerLayout() {
        const target = this._normalizeCollapseTarget(this.config.collapse_target);
        const effectiveCollapsed = this._getEffectiveCollapsedPanel();
        const isDrawerClosed = effectiveCollapsed === target || effectiveCollapsed === 'first' || effectiveCollapsed === 'second';

        this._clearInlinePaneSizing();
        this.element.classList.add(
            'ui-split--compact-drawer',
            `ui-split--drawer-${target}`,
            isDrawerClosed ? 'ui-split--drawer-closed' : 'ui-split--drawer-open'
        );

        const drawerPane = target === 'second' ? this.secondPaneEl : this.firstPaneEl;
        const contentPane = target === 'second' ? this.firstPaneEl : this.secondPaneEl;

        drawerPane.classList.add('ui-split-pane--drawer');
        drawerPane.classList.toggle('is-collapsed', isDrawerClosed);

        contentPane.classList.add('ui-split-pane--content');
        contentPane.classList.remove('is-collapsed');
    }

    _applyCompactStackedLayout() {
        this._clearInlinePaneSizing();
        this.element.classList.add('ui-split--compact-stacked');
        this.firstPaneEl.classList.remove('is-collapsed');
        this.secondPaneEl.classList.remove('is-collapsed');
    }

    _applyCollapsedLayout(panel, collapseSize) {
        const collapseTarget = panel === 'second' ? this.secondPaneEl : this.firstPaneEl;
        const expandedTarget = panel === 'second' ? this.firstPaneEl : this.secondPaneEl;

        collapseTarget.classList.add('is-collapsed');
        expandedTarget.classList.remove('is-collapsed');

        collapseTarget.style.flex = `0 0 ${collapseSize}`;
        collapseTarget.style.minWidth = collapseSize;
        collapseTarget.style.minHeight = collapseSize;

        expandedTarget.style.flex = '1 1 auto';
        expandedTarget.style.minWidth = '0';
        expandedTarget.style.minHeight = '0';
    }

    _applySize(rawSize) {
        const orientation = this._normalizeOrientation(this.config.split_orientation);
        const sizeTarget = this.config.split_size_target === 'second' ? 'second' : 'first';
        const containerRect = this.element.getBoundingClientRect();
        const dividerSize = this._sizeToPx(this.config.splitter_size || '8px', orientation === 'horizontal' ? containerRect.width : containerRect.height);
        const totalPx = (orientation === 'horizontal' ? containerRect.width : containerRect.height) - dividerSize;

        if (totalPx <= 0) {
            const raw = String(rawSize || '50%').trim();
            const minFirst = this._normalizeCssSize(this.config.min_first_size || '120px');
            const minSecond = this._normalizeCssSize(this.config.min_second_size || '120px');

            if (sizeTarget === 'second') {
                this.firstPaneEl.style.flex = '1 1 0%';
                this.secondPaneEl.style.flex = `0 0 ${raw}`;
            } else {
                this.firstPaneEl.style.flex = `0 0 ${raw}`;
                this.secondPaneEl.style.flex = '1 1 0%';
            }
            if (orientation === 'horizontal') {
                this.firstPaneEl.style.minWidth = minFirst;
                this.secondPaneEl.style.minWidth = minSecond;
                this.firstPaneEl.style.minHeight = '0';
                this.secondPaneEl.style.minHeight = '0';
            } else {
                this.firstPaneEl.style.minHeight = minFirst;
                this.secondPaneEl.style.minHeight = minSecond;
                this.firstPaneEl.style.minWidth = '0';
                this.secondPaneEl.style.minWidth = '0';
            }
            return;
        }

        const parsedPx = this._sizeToPx(rawSize, totalPx);
        const firstPx = sizeTarget === 'second' ? (totalPx - parsedPx) : parsedPx;
        this._setSplitFromFirstPx(firstPx);
    }

    _setSplitFromFirstPx(desiredFirstPx) {
        const orientation = this._normalizeOrientation(this.config.split_orientation);
        const rect = this.element.getBoundingClientRect();
        const rawTotal = orientation === 'horizontal' ? rect.width : rect.height;
        const dividerPx = this._sizeToPx(this.config.splitter_size || '8px', rawTotal);
        const totalPx = Math.max(rawTotal - dividerPx, 0);

        if (totalPx <= 0) {
            return;
        }

        const minFirstPx = this._sizeToPx(this.config.min_first_size || '120px', totalPx);
        const minSecondPx = this._sizeToPx(this.config.min_second_size || '120px', totalPx);
        const maxFirst = Math.max(totalPx - minSecondPx, minFirstPx);
        const boundedFirst = Math.max(minFirstPx, Math.min(desiredFirstPx, maxFirst));

        this.firstPaneEl.style.flex = `0 0 ${boundedFirst}px`;
        this.secondPaneEl.style.flex = '1 1 0%';
        this.firstPaneEl.style.minWidth = orientation === 'horizontal' ? `${minFirstPx}px` : '0';
        this.secondPaneEl.style.minWidth = orientation === 'horizontal' ? `${minSecondPx}px` : '0';
        this.firstPaneEl.style.minHeight = orientation === 'vertical' ? `${minFirstPx}px` : '0';
        this.secondPaneEl.style.minHeight = orientation === 'vertical' ? `${minSecondPx}px` : '0';
    }

    _getFirstPaneSizePx() {
        if (!this.firstPaneEl) {
            return 0;
        }

        const orientation = this._normalizeOrientation(this.config.split_orientation);
        const rect = this.firstPaneEl.getBoundingClientRect();
        return orientation === 'horizontal' ? rect.width : rect.height;
    }

    _syncDraggableState() {
        const draggable = this.config.draggable !== false;
        this.dividerEl.classList.toggle('is-draggable', draggable);
        this.dividerEl.classList.toggle('is-static', !draggable);
    }

    _syncDividerVisibility() {
        if (!this.dividerEl) {
            return;
        }
        const hideWhenCollapsed = this.config.hide_divider_when_collapsed === true;
        // Hide the divider only when the server collapsed an unused slot.
        // When locally collapsed by the user (handle click or drawer selection), keep it visible so the panel can be restored.
        this.dividerEl.classList.toggle('is-hidden', hideWhenCollapsed && this._isServerCollapsed());
    }

    _updateCollapseButtonIcon() {
        const collapsedPanel = this._getEffectiveCollapsedPanel();
        const isCollapsed = collapsedPanel === 'first' || collapsedPanel === 'second';
        const label = isCollapsed ? 'Expand panel' : 'Collapse panel';

        this.collapseButtonEl.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');
        this.collapseButtonEl.setAttribute('aria-label', label);
        this.collapseButtonEl.setAttribute('title', label);
        this.collapseButtonEl.dataset.state = isCollapsed ? 'collapsed' : 'expanded';
    }

    _normalizeOrientation(value) {
        return String(value || 'horizontal').toLowerCase() === 'vertical' ? 'vertical' : 'horizontal';
    }

    _normalizeAppearance(value) {
        const supported = ['plain', 'subtle', 'card', 'elevated', 'highlight', 'contrast'];
        const normalized = typeof value === 'string' ? value.trim().toLowerCase() : 'card';
        return supported.includes(normalized) ? normalized : 'card';
    }

    _normalizeCollapseTarget(value) {
        return String(value || 'first').toLowerCase() === 'second' ? 'second' : 'first';
    }

    _normalizeCssSize(value) {
        if (typeof value === 'number') {
            return `${value}px`;
        }

        const trimmed = String(value || '').trim();
        if (!trimmed) {
            return '0px';
        }

        return /^\d+(\.\d+)?$/.test(trimmed) ? `${trimmed}px` : trimmed;
    }

    _sizeToPx(value, totalPx) {
        if (typeof value === 'number') {
            return value;
        }

        const raw = String(value || '').trim();
        if (!raw) {
            return 0;
        }

        if (raw.endsWith('%')) {
            const percent = Number.parseFloat(raw.slice(0, -1));
            if (!Number.isFinite(percent)) {
                return 0;
            }
            return Math.max((totalPx * percent) / 100, 0);
        }

        if (raw.endsWith('px')) {
            const pixels = Number.parseFloat(raw.slice(0, -2));
            return Number.isFinite(pixels) ? pixels : 0;
        }

        const numeric = Number.parseFloat(raw);
        return Number.isFinite(numeric) ? numeric : 0;
    }
}

window.UsimSplitComponent = UsimSplitComponent;

if (window.USIM_COMPONENTS?.register) {
    window.USIM_COMPONENTS.unregister('split');
    window.USIM_COMPONENTS.register('split', (id, config) => new UsimSplitComponent(id, config), {
        source: 'modular',
    });
}
