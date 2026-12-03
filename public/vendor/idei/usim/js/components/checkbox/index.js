/**
 * Checkbox component (modular override)
 */
class UsimCheckboxComponent extends UIComponent {
    _hasOptions() {
        return Array.isArray(this.config.options) && this.config.options.length > 0;
    }

    _getSelectedValues() {
        if (Array.isArray(this.config.selected_values)) {
            return this.config.selected_values.map(String);
        }
        if (Array.isArray(this.config.value)) {
            return this.config.value.map(String);
        }
        return this.config.value ? [String(this.config.value)] : [];
    }

    _buildGroupContent(container) {
        const layout = this.config.layout || 'vertical';
        container.className = `ui-checkbox-group-wrapper ui-checkbox-group-${layout}`;
        container.innerHTML = '';

        this._syncGroupLabel(container);
        container.appendChild(this._buildItemsWrapper(layout));
        this._syncErrorMessage(container);
    }

    _syncGroupLabel(container) {
        let groupLabel = container.querySelector(':scope > .ui-checkbox-group-title');
        if (this.config.label) {
            if (!groupLabel) {
                groupLabel = document.createElement('label');
                groupLabel.className = 'ui-checkbox-group-title';
                groupLabel.style.display = 'block';
                groupLabel.style.marginBottom = '8px';
                groupLabel.style.fontWeight = '500';
                container.insertBefore(groupLabel, container.firstChild);
            }
            groupLabel.textContent = this.config.label;
            groupLabel.classList.toggle('required', Boolean(this.config.required));
        } else if (groupLabel) {
            groupLabel.remove();
        }
    }

    _buildItemsWrapper(layout) {
        const itemsWrapper = document.createElement('div');
        itemsWrapper.className = `ui-checkbox-items ui-checkbox-items-${layout}`;
        if (layout === 'vertical') {
            itemsWrapper.style.display = 'flex';
            itemsWrapper.style.flexDirection = 'column';
            itemsWrapper.style.gap = '8px';
        } else if (layout === 'horizontal') {
            itemsWrapper.style.display = 'flex';
            itemsWrapper.style.flexDirection = 'row';
            itemsWrapper.style.flexWrap = 'wrap';
            itemsWrapper.style.gap = '15px';
        }

        const selectedValues = this._getSelectedValues();

        this.config.options.forEach((option, index) => {
            const itemDiv = document.createElement('div');
            itemDiv.className = 'ui-checkbox-item';
            itemDiv.style.display = 'flex';
            itemDiv.style.alignItems = 'center';
            itemDiv.style.gap = '8px';

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'ui-checkbox';
            checkbox.name = `${this.config.name}[]`;
            checkbox.id = `${this.config.name}_${option.value || index}`;
            checkbox.value = option.value;
            checkbox.checked = selectedValues.includes(String(option.value));
            checkbox.disabled = Boolean(this.config.disabled || option.disabled);

            if (this.config.on_change) {
                checkbox.addEventListener('change', async (e) => {
                    await this.handleChange(this.config.on_change, e.target.checked, option.value);
                });
            }

            itemDiv.appendChild(checkbox);

            const itemLabel = document.createElement('label');
            itemLabel.className = 'ui-checkbox-label';
            itemLabel.textContent = option.label || option.value;
            itemLabel.setAttribute('for', checkbox.id);
            itemDiv.appendChild(itemLabel);

            itemsWrapper.appendChild(itemDiv);
        });

        return itemsWrapper;
    }

    _buildSingleContent(group) {
        group.className = 'ui-checkbox-group';
        group.innerHTML = '';

        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.className = 'ui-checkbox';
        checkbox.checked = Boolean(this.config.checked);
        checkbox.required = Boolean(this.config.required);
        checkbox.disabled = Boolean(this.config.disabled);

        if (this.config.name) {
            checkbox.name = this.config.name;
            checkbox.id = this.config.name;
        }

        if (this.config.value) {
            checkbox.value = this.config.value;
        }

        if (this.config.on_change) {
            checkbox.addEventListener('change', async (e) => {
                const newCheckedState = e.target.checked;
                e.target.checked = Boolean(this.config.checked);
                await this.handleChange(this.config.on_change, newCheckedState);
            });
        }

        group.appendChild(checkbox);
        this._syncSingleLabel(group);
        this._syncErrorMessage(group);
    }

    _syncSingleLabel(group) {
        let label = group.querySelector(':scope > .ui-checkbox-label');
        if (this.config.label) {
            if (!label) {
                label = document.createElement('label');
                label.className = 'ui-checkbox-label';
                if (this.config.name) {
                    label.setAttribute('for', this.config.name);
                }
                const errorEl = group.querySelector(':scope > .ui-checkbox-error');
                if (errorEl) {
                    group.insertBefore(label, errorEl);
                } else {
                    group.appendChild(label);
                }
            }
            label.textContent = this.config.label;
            label.classList.toggle('required', Boolean(this.config.required));
        } else if (label) {
            label.remove();
        }
    }

    _syncErrorMessage(container) {
        let errorEl = container.querySelector(':scope > .ui-checkbox-error');
        if (this.config.error_message) {
            if (!errorEl) {
                errorEl = document.createElement('div');
                errorEl.className = 'ui-checkbox-error';
                errorEl.style.color = 'var(--usim-danger, #ef4444)';
                errorEl.style.fontSize = '0.85em';
                errorEl.style.marginTop = '6px';
                container.appendChild(errorEl);
            }
            errorEl.textContent = this.config.error_message;
        } else if (errorEl) {
            errorEl.remove();
        }
    }

    render() {
        const root = document.createElement('div');
        if (this._hasOptions()) {
            this._buildGroupContent(root);
        } else {
            this._buildSingleContent(root);
        }

        this.element = this.applyCommonAttributes(root);
        return this.element;
    }

    update(changes) {
        if (!changes || typeof changes !== 'object') {
            return;
        }

        const wasGroup = this._hasOptions();
        const mergeKeys = [
            'label',
            'options',
            'selected_values',
            'value',
            'checked',
            'disabled',
            'required',
            'layout',
            'error_message',
        ];
        for (const key of mergeKeys) {
            if (changes[key] !== undefined) {
                this.config[key] = changes[key];
            }
        }

        if (!this.element) {
            return;
        }

        const isGroup = this._hasOptions();
        if (wasGroup !== isGroup) {
            if (isGroup) {
                this._buildGroupContent(this.element);
            } else {
                this._buildSingleContent(this.element);
            }
            this.applyCommonAttributes(this.element);
            return;
        }

        if (isGroup) {
            if (changes.label !== undefined || changes.required !== undefined) {
                this._syncGroupLabel(this.element);
            }

            if (changes.options !== undefined || changes.layout !== undefined) {
                const layout = this.config.layout || 'vertical';
                this.element.className = `ui-checkbox-group-wrapper ui-checkbox-group-${layout}`;
                this.applyCommonAttributes(this.element);
                const oldItems = this.element.querySelector(':scope > .ui-checkbox-items');
                const freshItems = this._buildItemsWrapper(layout);
                if (oldItems) {
                    oldItems.replaceWith(freshItems);
                } else {
                    const errorEl = this.element.querySelector(':scope > .ui-checkbox-error');
                    if (errorEl) {
                        this.element.insertBefore(freshItems, errorEl);
                    } else {
                        this.element.appendChild(freshItems);
                    }
                }
            } else if (changes.selected_values !== undefined || changes.value !== undefined || changes.disabled !== undefined) {
                const selectedValues = this._getSelectedValues();
                const optionMap = new Map(
                    this.config.options.map((opt) => [String(opt.value), opt])
                );
                const checkboxes = this.element.querySelectorAll('.ui-checkbox-items input[type="checkbox"]');
                checkboxes.forEach((checkbox) => {
                    const opt = optionMap.get(String(checkbox.value));
                    checkbox.checked = selectedValues.includes(String(checkbox.value));
                    checkbox.disabled = Boolean(this.config.disabled || opt?.disabled);
                });
            }

            if (changes.error_message !== undefined) {
                this._syncErrorMessage(this.element);
            }
            return;
        }

        const checkbox = this.element.querySelector(':scope > input[type="checkbox"]');
        if (checkbox) {
            if (changes.checked !== undefined) {
                checkbox.checked = Boolean(this.config.checked);
            }
            if (changes.disabled !== undefined) {
                checkbox.disabled = Boolean(this.config.disabled);
            }
            if (changes.required !== undefined) {
                checkbox.required = Boolean(this.config.required);
            }
        }
        if (changes.label !== undefined || changes.required !== undefined) {
            this._syncSingleLabel(this.element);
        }
        if (changes.error_message !== undefined) {
            this._syncErrorMessage(this.element);
        }
    }

    async handleChange(action, checked, value = null) {
        try {
            const componentId = this.getComponentId();
            const helpers = window.USIM_COMPONENT_HELPERS;
            if (!helpers?.sendUiEvent) {
                return;
            }

            const { ok, result } = await helpers.sendUiEvent({
                componentId,
                event: 'change',
                action,
                parameters: {
                    checked,
                    value,
                    name: this.config.name,
                },
            });

            if (ok) {
                helpers.applyUiUpdate?.(result);
            } else {
                const checkbox = document.querySelector(`[data-component-id="${componentId}"] input[type="checkbox"]`);
                if (checkbox) {
                    checkbox.checked = Boolean(this.config.checked);
                }
            }
        } catch (error) {
            console.error('Checkbox action error:', error);
            const checkbox = document.querySelector(`[data-component-id="${this.getComponentId()}"] input[type="checkbox"]`);
            if (checkbox) {
                checkbox.checked = Boolean(this.config.checked);
            }
        }
    }
}

window.UsimCheckboxComponent = UsimCheckboxComponent;

if (window.USIM_COMPONENTS?.register) {
    window.USIM_COMPONENTS.unregister('checkbox');
    window.USIM_COMPONENTS.register('checkbox', (id, config) => new UsimCheckboxComponent(id, config), {
        source: 'modular',
    });
}
