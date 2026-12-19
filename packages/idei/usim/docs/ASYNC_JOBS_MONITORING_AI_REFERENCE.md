# Async Job Monitoring (`usim:jobs` & `--jobs`) — AI Technical Reference

Technical contract and strict guardrails for AI agents generating, instrumenting, or testing vendor-first asynchronous background job monitoring (Mode B inline status) in **USIM v3.9.0+**.

---

## 1. AI Quickstart Playbook (Non-Interactive CLI)

Always pass `--no-interaction` in automated/agentic workflows:

```bash
# 1. Instrument an existing CRUD or free-form/chatbot Screen + generate a Laravel 13 AI-ready Job:
php artisan usim:jobs Editorial/BlogManager --job=Editorial/GenerateBlogCoverJob --ai --test --no-interaction
php artisan usim:jobs Support/AiChat --job=Ai/GenerateChatReplyJob --ai --test --no-interaction

# 2. Generate a standalone tracked ShouldQueue Job:
php artisan usim:jobs --job=Media/RenderVideoJob --no-interaction
php artisan usim:jobs --job=Editorial/GenerateCoverJob --ai --no-interaction

# 3. Scaffold a new free-form / AI Chatbot Screen with inline job controls & email opt-in:
php artisan usim:screen Support/AiSupportChat --jobs --i18n --test --no-interaction

# 4. Scaffold a new Master-Detail CRUD Screen with inline job status (table | grid | panel):
php artisan usim:crud Editorial/BlogManager --model=Blog --list=table --jobs --discover --no-interaction
php artisan usim:crud Editorial/BlogManager --with-stack=memory --fields="title:string,body:richtext" --list=grid --jobs --no-interaction

# 5. Preview or revert safely (LIFO stack in storage/framework/cache/.usim-jobs-history.json):
php artisan usim:jobs Editorial/BlogManager --dry-run
php artisan usim:jobs --undo --dry-run --no-interaction
php artisan usim:jobs --undo --no-interaction

# 6. Publish vendor-first job stubs to stubs/usim/jobs/:
php artisan vendor:publish --tag=usim-jobs-stubs
```

- When instrumenting an existing Master-Detail screen without `--subject`, `UsimJobsScaffoldCommand` parses the sibling `.layout.yaml` (`tbl_items`/`grd_items`/`lst_items` -> `service:`) via Symfony YAML and resolves `Screen::resolveServiceTopic($serviceFqcn)` so `job_subject` matches `InteractsWithMasterDetail::crudMutationTopic()`.
- `usim:jobs` is idempotent and uses AST inspection + line-preserving patching (`ScreenJobsPatcher`).

---

## 2. Hexagonal Persistence Port & Schema Contract (`jobs`)

- **`Idei\Usim\Enums\JobStatus` (string-backed):** `QUEUED = 'queued'`, `RUNNING = 'running'`, `COMPLETED = 'completed'`, `FAILED = 'failed'`, `CANCELLED = 'cancelled'`.
  - Methods: `isActive(): bool`, `isTerminal(): bool`, `style(): Style`, `label(?string $locale = null): string`.
- **`Idei\Usim\DTOs\Persistence\JobRecord` (`final readonly class`):**
  - Properties: `id` (UUID string), `jobClass`, `topic`, `status` (`JobStatus`), `progress` (`0..100`), `stageLabel`, `subjectType`, `subjectId`, `correlationId`, `actorId`, `notifyEmail` (`bool`, default `false`), `notifyEmailAddress`, `notifiedAt`, `queue`, `payload` (`array<string, mixed>`), `result` (`array<string, mixed>`), `errorMessage`, `startedAt`, `finishedAt`, `createdAt`, `updatedAt`.
  - Helpers: `isActive()`, `isTerminal()`, `with(...)`, `inlineBadgeText(?string $locale = null): string` (`⏳`, `⚙️ N% · stage`, `✅ stage`, `❌`, `⏹`), `toArray()`, `fromArray()`.
- **`Idei\Usim\Contracts\Repositories\JobRepositoryInterface`:**
  - `find(string $id): ?JobRecord`
  - `all(array $filters = [], int $limit = 100): array` (`subject_type`, `subject_id`, `correlation_id`, `actor_id`, `topic`, `status`, `active_only`)
  - `latestForSubject(string $subjectType, int|string $subjectId, ?string $correlationId = null): ?JobRecord`
  - `latestBySubjects(string $subjectType, array $subjectIds): array` (single batch query, prefers active jobs over terminal jobs, then newest)
  - `latestByCorrelations(string $subjectType, int|string $subjectId, array $correlationIds): array` (single batch query for conversational turns)
  - `hasActiveJobs(?string $subjectType = null, int|string|null $subjectId = null, int|string|null $actorId = null, ?string $topic = null): bool`
  - `upsert(JobRecord $job): JobRecord`, `delete(string $id): bool`, `pruneTerminalOlderThan(DateTimeInterface $cutoff): int`
- **Drivers (`config('usim.repositories.jobs')` / `USIM_JOBS_REPOSITORY`):**
  - `'eloquent'` (default): `Idei\Usim\Models\UsimJob` + `EloquentJobRepository` on `usim_jobs` (`packages/idei/usim/database/migrations/jobs/0002_01_07_000001_create_usim_jobs_table.php`, composite indexes `['subject_type', 'subject_id', 'status']` and `['actor_id', 'status']`).
  - `'file'` / `'php'`: `PhpFileJobRepository` (`storage/app/usim/usim_jobs.json`).
  - `'memory'`: `InMemoryJobRepository` (Octane-safe instance state).
  - Custom `class-string` implementing `JobRepositoryInterface`.
- **Legacy compatibility:** `PackageMigrationPathResolver::resolveJobsDriver()` preserves exact migration path counts for legacy 7-key arrays omitting `'jobs'`.

---

## 3. Runtime Contracts (`UsimJobTracker`, `TracksUsimJob`, Notification)

- **`Idei\Usim\Services\Jobs\UsimJobTracker` (bound `scoped` in `UsimServiceProvider`):**
  - `topicForSubject(?string $subjectType): string` ➔ `'jobs.<subject>'` (or `'jobs.default'`).
  - `enqueue(object $queueJob, array $options = []): JobRecord` — persists `QUEUED` **before** calling `Bus::dispatch($queueJob)` (safe even under `QUEUE_CONNECTION=sync`), extracts `trackedJobPayload()`, sets `trackedJobId`, emits topic signal, and returns latest persisted record.
  - Mutators: `markRunning(id, ?stageLabel, progress=5)`, `reportProgress(id, progress, ?stageLabel, partialResult=[])`, `markCompleted(id, result=[], ?stageLabel)`, `markFailed(id, Throwable|string)`, `cancel(id)`, `retry(id, ?replacementJob=null)` (reconstructs job from `payload` via Reflection).
  - Opt-in email delivery: runs **only** when `notifyEmail === true`, `notifiedAt === null`, and status is `COMPLETED` or `FAILED`; sets `notifiedAt` before sending for idempotency; uses `$authenticatable->notify(...)` for `Notifiable` Eloquent actors and `Notification::route('mail', $email)->notify(...)` for non-Eloquent actors.
  - Signal-then-Sync: fires `UsimEvent('topic_changed', ...)`, calls `UIChangesCollector::addBroadcastTopic($topic)`, and when `config('usim.broadcasting.enabled')` is `true` dispatches `broadcast(new UsimTopicChanged($topic, $version))->toOthers()` inside `try/catch (Throwable)` with `Log::warning()`.
- **`Idei\Usim\Jobs\Concerns\TracksUsimJob`:**
  - Intentionally does **NOT** `use Queueable;` to avoid PHP trait collisions with Laravel job classes.
  - Property: `public ?string $trackedJobId = null;`
  - Methods: `setTrackedJobId()`, `getTrackedJobId()`, `trackedJobPayload()`, `startTrackedJob()`, `reportProgress()`, `completeTrackedJob()`, `failTrackedJob()`, `isTrackedJobCancelled()`, `failed(?Throwable $exception = null)`.
- **`Idei\Usim\Notifications\TrackedJobFinishedNotification`:**
  - Intentionally does **NOT** implement `ShouldQueue` or set `onQueue('emails')` because it is already dispatched from the background queue worker.

---

## 4. Mode B UI & Screen Lifecycle Contract

- **YAML Priority:** `'job_subject'` precedes `'service'` in `ElementPropertyApplier::PRIORITY_CUSTOM_KEYS`.
- **Collection Enrichment (`job_subject` / `jobSubject(?string)` / `getJobSubject(): ?string`):**
  - Stored **only** when non-null (never in `getDefaultConfig()`), preserving untouched JSON snapshots when unused.
  - `Table` + `ServiceTableModel`: appends `job_status` column (`width: 180`) and enriches rows via single `latestBySubjects()` batch call (`'—'` when no job exists). Calling `Table::jobSubject()` after `service()` invalidates cache and re-attaches the model.
  - `CardGrid`: overrides `badge` and `badge_style` on matching `CardItemDTO` cards via `latestBySubjects()`.
  - `ItemList`: overrides `badge` and `badge_style` on matching list items via `latestBySubjects()`.
- **`Idei\Usim\Concerns\InteractsWithTrackedJobs` (`@mixin Screen`):**
  - State properties (Octane-safe per-screen instance): `$state_notify_job_email = false`, `$state_last_tracked_job_id = null`, `$state_adaptive_timer_active = false`.
  - Action handlers: `onToggleJobEmailOptIn(array $params = [])`, `onCancelTrackedJob(array $params = [])`, `onRetryTrackedJob(array $params = [])`.
  - Helpers: `jobTracker()`, `trackedJobSubjectType()` (reuses `crudMutationTopic()` when composed with `InteractsWithMasterDetail`), `resolveActiveTrackedSubjectId()`, `shouldNotifyTrackedJobByEmail()`, `dispatchTrackedJob()`, `latestTrackedJob()`, `trackedJobsForSubjects()`, `trackedJobsForCorrelationIds()`, `hasActiveTrackedJobs()`.
  - Collision-free lifecycle hooks:
    - `Screen::getDeclaredTopics()` merges `trackedJobTopics()`.
    - `ScreenLifecycleOrchestrator::finalizeEventContext()` calls `synchronizeTrackedJobsLifecycle($reload)` (auto-binds `jobSubject` on `tbl_items`/`grd_items`/`lst_items`, applies vendor-first fallback labels from `usim::jobs.*`, syncs `lbl_job_status` & `btn_run_job->enabled(...)`, toggles `tmr_auto_refresh` between `2000ms` active polling and `0` idle).

---

## 5. Strict Guardrails for AI Agents

1. **Always pass `--no-interaction`** when invoking `usim:jobs`, `usim:screen --jobs`, or `usim:crud --jobs`.
2. **Never block Octane HTTP workers** waiting on LLM, AI image generation, video rendering, or heavy computation; always enqueue a `ShouldQueue` job composing `TracksUsimJob` via `$this->dispatchTrackedJob(...)`.
3. **Stay 100% vendor-first:** never copy `usim_jobs` migrations, `UsimJob`, `UsimJobTracker`, `TracksUsimJob`, or `InteractsWithTrackedJobs` into `app/` or `database/migrations/`.
4. **Never broadcast sensitive data** (prompts, LLM outputs, payloads, emails) in `UsimTopicChanged`; keep strictly Signal-then-Sync (`['topic', 'version']`).
5. **Never introduce trait collisions:** traits composed alongside `InteractsWithMasterDetail` + `InteractsWithTrackedJobs` MUST NOT redefine `postLoadUI`, `updateUI`, `subscribedTopics`, or `onRefresh`.
6. **Never queue `TrackedJobFinishedNotification` on a hardcoded non-default queue** (e.g. `emails`) where `usim.sh`'s default `queue:work` worker would stall delivery.
7. **Always keep email notifications opt-in** (`notify_email = false` by default) and assert behavior in Pest with `Bus::fake()` + `Notification::fake()`.
8. **Use `Button::enabled(bool)`**, not `Button::disabled(bool)` (`Button::disabled()` accepts zero arguments).
