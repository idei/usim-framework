/**
 * Input component (modular override)
 */
class UsimInputComponent extends UIComponent {
    constructor(id, config) {
        super(id, config);
        this._verifyCountdownTimer = null;
        this._verifyBusy = false;
        this._lastSentEmail = '';
    }

    isPasswordRevealable() {
        return (this.config.input_type || 'text') === 'password' && this.config.revealable !== false;
    }

    hasPasswordPolicyRules() {
        return Boolean(this.config.password_rules && typeof this.config.password_rules === 'object');
    }

    getPasswordEyeSvg(revealed) {
        if (revealed) {
            return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
        }
        return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
    }

    attachPasswordToggle(inputWrapper, input) {
        input.classList.add('ui-input-has-toggle');
        inputWrapper.classList.add('ui-input-wrapper-has-toggle');

        const toggleBtn = document.createElement('button');
        toggleBtn.type = 'button';
        toggleBtn.className = 'ui-input-password-toggle';
        toggleBtn.setAttribute('aria-label', 'Show password');
        toggleBtn.setAttribute('aria-pressed', 'false');
        toggleBtn.dataset.usimInternal = 'true';
        toggleBtn.innerHTML = this.getPasswordEyeSvg(false);

        toggleBtn.addEventListener('click', () => {
            const revealed = input.type === 'password';
            input.type = revealed ? 'text' : 'password';
            toggleBtn.setAttribute('aria-pressed', revealed ? 'true' : 'false');
            toggleBtn.setAttribute('aria-label', revealed ? 'Hide password' : 'Show password');
            toggleBtn.innerHTML = this.getPasswordEyeSvg(revealed);
            input.focus();
        });

        inputWrapper.appendChild(toggleBtn);
    }

    evaluatePasswordRules(rawValue) {
        const rules = this.config.password_rules;
        if (!rules || typeof rules !== 'object') {
            return [];
        }

        const value = String(rawValue || '');
        const labels = rules.labels || {};
        const items = [];
        const minLen = Number(rules.min_length || 8);
        const maxLen = Number(rules.max_length || 128);

        items.push({
            key: 'min_length',
            label: labels.min_length || `At least ${minLen} characters`,
            passed: value.length >= minLen,
        });

        if (value.length > maxLen) {
            items.push({
                key: 'max_length',
                label: labels.max_length || `Max ${maxLen} characters`,
                passed: false,
            });
        }

        if (rules.require_uppercase) {
            items.push({
                key: 'uppercase',
                label: labels.uppercase || 'At least one uppercase letter',
                passed: /\p{Lu}/u.test(value),
            });
        }

        if (rules.require_lowercase) {
            items.push({
                key: 'lowercase',
                label: labels.lowercase || 'At least one lowercase letter',
                passed: /\p{Ll}/u.test(value),
            });
        }

        if (rules.require_numbers) {
            items.push({
                key: 'numbers',
                label: labels.numbers || 'At least one number',
                passed: /\d/.test(value),
            });
        }

        if (rules.require_symbols) {
            items.push({
                key: 'symbols',
                label: labels.symbols || 'At least one symbol',
                passed: /[^\p{L}\p{N}\s]/u.test(value),
            });
        }

        if (rules.allow_spaces === false) {
            items.push({
                key: 'no_spaces',
                label: labels.no_spaces || 'No spaces',
                passed: !/\s/.test(value),
            });
        }

        if (typeof rules.pattern === 'string' && rules.pattern.trim() !== '') {
            let patternPassed = true;
            try {
                patternPassed = new RegExp(rules.pattern, 'u').test(value);
            } catch {
                patternPassed = true;
            }
            items.push({
                key: 'pattern',
                label: labels.pattern || 'Required format',
                passed: patternPassed,
            });
        }

        return items;
    }

    renderPasswordChecklist(checklistEl, rawValue) {
        if (!checklistEl || !this.hasPasswordPolicyRules()) {
            return;
        }

        const value = String(rawValue || '');
        const hasInput = value.length > 0;
        const items = this.evaluatePasswordRules(value);
        const allValid = items.length > 0 && items.every((item) => item.passed);

        checklistEl.innerHTML = '';
        for (const item of items) {
            const chip = document.createElement('span');
            chip.className = 'ui-input-password-rule';
            if (item.passed) {
                chip.classList.add('is-valid');
            } else if (hasInput) {
                chip.classList.add('is-invalid');
            } else {
                chip.classList.add('is-pending');
            }
            const marker = item.passed ? '✓' : (hasInput ? '✕' : '○');
            chip.textContent = `${marker} ${item.label}`;
            checklistEl.appendChild(chip);
        }

        if (this.element) {
            this.element.dataset.usimPasswordValid = allValid ? 'true' : 'false';
        }
    }

    isEmailVerificationEnabled() {
        return (this.config.input_type || 'text') === 'email' && Boolean(this.config.verify);
    }

    isUsernameVerificationEnabled() {
        if (!Boolean(this.config.verify)) {
            return false;
        }
        const mode = this.config.verification_mode || null;
        if (mode === 'username') {
            return true;
        }
        return mode === null && (this.config.input_type || 'text') !== 'email';
    }

    isVerificationEnabled() {
        return this.isEmailVerificationEnabled() || this.isUsernameVerificationEnabled();
    }

    getVerificationLabels() {
        const labels = this.config.verification_labels || {};
        const length = Number(this.config.verification_code_length || 6);
        const minLen = Number(this.config.minlength || 5);
        return {
            verify_button: labels.verify_button || 'Verificar',
            resend_button: labels.resend_button || 'Reenviar',
            resend_countdown: labels.resend_countdown || 'Reenviar (:seconds s)',
            sending: labels.sending || (this.isUsernameVerificationEnabled() ? 'Verificando...' : 'Enviando...'),
            confirm_button: labels.confirm_button || 'Confirmar',
            confirming: labels.confirming || 'Validando...',
            change_button: labels.change_button || 'Cambiar',
            verified_badge: labels.verified_badge || (this.isUsernameVerificationEnabled() ? 'Disponible' : 'Verificado'),
            code_placeholder: labels.code_placeholder || `Código de ${length} dígitos`,
            pending_hint: labels.pending_hint || (this.isUsernameVerificationEnabled()
                ? `Solo minúsculas, números y guión bajo (_), sin espacios ni guión bajo inicial (mínimo ${minLen} caracteres).`
                : 'Verificá tu email para poder enviar el formulario.'),
            no_spaces_error: labels.no_spaces_error || 'El nombre de usuario no puede contener espacios.',
            no_leading_underscore_error: labels.no_leading_underscore_error || 'El nombre de usuario no puede comenzar con guión bajo (_).',
            min_length_error: labels.min_length_error || `El nombre de usuario debe tener al menos ${minLen} caracteres.`,
            invalid_format_error: labels.invalid_format_error || 'Solo se permiten letras minúsculas, números y guión bajo (_), sin espacios ni caracteres especiales.',
        };
    }

    render() {
        const group = document.createElement('div');
        group.className = 'ui-input-group';

        if (this.config.label || this.config.help_text) {
            const labelRow = document.createElement('div');
            labelRow.className = 'ui-input-label-row';

            if (this.config.label) {
                const label = document.createElement('label');
                label.textContent = this.config.label;
                if (this.config.required) {
                    label.className = 'required';
                }
                if (this.config.name) {
                    label.setAttribute('for', this.config.name);
                }
                labelRow.appendChild(label);
            }

            if (this.config.help_text) {
                const helpIcon = document.createElement('span');
                helpIcon.className = 'ui-input-help-icon';
                helpIcon.textContent = '?';
                helpIcon.setAttribute('role', 'img');
                helpIcon.setAttribute('aria-label', 'Ayuda');
                helpIcon.setAttribute('data-tooltip', this.config.help_text);
                labelRow.appendChild(helpIcon);
            }

            group.appendChild(labelRow);
        }

        const inputWrapper = document.createElement('div');
        inputWrapper.className = 'ui-input-wrapper';

        const input = document.createElement('input');
        input.className = 'ui-input';

        if (this.config.error) {
            input.classList.add('ui-input-error');
        }

        input.type = this.config.input_type || 'text';
        input.placeholder = this.config.placeholder || '';
        input.value = this.config.value || '';
        input.required = this.config.required || false;
        input.disabled = this.config.disabled || false;
        input.readOnly = Boolean(this.config.readonly) || this.config.verification_state === 'verified';

        if (this.config.autocomplete) {
            input.setAttribute('autocomplete', this.config.autocomplete);
        }

        if (this.config.name) {
            input.name = this.config.name;
            input.id = this.config.name;
        }

        if (this.config.maxlength) input.maxLength = this.config.maxlength;
        if (this.config.minlength) input.minLength = this.config.minlength;
        if (this.config.pattern) input.pattern = this.config.pattern;

        this.attachInputEvents(input);
        inputWrapper.appendChild(input);

        if (this.isPasswordRevealable()) {
            this.attachPasswordToggle(inputWrapper, input);
        }

        if (this.config.error) {
            const errorIcon = document.createElement('span');
            errorIcon.className = 'ui-input-error-icon';
            errorIcon.innerHTML = '⚠️';
            errorIcon.setAttribute('data-tooltip', this.config.error);
            inputWrapper.appendChild(errorIcon);
        }

        if (this.isVerificationEnabled()) {
            const verifyRow = document.createElement('div');
            verifyRow.className = 'ui-input-verify-row';
            verifyRow.appendChild(inputWrapper);

            const controlsSlot = document.createElement('div');
            controlsSlot.className = 'ui-input-verify-controls';
            verifyRow.appendChild(controlsSlot);

            group.appendChild(verifyRow);

            const verifyPanel = document.createElement('div');
            verifyPanel.className = 'ui-input-verify-panel';
            group.appendChild(verifyPanel);

            this.attachVerificationInputListeners(input);
        } else {
            group.appendChild(inputWrapper);
        }

        let passwordChecklist = null;
        if (this.hasPasswordPolicyRules()) {
            passwordChecklist = document.createElement('div');
            passwordChecklist.className = 'ui-input-password-checklist';
            group.appendChild(passwordChecklist);

            input.addEventListener('input', () => {
                this.renderPasswordChecklist(passwordChecklist, input.value);
            });
        }

        this.element = group;
        const rendered = this.applyCommonAttributes(group);

        if (this.isVerificationEnabled()) {
            this.renderVerificationUI();
        }

        if (passwordChecklist) {
            this.renderPasswordChecklist(passwordChecklist, input.value);
        }

        return rendered;
    }

    update(newConfig) {
        this.config = { ...this.config, ...newConfig };
        if (!this.element) return;

        const input = this.element.querySelector('input:not([data-usim-internal="true"])');
        const inputWrapper = this.element.querySelector('.ui-input-wrapper');

        if (input && newConfig.value !== undefined) {
            input.value = this.config.value ?? '';
        }

        if (this.hasPasswordPolicyRules() && input && (newConfig.password_rules !== undefined || newConfig.value !== undefined)) {
            let checklistEl = this.element.querySelector('.ui-input-password-checklist');
            if (!checklistEl) {
                checklistEl = document.createElement('div');
                checklistEl.className = 'ui-input-password-checklist';
                this.element.appendChild(checklistEl);
                input.addEventListener('input', () => {
                    this.renderPasswordChecklist(checklistEl, input.value);
                });
            }
            this.renderPasswordChecklist(checklistEl, input.value);
        }

        if (input && newConfig.disabled !== undefined) {
            input.disabled = !!this.config.disabled;
        }

        if (input && (newConfig.readonly !== undefined || newConfig.verification_state !== undefined)) {
            input.readOnly = Boolean(this.config.readonly) || this.config.verification_state === 'verified';
        }

        if (newConfig.error !== undefined && inputWrapper && input) {
            const existingIcon = inputWrapper.querySelector('.ui-input-error-icon');
            if (existingIcon) {
                existingIcon.remove();
            }

            if (this.config.error) {
                input.classList.add('ui-input-error');
                const errorIcon = document.createElement('span');
                errorIcon.className = 'ui-input-error-icon';
                errorIcon.innerHTML = '⚠️';
                errorIcon.setAttribute('data-tooltip', this.config.error);
                inputWrapper.appendChild(errorIcon);
            } else {
                input.classList.remove('ui-input-error');
            }
        }

        if (newConfig.help_text !== undefined) {
            let labelRow = this.element.querySelector('.ui-input-label-row');
            let helpIcon = this.element.querySelector('.ui-input-help-icon');

            if (this.config.help_text) {
                if (!helpIcon) {
                    if (!labelRow) {
                        labelRow = document.createElement('div');
                        labelRow.className = 'ui-input-label-row';
                        const label = this.element.querySelector('label');
                        if (label) {
                            label.parentNode.insertBefore(labelRow, label);
                            labelRow.appendChild(label);
                        } else {
                            this.element.insertBefore(labelRow, this.element.firstChild);
                        }
                    }
                    helpIcon = document.createElement('span');
                    helpIcon.className = 'ui-input-help-icon';
                    helpIcon.textContent = '?';
                    helpIcon.setAttribute('role', 'img');
                    helpIcon.setAttribute('aria-label', 'Ayuda');
                    labelRow.appendChild(helpIcon);
                }
                helpIcon.setAttribute('data-tooltip', this.config.help_text);
            } else if (helpIcon) {
                helpIcon.remove();
            }
        }

        if (this.isVerificationEnabled() && (
            newConfig.verification_state !== undefined
            || newConfig.verified_email !== undefined
            || newConfig.verified_username !== undefined
            || newConfig.verification_mode !== undefined
            || newConfig.resend_available_at !== undefined
            || newConfig.verification_error !== undefined
            || newConfig.verification_labels !== undefined
            || newConfig.verify !== undefined
            || newConfig.value !== undefined
        )) {
            this.renderVerificationUI();
        }
    }

    attachVerificationInputListeners(input) {
        input.addEventListener('input', () => {
            if (!this.isVerificationEnabled()) {
                return;
            }

            if (this.isUsernameVerificationEnabled()) {
                // Always enforce lowercase as the user types while preserving cursor position
                const lower = (input.value || '').toLowerCase();
                if (input.value !== lower) {
                    const start = input.selectionStart;
                    const end = input.selectionEnd;
                    input.value = lower;
                    if (start !== null && end !== null) {
                        input.setSelectionRange(start, end);
                    }
                }
                const liveError = this.getUsernameFormatError(input.value);
                this.config.verification_error = input.value.length > 0 ? liveError : null;
                this.renderVerificationFeedbackOnly();
                this.syncVerifyButtonDisabled();
                return;
            }

            const state = this.config.verification_state || 'idle';
            const currentEmail = (input.value || '').trim().toLowerCase();

            // If user edits email after sending a code, reset back to idle so they can request a fresh code
            if (state === 'code_sent' && this._lastSentEmail && currentEmail !== this._lastSentEmail) {
                this.config.verification_state = 'idle';
                this.config.resend_available_at = null;
                this.config.verification_error = null;
                this.renderVerificationUI();
                return;
            }

            this.syncVerifyButtonDisabled();
        });
    }

    clearCountdownTimer() {
        if (this._verifyCountdownTimer) {
            clearInterval(this._verifyCountdownTimer);
            this._verifyCountdownTimer = null;
        }
    }

    destroy() {
        this.clearCountdownTimer();
        super.destroy();
    }

    getRemainingCooldownSeconds() {
        const until = Number(this.config.resend_available_at || 0);
        if (!until) {
            return 0;
        }
        const nowSec = Math.floor(Date.now() / 1000);
        return Math.max(0, until - nowSec);
    }

    isEmailFormatValid(rawValue) {
        const value = (rawValue || '').trim();
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
    }

    getUsernameFormatError(rawValue) {
        const value = String(rawValue || '');
        const labels = this.getVerificationLabels();
        const minLen = Number(this.config.minlength || 5);
        const maxLen = Number(this.config.maxlength || 30);

        if (value === '') {
            return labels.min_length_error;
        }
        if (/\s/.test(value)) {
            return labels.no_spaces_error;
        }
        if (value.length < minLen || value.length > maxLen) {
            return labels.min_length_error;
        }
        if (typeof this.config.pattern === 'string' && this.config.pattern.trim() !== '') {
            try {
                const regex = new RegExp(this.config.pattern, 'u');
                if (!regex.test(value)) {
                    if (value.startsWith('_') && regex.test(`a${value.slice(1)}`)) {
                        return labels.no_leading_underscore_error;
                    }
                    return labels.invalid_format_error;
                }
            } catch {
                // If custom regex cannot be compiled in JS, delegate validation to backend.
            }
        }
        return null;
    }

    isUsernameFormatValid(rawValue) {
        return this.getUsernameFormatError(rawValue) === null;
    }

    renderVerificationFeedbackOnly() {
        if (!this.element) return;
        const verifyPanel = this.element.querySelector('.ui-input-verify-panel');
        if (!verifyPanel) return;
        verifyPanel.innerHTML = '';
        this.renderVerificationFeedback(verifyPanel, this.getVerificationLabels());
    }

    syncVerifyButtonDisabled() {
        if (!this.element) return;
        const verifyBtn = this.element.querySelector('.ui-input-verify-btn');
        const mainInput = this.element.querySelector('input:not([data-usim-internal="true"])');
        if (!verifyBtn || !mainInput) return;

        if (this.isUsernameVerificationEnabled()) {
            const validUsername = this.isUsernameFormatValid(mainInput.value);
            verifyBtn.disabled = this._verifyBusy || !validUsername || Boolean(this.config.disabled);
            return;
        }

        const remaining = this.getRemainingCooldownSeconds();
        const validEmail = this.isEmailFormatValid(mainInput.value);
        verifyBtn.disabled = this._verifyBusy || remaining > 0 || !validEmail || Boolean(this.config.disabled);
    }

    renderVerificationUI() {
        if (!this.element) return;
        this.clearCountdownTimer();

        const state = this.config.verification_state || 'idle';
        const labels = this.getVerificationLabels();
        const emailInput = this.element.querySelector('input:not([data-usim-internal="true"])');
        const controlsSlot = this.element.querySelector('.ui-input-verify-controls');
        const verifyPanel = this.element.querySelector('.ui-input-verify-panel');

        if (!controlsSlot || !verifyPanel || !emailInput) {
            return;
        }

        const isVerified = state === 'verified';
        this.element.dataset.usimVerify = 'true';
        this.element.dataset.usimVerified = isVerified ? 'true' : 'false';
        this.element.classList.toggle('ui-input-verified', isVerified);

        emailInput.readOnly = Boolean(this.config.readonly) || isVerified;
        if (state === 'code_sent') {
            this._lastSentEmail = (emailInput.value || '').trim().toLowerCase();
        } else if (state === 'idle') {
            this._lastSentEmail = '';
        }

        controlsSlot.innerHTML = '';
        verifyPanel.innerHTML = '';

        if (isVerified) {
            this.renderVerifiedControls(controlsSlot, labels);
        } else {
            this.renderUnverifiedControls(controlsSlot, state, labels);
            if (!this.isUsernameVerificationEnabled() && state === 'code_sent') {
                this.renderCodeInputRow(verifyPanel, labels);
            }
            this.renderVerificationFeedback(verifyPanel, labels);
        }

        this.dispatchVerificationChanged();
    }

    renderVerifiedControls(controlsSlot, labels) {
        const badge = document.createElement('span');
        badge.className = 'ui-input-verified-badge';
        badge.textContent = `✓ ${labels.verified_badge}`;
        controlsSlot.appendChild(badge);

        const changeBtn = document.createElement('button');
        changeBtn.type = 'button';
        changeBtn.className = 'ui-input-verify-change-btn';
        changeBtn.textContent = labels.change_button;
        changeBtn.addEventListener('click', () => this.handleVerificationReset());
        controlsSlot.appendChild(changeBtn);
    }

    renderUnverifiedControls(controlsSlot, state, labels) {
        const verifyBtn = document.createElement('button');
        verifyBtn.type = 'button';
        verifyBtn.className = 'ui-button secondary size-small ui-input-verify-btn';

        const updateButtonLabel = () => {
            const remaining = this.getRemainingCooldownSeconds();
            if (this._verifyBusy) {
                verifyBtn.textContent = labels.sending;
            } else if (remaining > 0) {
                verifyBtn.textContent = labels.resend_countdown.replace(':seconds', String(remaining));
            } else if (state === 'code_sent') {
                verifyBtn.textContent = labels.resend_button;
            } else {
                verifyBtn.textContent = labels.verify_button;
            }
            this.syncVerifyButtonDisabled();
        };

        verifyBtn.addEventListener('click', () => this.handleVerificationRequest());
        controlsSlot.appendChild(verifyBtn);
        updateButtonLabel();

        if (this.getRemainingCooldownSeconds() > 0) {
            this._verifyCountdownTimer = setInterval(() => {
                updateButtonLabel();
                if (this.getRemainingCooldownSeconds() <= 0) {
                    this.clearCountdownTimer();
                }
            }, 1000);
        }
    }

    renderCodeInputRow(verifyPanel, labels) {
        const codeLength = Number(this.config.verification_code_length || 6);
        const codeRow = document.createElement('div');
        codeRow.className = 'ui-input-verify-code-row';

        const codeInput = document.createElement('input');
        codeInput.type = 'text';
        codeInput.inputMode = 'numeric';
        codeInput.autocomplete = 'one-time-code';
        codeInput.maxLength = codeLength;
        codeInput.className = 'ui-input ui-input-verify-code';
        codeInput.placeholder = labels.code_placeholder;
        codeInput.dataset.usimInternal = 'true';

        const confirmBtn = document.createElement('button');
        confirmBtn.type = 'button';
        confirmBtn.className = 'ui-button primary size-small ui-input-verify-confirm-btn';
        confirmBtn.textContent = labels.confirm_button;
        confirmBtn.disabled = true;

        const submitCode = () => {
            const cleanCode = (codeInput.value || '').replace(/\s+/g, '').trim();
            if (cleanCode.length === 0 || this._verifyBusy) {
                return;
            }
            this.handleVerificationSubmit(cleanCode, confirmBtn);
        };

        codeInput.addEventListener('input', () => {
            const cleaned = (codeInput.value || '').replace(/\D+/g, '').slice(0, codeLength);
            if (codeInput.value !== cleaned) {
                codeInput.value = cleaned;
            }
            confirmBtn.disabled = cleaned.length === 0 || this._verifyBusy;
        });

        codeInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                submitCode();
            }
        });

        confirmBtn.addEventListener('click', submitCode);

        codeRow.appendChild(codeInput);
        codeRow.appendChild(confirmBtn);
        verifyPanel.appendChild(codeRow);

        setTimeout(() => {
            if (document.body.contains(codeInput)) {
                codeInput.focus();
            }
        }, 30);
    }

    renderVerificationFeedback(verifyPanel, labels) {
        if (this.config.verification_error) {
            const errEl = document.createElement('div');
            errEl.className = 'ui-input-verify-error';
            errEl.textContent = this.config.verification_error;
            verifyPanel.appendChild(errEl);
        } else if (labels.pending_hint) {
            const hintEl = document.createElement('div');
            hintEl.className = 'ui-input-verify-hint';
            hintEl.textContent = labels.pending_hint;
            verifyPanel.appendChild(hintEl);
        }
    }

    dispatchVerificationChanged() {
        document.dispatchEvent(new CustomEvent('usim:verification-changed', {
            detail: {
                componentId: this.getComponentId(),
                name: this.config.name || null,
                verified: this.config.verification_state === 'verified',
            },
        }));
    }

    async handleVerificationRequest() {
        if (this._verifyBusy || !this.element) return;
        const mainInput = this.element.querySelector('input:not([data-usim-internal="true"])');
        if (!mainInput) return;

        if (this.isUsernameVerificationEnabled()) {
            const rawUsername = String(mainInput.value || '').toLowerCase();
            mainInput.value = rawUsername;
            const formatError = this.getUsernameFormatError(rawUsername);
            if (formatError !== null) {
                this.config.verification_error = formatError;
                this.renderVerificationFeedbackOnly();
                mainInput.focus();
                return;
            }

            this._verifyBusy = true;
            this.syncVerifyButtonDisabled();

            try {
                await this.triggerVerificationAction('username_verification_requested', {
                    username: rawUsername,
                    value: rawUsername,
                    input_name: this.config.name || '',
                });
            } finally {
                this._verifyBusy = false;
                this.renderVerificationUI();
            }
            return;
        }

        const email = (mainInput.value || '').trim();
        if (!this.isEmailFormatValid(email)) {
            mainInput.focus();
            return;
        }

        this._verifyBusy = true;
        this.syncVerifyButtonDisabled();

        try {
            await this.triggerVerificationAction('email_verification_requested', {
                email,
                value: email,
                input_name: this.config.name || '',
            });
        } finally {
            this._verifyBusy = false;
            this.renderVerificationUI();
        }
    }

    async handleVerificationSubmit(code, confirmBtn) {
        if (this._verifyBusy || !this.element) return;
        const emailInput = this.element.querySelector('input:not([data-usim-internal="true"])');
        if (!emailInput) return;

        const labels = this.getVerificationLabels();
        const email = (emailInput.value || '').trim();

        this._verifyBusy = true;
        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.textContent = labels.confirming;
        }

        try {
            await this.triggerVerificationAction('email_verification_submitted', {
                email,
                value: email,
                code,
                input_name: this.config.name || '',
            });
        } finally {
            this._verifyBusy = false;
            if (confirmBtn && document.body.contains(confirmBtn)) {
                confirmBtn.disabled = false;
                confirmBtn.textContent = labels.confirm_button;
            }
        }
    }

    async handleVerificationReset() {
        if (this._verifyBusy || !this.element) return;

        const action = this.isUsernameVerificationEnabled()
            ? 'username_verification_reset'
            : 'email_verification_reset';

        this._verifyBusy = true;
        try {
            await this.triggerVerificationAction(action, {
                input_name: this.config.name || '',
            });
        } finally {
            this._verifyBusy = false;
            const mainInput = this.element?.querySelector('input:not([data-usim-internal="true"])');
            if (mainInput) {
                mainInput.focus();
            }
        }
    }

    async triggerVerificationAction(action, parameters) {
        try {
            const componentId = this.getComponentId();
            const helpers = window.USIM_COMPONENT_HELPERS;
            if (!helpers?.sendUiEvent) {
                return;
            }

            const { ok, result } = await helpers.sendUiEvent({
                componentId,
                event: 'click',
                action,
                parameters,
            });

            if (ok) {
                helpers.applyUiUpdate?.(result);
            }
        } catch (error) {
            console.error('Email verification action error:', error);
        }
    }

    attachInputEvents(input) {
        if (this.config.on_input) {
            const debounceTime = this.config.debounce || 0;
            let debounceTimer = null;

            input.addEventListener('input', (e) => {
                if (debounceTimer) {
                    clearTimeout(debounceTimer);
                }

                debounceTimer = setTimeout(() => {
                    this.triggerAction(
                        this.config.on_input.action,
                        this.buildActionParameters(this.config.on_input.parameters, e.target.value)
                    );
                }, debounceTime);
            });
        }

        if (this.config.on_change) {
            input.addEventListener('change', (e) => {
                this.triggerAction(
                    this.config.on_change.action,
                    this.buildActionParameters(this.config.on_change.parameters, e.target.value)
                );
            });
        }

        if (this.config.on_enter) {
            input.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    this.triggerAction(
                        this.config.on_enter.action,
                        this.buildActionParameters(this.config.on_enter.parameters, e.target.value)
                    );
                }
            });
        }
    }

    buildActionParameters(baseParameters = {}, currentValue = '') {
        const params = {
            ...(baseParameters || {}),
            value: currentValue,
        };

        if (this.config.name) {
            params[this.config.name] = currentValue;
            params.name = this.config.name;
        }

        return params;
    }

    async triggerAction(action, parameters) {
        try {
            const componentId = this.getComponentId();
            const helpers = window.USIM_COMPONENT_HELPERS;
            if (!helpers?.sendUiEvent) {
                return;
            }

            const { ok, result } = await helpers.sendUiEvent({
                componentId,
                event: 'input',
                action,
                parameters,
            });

            if (ok) {
                helpers.applyUiUpdate?.(result);
            }
        } catch (error) {
            console.error('Input action error:', error);
        }
    }
}

window.UsimInputComponent = UsimInputComponent;

if (window.USIM_COMPONENTS?.register) {
    window.USIM_COMPONENTS.unregister('input');
    window.USIM_COMPONENTS.register('input', (id, config) => new UsimInputComponent(id, config), {
        source: 'modular',
    });
}
