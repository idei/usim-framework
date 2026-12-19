# Live Refresh, Topic Sync & Real-Time Broadcasting — AI Technical Reference

Technical contract and guardrails for AI agents generating or modifying refreshing screens, declarative `refresh:` YAML blocks, cross-screen/tab synchronization, or vendor-first Signal-then-Sync broadcasting in **USIM v3.8.0+**.

---

## 1. Progressive Reactivity Architecture

USIM separates refresh triggers from UI rendering across 5 backwards-compatible levels:

1. **Lifecycle & Navigation Reset (zero config):** `InteractsWithMasterDetail` runs `refreshMasterCollection()` in `postLoadUI()` (eliminating stale cached snapshots) and `onBackToList()`, and exposes `onUnitChanged()`.
2. **Manual Refresh:** Action `refresh` (`btn_refresh`, SVG icon `'refresh'` — **never** `'refresh-cw'`) invokes `Screen::onRefresh(array $params = [])` with `$params['source'] === 'manual'`.
3. **Same-Tab Cross-Screen Sync:** `Screen::notifyTopicChanged(string $topic, array $payload = [])` fires `Idei\Usim\Events\UsimEvent('topic_changed', ...)`. `UsimEventDispatcher::processEvent()` filters active/cached screens, skipping `source_screen` and non-subscribed screens.
4. **Sibling Browser Tabs, Tab Focus & Adaptive Polling:**
   - `notifyTopicChanged()` appends the topic to response meta-key `broadcast_topics` via `UIChangesCollector::addBroadcastTopic()`.
   - `ui-renderer.js` calls `window.USIM_PUSH.publishLocal(topic, { source: 'tab_broadcast' })` over `BroadcastChannel('usim:topics')`.
   - `Timer` (`components/timer/index.js`) supports `pause_when_hidden`, `on_focus`, `topics`, and passive event-only mode (`interval: 0` or `null`).
5. **Multi-User Real-Time Push (*Signal-then-Sync*):**
   - When `config('usim.broadcasting.enabled')` is `true`, `notifyTopicChanged()` executes `broadcast(new UsimTopicChanged($topic, $version))->toOthers()` inside a `try/catch (Throwable)` with `Log::warning()`, carrying **only** `['topic' => string, 'version' => ?string]` (zero sensitive UI payloads over WebSockets) and degrading gracefully if Reverb is unreachable.
   - Event requests (`POST /api/ui-event`) include `X-Socket-ID` (`window.getUsimSocketHeaders()`) so the originating tab is excluded from its own broadcast; remote clients receive `.usim.topic.changed` via the pluggable remote transport (`usim-echo.js`) -> `window.USIM_PUSH` (with sibling-tab/version deduplication) -> `Timer` jittered trigger -> authenticated `POST /api/ui-event`.

---

## 2. Backend Contracts & Method Signatures

### `Idei\Usim\Screen` & `HandlesScreenProperties`

- `HandlesScreenProperties::getStateVariables()` and `injectStateVariables()` persist/restore `state_*` properties declared on base `Screen::class`, skipping `null` base properties so clean empty screen snapshots remain `[]`.
- Protected fingerprint & topic helpers on `Screen`:
  - `protected ?string $state_data_fingerprint = null;`
  - `protected function hasDataChanged(string $fingerprint): bool` — compares with `$state_data_fingerprint`; updates and returns `true` only when changed.
  - `protected function resetDataFingerprint(): void` — clears `$state_data_fingerprint`.
  - `public static function resolveServiceTopic(string $serviceFqcn): string` — maps e.g. `App\Services\Catalog\ProductService` ➔ `'catalog.product'`.
  - `protected function subscribedTopics(): array` — override returning `list<string>`.
  - `public function getDeclaredTopics(): array` — merges `subscribedTopics()` and mounted `Timer` `topics` configs.
  - `protected function notifyTopicChanged(string $topic, array $payload = []): void`
  - `public function onTopicChanged(array $params = []): void` — skips if `$params['source_screen'] === $this->getContextIdentifier()`, verifies topic subscription, invokes target action (`refresh` by default) with `'source' => 'event'`.

### `Idei\Usim\Concerns\InteractsWithMasterDetail`

- State & hooks:
  - `protected ?string $state_detail_fingerprint = null;`
  - `protected function afterDetailCreated(object $dto): void`
  - `protected function afterDetailUpdated(object $dto): void`
  - `protected function afterDetailDeleted(int|string $id): void`
  - `protected function crudMutationTopic(): string` — resolves from `detailService()::class` via `Screen::resolveServiceTopic()`.
  - `protected function relatedCrudTopics(): array` — returns related `crud.*` / service topics (auto-populated for `#[BelongsTo]` by `CrudStubRenderer`).
  - `protected function subscribedTopics(): array` — combines `[$this->crudMutationTopic(), ...$this->relatedCrudTopics()]`.
  - `protected function notifyCrudMutation(string $operation, int|string|null $id, ?object $dto = null): void` — called automatically in `persistDetailDto()` and `onConfirmDelete()`.
  - `public function onRefresh(array $params = []): void` & `public function onUnitChanged(array $params = []): void` — treats `isset($params['timer_name'])` or `$params['source'] ∈ ['timer', 'push', 'event', 'focus']` as automatic refreshes, delegating to `refreshView(forceHydrateDetail: ! $isAutomatic, notifyOnManual: ! $isAutomatic)`.
- **Dirty-form protection rule:** During non-manual (`! $manual`) refreshes when `$this->state_detail_mode === 'editing'`, `refreshActiveDetail()` **MUST NOT** overwrite form inputs; it emits a `warning` toast notifying the user of external changes instead.

### `Idei\Usim\Components\Timer` & Declarative `refresh:` YAML

- Fluent methods on `Timer`:
  - `interval(?int $milliseconds): static` — `0` or `null` creates a passive event/focus-only timer with no scheduled polling loop.
  - `pauseWhenHidden(bool $pause = true): static` (default `true`).
  - `onFocus(bool|int $cooldownMs = true): static` (default `false`; `int` enforces `>= 100` ms).
  - `topics(array|string $topics): static` (deduplicated string list).
- `LayoutDefinitionParser::extractRefreshConfig(array $definition)` + `RefreshConfigApplier` (wired in `LayoutOrchestrator`) + `ElementPropertyApplier::IGNORED_CUSTOM_KEYS` (`'refresh'`, `'timers'`):
  - Root `refresh:` YAML defaults: `name: 'tmr_auto_refresh'`, `action: 'refresh'`, `interval: 0` **(milliseconds!)**, `repeat: ($interval > 0)`, `pause_when_hidden: true`, `on_focus: false`, `topics: []`, `enabled: true`, `immediate: false`, `parameters: []`.

### Vendor-First Broadcasting (`UsimTopicChanged`, `UsimBroadcastClientConfig`, `UsimServiceProvider`)

- **`Idei\Usim\Events\UsimTopicChanged` (`ShouldBroadcastNow`):**
  - `channelNameFor(string $topic): string` — trims `config('usim.broadcasting.channel_prefix', 'usim.topics')` and sanitizes `$topic` via `/[^A-Za-z0-9_-]+/` ➔ `'_'` (dots are replaced with `_` because Laravel `Broadcaster` converts `{topic}` to `([^\.]+)`).
  - `broadcastAs(): string` ➔ `'usim.topic.changed'`.
  - `broadcastWith(): array` ➔ `['topic' => $this->topic, 'version' => $this->version]` (preserves original dotted topic string for UI matching).
  - `channelPattern(): string` ➔ `"{$prefix}.{topic}"`.
  - `registerDefaultChannel(): void` — registers `$broadcaster->channel($pattern, fn ($actor, $topic) => $actor !== null, ['guards' => ['web', 'device']])` **only if** `$pattern` is not already registered (app `routes/channels.php` overrides always take precedence).
- **`UsimServiceProvider::registerUsimBroadcasting()`:**
  - Runs in `$this->app->booted(...)`: when `config('usim.broadcasting.register_routes', true)` and routes are not cached, registers `Broadcast::routes()` only if `broadcasting/auth` is missing, then invokes `UsimTopicChanged::registerDefaultChannel()`.
- **`Idei\Usim\Support\UsimBroadcastClientConfig::resolve()`:**
  - Reads `usim.broadcasting.*` + `broadcasting.connections.*` and outputs safe browser config (`enabled`, `broadcaster`, `key`, `wsHost`, `wsPort`, `wssPort`, `forceTLS`, `cluster`, `channel_prefix`, `channel_type`, `authEndpoint`). Never outputs secrets.

---

## 3. Client & Test Contract (`ui-renderer.js`, `usim-echo.js`, `UiMemoryRenderer`)

- **Reserved Meta-Key `broadcast_topics`:**
  - Included in `SPECIAL_UI_KEYS` in `packages/idei/usim/resources/assets/js/ui-renderer.js` and `RESERVED_KEYS` in `tests/Support/UiMemoryRenderer.php` (+ `.stub`). Never treat `broadcast_topics` as a component delta.
- **`window.USIM_PUSH` & `window.getUsimSocketHeaders()`:**
  - `subscribe(topic, callback): () => void` — attaches the topic on the active remote transport (defaulting to the Echo transport registered by `usim-echo.js`, or an automatic `window.Echo` fallback) and detaches it when the last listener unsubscribes.
  - `publishLocal(topic, payload)` — broadcasts to sibling tabs via `BroadcastChannel('usim:topics')`; `USIM_PUSH` deduplicates immediate remote pushes following a local `BroadcastChannel` delivery (350ms window) and repeated remote `(topic, version)` pairs (2000ms window).
  - `setRemoteTransport({ subscribe, unsubscribe, getSocketId? })` / `clearRemoteTransport()` — decouples `ui-renderer.js` from Echo so alternative push transports (e.g., Mercure/SSE, Centrifugo) can be plugged in without touching screens or YAML.
  - `getSocketId()` / `window.getUsimSocketHeaders()` — returns `{ 'X-Socket-ID': socketId }` attached to `POST /api/ui-event` requests in `ui-renderer.js` and `components/shared/ui-event.js`.
  - `syncEchoChannels()` — backwards-compatible helper that re-attaches subscribed topics to the active remote transport.
- **Conditional Echo Assets in `packages/idei/usim/resources/views/app.blade.php`:**
  - Always injects `window.USIM_BROADCAST_CONFIG = @json(\Idei\Usim\Support\UsimBroadcastClientConfig::resolve());`.
  - Loads `vendor/idei/usim/js/vendor/pusher.min.js`, `vendor/idei/usim/js/vendor/echo.iife.js`, and `vendor/idei/usim/js/usim-echo.js` **only** when `$usimBroadcastConfig['enabled'] === true`.
- **`Timer` JS runtime (`components/timer/index.js`):**
  - Uses non-overlapping chained `setTimeout`, `inFlight` guard with `pendingTriggerParams` coalescing (so concurrent `push`/`focus` signals during an in-flight request run one trailing refresh instead of being dropped), `document.hidden` pause, exponential backoff capped at `60000`ms, `window.online` recovery, `window.focus` cooldown (`on_focus`), `window.USIM_PUSH.subscribe()` with jitter on remote pushes, and full listener teardown in `destroy()`.

---

## 4. Scaffolding CLI Flags

- **`php artisan usim:screen`:**
  - `--refresh` (adds `btn_refresh`, `updateUI()`, `onRefresh()`, `syncViewData()`)
  - `--poll=<seconds>` (adds `refresh.interval` in milliseconds = `seconds * 1000`; implies `--refresh`)
  - `--on-focus` (sets `refresh.on_focus: true`; implies `--refresh`)
  - `--topics=<t1,t2>` (sets `refresh.topics`; implies `--refresh`)
  - `--type=kiosk` (defaults to `--poll=15` + `onRefresh()` unless explicitly overridden)
- **`php artisan usim:crud`:**
  - Generates `refresh:` (`on_focus: true`, `interval: 0`, entity + `BelongsTo` topics), `relatedCrudTopics()`, and `protected Timer $tmr_auto_refresh;` by default.
  - `--poll=<seconds>` (sets `refresh.interval = seconds * 1000`)
  - `--topics=<t1,t2>` (appends extra topics)
  - `--no-refresh-button` (omits `btn_refresh` from layout & PHP properties)
  - `--jobs` (`v3.9.0+`, enables inline `job_subject` status enrichment, `InteractsWithTrackedJobs`, opt-in email switch, and `jobs.<topic>` subscription — see `ASYNC_JOBS_MONITORING_AI_REFERENCE.md`)
- **`php artisan usim:jobs` (`v3.9.0+`):**
  - Instruments existing Screens and/or generates tracked `ShouldQueue` jobs (`--ai` for Laravel 13 AI config, `--test`, `--dry-run`, `--undo`). See `ASYNC_JOBS_MONITORING_AI_REFERENCE.md`.

---

## 5. Strict Guardrails for AI Agents

1. **Always pass `--no-interaction`** when invoking `usim:screen` or `usim:crud` in automated workflows.
2. **Never invent `routes/channels.php`, `config/reverb.php`, or `config/broadcasting.php`** in new USIM apps unless custom channel rules or custom driver settings are explicitly requested—default USIM broadcasting is **100% vendor-first**.
3. **Never put sensitive secrets (`REVERB_APP_SECRET`, tokens) or full UI JSON trees** into broadcast events; always use Signal-then-Sync (`UsimTopicChanged` with `{topic, version}`).
4. **Keep `refresh.interval` in milliseconds** in `.layout.yaml`, and `--poll=` in **seconds** on CLI.
5. **Preserve published assets:** after editing anything in `packages/idei/usim/resources/assets/`, always sync `public/vendor/idei/usim/` (`php artisan vendor:publish --tag=usim-assets --force`).
6. **Use icon `'refresh'`** (not `'refresh-cw'`) for manual refresh buttons.
7. **Always evaluate `hasDataChanged($fingerprint)` before `! $force`:** write `$changed = $this->hasDataChanged($fingerprint); if (! $force && ! $changed) { return; }` so forced renders also persist the fingerprint.
