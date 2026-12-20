/**
 * Button component (modular override)
 */
class UsimButtonComponent extends UIComponent {
    constructor(id, config) {
        super(id, config);
        this._verificationListener = null;
    }

    render() {
        const button = document.createElement('button');
        const style = this.config.style || 'primary';
        const size = this.config.size || 'medium';
        button.className = `ui-button ${style} size-${size}`;
        if (this.config.no_background) button.classList.add('ui-button-no-background');
        if (this.config.no_hover) button.classList.add('ui-button-no-hover');
        this._applyContent(button);

        const isEnabled = this.config.enabled !== undefined ? this.config.enabled : true;
        button.disabled = !isEnabled;

        if (this.config.action) {
            button.addEventListener('click', () => {
                this.handleAction(this.config.action, this.config.parameters);
            });
        }

        if (this.config.tooltip) {
            button.title = this.config.tooltip;
        }

        if (this.config.aria_label) {
            button.setAttribute('aria-label', String(this.config.aria_label));
        }

        this.element = button;
        const rendered = this.applyCommonAttributes(button);

        if (this.config.requires_verification) {
            this.attachVerificationGate();
        }

        return rendered;
    }

    update(newConfig) {
        this.config = { ...this.config, ...newConfig };
        if (!this.element) return;

        if (newConfig.label !== undefined || newConfig.icon !== undefined) {
            this._applyContent(this.element);
        }

        if (newConfig.enabled !== undefined) {
            this.element.disabled = !this.config.enabled;
        }

        if (newConfig.requires_verification !== undefined || newConfig.enabled !== undefined) {
            if (this.config.requires_verification) {
                this.attachVerificationGate();
                this.syncVerificationGate();
            } else {
                this.element.disabled = !(this.config.enabled !== undefined ? this.config.enabled : true);
            }
        }
    }

    attachVerificationGate() {
        if (!this._verificationListener) {
            this._verificationListener = () => this.syncVerificationGate();
            document.addEventListener('usim:verification-changed', this._verificationListener);
        }

        requestAnimationFrame(() => this.syncVerificationGate());
    }

    findUnverifiedEmailInput() {
        const container = this.resolveContextContainer();
        if (!container) {
            return null;
        }

        const verifiableGroups = container.querySelectorAll('.ui-input-group[data-usim-verify="true"]');
        for (const group of verifiableGroups) {
            if (group.closest('[style*="display: none"], .ui-hidden')) {
                continue;
            }
            const computed = window.getComputedStyle(group);
            if (computed.display === 'none' || computed.visibility === 'hidden') {
                continue;
            }
            if (group.dataset.usimVerified !== 'true') {
                return group;
            }
        }

        return null;
    }

    syncVerificationGate() {
        if (!this.element || !this.config.requires_verification) {
            return;
        }

        if (!document.body.contains(this.element)) {
            if (this._verificationListener) {
                document.removeEventListener('usim:verification-changed', this._verificationListener);
                this._verificationListener = null;
            }
            return;
        }

        const baseEnabled = this.config.enabled !== undefined ? Boolean(this.config.enabled) : true;
        const unverifiedGroup = this.findUnverifiedEmailInput();
        const blocked = Boolean(unverifiedGroup);

        this.element.disabled = !baseEnabled || blocked;
        this.element.dataset.usimBlockedByVerification = blocked ? 'true' : 'false';
    }

    _applyContent(button) {
        const helpers = window.USIM_COMPONENT_HELPERS;
        if (helpers?.renderButtonContent) {
            helpers.renderButtonContent(button, this.config, { defaultLabel: 'Button' });
            return;
        }

        button.textContent = this.config.label || 'Button';
    }

    handleAction(action, parameters = {}) {
        if (this.config.requires_verification) {
            const unverifiedGroup = this.findUnverifiedEmailInput();
            if (unverifiedGroup) {
                const emailInput = unverifiedGroup.querySelector('input:not([data-usim-internal="true"])');
                emailInput?.focus();
                return;
            }
        }

        const contextValues = this.collectContextValues();
        const mergedParameters = { ...contextValues, ...parameters };
        this.sendEventToBackend('click', action, mergedParameters);
    }

    resolveContextContainer() {
        const buttonElement = document.querySelector(`[data-component-id="${this.getComponentId()}"]`);
        if (!buttonElement) {
            return null;
        }

        const modalElement = buttonElement.closest('#modal');
        if (modalElement) {
            return modalElement;
        }

        const allContainers = [];
        let currentElement = buttonElement.parentElement;

        while (currentElement && currentElement !== document.body) {
            if (currentElement.classList.contains('ui-container')) {
                allContainers.push(currentElement);
            }
            currentElement = currentElement.parentElement;
        }

        for (const potentialContainer of allContainers) {
            const hasInputs = potentialContainer.querySelectorAll('input, textarea, select').length > 0;
            if (hasInputs) {
                return potentialContainer;
            }
        }

        return allContainers[allContainers.length - 1] || document;
    }

    collectContextValues() {
        const values = {};
        const container = this.resolveContextContainer();
        if (!container) {
            return values;
        }

        const isInternalControl = (el) => Boolean(
            el.dataset?.usimInternal === 'true'
            || el.closest?.('.sun-editor, .sun-editor-common')
        );

        const inputs = container.querySelectorAll('input:not([type="checkbox"]):not([type="radio"]), textarea');
        inputs.forEach(input => {
            if (isInternalControl(input)) {
                return;
            }
            if (input.name) {
                values[input.name] = input.value;
            }
        });

        const selects = container.querySelectorAll('select');
        selects.forEach(select => {
            if (isInternalControl(select)) {
                return;
            }
            if (select.name) {
                values[select.name] = select.value;
            }
        });

        const checkboxes = container.querySelectorAll('input[type="checkbox"]');
        checkboxes.forEach(checkbox => {
            if (isInternalControl(checkbox)) {
                return;
            }
            if (checkbox.name) {
                if (checkbox.name.endsWith('[]')) {
                    const cleanName = checkbox.name.slice(0, -2);
                    if (!Array.isArray(values[cleanName])) {
                        values[cleanName] = [];
                    }
                    if (checkbox.checked) {
                        values[cleanName].push(checkbox.value);
                    }
                } else {
                    values[checkbox.name] = checkbox.checked;
                }
            }
        });

        const radios = container.querySelectorAll('input[type="radio"]:checked');
        radios.forEach(radio => {
            if (isInternalControl(radio)) {
                return;
            }
            if (radio.name) {
                values[radio.name] = radio.value;
            }
        });

        return values;
    }
}

window.UsimButtonComponent = UsimButtonComponent;

if (window.USIM_COMPONENTS?.register) {
    window.USIM_COMPONENTS.unregister('button');
    window.USIM_COMPONENTS.register('button', (id, config) => new UsimButtonComponent(id, config), {
        source: 'modular',
    });
}
