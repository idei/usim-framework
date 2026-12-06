/**
 * NavTree component — vertical sidebar navigation with inline collapsible accordions,
 * Activity Bar (compact icon-only) mode, and a native client-side Flyout Drawer
 * for top-level submenu groups.
 */
class UsimNavTreeComponent extends UIComponent {
    constructor(id, config) {
        super(id, config);
        this.expandedGroups = new Set();
        this.openFlyoutKey = null;
        this.flyoutEl = null;
        this.flyoutTriggerEl = null;
        this._boundOutsidePointerDown = null;
        this._boundKeyDown = null;
        this._boundWindowResize = null;
    }

    render() {
        const nav = document.createElement('nav');
        nav.className = 'usim-nav-tree';
        nav.setAttribute('aria-label', this.config.name || 'Navigation');

        if (this.config.compact === true) {
            nav.classList.add('is-compact');
        }

        this.element = this.applyCommonAttributes(nav);
        this._renderItems(nav, Array.isArray(this.config.items) ? this.config.items : []);

        return this.element;
    }

    update(changes) {
        this.config = {
            ...this.config,
            ...changes,
        };

        const element = document.querySelector(`[data-component-id="${this.id}"]`);
        if (!element) {
            this._closeFlyout({ restoreFocus: false });
            return;
        }
        this.element = element;

        element.classList.toggle('is-compact', this.config.compact === true);

        if (
            changes.items !== undefined ||
            changes.active_screen !== undefined ||
            changes.active_route !== undefined ||
            changes.active_group !== undefined ||
            changes.on_group_click !== undefined ||
            changes.flyout !== undefined
        ) {
            this._renderItems(element, Array.isArray(this.config.items) ? this.config.items : []);

            if (this.openFlyoutKey !== null) {
                const match = this._findTopLevelGroup(this.openFlyoutKey);
                if (match && this._usesFlyoutMode()) {
                    this._renderFlyoutContent(match.item, match.pathKey);
                } else {
                    this._closeFlyout({ restoreFocus: false });
                }
            }
        }

        if (changes.visible !== undefined) {
            element.style.display = changes.visible ? '' : 'none';
            if (!changes.visible) {
                this._closeFlyout({ restoreFocus: false });
            }
        }
    }

    destroy() {
        this._closeFlyout({ restoreFocus: false });
        if (typeof super.destroy === 'function') {
            super.destroy();
        }
    }

    _usesFlyoutMode() {
        if (this.config.flyout === false) {
            return false;
        }

        if (this.config.flyout === true) {
            return true;
        }

        if (this.config.compact !== true) {
            return false;
        }

        const onGroupClick = typeof this.config.on_group_click === 'string'
            ? this.config.on_group_click.trim()
            : '';

        // Auto-upgrade legacy SidebarMenu (<= v3.1.1) which emitted on_group_click='open_menu_group',
        // while preserving custom backend group click handlers.
        return onGroupClick === '' || onGroupClick === 'open_menu_group';
    }

    _getGroupIdentifier(item, pathKey) {
        if (typeof item.key === 'string' && item.key.trim() !== '') {
            return item.key.trim();
        }
        if (typeof item.label === 'string' && item.label.trim() !== '') {
            return item.label.trim();
        }
        return pathKey;
    }

    _findTopLevelGroup(identifier) {
        const items = Array.isArray(this.config.items) ? this.config.items : [];
        for (let index = 0; index < items.length; index += 1) {
            const item = items[index];
            if (!item || !Array.isArray(item.submenu) || item.submenu.length === 0) {
                continue;
            }
            const pathKey = `${index}`;
            if (this._getGroupIdentifier(item, pathKey) === identifier || pathKey === identifier) {
                return { item, pathKey };
            }
        }
        return null;
    }

    _renderItems(container, items) {
        container.innerHTML = '';

        const list = document.createElement('ul');
        list.className = 'usim-nav-tree-list';

        items.forEach((item, index) => {
            list.appendChild(this._renderNode(item, `${index}`, 0, false));
        });

        container.appendChild(list);
    }

    _renderNode(item, pathKey, depth, inFlyout = false) {
        if (item.type === 'separator') {
            const sepLi = document.createElement('li');
            sepLi.className = 'usim-nav-tree-separator';
            sepLi.setAttribute('role', 'separator');
            return sepLi;
        }

        const hasSubmenu = Array.isArray(item.submenu) && item.submenu.length > 0;
        const useFlyout = hasSubmenu
            && depth === 0
            && !inFlyout
            && this._usesFlyoutMode();
        const delegateGroupClick = hasSubmenu
            && depth === 0
            && !inFlyout
            && !useFlyout
            && typeof this.config.on_group_click === 'string'
            && this.config.on_group_click.trim() !== '';

        const li = document.createElement('li');
        li.className = 'usim-nav-tree-node';
        li.dataset.depth = String(depth);

        const groupIdentifier = hasSubmenu ? this._getGroupIdentifier(item, pathKey) : null;
        const isActive = this._isItemActive(item);
        const hasActiveChild = hasSubmenu && this._hasActiveDescendant(item.submenu);
        const isGroupActive = hasSubmenu && (
            useFlyout
                ? this.openFlyoutKey === groupIdentifier
                : this._isGroupActive(item, pathKey)
        );

        if (hasSubmenu && !delegateGroupClick && !useFlyout && hasActiveChild) {
            this.expandedGroups.add(pathKey);
        }

        const isExpanded = hasSubmenu && !delegateGroupClick && !useFlyout && this.expandedGroups.has(pathKey);
        if (isExpanded) {
            li.classList.add('is-expanded');
        }

        const row = document.createElement(item.url && !hasSubmenu ? 'a' : 'button');
        if (row.tagName === 'BUTTON') {
            row.type = 'button';
        } else {
            row.href = item.url;
        }

        row.className = 'usim-nav-tree-item';
        if (depth > 0) {
            row.classList.add('is-nested');
            row.style.setProperty('--nav-depth', String(depth));
        }
        if (isActive) {
            row.classList.add('is-active');
            row.setAttribute('aria-current', 'page');
        }
        if (hasSubmenu) {
            row.classList.add('is-group-trigger');
            if (groupIdentifier) {
                row.dataset.groupId = groupIdentifier;
            }
            const expandedState = (delegateGroupClick || useFlyout) ? isGroupActive : isExpanded;
            row.setAttribute('aria-expanded', expandedState ? 'true' : 'false');
            if (useFlyout) {
                row.setAttribute('aria-haspopup', 'true');
            }
            if (isGroupActive) {
                row.classList.add('is-group-active');
            } else if ((delegateGroupClick || useFlyout) && hasActiveChild) {
                row.classList.add('has-active-child');
            }
        }
        row.title = item.label || '';

        const iconSpan = document.createElement('span');
        iconSpan.className = 'usim-nav-tree-icon';
        if (item.icon) {
            this._renderIconInto(iconSpan, item.icon);
        } else {
            iconSpan.textContent = (item.label || '•').slice(0, 1).toUpperCase();
            iconSpan.classList.add('is-fallback-initial');
        }
        row.appendChild(iconSpan);

        const labelSpan = document.createElement('span');
        labelSpan.className = 'usim-nav-tree-label';
        labelSpan.textContent = item.label || '';
        row.appendChild(labelSpan);

        if (hasSubmenu && !delegateGroupClick && !useFlyout) {
            const chevron = document.createElement('span');
            chevron.className = 'usim-nav-tree-chevron';
            chevron.textContent = '▸';
            row.appendChild(chevron);
        }

        if (hasSubmenu && delegateGroupClick) {
            row.addEventListener('click', (e) => {
                e.preventDefault();

                const leftPanelSlot = document.querySelector('[data-layout-slot="left_panel"]');
                const leftPane = leftPanelSlot?.closest('.ui-split-pane');
                const isLeftPanelCollapsed = Boolean(leftPane?.classList.contains('is-collapsed'));

                this.sendEventToBackend('click', this.config.on_group_click, {
                    group_key: (typeof item.key === 'string' && item.key.trim() !== '') ? item.key.trim() : pathKey,
                    group_label: item.label || '',
                    group_icon: item.icon || '',
                    left_panel_collapsed: isLeftPanelCollapsed,
                    _caller_service_id: this.config._caller_service_id,
                });
            });

            li.appendChild(row);
        } else if (hasSubmenu && useFlyout) {
            row.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this._toggleFlyout(item, pathKey, row);
            });

            li.appendChild(row);
        } else if (hasSubmenu) {
            const subList = document.createElement('ul');
            subList.className = 'usim-nav-tree-sublist';
            if (!isExpanded) {
                subList.hidden = true;
            }

            item.submenu.forEach((child, childIndex) => {
                subList.appendChild(this._renderNode(child, `${pathKey}.${childIndex}`, depth + 1, inFlyout));
            });

            row.addEventListener('click', (e) => {
                e.preventDefault();

                // If sidebar is currently in collapsed Activity Bar mode, expand the parent Split first
                const collapsedSplitPane = !inFlyout ? row.closest('.ui-split-pane.is-collapsed') : null;
                if (collapsedSplitPane) {
                    const splitEl = collapsedSplitPane.closest('.ui-split');
                    const collapseBtn = splitEl?.querySelector(':scope > .ui-split-divider > .ui-split-collapse-button');
                    if (collapseBtn) {
                        collapseBtn.click();
                    }
                    this.expandedGroups.add(pathKey);
                    li.classList.add('is-expanded');
                    row.setAttribute('aria-expanded', 'true');
                    subList.hidden = false;
                    return;
                }

                const willExpand = !this.expandedGroups.has(pathKey);

                if (willExpand && this.config.accordion === true) {
                    this._collapseSiblingGroups(li.parentElement, pathKey);
                }

                if (willExpand) {
                    this.expandedGroups.add(pathKey);
                } else {
                    this.expandedGroups.delete(pathKey);
                }

                li.classList.toggle('is-expanded', willExpand);
                row.setAttribute('aria-expanded', willExpand ? 'true' : 'false');
                subList.hidden = !willExpand;
            });

            li.appendChild(row);
            li.appendChild(subList);
        } else {
            if (item.action) {
                row.addEventListener('click', (e) => {
                    e.preventDefault();
                    this._setOptimisticActive(row, item);
                    if (this.flyoutEl) {
                        this._closeFlyout({ restoreFocus: false });
                    }

                    const params = {
                        ...(item.params || {}),
                        _caller_service_id: this.config._caller_service_id,
                    };
                    this.sendEventToBackend('click', item.action, params);
                });
            } else if (item.url) {
                row.addEventListener('click', () => {
                    if (this.flyoutEl) {
                        this._closeFlyout({ restoreFocus: false });
                    }
                });
            }
            li.appendChild(row);
        }

        return li;
    }

    _toggleFlyout(item, pathKey, triggerEl) {
        const identifier = this._getGroupIdentifier(item, pathKey);
        if (this.openFlyoutKey === identifier && this.flyoutEl) {
            this._closeFlyout({ restoreFocus: false });
            return;
        }

        this.openFlyoutKey = identifier;
        this.flyoutTriggerEl = triggerEl;

        if (!this.flyoutEl) {
            this.flyoutEl = document.createElement('aside');
            this.flyoutEl.className = 'usim-nav-flyout';
            this.flyoutEl.setAttribute('role', 'region');
            this.flyoutEl.dataset.navTreeId = String(this.id);
            document.body.appendChild(this.flyoutEl);
            this._bindFlyoutGlobalListeners();
        }

        this._renderFlyoutContent(item, pathKey);
        this._positionFlyout();
        this._syncActivityBarGroupStates();

        requestAnimationFrame(() => {
            if (this.flyoutEl) {
                this.flyoutEl.classList.add('is-open');
            }
        });
    }

    _renderFlyoutContent(item, pathKey) {
        if (!this.flyoutEl) {
            return;
        }

        this.flyoutEl.innerHTML = '';
        this.flyoutEl.setAttribute('aria-label', item.label || 'Navigation');

        // Header
        const header = document.createElement('div');
        header.className = 'usim-nav-flyout-header';

        const titleWrap = document.createElement('div');
        titleWrap.className = 'usim-nav-flyout-title-wrap';

        if (item.icon) {
            const headerIcon = document.createElement('span');
            headerIcon.className = 'usim-nav-flyout-icon';
            this._renderIconInto(headerIcon, item.icon);
            titleWrap.appendChild(headerIcon);
        }

        const title = document.createElement('span');
        title.className = 'usim-nav-flyout-title';
        title.textContent = item.label || '';
        titleWrap.appendChild(title);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'usim-nav-flyout-close';
        closeBtn.setAttribute('aria-label', 'Close menu');
        closeBtn.title = 'Close';
        this._renderIconInto(closeBtn, 'close');
        if (!closeBtn.firstChild) {
            closeBtn.textContent = '×';
        }
        closeBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            this._closeFlyout({ restoreFocus: true });
        });

        header.appendChild(titleWrap);
        header.appendChild(closeBtn);
        this.flyoutEl.appendChild(header);

        // Body
        const body = document.createElement('div');
        body.className = 'usim-nav-flyout-body';

        const list = document.createElement('ul');
        list.className = 'usim-nav-tree-list';

        const children = Array.isArray(item.submenu) ? item.submenu : [];
        children.forEach((child, childIndex) => {
            list.appendChild(this._renderNode(child, `${pathKey}.${childIndex}`, 0, true));
        });

        body.appendChild(list);
        this.flyoutEl.appendChild(body);
    }

    _positionFlyout() {
        if (!this.flyoutEl || !this.element) {
            return;
        }

        const anchor = this.element.closest('[data-layout-slot="sidebar"], .usim-activity-bar, .usim-sidebar-shell')
            || this.element;
        const rect = anchor.getBoundingClientRect();

        this.flyoutEl.style.left = `${Math.round(rect.right)}px`;
        this.flyoutEl.style.top = `${Math.round(rect.top)}px`;
        this.flyoutEl.style.height = `${Math.round(rect.height)}px`;
    }

    _closeFlyout({ restoreFocus = false } = {}) {
        const triggerToFocus = restoreFocus ? this.flyoutTriggerEl : null;

        this.openFlyoutKey = null;
        this.flyoutTriggerEl = null;

        if (this.flyoutEl) {
            this.flyoutEl.remove();
            this.flyoutEl = null;
        }

        this._unbindFlyoutGlobalListeners();
        this._syncActivityBarGroupStates();

        if (triggerToFocus && document.contains(triggerToFocus)) {
            triggerToFocus.focus();
        }
    }

    _syncActivityBarGroupStates() {
        const root = this.element || document.querySelector(`[data-component-id="${this.id}"]`);
        if (!root) {
            return;
        }

        root.querySelectorAll(':scope > .usim-nav-tree-list > .usim-nav-tree-node > .usim-nav-tree-item.is-group-trigger').forEach((trigger) => {
            const groupId = trigger.dataset.groupId || '';
            const isOpen = this.openFlyoutKey !== null && groupId === this.openFlyoutKey;
            trigger.classList.toggle('is-group-active', isOpen);
            trigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

            const match = this._findTopLevelGroup(groupId);
            const hasActiveChild = match && Array.isArray(match.item.submenu) && this._hasActiveDescendant(match.item.submenu);
            trigger.classList.toggle('has-active-child', !isOpen && Boolean(hasActiveChild));
        });
    }

    _bindFlyoutGlobalListeners() {
        if (!this._boundOutsidePointerDown) {
            this._boundOutsidePointerDown = (e) => {
                if (!this.flyoutEl) {
                    return;
                }
                const target = e.target;
                if (!(target instanceof Node)) {
                    return;
                }
                if (this.flyoutEl.contains(target)) {
                    return;
                }
                if (this.element && this.element.contains(target)) {
                    return;
                }
                this._closeFlyout({ restoreFocus: false });
            };
            document.addEventListener('pointerdown', this._boundOutsidePointerDown, true);
        }

        if (!this._boundKeyDown) {
            this._boundKeyDown = (e) => {
                if (e.key === 'Escape' && this.flyoutEl) {
                    e.preventDefault();
                    this._closeFlyout({ restoreFocus: true });
                }
            };
            document.addEventListener('keydown', this._boundKeyDown);
        }

        if (!this._boundWindowResize) {
            this._boundWindowResize = () => {
                if (this.flyoutEl) {
                    this._positionFlyout();
                }
            };
            window.addEventListener('resize', this._boundWindowResize);
        }
    }

    _unbindFlyoutGlobalListeners() {
        if (this._boundOutsidePointerDown) {
            document.removeEventListener('pointerdown', this._boundOutsidePointerDown, true);
            this._boundOutsidePointerDown = null;
        }
        if (this._boundKeyDown) {
            document.removeEventListener('keydown', this._boundKeyDown);
            this._boundKeyDown = null;
        }
        if (this._boundWindowResize) {
            window.removeEventListener('resize', this._boundWindowResize);
            this._boundWindowResize = null;
        }
    }

    _collapseSiblingGroups(parentList, exceptKey) {
        if (!parentList) {
            return;
        }
        Array.from(parentList.children).forEach((sibling) => {
            if (!(sibling instanceof HTMLElement)) {
                return;
            }
            sibling.classList.remove('is-expanded');
            const trigger = sibling.querySelector(':scope > .usim-nav-tree-item.is-group-trigger');
            const sub = sibling.querySelector(':scope > .usim-nav-tree-sublist');
            if (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            }
            if (sub) {
                sub.hidden = true;
            }
        });
        // Keep only ancestors or the newly opened key
        for (const key of Array.from(this.expandedGroups)) {
            if (key !== exceptKey && !exceptKey.startsWith(`${key}.`)) {
                this.expandedGroups.delete(key);
            }
        }
    }

    _setOptimisticActive(clickedEl, item) {
        const root = clickedEl.closest('.usim-nav-tree, .usim-nav-flyout');
        if (root) {
            root.querySelectorAll('.usim-nav-tree-item.is-active').forEach((node) => {
                node.classList.remove('is-active');
                node.removeAttribute('aria-current');
            });
        }

        if (this.element && this.element !== root) {
            this.element.querySelectorAll('.usim-nav-tree-item.is-active').forEach((node) => {
                node.classList.remove('is-active');
                node.removeAttribute('aria-current');
            });
        }

        clickedEl.classList.add('is-active');
        clickedEl.setAttribute('aria-current', 'page');

        if (item.params?.screen) {
            this.config.active_screen = item.params.screen;
        }

        this._syncActivityBarGroupStates();
    }

    _isGroupActive(item, pathKey) {
        const activeGroup = this.config.active_group;
        if (typeof activeGroup !== 'string' || activeGroup.trim() === '') {
            return false;
        }
        return activeGroup === item.label
            || activeGroup === pathKey
            || (typeof item.key === 'string' && activeGroup === item.key);
    }

    _isItemActive(item) {
        if (this.config.active_screen && item.params?.screen) {
            if (item.params.screen === this.config.active_screen) {
                return true;
            }
        }

        const currentPath = this.config.active_route || window.location.pathname;
        if (item.url && currentPath) {
            const normalizedUrl = item.url.replace(/\/+$/, '') || '/';
            const normalizedCurrent = String(currentPath).replace(/\/+$/, '') || '/';
            if (normalizedUrl === normalizedCurrent) {
                return true;
            }
        }

        return false;
    }

    _hasActiveDescendant(items) {
        return items.some((child) => {
            if (this._isItemActive(child)) {
                return true;
            }
            if (Array.isArray(child.submenu) && child.submenu.length > 0) {
                return this._hasActiveDescendant(child.submenu);
            }
            return false;
        });
    }

    _renderIconInto(container, rawIcon) {
        const iconStr = String(rawIcon || '').trim();
        if (!iconStr) {
            return;
        }

        const helpers = window.USIM_COMPONENT_HELPERS;
        if (helpers && typeof helpers.createIconElement === 'function') {
            const el = helpers.createIconElement(iconStr, {
                baseClass: 'usim-nav-tree-icon-el',
                size: 18,
            });
            if (el) {
                container.appendChild(el);
                return;
            }
        }

        // Fallback when shared icon helpers are unavailable
        if (iconStr.startsWith('/') || iconStr.startsWith('http://') || iconStr.startsWith('https://') || iconStr.startsWith('data:')) {
            const img = document.createElement('img');
            img.src = iconStr;
            img.alt = '';
            img.className = 'usim-nav-tree-icon-img';
            container.appendChild(img);
            return;
        }

        container.textContent = iconStr;
    }
}

window.UsimNavTreeComponent = UsimNavTreeComponent;

if (window.USIM_COMPONENTS?.register) {
    window.USIM_COMPONENTS.unregister('navtree');
    window.USIM_COMPONENTS.unregister('nav_tree');
    window.USIM_COMPONENTS.register('navtree', (id, config) => new UsimNavTreeComponent(id, config), {
        source: 'modular',
    });
    window.USIM_COMPONENTS.register('nav_tree', (id, config) => new UsimNavTreeComponent(id, config), {
        source: 'modular',
    });
}
