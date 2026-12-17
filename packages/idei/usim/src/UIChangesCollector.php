<?php

namespace Idei\Usim;

use Idei\Usim\Support\UIStateManager;
use Illuminate\Support\Facades\Auth;

class UIChangesCollector
{
    /** @var array<array-key, mixed> */
    protected array $changes = [];

    /** @var array<string, mixed> */
    protected array $storage_changes = [];

    public function reset(): void
    {
        $this->changes = [];
        $this->storage_changes = [];
    }

    /**
     * @param  array<array-key, mixed>  $change
     */
    public function add(array $change = []): void
    {
        if (array_key_exists('broadcast_topics', $change) && is_array($change['broadcast_topics'])) {
            foreach ($change['broadcast_topics'] as $topic) {
                if (is_string($topic)) {
                    $this->addBroadcastTopic($topic);
                }
            }
            unset($change['broadcast_topics']);
        }

        if (array_key_exists('clear_container', $change)) {
            $incomingClear = $change['clear_container'];
            $existingClear = $this->changes['clear_container'] ?? null;

            if ($existingClear !== null && $existingClear !== $incomingClear) {
                $existingList = isset($this->changes['clear_containers']) && is_array($this->changes['clear_containers'])
                    ? $this->changes['clear_containers']
                    : [$existingClear];

                if (! in_array($incomingClear, $existingList, true)) {
                    $existingList[] = $incomingClear;
                }

                $this->changes['clear_containers'] = $existingList;
            }
        }

        foreach ($change as $key => $value) {
            $isComponentKey = is_int($key) || ctype_digit((string) $key);

            if (
                $isComponentKey
                && isset($this->changes[$key])
                && is_array($this->changes[$key])
                && is_array($value)
                && ! array_key_exists('parent', $value)
            ) {
                $this->changes[$key] = array_merge($this->changes[$key], $value);
            } else {
                $this->changes[$key] = $value;
            }
        }
    }

    /**
     * Merge incremental property changes into an existing component entry (or create a new delta entry)
     * without clobbering full component payloads emitted earlier in the same request (e.g. initial render).
     *
     * @param  array<string, mixed>  $patch
     */
    public function patchComponent(int|string $componentId, array $patch): void
    {
        if (isset($this->changes[$componentId]) && is_array($this->changes[$componentId])) {
            $this->changes[$componentId] = array_merge($this->changes[$componentId], $patch);
        } else {
            $this->changes[$componentId] = $patch;
        }
    }

    /**
     * @param  array<string, mixed>  $storageChange
     */
    public function setStorage(array $storageChange = []): void
    {
        $isUserAuthenticated = Auth::guard('web')->check() || Auth::guard('device')->check();
        $activeAuthToken = UIStateManager::getAuthToken();

        // Defensive protection: if existing storage changes already has a valid store_token,
        // and incoming storageChange has an empty store_token, but user remains authenticated,
        // do not overwrite the token with empty string.
        if (isset($this->storage_changes['store_token']) && ! empty($this->storage_changes['store_token'])) {
            if (array_key_exists('store_token', $storageChange) && empty($storageChange['store_token'])) {
                if ($isUserAuthenticated || ! empty($activeAuthToken)) {
                    unset($storageChange['store_token']);
                }
            }
        }

        if (isset($this->storage_changes['store_token_crypt']) && ! empty($this->storage_changes['store_token_crypt'])) {
            if (array_key_exists('store_token_crypt', $storageChange) && empty($storageChange['store_token_crypt'])) {
                if ($isUserAuthenticated || ! empty($activeAuthToken)) {
                    unset($storageChange['store_token_crypt']);
                }
            }
        }

        $this->storage_changes = array_merge($this->storage_changes, $storageChange);
    }

    /**
     * @return array<string, mixed>
     */
    public function getStorage(): array
    {
        return $this->storage_changes;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $storage_key_config = config('usim.front_store_key', 'my-app');
        $storage_key = is_string($storage_key_config) && $storage_key_config !== ''
            ? $storage_key_config
            : 'my-app';
        $this->changes['storage'] = [
            $storage_key => json_encode($this->storage_changes),
        ];

        return $this->changes;
    }

    /**
     * Return all raw changes collected so far.
     *
     * @return array<array-key, mixed>
     */
    public function getChanges(): array
    {
        return $this->changes;
    }

    /**
     * Determine if a change key exists.
     */
    public function has(int|string $key): bool
    {
        return array_key_exists($key, $this->changes);
    }

    /**
     * Get a change value by key.
     */
    public function get(int|string $key, mixed $default = null): mixed
    {
        return $this->changes[$key] ?? $default;
    }

    /**
     * Register a domain topic to broadcast to sibling browser tabs via BroadcastChannel.
     */
    public function addBroadcastTopic(string $topic): void
    {
        $normalized = trim($topic);
        if ($normalized === '') {
            return;
        }

        $existing = isset($this->changes['broadcast_topics']) && is_array($this->changes['broadcast_topics'])
            ? $this->changes['broadcast_topics']
            : [];

        if (! in_array($normalized, $existing, true)) {
            $existing[] = $normalized;
        }

        $this->changes['broadcast_topics'] = array_values($existing);
    }

    /**
     * Return all domain topics queued for sibling-tab broadcast in the current response.
     *
     * @return list<string>
     */
    public function getBroadcastTopics(): array
    {
        $raw = $this->changes['broadcast_topics'] ?? null;
        if (! is_array($raw)) {
            return [];
        }

        $topics = [];
        foreach ($raw as $topic) {
            if (is_string($topic) && trim($topic) !== '') {
                $topics[] = trim($topic);
            }
        }

        return $topics;
    }

    /**
     * Get redirect URL if one was collected (from 'redirect' or 'navigate.url').
     */
    public function getRedirect(): ?string
    {
        if (isset($this->changes['redirect']) && is_string($this->changes['redirect'])) {
            return $this->changes['redirect'];
        }

        if (isset($this->changes['navigate']) && is_array($this->changes['navigate']) && isset($this->changes['navigate']['url']) && is_string($this->changes['navigate']['url'])) {
            return $this->changes['navigate']['url'];
        }

        return null;
    }

    /**
     * Determine if a redirect has been recorded, optionally matching expected target URL.
     */
    public function hasRedirect(?string $url = null): bool
    {
        $target = $this->getRedirect();
        if ($target === null) {
            return false;
        }

        return $url === null || $target === $url;
    }

    /**
     * Return all toast notifications collected.
     *
     * @return list<array<string, mixed>>
     */
    public function getToasts(): array
    {
        if (! isset($this->changes['toast'])) {
            return [];
        }

        $toast = $this->changes['toast'];
        if (is_array($toast)) {
            if (isset($toast['message'])) {
                /** @var list<array<string, mixed>> */
                return [$toast];
            }

            /** @var list<array<string, mixed>> */
            return array_values(array_filter($toast, 'is_array'));
        }

        return [];
    }

    /**
     * Determine if a toast notification has been recorded matching message and/or type.
     */
    public function hasToast(?string $message = null, ?string $type = null): bool
    {
        $toasts = $this->getToasts();
        if (empty($toasts)) {
            return false;
        }

        if ($message === null && $type === null) {
            return true;
        }

        foreach ($toasts as $toast) {
            $toastMsg = isset($toast['message']) && is_string($toast['message']) ? $toast['message'] : '';
            $toastType = isset($toast['type']) && is_string($toast['type']) ? $toast['type'] : '';

            $msgMatches = $message === null || (str_contains($toastMsg, $message) || $toastMsg === $message);
            $typeMatches = $type === null || $toastType === $type;

            if ($msgMatches && $typeMatches) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get modal payload if one was recorded.
     *
     * @return array<string, mixed>|null
     */
    public function getModal(): ?array
    {
        if (isset($this->changes['modal']) && is_array($this->changes['modal'])) {
            /** @var array<string, mixed> $modal */
            $modal = $this->changes['modal'];

            return $modal;
        }

        if (isset($this->changes['update_modal']) && is_array($this->changes['update_modal'])) {
            /** @var array<string, mixed> $updateModal */
            $updateModal = $this->changes['update_modal'];

            return $updateModal;
        }

        $activeModal = UIStateManager::getClientActiveModal();
        if ($activeModal !== null) {
            return $activeModal;
        }

        return null;
    }

    /**
     * Determine if a modal has been opened, optionally matching modal class name or slug.
     */
    public function hasModal(?string $modalClass = null): bool
    {
        $modal = $this->getModal();
        if ($modal === null) {
            return false;
        }

        if ($modalClass === null) {
            return true;
        }

        $registered = $modal['modal_class'] ?? $modal['class'] ?? null;

        return is_string($registered) && ($registered === $modalClass || str_ends_with($registered, $modalClass));
    }

    /**
     * Determine if modal close action has been requested.
     */
    public function isModalClosed(): bool
    {
        return ($this->changes['action'] ?? null) === 'close_modal';
    }

    /**
     * Return element changes / diffs if any.
     *
     * @return array<string|int, mixed>
     */
    public function getElements(): array
    {
        if (isset($this->changes['elements']) && is_array($this->changes['elements'])) {
            return $this->changes['elements'];
        }

        return [];
    }

    /**
     * Determine if element diff contains the given component name or ID.
     */
    public function hasElement(string|int $elementId): bool
    {
        $elements = $this->getElements();

        return array_key_exists($elementId, $elements);
    }
}
