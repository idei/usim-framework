/**
 * Timer Component
 *
 * Non-visual component that triggers backend actions periodically (polling)
 * or once after a delay (one-shot).
 */
class TimerComponent extends UIComponent {
    constructor(id, config) {
        super(id, config);
        this.timerHandle = null;
        this.consecutiveFailures = 0;
        this.inFlight = false;
        this.destroyed = false;
        this.lastTriggeredAt = 0;
        this.pendingTriggerParams = null;
        this._onVisibilityChange = null;
        this._onWindowFocus = null;
        this._onOnline = null;
        this._topicUnsubscribers = [];
        this._pushJitterHandles = [];
    }

    render() {
        const element = document.createElement('span');
        element.className = 'usim-timer';
        element.style.display = 'none';
        element.setAttribute('aria-hidden', 'true');
        this.applyCommonAttributes(element);
        this.element = element;

        this.startTimer();

        return element;
    }

    update(newConfig) {
        this.config = { ...this.config, ...newConfig };
        this.consecutiveFailures = 0;
        this.startTimer();
    }

    hasSchedule() {
        const interval = Number(this.config.interval);
        return Number.isFinite(interval) && interval > 0;
    }

    getInterval() {
        const interval = Number(this.config.interval);
        return Number.isFinite(interval) && interval > 0 ? interval : 5000;
    }

    getFocusCooldown() {
        const raw = this.config.on_focus;
        if (!raw) {
            return false;
        }
        if (raw === true) {
            return 5000;
        }
        const numeric = Number(raw);
        return Number.isFinite(numeric) && numeric > 0 ? Math.max(100, numeric) : false;
    }

    isEnabled() {
        return this.config.enabled !== false && Boolean(this.config.action);
    }

    shouldPauseWhenHidden() {
        return this.config.pause_when_hidden !== false;
    }

    isTabHidden() {
        return typeof document !== 'undefined' && document.hidden === true;
    }

    handleFocusOrVisible() {
        if (this.destroyed || !this.isEnabled() || this.inFlight) {
            return;
        }

        if (this.isTabHidden() && this.shouldPauseWhenHidden()) {
            return;
        }

        if (this.hasSchedule() && this.config.repeat && this.shouldPauseWhenHidden()) {
            const interval = this.getInterval();
            const elapsed = Date.now() - this.lastTriggeredAt;
            if (this.lastTriggeredAt === 0 || elapsed >= interval) {
                this.triggerAction();
            } else {
                this.scheduleNextTick(Math.max(1, interval - elapsed));
            }
            return;
        }

        const cooldown = this.getFocusCooldown();
        if (cooldown !== false) {
            const elapsed = Date.now() - this.lastTriggeredAt;
            if (this.lastTriggeredAt === 0 || elapsed >= cooldown) {
                this.triggerAction({ source: 'focus' });
            }
        }
    }

    registerLifecycleListeners() {
        const needsVisibility = (this.shouldPauseWhenHidden() && this.hasSchedule() && this.config.repeat)
            || this.getFocusCooldown() !== false;

        if (!this._onVisibilityChange && typeof document !== 'undefined' && needsVisibility) {
            this._onVisibilityChange = () => {
                if (this.destroyed) {
                    return;
                }

                if (this.isTabHidden()) {
                    if (this.shouldPauseWhenHidden()) {
                        this.clearTimer();
                    }
                    return;
                }

                this.handleFocusOrVisible();
            };

            document.addEventListener('visibilitychange', this._onVisibilityChange);
        }

        if (!this._onWindowFocus && typeof window !== 'undefined' && this.getFocusCooldown() !== false) {
            this._onWindowFocus = () => {
                this.handleFocusOrVisible();
            };

            window.addEventListener('focus', this._onWindowFocus);
        }

        if (!this._onOnline && typeof window !== 'undefined') {
            this._onOnline = () => {
                if (this.destroyed || !this.isEnabled() || this.inFlight) {
                    return;
                }

                this.consecutiveFailures = 0;
                if (this.isTabHidden() && this.shouldPauseWhenHidden()) {
                    return;
                }

                if (this.hasSchedule() || this.getFocusCooldown() !== false) {
                    this.triggerAction();
                }
            };

            window.addEventListener('online', this._onOnline);
        }

        if (Array.isArray(this.config.topics) && this.config.topics.length > 0 && window.USIM_PUSH) {
            for (const rawTopic of this.config.topics) {
                const topic = typeof rawTopic === 'string' ? rawTopic.trim() : '';
                if (!topic) {
                    continue;
                }

                const unsub = window.USIM_PUSH.subscribe(topic, (payload = {}) => {
                    if (this.destroyed || !this.isEnabled()) {
                        return;
                    }

                    if (payload && payload.remote === true) {
                        const jitterMs = 50 + Math.floor(Math.random() * 200);
                        const handle = setTimeout(() => {
                            this._pushJitterHandles = this._pushJitterHandles.filter(h => h !== handle);
                            if (!this.destroyed && this.isEnabled()) {
                                this.triggerAction({ source: 'push', topic });
                            }
                        }, jitterMs);
                        this._pushJitterHandles.push(handle);
                        return;
                    }

                    this.triggerAction({ source: 'push', topic });
                });

                this._topicUnsubscribers.push(unsub);
            }
        }
    }

    unregisterLifecycleListeners() {
        if (this._onVisibilityChange && typeof document !== 'undefined') {
            document.removeEventListener('visibilitychange', this._onVisibilityChange);
            this._onVisibilityChange = null;
        }

        if (this._onWindowFocus && typeof window !== 'undefined') {
            window.removeEventListener('focus', this._onWindowFocus);
            this._onWindowFocus = null;
        }

        if (this._onOnline && typeof window !== 'undefined') {
            window.removeEventListener('online', this._onOnline);
            this._onOnline = null;
        }

        for (const unsub of this._topicUnsubscribers) {
            try {
                unsub();
            } catch (_err) {
                // Ignore unsubscribe errors
            }
        }
        this._topicUnsubscribers = [];

        for (const handle of this._pushJitterHandles) {
            clearTimeout(handle);
        }
        this._pushJitterHandles = [];
    }

    scheduleNextTick(delayMs) {
        this.clearTimer();

        if (this.destroyed || !this.isEnabled() || !this.hasSchedule()) {
            return;
        }

        const safeDelay = Math.max(1, Number(delayMs) || this.getInterval());
        this.timerHandle = setTimeout(() => {
            this.timerHandle = null;
            this.triggerAction();
        }, safeDelay);
    }

    startTimer() {
        this.clearTimer();
        this.unregisterLifecycleListeners();
        this.pendingTriggerParams = null;

        if (this.destroyed || !this.isEnabled()) {
            return;
        }

        this.registerLifecycleListeners();

        if (!this.hasSchedule()) {
            return;
        }

        if (this.isTabHidden() && this.shouldPauseWhenHidden()) {
            return;
        }

        if (this.config.immediate) {
            this.triggerAction();
            return;
        }

        this.scheduleNextTick(this.getInterval());
    }

    clearTimer() {
        if (this.timerHandle !== null) {
            clearInterval(this.timerHandle);
            clearTimeout(this.timerHandle);
            this.timerHandle = null;
        }
    }

    async triggerAction(extraParams = {}) {
        if (this.destroyed || !this.isEnabled()) {
            return;
        }

        if (this.inFlight) {
            if (extraParams && typeof extraParams === 'object' && (extraParams.source === 'push' || extraParams.source === 'focus')) {
                this.pendingTriggerParams = { ...extraParams };
            }
            return;
        }

        const action = this.config.action;
        if (!action) {
            return;
        }

        const params = {
            ...((this.config.parameters && typeof this.config.parameters === 'object') ? this.config.parameters : {}),
            ...((extraParams && typeof extraParams === 'object') ? extraParams : {}),
        };

        if (this.config.name && !params.timer_name) {
            params.timer_name = this.config.name;
        }

        this.inFlight = true;
        this.lastTriggeredAt = Date.now();

        try {
            const result = await this.sendEventToBackend('timeout', action, params);
            if (result === null) {
                this.consecutiveFailures++;
            } else {
                this.consecutiveFailures = 0;
            }
        } catch (_err) {
            this.consecutiveFailures++;
        } finally {
            this.inFlight = false;

            if (!this.destroyed && this.isEnabled() && this.pendingTriggerParams !== null) {
                const queuedParams = this.pendingTriggerParams;
                this.pendingTriggerParams = null;
                if (queuedParams.source === 'push' || !(this.isTabHidden() && this.shouldPauseWhenHidden())) {
                    this.triggerAction(queuedParams);
                    return;
                }
            }

            if (!this.destroyed && this.hasSchedule() && this.config.repeat && this.isEnabled()) {
                if (!(this.isTabHidden() && this.shouldPauseWhenHidden())) {
                    const baseInterval = this.getInterval();
                    const delay = this.consecutiveFailures > 0
                        ? Math.min(baseInterval * Math.pow(2, this.consecutiveFailures), 60000)
                        : baseInterval;
                    this.scheduleNextTick(delay);
                }
            }
        }
    }

    destroy() {
        this.destroyed = true;
        this.pendingTriggerParams = null;
        this.clearTimer();
        this.unregisterLifecycleListeners();
    }
}

window.TimerComponent = TimerComponent;

if (window.USIM_COMPONENTS?.register) {
    window.USIM_COMPONENTS.register('timer', (id, config) => new TimerComponent(id, config), {
        source: 'builtin',
    });
}

