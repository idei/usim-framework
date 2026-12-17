<?php

namespace Idei\Usim\Components;

/**
 * Builder for Timer UI component
 *
 * Non-visual, autonomous timer component that triggers backend actions
 * after a specified delay or periodically at a fixed interval.
 *
 * Useful for polling (e.g. device pairing, status checks), scheduled notifications,
 * auto-refreshing sections, and timeout redirects.
 */
class Timer extends UIComponent
{
    /**
     * @return array<string, mixed>
     */
    protected function getDefaultConfig(): array
    {
        return [
            'action' => null,
            'interval' => 5000,
            'repeat' => false,
            'enabled' => true,
            'immediate' => false,
            'pause_when_hidden' => true,
            'on_focus' => false,
            'topics' => [],
            'parameters' => [],
        ];
    }

    /**
     * Set the backend action name to execute on timer expiration
     */
    public function action(string $action): static
    {
        return $this->setConfig('action', $action);
    }

    /**
     * Set the timer interval in milliseconds (0 or null disables scheduled ticks for event-only timers)
     */
    public function interval(?int $milliseconds): static
    {
        return $this->setConfig('interval', max(0, $milliseconds ?? 0));
    }

    /**
     * Configure timer to repeat periodically at the specified interval (polling mode)
     */
    public function every(int $milliseconds): static
    {
        $this->interval(max(1, $milliseconds));

        return $this->repeat(true);
    }

    /**
     * Configure timer to fire once after the specified delay (one-shot mode)
     */
    public function after(int $milliseconds): static
    {
        $this->interval(max(1, $milliseconds));

        return $this->repeat(false);
    }

    /**
     * Configure whether the timer repeats periodically or fires only once
     */
    public function repeat(bool $repeat = true): static
    {
        return $this->setConfig('repeat', $repeat);
    }

    /**
     * Configure the timer to execute only once
     */
    public function once(): static
    {
        return $this->repeat(false);
    }

    /**
     * Enable or disable the timer
     */
    public function enabled(bool $enabled = true): static
    {
        return $this->setConfig('enabled', $enabled);
    }

    /**
     * Start / resume the timer
     */
    public function start(): static
    {
        return $this->enabled(true);
    }

    /**
     * Stop / pause the timer
     */
    public function stop(): static
    {
        return $this->enabled(false);
    }

    /**
     * Whether the timer should trigger its action immediately upon mounting
     */
    public function immediate(bool $immediate = true): static
    {
        return $this->setConfig('immediate', $immediate);
    }

    /**
     * Pause periodic polling when the browser tab is hidden and revalidate on focus.
     */
    public function pauseWhenHidden(bool $pause = true): static
    {
        return $this->setConfig('pause_when_hidden', $pause);
    }

    /**
     * Trigger revalidation when the browser window/tab regains focus (boolean or cooldown in ms).
     */
    public function onFocus(bool|int $cooldownMs = true): static
    {
        $value = is_int($cooldownMs) ? max(100, $cooldownMs) : $cooldownMs;

        return $this->setConfig('on_focus', $value);
    }

    /**
     * Subscribe this timer to domain push topics (`window.USIM_PUSH` / `UsimEvent('topic_changed')`).
     *
     * @param  list<string>|string  $topics
     */
    public function topics(array|string $topics): static
    {
        $rawList = is_string($topics) ? explode(',', $topics) : $topics;
        $normalized = [];

        foreach ($rawList as $topic) {
            if (! is_string($topic)) {
                continue;
            }
            $trimmed = trim($topic);
            if ($trimmed !== '' && ! in_array($trimmed, $normalized, true)) {
                $normalized[] = $trimmed;
            }
        }

        return $this->setConfig('topics', $normalized);
    }

    /**
     * Set event parameters sent to the backend action handler
     *
     * @param  array<string, mixed>  $parameters
     */
    public function parameters(array $parameters): static
    {
        return $this->setConfig('parameters', $parameters);
    }

    /**
     * Set a single parameter sent to the backend action handler
     */
    public function param(string $key, mixed $value): static
    {
        /** @var array<string, mixed> $params */
        $params = $this->get('parameters', []);
        $params[$key] = $value;

        return $this->parameters($params);
    }
}
