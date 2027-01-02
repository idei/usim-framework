# Changelog

All notable changes to this package will be documented in this file.

The format is based on Keep a Changelog, and this project follows Semantic Versioning.

## [5.5.1] - 2027-01-02

### Fixed
- **Day-0 Architecture Map Assets & Web Installer Navigation (`DesignMapController::asset()`, `routes/design.php`, `design-map.blade.php`, `install-studio.{blade.php,js}`)**:
  - Added `/_usim/design/assets/{file}` streaming `ui-theme-tokens.css`, `ui-components.css`, `design-map.css`, and `design-map.js` directly from the package so `/design` never breaks with 404 assets on Day-0 before `vendor:publish --tag=usim-assets`.
  - Hid the `🗺 Architecture Map` topbar link (`#is-map-link`) in `/_usim/install` while in `Day-0 Setup` mode and revealed it automatically once installation transitions to `Day-2 Config`.

## [5.5.0] - 2027-01-02

### Added
- **Full Eloquent Stack Scaffolding from Scratch (`UsimCrudScaffoldCommand`, `EloquentStackRenderer`, `stubs/scaffolding/crud/{model,migration,seeder}.php.stub`)**:
  - Added `--with-stack=eloquent` to `php artisan usim:crud` to generate an Eloquent `Model` (`$table`, `$fillable`, `casts()`, `BelongsTo`/`BelongsToMany` methods), Laravel `Migration` (with column lengths, `nullable()`, `unique()`, `index()`, `foreignId()->constrained()`, and automatic pivot tables for `many(...)`), idempotent generic `Seeder` (`updateOrCreate`/`firstOrCreate`, FK resolution, `syncWithoutDetaching`), `DTO`, `RepositoryInterface`, `Eloquent*Repository`, `Service`, and UI layer in one command.
  - Added `app_path('Models')`, `database_path()`, `database_path('migrations')`, and `database_path('seeders')` to `ScaffoldHistoryManager::protectedRootDirectories()` so `--undo` cleans generated Eloquent artifacts and empty domain subdirectories safely.
- **Domain Parameter & `usim-map.yaml` Sync (`CrudDomainResolver`, `DesignMapStore::ensureFolder()`, `DesignMapStore::removeFolder()`, `ScaffoldHistoryManager`)**:
  - Added `--domain=` to `usim:crud` (StudlyCase normalization, equivalent to `<Domain>/<Screen>` prefix, conflict checking, singular/plural similarity warnings, mandatory for `--with-stack`), auto-registering new domains in `usim-map.yaml` (`folders:`) and reverting auto-registered domains on `--undo` (skipping `Testing/*`).
  - Added interactive domain selector in the `usim:crud` wizard and updated `CrudCommandLineSpec`, `ScaffoldCommandLineBuilder`, and `ScaffoldHelpBuilder`.
- **Extended `--fields` DSL (`FieldSpecificationParser`, `CrudFieldDescriptor`, `InputWidget`, `BelongsToWidget`)**:
  - Added `:min(N)` and `:pattern(...)` modifiers (supporting regex quantifiers `{m,n}` and grouping `(A|B)` inside `pattern(...)`), emitting `minlength`, `maxlength`, and `pattern` in `.layout.yaml` and array `regex:/.../u` validation rules in `UIRequest`.
  - Allowed `one(...)` and `many(...)` to reference Eloquent Model classes directly (e.g. `one(User)`, `many(Catalog/Tag)`), reusing an existing `Service` or auto-generating a `*LookupService` under `--with-stack=eloquent`.
- **Visual CRUD Field List Builder in Architecture Map (`/design`, `DesignMapScaffolder`, `design-map.{js,css}`)**:
  - Built an interactive row-based **Field List Builder** in the **Master-Detail CRUD** modal (supporting all stack drivers: `eloquent`, `json`, `session`, `memory`) with grouped types, row reordering, smart type/name inference, contextual option drawers (`image` aspect chips, `string` min/max/regex presets + `Unique`/`Index`, `BackedEnum` picker, `1:N`/`M:N` Model & Service picker), live CLI DSL preview, and `Raw DSL` toggle.
  - Exported pure JS helpers on `window.UsimDesignMapGraph`: `CRUD_FIELD_TYPE_GROUPS`, `CRUD_IMAGE_ASPECT_PRESETS`, `CRUD_PATTERN_PRESETS`, `getCrudFieldTypeCapabilities`, `suggestFieldTypeFromName`, `suggestRelationFieldName`, `serializeCrudFieldRow`, and `serializeCrudFieldsSpec`.
- **UML Class Diagram (`Classes`) & Relational Data Model (`Data Model` / ERD) Views (`/design`, `DesignDataModelExtractor`, `DesignMapScanner`, `DesignMapStore`, `design-map.{blade.php,js,css}`)**:
  - Added `DesignDataModelExtractor` to merge live DB schema introspection (`Schema::getColumns`, `getIndexes`, `getForeignKeys`) with Eloquent Model AST metadata (`$fillable`, `casts()`, relations) into `data_model` (`tables` + `relations`, including `is_pivot`, `is_system`, and `migrated` status).
  - Extended `DesignMapScanner` to extract property visibility (`public`/`protected`/`private`), full Eloquent Model metadata (`models` catalog), and `data_model` exposed via `/_usim/design/api/map`.
  - Added **`Classes`** (`computeClassDiagramLayout`) and **`Data Model`** (`computeDataModelLayout`) perspectives to the `/design` view switcher with 3-compartment UML class boxes (including Eloquent Models), UML inheritance/association/dependency edges, ERD table cards (`PK`/`FK`/`UQ`/`IX` badges), cardinality edge labels (`N:1`, `1:1`, `N:M`), `⚙ System Tables` toggle, and a dedicated ERD Table Inspector with **`↗ Open Model`** jump.

## [5.4.3] - 2026-12-31

### Added
- **Selection-Ready Enum Scaffolding (`UsimEnumScaffoldCommand`, `EnumScaffoldRenderer`, `stubs/scaffolding/enum.php.stub`, `UsimConfig`)**:
  - Added `php artisan usim:enum <Name> [--type=string|int] [--cases=...] [--package-stubs] [--force]` registered in `UsimServiceProvider` alongside `UsimConfig::$enumsNamespace` (`App\Enums`) and `UsimConfig::$enumsPath` (`app/Enums`).
  - Generates PHP `BackedEnum` classes with `label(): string` and `public static function options(): array` returning `[['value' => ..., 'label' => ...], ...]` directly compatible with `Select::options()` and `usim:crud` `enum(...)` fields.
- **Enums & Reusable Folders/Domains in Architecture Map (`/design`, `DesignMapScanner`, `DesignMapScaffolder`, `DesignMapStore`, `DesignMapController`, `DesignCodeLocator`, `design-map.{blade.php,js,css}`)**:
  - Extended `DesignMapScanner` to parse PHP `Enum_` declarations under `app/Enums` (backing type, cases, methods, folder/group metadata; vendor enums excluded) and emit `uses_enum` edges from property/constructor types, PHP attributes (`#[CrudField(type: 'enum', ...)]`), `Rule::enum(...)`, `::options()`, and case fetches (`ArticleStatus::DRAFT`).
  - Extended `DesignCodeLocator::parseFile()` to support `Enum_` nodes so double-clicking Enum cards, cases, or methods jumps straight to source lines.
  - Added `kind: 'enum'` in `DesignMapScaffolder` and the **🏷 Enum** palette action with a dynamic **Cases & Select Labels** builder (auto-filling `UPPER_SNAKE` case names and `value`), plus `Enums` topbar filter, `🏷 N Enum` contract pills, conditional `🏷 Domain Enums` Vertical Slice panel, Inspector case list + usage hints, and one-click Enum insertion chips in the `CRUD` and `DTO` modals.
  - Added normalized `folders` persistence in `usim-map.yaml` (`DesignMapStore` + `DesignMapController::saveLayout()`), a **Folders / Domains** sidebar panel (`+ New`, active-folder preselection, cleanup of empty declared folders), and a **Folder / Domain** selector + inline `+ New folder…` (StudlyCase normalization + similar-folder warnings) + live file/namespace preview across all artifact creation modals without creating empty directories in `app/`.
  - Exported pure JS helpers on `window.UsimDesignMapGraph`: `normalizeFolderName`, `findSimilarFolder`, `collectAvailableFolders`, `composeArtifactName`, `buildArtifactPreview`, `slugifyEnumCase`, and `suggestEnumValue`.

## [5.4.2] - 2026-12-31

### Fixed
- **Duplicate Web Install Prevention & Execution Lock (`InstallStudioController`, `install-studio.{blade.php,js,css}`)**:
  - Added a non-blocking exclusive file lock (`storage/framework/usim-install-web.lock`, returning HTTP `409 Conflict` on concurrent requests) in `InstallStudioController::apply()`.
  - Guarded `executeApply()` against concurrent clicks, disabled topbar action buttons while running, hid the `Run Install` button after successful completion (showing `Retry` only on failure), and added a Day-2 warning banner when explicitly opening `Run Full Install`.
- **Windows Temporary Server Cleanup & Active-Server Port Probing (`LocalWebSessionLauncher`, `InstallCommand`)**:
  - Launched PHP's built-in server directly with Laravel's router script (`vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`, single child process) so `Ctrl+C` on Windows no longer orphans a grandchild `php -S` process.
  - Registered `sapi_windows_set_ctrl_handler` on Windows (alongside `pcntl_signal` on Unix and `register_shutdown_function`) for clean temporary server teardown.
  - Added `LocalWebSessionLauncher::probeUsimInstallerServer()` (validating the freshly minted token against `/_usim/install/api/state`) and `findAvailableLocalPort()` so `usim:install --web` automatically picks the next free localhost port when another process/project occupies the default port instead of attaching to the wrong server.

### Added
- **Guided Post-Install Next Steps, Local Mail Driver Selector & One-Click Shutdown (`InstallPlanStateReader::runtimeStatus()`, `InstallEnvironmentManager::applyLocalMailDriver()`, `InstallWebStream`, `POST /_usim/install/api/shutdown`, `LocalWebSessionLauncher::printPostWebSessionNextSteps()`)**:
  - Added a **Local Email Delivery** selector in the execution modal (`Mailpit 127.0.0.1:1025` with live running badge vs `MAIL_MAILER=log` zero-dependency mode) persisted directly to `.env`.
  - Added an OS-aware **Next Steps** card in the post-install modal and a synchronized terminal summary on exit showing the exact copyable launch command (`.\usim.ps1 -OpenBrowser` / `./usim.sh --open-browser` / `php artisan serve`), a first-run RoadRunner download notice when `rr`/`rr.exe` is absent, Mailpit/Log status, and root sign-in info.
  - Added `POST /_usim/install/api/shutdown` and a **Finish & Stop Installer** button when running on the temporary installer server, stopping `php -S` cleanly and returning the terminal prompt ready to start the app.

## [5.4.1] - 2026-12-31

### Fixed
- **Web Installer Real CLI Subprocess Execution (`InstallStudioController`, `InstallWebCommandRunner`, `InstallPlan`)**:
  - Replaced in-process `Artisan::call('usim:install', ...)` inside HTTP requests (where `$app->runningInConsole()` was `false`, preventing `vendor:publish` for `usim-assets`, `usim-icons`, and Spatie `permission-config`, and reusing stale in-memory classes/config) with real CLI subprocess execution via `InstallWebCommandRunner` (`[PHP_BINARY, base_path('artisan'), 'usim:install', ...$plan->toCliArguments(force: $force), '--ansi']`) followed by `applyPlan()` and subprocess `usim:sync roles` / `usim:sync units`.
  - Tightened `InstallPlanStateReader::preflight()` so existing `config/usim.php` without `.usim-install-state.json` only counts as installed when `routes/web.php` contains `ui.catchall`, preventing false Day-2 mode on Day-0 setups.
  - Added full `try`/`catch` error handling and safe JSON parsing in `install-studio.js`, plus explicit error reporting in `InstallStudioController::syncAccessAndUnits()` instead of silently swallowing exceptions.

### Added
- **Live Terminal Feedback & Execution Console for `usim:install --web` (`InstallWebStream`, `LocalWebSessionLauncher`, `InstallCommand`, `install-studio.{blade.php,js,css}`)**:
  - Added file-backed `InstallWebStream` (`storage/framework/usim-install-web.log`) streamed in real time by `LocalWebSessionLauncher::serveUntilInterrupted()` (temporary server) and `LocalWebSessionLauncher::watchStreamUntilInterrupted()` (already-running local server), with clean `SIGINT`/`SIGTERM` handling and colored ANSI output in the terminal.
  - Added an **Execution Output** console panel in the right sidebar, live status/output rendering inside the execution modal, a `--force` option, and a **Run Full Install** button accessible in Day-2 mode.
- **Root User Credentials Configuration with Defaults (`InstallEnvironmentManager`, `ConfiguresRootEnvironment`, `InstallPlanStateReader`, `InstallStudioController`, `stubs/env.stub`)**:
  - Added `ROOT_USERNAME` persistence alongside `ROOT_FIRST_NAME`, `ROOT_LAST_NAME`, `ROOT_EMAIL`, and `ROOT_PASSWORD` in `InstallEnvironmentManager::promptAndPersistRootUserEnv()` and `stubs/env.stub`, plus `InstallEnvironmentManager::readRootUserDefaults()` / `InstallPlanStateReader::rootUserDefaults()` (never exposing plaintext passwords).
  - Added secure subprocess environment overrides (`USIM_INSTALL_ROOT_FIRST_NAME`, `USIM_INSTALL_ROOT_LAST_NAME`, `USIM_INSTALL_ROOT_USERNAME`, `USIM_INSTALL_ROOT_EMAIL`, `USIM_INSTALL_ROOT_PASSWORD`) consumed by `ConfiguresRootEnvironment`.
  - Added a **Root User Credentials** section in the Web Installer sidebar and a custom confirmation modal (replacing `window.confirm()`) pre-filled with current/default values, password show/hide toggle, **Reset Defaults**, and backend/frontend validation while allowing empty/default fields to keep defaults or auto-generate a secure 16-character password.

## [5.4.0] - 2026-12-31

### Added
- **Real-Time & Email Permission-Change Notifications (`UserPermissionsChanged`, `PermissionChangeNotifier`, `HandleUserPermissionsChanged`, `UserPermissionsChangedMail`, `StatusBar`, `SidebarMenu`)**:
  - Added domain event `UserPermissionsChanged` and `PermissionChangeNotifier` emitting diff-verified notifications whenever effective access changes in `UserMasterDetailService`, `RoleMasterDetailService`, `UnitWorkspaceService`, and `UnitRoleManagementService` (configurable via `usim.notifications.permissions_changed.{realtime,email}` / `USIM_NOTIFY_PERMISSIONS_REALTIME` / `USIM_NOTIFY_PERMISSIONS_EMAIL`).
  - Added `HandleUserPermissionsChanged` storing short-lived per-user versioned notices in `Cache`, broadcasting `UsimTopicChanged` on `user.{id}.permissions` (strictly authorized to the matching user in `UsimTopicChanged::registerDefaultChannel()`), and dispatching vendor-first `UserPermissionsChangedMail` (`usim::emails.permissions-changed`, EN/ES) via `UsimMailable::dispatchTo()`.
  - Added passive `tmr_permissions_sync` (`interval(0)`, `onFocus(5000)`, topic `user.{id}.permissions`) to `StatusBar` plus `onPermissionsUpdated` in `StatusBar` and `SidebarMenu`: refreshes Spatie permission cache and actor state, syncs `unit_menu`, `btn_debug_logs`, and `btn_debug_client_sim`, clears active `debug_client_context` overrides and closes unauthorized modals (e.g. `LogViewerDialog` / `ClientSimulatorDialog`) when `debug` or modal access is lost, redirects away from revoked screens to `homeScreen` with a warning toast, and rebuilds `SidebarMenu` `NavTree`.
- **Built-In `developer` Role & Root-Only Privilege Guards (`config/usim.php`, `InstallPlan`, `install-studio.js`, `UserMasterDetailService`, `UsersManager`, `UnitGovernancePolicy`)**:
  - Added default `developer` role (`priority: 3`, `home_screen: Home`, `permissions: ['home.access', 'debug']`) across blueprint config, `InstallPlan`, and `install-studio.js`.
  - Restricted assigning or revoking `developer` (and any role carrying `debug`, `manage.roles`, or `admin.roles_manager.access`) exclusively to `root` in `UserMasterDetailService` and `UsersManager` (preserving hidden privileged roles when non-root admins edit a user's regular roles), and marked `developer` as a reserved system role in `UnitGovernancePolicy`.

### Fixed
- **Root User Isolation & Non-Deletable Protection (`UserDetailDTO`, `UserMasterDetailService`, `UsersManager`, `UnitWorkspaceService`, `EloquentUserRepository`, `PhpFileUserRepository`, `InMemoryUserRepository`, `InteractsWithUsim`)**:
  - Hid `root` users from `UsersManager` lists/details/mutations and `UnitWorkspaceService` member lists/actions for all other users, tracked `UserDetailDTO::$isRoot` / `$state_selected_is_root` across operational unit switches, guarded `UsersManager::onRequestDelete()`, and blocked deleting `root` even by `root` itself across all 3 `UserRepositoryInterface` drivers and Eloquent's `deleting` hook in `InteractsWithUsim`.
- **Split Panel Local Collapse Handle Visibility (`resources/assets/js/components/split/index.js`, `resources/assets/css/components/split/index.css`)**:
  - Updated `UsimSplitComponent._syncDividerVisibility()` to hide the divider with `hide_divider_when_collapsed: true` only when the server collapsed an unused slot (`_isServerCollapsed()`), keeping the divider and collapse button visible (`opacity: 0.85; pointer-events: auto;` when `data-state="collapsed"`) when collapsed locally by the user, preventing `0px` saved widths in `_toggleCollapsed()`, and restoring collapsed panels on drag in `_startDrag()`.

## [5.3.0] - 2026-12-30

### Added
- **`ItemList` Live `selected_first` Ordering (`Idei\Usim\Components\ItemList`, `DesignComponentPalette`, `resources/assets/js/components/item-list/index.js`)**:
  - Added opt-in `selected_first` configuration (default `false`) and fluent `ItemList::selectedFirst(bool $selectedFirst = true)` setter (automatically supported in `.layout.yaml` via `selected_first: true`), plus a boolean `Selected First` toggle in the Layout Studio `item_list` inspector (`DesignComponentPalette`).
  - Updated `UsimItemListComponent._getDisplayItems()` to stably partition visible items into `[...selected, ...unselected]` on initial render, live selection toggles, async queries, and dynamic updates—preserving original relative order within each group and keeping `keep_selected_visible` pinned selections grouped at the top during searches.

### Changed
- **`RolesManager` Permissions List (`packages/idei/usim/src/Screens/Admin/roles-manager.layout.yaml`)**:
  - Enabled `selected_first: true` on `lst_permissions` so active role permissions appear first and reorder live on click, while preserving priority ordering on the left roles list (`lst_items`).

## [5.2.0] - 2026-12-30

### Added
- **Two-Axis `ClientContext` Protocol (`Idei\Usim\DTOs\ClientContext`, `ClientContextHolder`, `ViewportSizeClass`, `Orientation`, `InputMode`, `shared/client-context.js`)**:
  - Added `X-USIM-Client-Context` request header (plain JSON or `b64:<base64>`, bounded to 4 KB with safe fallback defaults) reporting `platform`, Material 3 two-axis classes (`width_class` + `height_class`, with `viewport_class` alias), `orientation` (`portrait` | `landscape`), `input_mode` (`pointer` | `touch` | `gamepad` | `xr_controller`), `locale`, validated IANA `timezone`, and extensible `capabilities` including passive `hardware` detection (`camera`, `microphone`, `code_scanner`, `geolocation`, `motion`, `pedometer`, `passkeys`, `nfc`, `push_notifications`, `wake_lock`, `share`, `clipboard`, `haptics`).
  - Bound `ClientContext` as a request-scoped container dependency (`UsimServiceProvider`) cleared in `PrepareUIContext::handle()` and Octane's `RequestReceived`.
  - Exposed convenience helpers on `Screen`: `clientContext()`, `isCompactWidth()`, `isMediumWidth()`, `isExpandedWidth()`, `isCompactHeight()`, `isPortrait()`, `isLandscape()`, `isTouch()`, `clientTimezone()`, and `hasHardware()`.
- **Device-Persistent `local_*` Storage Variables (`HandlesScreenProperties`, `PrepareUIContext`, `ui-renderer.js`)**:
  - Added `local_*` (and `local_*_crypt`) Screen property persistence alongside `store_*`: transmitted in the same `X-USIM-Storage` header and routed by prefix on the client (`local_*` → `localStorage` with cross-tab `storage` event sync; `store_*` → `sessionStorage`), keeping `store_token*` isolated per tab and maintaining backward-compatible fallback between `local_theme`/`local_lang` and `store_theme`/`store_lang`.
- **Safe Dynamic Orientation Switching & Opt-In Lazy `_client_context` Rebuilds (`Screen`, `Container`, `ScreenSnapshotManager`, `ComponentIdGenerator`, `ComponentDiffer`, `UIEventController`, `InteractsWithMasterDetail`)**:
  - Added virtual-keyboard-safe orientation tracking in `shared/client-context.js` (`screen.orientation.type` + `visualViewport`/`activeElement` guard + 200 ms debounce + `AbortController`) emitting `_usim_client_context_changed` with unsaved `_dirty_values`.
  - Extended `v5.1.1`'s lazy snapshot invalidation pattern (`_locale`) with opt-in `_client_context` (`Screen::$responsiveContextDimensions`), resetting only the rebuilt context via `ComponentIdGenerator::resetContext()`, preserving `state_*` and active modals, migrating editable component values by `name`, protecting `InteractsWithMasterDetail` `editing` mode from `hydrateDetailFields()`, and emitting `_replace: true` in `ComponentDiffer` whenever a component ID changes `type`.
- **System Theme Support & Anti-FOUC Bootstrap (`app.blade.php`, `ui-renderer.js`, `content-render.js`)**:
  - Added `'system'` to `SUPPORTED_USIM_THEMES` (resolving via `prefers-color-scheme`, preserving `'dark'` as the default, exposing `USIM_THEME.getPreference()` and `data-theme-preference`).
  - Added inline `<head>` bootstrap in `usim::app` to eliminate light/dark FOUC before first paint.
- **Layout Studio Portrait ↔ Landscape Simulation & Testing Harness Extensions (`design.blade.php`, `design-studio.{js,css}`, `DesignStudioController`, `DesignPreviewCompiler`, `ScreenTestHarness`, `UiScenario`, `UiMemoryRenderer`)**:
  - Added Portrait ↔ Landscape toggle (`390×844` ↔ `844×390` Mobile, `768×1024` ↔ `1024×768` Tablet) and simulated `client_context` forwarding to `DesignPreviewCompiler::compileSlot()`.
  - Added `withClientContext()` / `rotate()` to `ScreenTestHarness`, `withClientContext()` / `switchClientContext()` / `withHeader()` / `meta()` to `UiScenario`, and full `RESERVED_KEYS` + cascading `parent: null` / `_replace: true` handling to `UiMemoryRenderer`.
- **Vendor-First Debug Client Context Simulator & Visual Viewport Frame (`Idei\Usim\Screens\Debug\ClientSimulatorDialog`, `StatusBar`, `ComponentIdGenerator`, `shared/client-context.js`, `split/index.js`, `ui-renderer.js`, `ui-components.css`)**:
  - Added `btn_debug_client_sim` in `StatusBar` strictly gated by `self::requirePermission('debug')` (with amber `.is-simulating` pill showing the active profile) and registered `ClientSimulatorDialog` in `ComponentIdGenerator::BUILTIN_CONTEXTS`.
  - Added `ClientSimulatorDialog` modal with 1-click presets (`Real Device`, `Phone Portrait`, `Phone Landscape`, `Tablet`, `Desktop`, `Kiosk / TV`), `platform`/`width_class`/`height_class`/`orientation`/`input_mode`/`timezone` controls, `theme`/`language`/`dir` (`LTR`/`RTL`), `reduced_motion`/`high_contrast`, 10 simulated `capabilities.hardware` toggles, and a read-only JSON inspector for effective `X-USIM-Client-Context` + redacted `local_*` vs `store_*` storage (`•••redacted•••`).
  - Added tab-scoped `sessionStorage` override (`usim_debug_client_context_override`), `debug_client_context` protocol directive (`set`/`clear`), automatic cleanup on logout (`clear_auth`) or non-debug `StatusBar` render, centered emulated device viewport frame (`390×844`, `580×380`, `768×1024`, `820×460`, `844×390`) with mirrored compact responsive CSS rules, and `UsimSplitComponent` integration via `USIM_CLIENT_CONTEXT.getEffectiveViewportSize()` + `usim:client-context-changed`.
  - Added EN/ES package translations (`lang/{en,es}/screens/debug/client_simulator_dialog.php`, `lang/{en,es}/screens/status_bar.php`) and `debug_client_context` meta-key support in `UiMemoryRenderer.php.stub`.

### Fixed
- **Octane / RoadRunner Request Isolation (`UsimServiceProvider`, `PrepareUIContext`, `Screen`, `AbstractLayout`, `TranslationResolver`)**:
  - Cleared `Screen::$currentIncomingStorage`/`$currentQueryParams` (`Screen::resetRequestContext()`), `AbstractLayout::$currentLayout`/`$activeHostScreen` (`AbstractLayout::resetRequestState()`), `UsimEventDispatcher`, and `TranslationResolver::$contextClass` (`TranslationResolver::clearContext()`).
  - Updated `UsimServiceProvider` to register a `static` `RequestReceived` listener that resets static holders and calls `$event->sandbox->forgetInstance(ClientContext::class)` without invoking `$this->app->setLocale()` (preventing premature `LocaleUpdated` dispatch before Octane's `FlushLocaleState` / `GiveNewApplicationInstanceToLogManager`, which triggered `Target class [config] does not exist` soft worker errors on Request #2 in RoadRunner).
- **Protocol & Frontend Overlay Bugs (`ScreenLifecycleOrchestrator`, `HandlesNavigation`, `AbstractLayout`, `ui-renderer.js`, `ui-components.css`, `content-render.js`, `carousel`, `image-crop-editor`, `uploader`)**:
  - Emitted `agent_context` for screens wrapped in `AbstractLayout` and registered `agent_context` in `SPECIAL_UI_KEYS`.
  - Unified `abort` payloads to include canonical `code` alongside backward-compatible `status_code`.
  - Fixed toast `z-index` stacking above uploader/dropdown/crop/carousel overlays (`>= 20000`) and removed trapping `z-index: 1200` on `#modal-root`.
  - Fixed SVG `maskImage` updates on `usim:theme-changed`, added `CarouselComponent.destroy()`, cleaned up `ImageCropEditor` `window` listeners in `close()`, fixed `Uploader` Escape check for `.crop-editor-overlay`, added `popstate` handler for SPA `navigate`, and switched `handleUIUpdate()` lookups to `O(1)` `Map` resolution.

## [5.1.1] - 2026-12-30

### Changed
- **Locale-Aware Lazy Snapshot Invalidation (`Idei\Usim\Support\Lifecycle\ScreenSnapshotManager`, `Container`, `AbstractLayout`, `ComponentDiffer`)**:
  - Added internal `$snapshotLocale` tracking on `Container` (`setSnapshotLocale()` / `getSnapshotLocale()`) and stamped `_locale` strictly inside cached server snapshots (`ScreenSnapshotManager::cacheSnapshot()`), stripped defensively in `ScreenSnapshotManager::stripSnapshotMetadata()`, `Container::deserialize()`, and `ComponentDiffer::INTERNAL_KEYS` so it never leaks into client JSON payloads.
  - Routed `AbstractLayout::persistLayoutState()` through `$this->cacheScreenSnapshot()` so persisted layout snapshots always retain `_locale` metadata.
  - Updated `ScreenSnapshotManager::resolveCachedSnapshot()` to detect locale mismatches lazily on read, rebuilding the UI component tree in `app()->getLocale()` **without clearing `ui_screen_state:*` (`state_*`)**, and naturally invalidating inactive cached screens on next visit.
- **Clean Language Switching Without `?reset=true` (`SidebarMenu`, `HandlesPackageShellActions`, `stubs/screens/{MenuStub,SidebarMenu,Concerns/HandlesShellActions}.php.stub`)**:
  - Added `buildCurrentRedirectUrl()` (stripping any stale `reset` query parameter) alongside `buildResetRedirectUrl()`.
  - Updated `onChangeLang()` in `SidebarMenu` and shell stubs to stop dispatching `event(new UsimEvent('reset_screen'))` and stop appending `?reset=true`, eliminating double rebuilds during the event POST + reload GET while preserving `state_*` and active modal stacks across language changes.

### Fixed
- **Dynamic `<html lang>` Synchronization (`resources/views/app.blade.php`, `resources/assets/js/ui-renderer.js`)**:
  - Replaced hardcoded `<html lang="es">` with `<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">`.
  - Added `normalizeUsimLanguage()`, `setDocumentLanguage()`, and `applyPersistedLanguageFromStorage()` in `ui-renderer.js` so `document.documentElement.lang` stays synchronized on bootstrap, storage sync, screen load, and `handleLanguageChange()`.

## [5.1.0] - 2026-12-29

### Added
- **Vendor-First Debug Log Viewer (`Idei\Usim\Services\Debug\ApplicationLogService`, `Idei\Usim\Screens\Debug\LogViewerDialog`)**:
  - Added `ApplicationLogService` with safe `.log` discovery inside `storage/logs/` (`laravel.log` prioritized, then newest mtime), strict path-traversal rejection, bounded 2 MB EOF tail reading (Octane-safe), Monolog and heuristic unstructured log classification (stack traces inherit parent level), XSS-escaped colorized HTML rendering, level summary counters, and in-place truncation (`flock` + `ftruncate`).
  - Added `LogViewerDialog` modal screen (registered in `ComponentIdGenerator::BUILTIN_CONTEXTS` and gated strictly by `self::requirePermission('debug')` with `Visibility::PUBLIC` so `usim:discover` does not create a redundant screen-access permission).
  - Includes dynamic file selector (`sel_log_file`), level filter (`sel_log_level`), last-N lines selector (`sel_log_lines`: 50/100/200/500/1000), auto-refresh switch (`chk_auto_refresh`) + interval selector (`sel_refresh_interval`: 2s/5s/10s/30s/60s) backed by `UI::timer('tmr_auto_refresh')`, manual refresh, and inline clear confirmation banner (`cnt_clear_confirm`).
- **`StatusBar` Debug Logs Trigger (`Idei\Usim\Screens\StatusBar`)**:
  - Added `btn_debug_logs` in the right section of `StatusBar`, visible only when `self::requirePermission('debug')` passes and kept in sync across `postLoadUI()`, `onLoggedUser()`, `onUserLoggedOut()`, `onUnitChanged()`, and `onUnitsWorkspaceUpdated()`.
  - Opens `debug/log-viewer-dialog` resolved via `ScreenRootRegistry` with fallback to `LogViewerDialog::class`.
- **`debug` Permission & Security Boundaries (`config/usim.php`, `InstallPlan`, `UnitGovernancePolicy`, `DevicesPolicyConfig`, `stubs/lang/{en,es}/permission.php`)**:
  - Added the `debug` permission to default `permissions`, assigned initially only to `root`, mapped in `InstallPlan::buildArchitectureModel()`, and added EN/ES translations.
  - Added `'debug'` to `UnitGovernancePolicy::UNCONDITIONALLY_FORBIDDEN_PERMISSIONS` and `DevicesPolicyConfig::DEFAULT_FORBIDDEN_PERSONAL_SCOPES` so neither self-managed unit admins nor personal delegated devices can grant/use it.
- **Package Translations & Light/Dark Styling**:
  - Added `lang/{en,es}/screens/debug/log_viewer_dialog.php` and `lang/{en,es}/screens/status_bar.php`.
  - Added `.usim-statusbar-logs-btn` and `.usim-log-viewer-*` styles with calibrated light and dark palette contrast in `resources/assets/css/ui-components.css`.

## [5.0.0] - 2026-12-29

### Breaking Changes
- **Relicensed to GNU AGPLv3 + Dual Commercial Licensing (`AGPL-3.0-or-later`)**:
  - Replaced `MIT` with **`AGPL-3.0-or-later`** in `composer.json` and `LICENSE.md` under the institutional copyright of **Instituto de Informática (IDEI), Facultad de Ciencias Exactas, Físicas y Naturales (FCEFyN) — Universidad Nacional de San Juan (UNSJ)**.
  - Added bilingual governance documents: `COMMERCIAL_LICENSE.md` (dual/commercial licensing for proprietary or closed SaaS use), `TRADEMARK.md` (brand & logo protection requiring forks to rename and drop institutional emblems), and `CLA.md` (Contributor License Agreement).
- **Raised Minimum Platform Requirements (`composer.json`)**:
  - Narrowed PHP constraint to **`~8.5.0`** (PHP 8.5.x; 8.6.x is not yet targeted).
  - Raised `illuminate/console`, `illuminate/filesystem`, `illuminate/support`, and `illuminate/contracts` to **`^13.0`** (Laravel 13+).

### Added
- **Bilingual Legal & Terms Updates (`lang/{es,en}/screens/auth/legal_terms.php`, `stubs/resources/legal/terms.{es,en}.md`)**:
  - Updated Terms & Conditions in Spanish and English (dated December 2026) with explicit IDEI — FCEFyN — UNSJ ownership, current `@username` & inline OTP registration terms, GNU AGPLv3 + Commercial Dual Licensing, trademark rules (`TRADEMARK.md`), and external contributor terms (`CLA.md`), using clean `<<<'MD'` nowdoc syntax in package language files.
- **Official Project Creator Workflow**:
  - Documented `composer create-project idei/usim-project Project` as the recommended starting command for fresh Laravel 13+ / PHP 8.5.x USIM projects.
- **Right-Aligned Guest Auth Buttons (`stubs/screens/MenuStub.php.stub`, `stubs/tests/Feature/HomeMenuScreenTest.php.stub`)**:
  - Added `btn_login` (`style('secondary')->size('small')`) and `btn_register` (`style('primary')->size('small')`) directly inside `menu_right_section` with `justifyContent(JustifyContent::END)`, hiding `user_menu` for guests and toggling visibility cleanly via `syncAuthControls()` across initial load, `postLoadUI()`, `onLoggedUser()`, and `resetToGuestState()`.

### Changed
- **Documentation & Upgrade Alignment (`README.md`, `docs/GETTING_STARTED.md`)**:
  - Updated platform requirements, installation instructions, and license section to reflect `v5.0.0`, Laravel 13+, PHP 8.5.x, and `AGPL-3.0-or-later` dual licensing.

### Added (v4.10.0)
- **Unified `usim:extend` Evolution (`UserProfileSurfacePatcher`, `UserDetailExtensionInterface`, `UpdatePersonalDataRequest`, `admin:users-manager`)**:
  - Extended `--fields` DSL in `FieldSpecificationParser` / `CrudFieldDescriptor` / `InputWidget` / `ModelAndMigrationFieldPatcher` / `RequestPhpFieldPatcher` with length (`string(13)`, `email(120)`, `tel(20)`, etc.) and trailing constraints (`:unique`, `:index`), omitting `->default('')` on non-nullable unique string columns and emitting `maxlength` + `max:N` + `unique:<table>,<col>`.
  - Added `--on-register=`, `--in-users-manager=`, `--with-request`, `--profile-fields=`, and `--test` support for `auth:register` and `admin:users-manager` in `usim:extend` (all recorded atomically in one `usim:extend --undo` transaction).
  - Added optional `Idei\Usim\Contracts\UserDetailExtensionInterface` (`detailFieldsFor()`, `searchUserIds()`), `UserDetailDTO::$profile`, `cnt_extended_profile` container slot + mirror hooks (`afterHydrateDetail()`, `afterResetDetail()`, `afterSaveDetail()`) in `Idei\Usim\Screens\Admin\UsersManager`, and automatic DI binding for `App\Services\Account\UserProfileUsersManagerExtension` in `UsimServiceProvider`.
  - Updated `FieldTargetContextResolver` to detect `UpdatePersonalDataRequest` from `onSavePersonalData(...)`.
- **OTP Testing Helper (`verifyEmail()`)**:
  - Added `verifyEmail(string $inputName, string $email)` to `Idei\Usim\Testing\ScreenTestHarness`, `tests/Support/UiScenario.php`, and `stubs/tests/Support/UiScenario.php.stub` to streamline inline email OTP verification tests via `Mail::fake()` and `EmailVerificationCodeMail`.
- **AI Reference Documentation (`USER_EXTENSION_AI_REFERENCE.md`)**:
  - Added `docs/USER_EXTENSION_AI_REFERENCE.md` (linked from `docs/README.md`, `docs/usim_context_prompt.md`, and `.agents/rules/usim-framework-rules.md`) providing a compact decision matrix, CLI playbook, extension hooks, and guardrails for extending user fields and registration.

### Added (v4.9.0)
- **Vendor-First Declarative `Registered` Waiting Screen (`Idei\Usim\Screens\Registered`, `registered.layout.yaml`, `lang/{en,es}/screens/registered.php`)**:
  - Replaced the imperative `App\UI\Screens\Registered` stub (`Registered.php.stub`) with a declarative, Layout Studio–compatible vendor-first screen (`Idei\Usim\Screens\Registered` + sibling `registered.layout.yaml` + package EN/ES translations including `message_single_unit` and `notice_single_unit` copy when units are disabled).
  - Gated `Registered::isFeatureEnabled()` so the screen is hidden from menus and returns HTTP `404` whenever registration approval is not configured (`! usesLobby() && default_registering_role !== 'registered' && ! isset(roles['registered'])`).
  - Registered `auth:registered` in `VendorScreenExtendGenerator` so apps can override the waiting screen on demand via `php artisan usim:extend auth:registered`.
- **Extensible Modular Installer Architecture (`InstallFeatureDescriptor`, `InstallFeatureRegistry`, `InstallPlan`, `InstallConfigPatcher`)**:
  - Added declarative `InstallFeatureRegistry` modeling built-in capabilities (`units`, `registration_approval`, `devices`, `i18n_management`, `invitations`, `username`) and supporting future capabilities registered programmatically or under `config('usim.install.features')`.
  - Added immutable serializable `InstallPlan` DTO deriving `.env` variables, live config, clean `units.structure`, `roles`, and `permissions` strictly from active features (including optional custom `--roles=` and `--permissions=`), plus smart context-aware `@username` defaults (`true` by default for collaborative invitation-based units, `false` otherwise).
  - Added tokenizer-based `InstallConfigPatcher` to surgically update `env()` defaults, `default_registering_role`, `units.structure`, `roles`, and `permissions` in published `config/usim.php` while preserving comments and valid PHP syntax; treated `permissions` as an owned key in `SeedAccessControl::loadUsimConfig()`.
- **Implicit Single-Unit Mode & Feature Flags in `php artisan usim:install` (`InstallCommand`, `InstallUserPolicyConfigurator`, `InstallWorkflowBuilder`)**:
  - Added `--user-mode=none|single|institutional|collaborative` (`none`/`single` sets `USIM_UNITS_ENABLED=false` with only system unit `main` while **always preserving `permission.teams = true`** in Spatie).
  - Added `--with-approval`/`--without-approval`, `--with-devices`/`--without-devices`, `--with-device-api-keys`/`--without-device-api-keys`, `--with-personal-devices`/`--without-personal-devices`, `--with-i18n-management`/`--without-i18n-management`, `--with-invitations`/`--without-invitations`, `--roles=`, and `--permissions=` flags alongside interactive guided defaults.
  - Added `policy.resolve-install-plan` step to `InstallWorkflowBuilder` immediately after `bootstrap.publish-icons` and before `scaffold.install-screens` so features and roles resolve before scaffolding, seeding, and discovery.
- **Devices v2: Headless IoT API Keys & Personal Delegated Devices (`DevicesPolicyConfig`, `DeviceApiKeyService`, `PersonalDeviceService`, `DeviceDelegatedContext`, `AuthenticateUsimDevice`, `PersonalDevicesDialog`)**:
  - Added defensive migration `0002_01_06_000002_add_v2_columns_to_devices_table.php` and full 3-driver repository parity (`eloquent`, `file`, `memory`) for `provisioning_mode` (`pairing` | `api_key`), `scope` (`institutional` | `personal`), `owner_user_id`, `api_key_prefix`, SHA-256 `api_key_hash`, `api_key_expires_at`, `api_key_last_used_at`, `delegated_scopes`, and `paired_by_user_id`.
  - Added `DeviceApiKeyService` (issue, rotate, revoke, hashed authentication with expiry & `last_used_at` tracking) and `usim.device[:role_or_scope]` middleware (`AuthenticateUsimDevice`) supporting `X-API-Key`, `X-USIM-API-Key`, and `Authorization: Bearer` for headless IoT devices.
  - Added `PersonalDeviceService` (self-pairing and caregiver/admin assisted pairing with `paired_by_user_id` audit trail, PIN pre-validation preventing orphan devices, per-user cap, and forbidden-scope filtering stripping `admin.*`, `manage.roles`, `auth.change_email`, `auth.change_password`, `auth.delete_account`).
  - Added scoped delegated identity in `PrepareUIContext`, `DeviceSecurityGuard`, `DeviceDelegatedContext` (Octane-safe reset on `RequestReceived`), and `SpatieScreenAuthorizer` so personal devices act as their human owner strictly within `delegated_scopes` without allowing `root` to bypass forbidden/unscoped permissions.
  - Enhanced `DevicesManager` (`sel_scope`, `sel_provisioning_mode`, `sel_owner_user`, API key generation/rotation/revocation panel), added vendor-first declarative `PersonalDevicesDialog` wired into `Profile` (and extendable via `usim:extend auth:personal-devices`), added `User::personalDevices()` in `InteractsWithUsim`, and updated `DevicePairingScreen` to redirect personal devices to `/home`.
- **Local Web Installer & Live Actors/Devices/Use-Cases Modeler (`php artisan usim:install --web`, `/_usim/install`, `InstallStudioController`, `InstallPlanStateReader`, `LocalWebSessionLauncher`)**:
  - Added local-only interactive web studio at `/_usim/install` (reusing `EnsureLocalDesignSession` with cookie `path: '/'`, streaming its CSS/JS directly from the package so it works on Day-0 before `vendor:publish`).
  - Added 4 archetype presets (*Simple App*, *Collaborative Teams*, *Institutional + Approval*, *IoT & Assistive Devices*), preflight badges, live UML-style Actors / System Use-Cases / Devices diagram (highlighting `Registered` only when approval is active and dashed delegation links for Personal Devices), palette actions (`+ Actor`, `+ IoT Device`, `+ Personal Device`, `+ Use Case`, `Connect`), Inspector permission matrix, `.env` preview, and reproducible CLI command output.
  - Added Day-2 **`🧩 Access & Features`** link in `/design` topbar opening `/_usim/install?mode=day2` to evolve features, roles, devices, and permissions post-install.
  - Added `InstallPlan::toCliCommand()`, `toArtisanArguments()`, and `toUseCaseDiagram()`, plus shared `LocalWebSessionLauncher` for temporary localhost server auto-start.

### Changed (v4.9.0)
- **Zero-Copy `Registered` & Config Blueprint Updates (`InstallAppScaffoldingManager`, `config/usim.php`, `LoginScreenTest.php.stub`, `test-install-command.sh`)**:
  - Stopped cloning `App\UI\Screens\Registered` and its `lang/*/screens/registered.php` stubs during `usim:install`; updated package/app `config/usim.php` and `LoginScreenTest.php.stub` to reference `Idei\Usim\Screens\Registered` (auto-skipping the approval redirect test when `Registered::isFeatureEnabled()` is `false`).
- **Backwards Compatibility**:
  - Kept `InstallUserPolicyConfigurator::resolveFromCommand()` / `apply()`, `--no-interaction` defaults without explicit flags, and 16-argument `InstallWorkflowBuilder::build()` calls 100% backwards-compatible.

### Fixed (v4.8.5)
- **Fix Vertical Slice DTO/Provider Card Text Clipping (`design-map.css`, `design-map.js`)**:
  - Removed the rigid `height: 128px` on `.usim-dm-node.is-slice-aux-card` (replaced with `min-height: 128px`) and added `flex-shrink: 0` on all text children inside aux cards (`.usim-dm-node-head`, `.usim-dm-node-title`, `.usim-dm-node-sub`, `.usim-dm-slice-aux-item`, `.usim-dm-slice-aux-more`, `.usim-dm-slice-aux-footer`) with explicit `line-height` values so Flexbox never compresses text vertically.
  - Added `computeSliceAuxCardHeight(itemCount, hasFooter)` and computed dynamic uniform card heights per panel in `computeVerticalSliceLayout()`, applying `card.style.height = `${node.height}px`` during DOM rendering so cards, panel containers, and SVG connectors stay aligned.
- **Fix `Free` Mode Persistence, Auto-Save, Viewport Preservation & Topbar Visibility (`design-map.blade.php`, `design-map.css`, `design-map.js`)**:
  - Reorganized the Architecture Map topbar into two compact rows with a sticky right action cluster (`.usim-dm-topbar-group.is-sticky-right`) containing zoom controls, `● Unsaved`, save status (`Saving…` / `✓ Saved` / `Save failed`), and `💾 Save` so the save control stays visible across 1280–1920px viewports.
  - Added debounced auto-save (`AUTO_SAVE_DELAY_MS = 700`), serialized in-flight saves (`isSaving`/`pendingSave`/`changeSeq`), and `flushPendingSave()` guards before rescanning (`↻`), returning from Screen Designer (`← Back to Architecture Map`), and backend scaffolding (`POST /scaffold`), plus a `beforeunload` warning when unsaved changes remain.
  - Tracked `state.freeViewport` separately from structured perspectives' `fitToView()` so switching to `Free` restores the saved viewport when `has_saved_map` is true, and synced `state.manualStores` coordinates when dragging manual datastore nodes or groups.

### Changed (v4.8.5)
- **Free Mode 24px Snap-to-Grid & 8 Connection Ports (`design-map.js`, `design-map.css`, `DesignMapStore`, `DesignMapController`)**:
  - Added `GRID_SIZE = 24` and `snapToGrid()` (enabled by default in `Free` mode, toggleable via `🧲 Snap` persisted in `localStorage` key `usim_dm_snap_to_grid`, bypassed while holding `Alt`) across node drags, expanded/collapsed group drags, and auto-layout; synchronized `.usim-dm-stage` radial-gradient dot grid `backgroundSize`/`backgroundPosition` with `state.viewport`.
  - Added 8 uniform node connection ports (`top-1`, `top-2`, `right-1`, `right-2`, `bottom-1`, `bottom-2`, `left-1`, `left-2`), outward-normal cubic Bézier routing (`computePortEdgePath()`), collision-minimizing port assignment (`assignEdgePorts()`), subtle hover/connect-mode port handles (`.usim-dm-node-port`), Free-mode edge Inspector `Source Port` / `Target Port` selectors, and `edge_ports` persistence in `usim-map.yaml`.

### Fixed (v4.8.4)
- **Eliminate Phantom Vendor `Auth` Swimlane & Vendor-Only Synthetic Nodes in Architecture Map (`DesignMapScanner`, `design-map.js`)**:
  - Annotated synthetic built-in datastores (`datastore:db:default`, `datastore:store:{files,session,memory}`) and `provider:usim_repositories` with `meta.synthetic` and `meta.vendor_only` so `Vendor: Hidden` suppresses synthetic infrastructure nodes that have no linked app classes.
  - Added `isSyntheticVendorOnly()` and `isNodeHiddenByVendorMode()` and passed `{ vendorMode, showTesting }` into `resolveNodeDomain()`, `computeContractsMetadata()`, `computeLayeredMatrixLayout()`, and `listAvailableDomains()` so vendor callers (e.g., `Idei\Usim\Services\Auth\*`) never leak an `Auth` domain onto app/shared datastores when `vendor_mode === 'hidden'`.
  - Added `pickDefaultSliceDomain()` to prioritize `'Core'` explicitly over alphabetically earlier domains when opening Vertical Slice, and added `ensureValidSliceTarget()` to revalidate the slice target whenever `vendor_mode` or `show_testing` toggles.
- **Fix i18n Canvas Desync After Save (`DesignSaveOrchestrator`, `PhpArrayFileExporter`, `DesignTranslationCatalog`, `DesignLangPatcher`, `DesignStudioController`, `design-studio.js`)**:
  - Added `invalidatePhpCaches()` in `DesignSaveOrchestrator` calling `clearstatcache(true, $path)`, `opcache_invalidate($path, true)`, and clearing Laravel's in-memory translator loaded cache (`$translator->setLoaded([])`) on both `save()` and `undoLast()`; also invalidated OPcache on `PhpArrayFileExporter::write()` / `load(..., fresh: true)` and `DesignStudioController::codeTarget()`.
  - Added monotonic `previewSeq` and `AbortController` cancellation (`cancelPendingPreview()`) in `design-studio.js` so stale out-of-order `/preview` responses never overwrite newer canvas state.
  - Added `commitActiveInspectorInput()` before opening the Diff modal, triggering `Ctrl+S`, and saving; `performSave()` now cancels pending previews and awaits a fresh `refreshPreviewNow()` after clearing `translationDrafts`.

### Changed (v4.8.4)
- **Vertical Slice UX Redesign (`design-map.js`, `design-map.css`)**:
  - Routed forward skip-column edges (`|toCol - fromCol| > 1`) through an upper corridor (`bypassY`) in inter-column gutters so lines never cross over intermediate cards (e.g., `1. Presentation → 3. Application` clears `2. Boundary`).
  - Split the bottom rail into two distinct labeled panels (shown only when non-empty): **`📦 Data Contracts (DTOs)`** (listing fields and a `Used by:` layer footer) and **`🔌 Dependency Wiring (Providers)`** (showing readable `Interface → Implementation` bindings filtered to visible slice nodes).
  - Hid auxiliary DTO/Provider wires by default in Vertical Slice to eliminate overlapping labels; hovering a DTO/Provider card or clicking/hovering a card's `📦 N DTO` / `🔌 N DI` badge reveals staggered dashed links (`auxLaneY`), alongside a `📦 Show DTO links` toggle button.
  - Updated the Slice banner with plain-language counts (`classes · DTOs · providers · links`) and an `L → R` flow tooltip.
- **Documentation (`USIM_ARCHITECTURE_MAP_*`, `USIM_DESIGN_STUDIO_*`, `usim_context_prompt.md`)**:
  - Updated human and AI reference guides to document `vendor_only` synthetic node suppression, `Core`-first Vertical Slice selection & revalidation, skip-column upper corridor routing, split DTO/Provider panels with hover/click reveal & `Show DTO links` toggle, and OPcache/translator invalidation + sequenced post-save preview refreshes.

### Fixed (v4.8.3)
- **Local Editor CLI Execution & Honest Deep-Link Toasts (`DesignEditorLinker`, `DesignMapController`, `design-studio.js`, `design-map.js`, `design-studio.css`, `design-map.css`)**:
  - Updated `DesignEditorLinker::open()` in `auto` mode to look up local editor CLI binaries (`code`, `code-insiders`, `cursor`, `windsurf`, `antigravity`, `phpstorm`, `idea`, `subl`) via `ExecutableFinder` (handling Windows `PATH`/`PATHEXT`) and invoke them directly with `Process` argv arrays so paths with spaces and Windows drive letters are safe; quoted compound `{path}:{line}:{column}` placeholders in `runShellCli()`.
  - Reused `DesignScreenCatalog::extractRelativePath()` in `DesignMapController::openCode()` for Windows case-insensitive boundary checks.
  - Updated frontend protocol launches to defer anchor removal, forward `usim:open-editor-url` from `#dm-designer-frame` via same-origin `postMessage`, and show an interactive `info` toast (`Launching <scheme>://…` with clickable `Open in IDE` link, `Copy path` button, and dismiss control) instead of claiming `Opened …` when falling back to URL deep-links.
- **`i18n: auto` Editing in Layout Studio Inspector & Inline Editor (`TranslationAutoHydrator`, `DesignTranslationCatalog`, `DesignStudioController`, `design-studio.js`, `design-studio.css`)**:
  - Exposed `schemaForComponentClass()`, `candidatePathsForAttribute()`, and `resolveMatchingRelativePath()` on `TranslationAutoHydrator` and reused them in `DesignTranslationCatalog` (`isAutoI18n()`, `autoKeysForAst()`, `entriesForAst()`, `buildUsageIndex()`, and `applyDraftTexts()` / `applyDraftsToNode()`).
  - Exposed `i18n.auto_mode` and `i18n.auto_keys` in `GET /_usim/design/api/document`; updated `design-studio.js` to render per-locale editors with an `auto` badge for auto-hydrated fields, offer `+ Bind translation key` on empty unmapped fields, and route inline canvas edits (`F2` / *Edit text*) into `translationDrafts` for auto-hydrated keys.
- **Resizable Side Panels in Layout Studio & Architecture Map (`design.blade.php`, `design-map.blade.php`, `design-studio.css`, `design-map.css`, `design-studio.js`, `design-map.js`)**:
  - Replaced fixed grid column widths with `--usim-ds-left-w`/`--usim-ds-right-w` and `--usim-dm-left-w`/`--usim-dm-right-w` CSS custom properties, draggable vertical resize handles with `pointerdown`/`setPointerCapture`, `localStorage` persistence, and double-click reset.
- **Architecture Map Default `vendor_mode: 'hidden'` (`DesignMapStore`, `design-map.blade.php`, `design-map.js`)**:
  - Changed the default initial `vendor_mode` from `'referenced'` to `'hidden'` when no `usim-map.yaml` overrides it.
- **Exclude Vendor DTOs from Architecture Map (`DesignMapScanner`, `design-map.js`)**:
  - Removed `'DTOs'` from `DesignMapScanner::VENDOR_SUBDIRS` (and `classifyNodeType()`/`extractFolder()` vendor branches) and guarded `filterGraph()`, `computeContractsMetadata()`, `computeLayeredMatrixLayout()`, and `computeVerticalSliceLayout()` so vendor DTOs never leak into badges, edges, or the Slice contracts rail, and vendor providers respect `vendorMode === 'hidden'`.
- **Reset Undo/Redo Stack on Save & Confirm Disk Rollback (`design-studio.js`, `design.blade.php`, `design-overlay.js`)**:
  - Cleared `state.undoStack` and `state.redoStack` after a successful save in `performSave()` so Undo never reverts already-saved state or restores old `translationDrafts`.
  - Added a `confirm()` prompt before `POST /undo` in `performDiskUndo()` and clarified Undo vs `⟲ Rollback` labels/tooltips across Studio and the In-App Design Overlay.
- **Documentation (`USIM_DESIGN_STUDIO_*`, `USIM_ARCHITECTURE_MAP_*`, `usim_context_prompt.md`)**:
  - Updated human and AI reference guides to document local CLI auto-detection and URL-launch toasts, `i18n: auto` Inspector/inline editing, resizable side panels, default `vendor_mode: hidden`, vendor DTO exclusion, and post-save Undo reset / rollback confirmation.

### Fixed (v4.8.2)
- **Windows & Symlink Screen Discovery in Layout Studio, Design Overlay, and Architecture Map (`DesignScreenCatalog`, `DesignMapScanner`, `DesignTranslationCatalog`)**:
  - Replaced `str_replace([$baseDir, '\\'], ['', '/'], $phpPath)` in `DesignScreenCatalog::scanDirectory()` with `realpath($baseDir)` plus a normalized prefix helper (`DesignScreenCatalog::extractRelativePath()`) handling mixed `/` and `\` separators, prefix boundaries, and case-insensitive matching on Windows — fixing `listScreens()`, `php artisan usim:design --list`, `/_usim/design/api/screens`, and Design Overlay reporting no `.layout.yaml` screens on Windows.
  - Applied the same `realpath()` + `extractRelativePath()` normalization to `DesignMapScanner::parseAllClasses()`, `DesignMapScanner::toRelativePath()`, and `DesignTranslationCatalog::toRelativePath()` for symlink and Windows path safety.
- **Hidden Badges & Direct `initialScreen` Loading in Layout Studio (`design-studio.css`, `design-studio.js`)**:
  - Added scoped `[hidden] { display: none !important; }` rules for `.usim-ds-shell`, `.usim-dov-drawer`, `.usim-ds-modal-overlay`, and `.usim-ds-toast` so `.usim-ds-btn` (`Extend in App`) and `.usim-ds-pill` (`Read-only`, `● Unsaved`) no longer stay visible when rendered with the HTML `hidden` attribute.
  - Hardened `design-studio.js` boot and `loadScreensList()` to auto-enable the `Vendor` checkbox when `boot.initialScreen` starts with `vendor/`, match targets case-insensitively by `id`/`slug`/`screen_class`, and fall back to loading `boot.initialScreen` directly even when the initial screen list is empty or omits it.

### Added (v4.8.0)
- **Vendor-First Auth Suite with `UIRequest` & DTOs (`Idei\Usim\Screens\Auth\*`, `Idei\Usim\Http\Requests\Auth\*`, `Idei\Usim\Services\Auth\*`, `Idei\Usim\Contracts\{AuthSessionServiceInterface,UpdateProfileActionInterface}`, `Idei\Usim\DTOs\{UpdateProfileData,ProfileUpdateResult,ResetPasswordData}`)**:
  - Refactored `Register`, `Profile`, `Login`, `ForgotPassword`, `ResetPassword`, `LegalTerms`, `ChangeEmailDialog`, and `ChangePasswordDialog` off legacy `array $params` callbacks onto typed `UIRequest`s, DTOs, and action contracts.
  - Moved Auth screens, `.layout.yaml` definitions, services, requests, and EN/ES translations (`packages/idei/usim/lang/{en,es}/{screens,service}/auth/*`) into the package as vendor-first, with `UsimServiceProvider` auto-binding extended `App\UI\Requests\Auth\*` subclasses.
  - Added `UIRequest::$toastFirstError` and verifiable `Input::verificationError()` propagation so validation failures surface cleanly on verifiable fields and toasts.
- **On-Demand Vendor Screen Extension (`php artisan usim:extend auth[:<screen>]`, `screen:<RelativePath>`, `--with-service`, `VendorScreenExtendGenerator`) & One-Click `"✨ Extend in App"`**:
  - Extended `usim:extend` to generate inheritance-based application subclasses (`extends Idei\Usim\Screens\*`), local `.layout.yaml` copies, optional `UIRequest`/`Service` subclasses, and full LIFO `--undo` rollback.
  - Added one-click **`✨ Extend in App`** in both **Layout Studio** (`POST /_usim/design/api/extend-screen`, `#ds-extend-screen-btn`) and **Architecture Map** (`/design`), backed by inheritance-aware `DesignPhpSynchronizer`, convention-based `FieldTargetContextResolver`, and vendor `lang/` fallback inside `DesignTranslationCatalog`.
- **Minimized `Uploader` Confirm/Cancel Overlay & `UIRequest` Support (`Uploader`, `uploader/index.js`, `uploader/index.css`, `lang/{en,es}/component/uploader.php`)**:
  - Updated `Uploader::getTempId()`, `getTempIds()`, and `confirm()` to accept `array|UIRequest`.
  - Added an explicit `Cancel` / `Confirm` footer to the minimized Uploader JS overlay with session snapshot/rollback on Cancel/`×`/backdrop/`Escape`, deferred temporary file deletion until Confirm, and automatic Confirm disabling while uploads are active.
- **Layered USIM Architecture Map (`/design`) — 4 Perspectives, Contract Badges & Architectural Lint (`design-map.blade.php`, `design-map.js`, `design-map.css`, `DesignMapScanner`)**:
  - Added a 4-perspective **View Switcher** (`Layered` default | `User Flow` | `Slice` | `Free`) persisted in `localStorage` (`usim_dm_perspective`).
  - **Layered Matrix (default)** aligns 5 strict execution columns (`Presentation → Boundary → Application → Persistence → Data Stores`) across collapsible horizontal **Feature Swimlanes**, replacing long Bezier tangles with rounded orthogonal edge routing, ambient cross-lane dimming, transitive bidirectional **upstream (emerald) / downstream (blue)** focus highlighting on both click and hover, DTO/Provider contract pills (`📦 N DTOs`, `🔌 N DI`) + Inspector sections, and clickable **`⚠ N layer skip(s)`** detection (`Screen → Repository/DataStore`).
  - **User Flow** isolates `Screen` navigation (`navigates`) and `modal` edges laid out by BFS depth with a bottom *Standalone Screens* band; **Vertical Slice** isolates the full transitive execution pipeline for any Screen or Feature domain with a dedicated bottom **Contracts (DTOs) & DI Wiring (Providers)** rail.

### Changed (v4.8.0)
- **Zero-Copy `usim:install` Auth Scaffolding (`InstallAppScaffoldingManager`, `InstallCommand`, `stubs/`)**:
  - Stopped cloning Auth screens, requests, services, and translations into `app/` and `lang/` during `usim:install`; updated `Menu`, `Registered`, `AuthController`, and test stubs to resolve Auth dynamically via `ScreenRootRegistry` and `AuthSessionServiceInterface`. Existing apps with published `App\UI\Screens\Auth\*` files keep automatic override priority.
- **Strict `Screen` Inheritance in `DesignMapScanner` (`inheritsFromScreen()`)**:
  - Classified only concrete classes inheriting (directly or indirectly, including abstract base classes via `$parsedExtendsMap`) from `Idei\Usim\Screen` as `'screen'` nodes in `/design`, excluding helper classes (e.g. `CalendarioAcadémico`) and `TableModels` (`AbstractTableModel`).
- **Non-Deselecting Canvas Pan in `/design` (`design-map.js`)**:
  - Separated viewport pan (drag `> 4px`) from background deselection (plain click `≤ 4px`), allowing users to pan freely across the canvas — including starting drags over cards in structured views or using the middle mouse button — while keeping the active flow highlight locked; pressing `Esc` clears selection.

### Fixed (v4.8.0)
- **Sanctum Token Revocation & `globalRoles()` Query Forwarding in `AuthSessionService`**:
  - Replaced `method_exists($relation, 'where')` and `method_exists($globalRel, 'pluck')` (which always evaluated to `false` on `MorphMany`/`MorphToMany` because Eloquent forwards those methods via `__call()`) with `$relation->getQuery()->where('name', 'like', 'auth_token%')->delete()` and `$globalRel->getQuery()->pluck('name')->toArray()`, fixing logout failing to revoke `auth_token%` tokens (which caused subsequent guest actions such as canceling the `Register` modal to return `403 abort`).
- **Client Auth Storage Cleanup & Modal Dismissal on `abort` (`AuthSessionService`, `ui-renderer.js`)**:
  - `AuthSessionService::logout()` now emits `clear_auth: true`; `ui-renderer.js` registers `clear_auth` and `logout` in `SPECIAL_UI_KEYS`, clears `store_token` and `store_token_crypt` on logout even when omitted from incoming storage deltas, and closes all active modal overlays inside `UIRenderer::handleAbort()` before rendering `.ui-error-screen`.

### Added (v4.7.0)
- **In-App Design Overlay & Direct Code Navigation (`DesignOverlayConfig`, `DesignCodeLocator`, `DesignEditorLinker`, `design-overlay.js`, `design-overlay.css`, `POST /_usim/design/api/code-target`)**:
  - Injected a local-only docked designer overlay (`⚡ Design` floating button / `Alt+Shift+D`) directly into `app.blade.php` whenever `DesignOverlayConfig::enabled()` (auto-enabled in `APP_ENV=local`, never in `production`/`staging`), reusing `Idei\Usim\Design\*` and a refactored mountable `window.UsimDesignStudio.mount()` controller with `AbortController` teardown.
  - Emitted `data-usim-screen="<FQCN>"` on Screen root containers in `ScreenSnapshotManager::buildRootContainer()` when overlay is enabled, prioritized visible modals over `#main`, and added `isolate_ids` (`900000000+` remapping) in `DesignPreviewCompiler` so live screens and previews never collide on `data-component-id`.
  - Added full visual CRUD over the live app shell (Palette/Outline/Inspector drawer, drag-and-drop, Undo/Redo, Diff & Save, LIFO Rollback) with capture-phase event interception so preview clicks never trigger live `/api/ui-event` actions.
  - Added `DesignCodeLocator`, `DesignPhpSynchronizer::ensureHandler()`, `DesignEditorLinker` (URL presets for `vscode`, `vscode-insiders`, `cursor`, `windsurf`, `antigravity`, `phpstorm`, `idea`, `sublime`, custom template, path map, and `cli` mode), and `POST /_usim/design/api/code-target` powering double-click, context menu, and Inspector *Code* jumps to `onXxx()` handlers (auto-creating stubs if missing), Screen PHP properties, linked `UIRequest` rules, and `.layout.yaml` lines.
  - Added safe orphaned PHP property detection/cleanup and best-effort `octane:reload` scheduling when PHP files change under RoadRunner/Octane.
  - Added automatic VS Code remote-CLI detection (`USIM_EDITOR_OPEN_MODE=auto`, `DesignEditorLinker::detectRemoteCli()`) probing live `/tmp/vscode-ipc-*.sock` sockets so code jumps open directly in the connected devcontainer / Remote-SSH / WSL window instead of a broken host path, with clipboard fallback if unreachable.
  - Added direct `lang/` translation editing in the Studio & Overlay (`DesignTranslationCatalog`, `DesignLangPatcher`, `POST /_usim/design/api/translations/{lookup,suggest-key}`): per-locale Inspector fields with missing/shared-usage badges and *Make local copy*, inline canvas editing (`F2` / *Edit text*), preview locale switcher, *Convert to translation* for literal strings, placeholder/plural warnings, draft-preview substitution without DB side-effects, and atomic LIFO-reversible saves to `lang/{locale}/` files.
  - Added `php artisan usim:design [Screen] --new` (`--type=`, `--visibility=`, `--layout=`, `--slots=`, `--request`, `--i18n`, `--dry-run`, `--force`) and the `+ New` screen creation modal (`POST /_usim/design/api/screens`) across both standalone Studio and In-App Overlay (auto-entering overlay via `?usim_design=1`).
  - Added local-only interactive **USIM Architecture Map** at **`/design`** (`DesignMapScanner`, `DesignMapStore`, `DesignMapScaffolder`, `DesignMapController`, `design-map.blade.php`, `design-map.js`, `design-map.css`, `USIM_ARCHITECTURE_MAP_GUIDE.md`, `USIM_ARCHITECTURE_MAP_AI_REFERENCE.md`): pan/zoom 2D graph of Screens, UIRequests, DTOs, Services, Repositories, ServiceProviders (+ `config/usim.php` persistence bindings wired to active concrete vendor repos), and multi-backend Data Stores; adds 3-mode **Vendor** filter (`hidden` / `referenced` / `all`) with `«vendor»` styling and override links, UML **folder package grouping** (auto-collapsing folders with `> 1` node, edge bundling, group drag), **Testing** toggle (hidden by default), **Spotlight** focus mode, **semantic zoom (LOD)**, and extensible **Extend Feature (`usim:extend`)** scaffolding (`UsimExtendScaffoldCommand::supportedTargets()` + `config('usim.extend.targets')`); persists positions, `view` preferences, `groups` state, custom edge labels, manual edges/stores, and viewport in root `usim-map.yaml`.

### Added (v4.6.0)
- **USIM Layout Studio (`php artisan usim:design`) — Local Visual `.layout.yaml` Designer (Phase 1) (`Idei\Usim\Design\*`, `UsimDesignCommand`, `DesignStudioController`, `EnsureLocalDesignSession`, `routes/design.php`, `design.blade.php`, `design-studio.js`, `design-studio.css`)**:
  - Added `php artisan usim:design [Screen] [--list] [--vendor] [--url=] [--port=] [--no-open] [--undo] [--dry-run] [--force]` to launch a local-only 3-pane visual IDE (`/_usim/design`) for editing declarative `.layout.yaml` screens (and inspecting built-in package screens read-only).
  - Enforced a triple local-only security guard: `routes/design.php` is registered exclusively in `local`/`testing` (non-existent in `production`/`staging`), restricted to loopback/local requests, and authenticated with an ephemeral 4-hour CLI session token (`storage/framework/usim-design-session.json`, `HttpOnly; SameSite=Strict` cookie + `X-USIM-Design-Token` header).
  - Built true WYSIWYG preview compilation (`DesignPreviewCompiler` + `LayoutOrchestrator` + real `UIRenderer` with `window.USIM_DISABLE_AUTO_BOOT`), structured grid drag-and-drop (*before / after / inside* across Canvas and Outline), 14-widget draggable Palette, multi-slot tabs (`main`, `top_bar`, `left_panel`, `right_panel`, `bottom_panel`, `status_bar`), Desktop/Tablet/Mobile viewport switcher, hidden-node inspector mode, Dark/Light theme toggle, in-memory Undo/Redo, and contextual Property Inspector.
  - Added line-by-line YAML Diff & atomic save (`DesignSaveOrchestrator`, `DesignDiffGenerator`) with opt-in surgical synchronization (`DesignPhpSynchronizer` via `nikic/php-parser`) for new Screen PHP `protected` properties, `onXxx()` button action stubs, and linked `UIRequest` (`$map`, `rules()`, `attributes()`) validation entries, backed by LIFO disk rollback (`DesignHistoryManager` / `php artisan usim:design --undo`).
  - Added human and AI documentation (`USIM_DESIGN_STUDIO_GUIDE.md`, `USIM_DESIGN_STUDIO_AI_REFERENCE.md`, updated `GETTING_STARTED.md` and `usim_context_prompt.md`) and unit/feature/JS tests (`LayoutAstNormalizerTest`, `DesignPhpSynchronizerTest`, `UsimDesignStudioTest`, `tests/js/design-studio.test.mjs`).

### Added (v4.5.0)
- **Configurable Queued Transactional Mail Delivery (`UsimMailable::dispatchTo()`, `UsimConfig::mailQueue*()`, `ResetPasswordNotification`, `config/usim.php['mail']`, `compose.prod.yaml`)**:
  - Added `config('usim.mail')` (`queue`, `queue_name`, `connection` via `USIM_MAIL_QUEUE`, `USIM_MAIL_QUEUE_NAME`, `USIM_MAIL_QUEUE_CONNECTION`, defaulting to sync `false` for zero-worker local dev and backwards compatibility).
  - Added `UsimMailable::dispatchTo(string $email)` preserving the active user `locale` for background queue workers and routing `EmailVerificationCodeMail` (OTP) and `EmailChangedNoticeMail` via `Mail::queue()` when enabled, aligned `ResetPasswordNotification` with the same `queue_name`, `connection`, and active `locale`, and updated `compose.prod.yaml`'s `worker` service to listen on `--queue=emails,default`.
- **Day-2 Field Evolution (`php artisan usim:field`) (`UsimFieldScaffoldCommand`, `Support/Fields/*`)**:
  - Added `php artisan usim:field {list|add|remove} <Screen> [fields]` with `--after=<field>`, `--before=<field>`, `--migration`, `--no-i18n`, `--dry-run`, `--undo` (LIFO), `--force`, and `--discover`.
  - Synchronizes Layout YAML (`LayoutYamlFieldPatcher`), Screen PHP (`ScreenPhpFieldPatcher` via `nikic/php-parser`), DTO (`DtoPhpFieldPatcher`), UIRequest (`RequestPhpFieldPatcher`), Eloquent Repository + Model (`ModelAndMigrationFieldPatcher`, generating additive migrations with `->after(...)` or opt-in drop migrations), and EN/ES language dictionaries (`LangFieldPatcher` via `PhpArrayFileExporter`) reusing `FieldSpecificationParser` and `CrudWidgetRegistry`.
- **1:1 Entity Extension Scaffolding (`php artisan usim:extend`) (`UsimExtendScaffoldCommand`, `Support/Extend/*`)**:
  - Added `php artisan usim:extend user --fields="..."` (`--admin-crud`, `--onboarding`, `--no-i18n`, `--test`, `--dry-run`, `--undo`, `--force`, `--discover`) scaffolding a clean decoupled 1:1 `user_profiles` migration, `App\Models\UserProfile`, surgical `User::profile(): HasOne` injection (preserving `InteractsWithUsim`), `UserProfileDTO`, repository, service, self-service `Account/PersonalData` Screen + YAML + EN/ES i18n, and optional `UserProfileOnboardingGuard` — fully compatible with Day-2 `usim:field` evolution.

### Changed (v4.5.0)
- **Compact Single-Row Identity & `root` Protection in `UsersManager` (`UsersManager`, `users-manager.layout.yaml`, `UserMasterDetailService`, `config/usim.php`)**:
  - Grouped `Full name`, `Username`, `Email address`, and read-only `Profile image` into a single horizontal grid row (`cnt_identity_row`) that adapts dynamically between `'1fr 1fr 1fr auto'` and `'1fr 1fr auto'` when `identity.username.enabled` is toggled.
  - Protected `root` users from role modification or deletion in `UserMasterDetailService::updateWithResult()` / `deleteWithResult()` and hid `Save changes` / `Delete` in `UsersManager` when viewing a `root` user.
  - Added delegated `admin` role alongside `root` and `user` in the showcase app's `config/usim.php`.
- **Strict Username-Only Directory Search (`EloquentUserRepository`, `ActorCollectionEvaluator`)**:
  - Scoped `UserRepositoryInterface::searchDirectory()` strictly to `username` matches (accepting `handle` or `@handle`, never matching real `name` or `email`) across all 3 persistence drivers (`eloquent`, `file`, `memory`) whenever `identity.username.enabled = true`, preserving the `name`/`email` fallback only when username identity is disabled.
- **Coherent Low-Glare Muted Slate Light Theme (`ui-theme-tokens.css`, `ui-components.css`, `item-list/index.css`, `carousel/index.css`, `uploader/index.css`, `welcome-usim.blade.php`)**:
  - Replaced the flat/inverted gray light palette (`#b8b8b8` / `#cacaca` / repeated `#d9dadb` borders) and isolated pure-white flashes (`#ffffff` / `#f9fbff`) with a unified low-glare Muted Daylight Slate tonal ladder (`#c4cdd9` canvas → `#cdd5e0` subtle/muted → `#d6dde7` surfaces/cards → `#dce2eb`/`#dfe5ed` elevated/inputs) with crisp slate borders (`#a6b3c6` / `#8b9bb2`), WCAG-calibrated semantic accents, and aligned component tokens across forms, verification badges, password checklists, tables, menus, `ItemList`, `Carousel`, `Uploader`, and Workbench shell while preserving the exact Dark Mode palette.

### Fixed (v4.5.0)
- **Mobile Top Spacing & Centered Auth Cards (`ui-components.css`, `ui-renderer.js`)**:
  - Removed the legacy `@media (max-width: 768px)` `#main { margin-top: 70px; padding: 15px; }` rule (scoped solely to `#top-menu-bar ~ #main` for legacy fixed headers) so `MainLayout`'s sticky top menu sits flush at the top of the viewport with zero unintended blank space above it.
  - Restored symmetrical horizontal centering for `Login` and all centered auth/modal cards (`min(..., 92vw)`) on narrow mobile viewports by removing the 15px `#main` horizontal padding overflow, applying `!important` consistently to `margin-right` alongside `margin-left`, and clamping `.modal-container > .ui-container` to `max-width: 100%`.
- **Responsive Mobile Master-Detail & `WorkbenchLayout` (`split/index.js`, `split/index.css`, `ui-components.css`, `item-list/index.css`)**:
  - Added framework-level responsive compact modes to `UsimSplitComponent`: collapsible horizontal splits (`WorkbenchLayout` `left_panel` / `right_panel`) automatically adapt into a full-width single-pane overlay drawer on narrow viewports with an always-visible touch-friendly edge toggle tab (`‹`/`›`) and automatic drawer collapse when selecting a single-select `ItemList` row or primary creation action; non-collapsible horizontal splits stack vertically.
  - Emitted `data-name` alongside `id` in `UIComponent::applyCommonAttributes()` (`ui-renderer.js`) and made `WorkbenchLayout` detail forms (`cnt_detail_form`), action bars (`cnt_form_actions`), and `top_bar` adapt cleanly on small screens (`<= 640px` / `<= 768px`) with 1-column form stacking, auto-fitting action buttons, wrapping headers, and a slimmer mobile Activity Bar (`44px`).
- **`ItemList` Bottom-Item Scroll Clipping & Overflow (`item-list/index.js`, `item-list/index.css`)**:
  - Stopped `applyCommonAttributes()`'s `max_height` / `min_height` from capping the outer `.usim-item-list-wrapper` (which previously clipped the last ~100px of `.usim-item-list-body` behind header + toolbar and caused overflow onto sibling action bars); height bounds now apply exclusively to `.usim-item-list-body` with a proper `min-height: 0` flex chain and `flex: 0 0 auto` rows, plus clean ellipsis truncation on long row badges and non-wrapping selection count pills.

### Added (v4.4.0)
- **Centralized Screen Feature Gating (`Screen::isFeatureEnabled()`, `HandlesAuthorization::checkAccess()`, `Screen::shouldShowInMenu()`)**:
  - Added static `Screen::isFeatureEnabled(): bool` evaluated as step 0 inside `HandlesAuthorization::checkAccess()` (before `authorize()`, blocking direct URL, event, data, and navigation requests with `abort` code `404` even for `root`) and inside `Screen::shouldShowInMenu()` so disabled modules disappear automatically from all menus.
- **Implicit Single-Unit Mode & Fixed Units Policy (`UnitsPolicyConfig`, `UsimServiceProvider`, `UnitsSyncService`, `RegistrationOnboardingResolver`, `RepositoryUnitContextResolver`, `HandlesPackageShellActions`)**:
  - Formalized the framework invariant that at least one unit (`main`, `type: system`) always exists with `permission.teams = true` so apps never require DB schema migrations if they later enable multi-unit features.
  - Added `units.enabled` (auto-set to `false` by `UsimServiceProvider` whenever a published `config/usim.php` omits the `'units'` key) and `units.allow_admin_management` (`UnitsPolicyConfig::allowsAdminManagement()`, `isSelfManagedEnabled()`) to support 4 declarative topologies: implicit single-unit (`main` only), fixed config-only units (`UnitsManager` blocked with `404`), institutional multi-unit with lobby, and self-managed collaborative RBAC units.
  - Wired `UnitsSyncService`, `RegistrationOnboardingResolver`, `RepositoryUnitContextResolver`, `HandlesPackageShellActions`, `UnitsManager`, and `InteractsWithUnitsWorkspace` (`MyUnitsManager` + all unit dialogs/panels) to enforce single-unit mode and hide unit switchers/screens cleanly.
- **Modular Feature Toggles for Devices/IoT, i18n Management & User Invitations (`UsimConfig`, `I18nConfig`, `DeviceSyncHandler`, `UserInvitationService`, `UsersManager`, `Register` + stub)**:
  - Added `config('usim.devices_enabled')` (`UsimConfig::devicesEnabled()`, default `true` in package) gating `DevicesManager`, `AdminDevicePairingScreen`, `DevicePairingScreen`, `KioskScreen`, and `DeviceSyncHandler`.
  - Added `config('usim.i18n.management_enabled')` (`UsimConfig::i18nManagementEnabled()`, default `true` in package) gating `LanguagesManager`, `TranslateManager`, and `EditTranslationDialog` while keeping runtime multi-language switching (`EN`/`ES`) intact.
  - Added `config('usim.invitations.enabled')` (`UsimConfig::invitationsEnabled()`, default `true` in package) hiding `+ Invite` (`btn_new`/`btn_empty_create`) in `UsersManager`, hiding `"Have an invitation code?"` and ignoring `?invitation=` in `Register` (app + stub), and rejecting creation/lookup in `UserInvitationService`.

### Changed (v4.4.0)
- **Read-Only Personal Identity & Streamlined `UsersManager` (`UsersManager`, `users-manager.layout.yaml`, `lang/{en,es}/screens/admin/users_manager.php`)**:
  - Made `Full name`, `Username` (adding missing EN/ES labels), `Email address`, and `Profile image` (replaced editable `Uploader` with read-only `Image`) strictly read-only in `UsersManager` and preserved existing personal identity attributes on save so admins manage roles without overwriting user-owned profile data.
  - Automatically hid `Other unit memberships` (`txt_other_units`) when `units.enabled === false` and removed the `Send password reset email` checkbox from `UsersManager`.
- **Laboratory Showcase Configuration (`config/usim.php`, `packages/idei/usim/config/usim.php`)**:
  - Simplified the showcase lab app to implicit single-unit mode (omitted `'units'`), `devices_enabled => false`, `i18n.management_enabled => false` (keeping `EN`/`ES` selector), `invitations.enabled => false`, only `root` and `user` roles (`default_registering_role => 'user'`), and `root` with `username` + `'roles' => ['root']`.
  - Added `'username' => env('ROOT_USERNAME', 'root')` and explicit feature flags (`units.enabled`, `units.allow_admin_management`, `devices_enabled`, `i18n.management_enabled`, `invitations.enabled`) to the package blueprint `packages/idei/usim/config/usim.php` (all defaulting to `true` for 100% backwards compatibility).

### Fixed (v4.4.0)
- **Non-Lobby Assignable Roles in `UsersManager` (`UserMasterDetailService::getRoleOptions()`)**:
  - Excluded `default_registering_role` from assignable roles only when `UsimConfig::unitsPolicy()->usesLobby()` is `true`, fixing apps with only `root` and `user` (no lobby) where `User` was hidden and replaced by a hardcoded `['member', 'admin']` fallback.
- **Published Config Ownership in `SeedAccessControl::loadUsimConfig()`**:
  - Prevented `array_replace_recursive` from resurrecting deleted package blueprint entries (`roles`, `users`, `devices`, `units`, `i18n.languages`) when a consuming app defines its own collections in published `config/usim.php`.
- **Trait Visibility in `InteractsWithUnitsWorkspace::authorize()`**:
  - Replaced `static::requireAuth()` (protected static via `@mixin`) with `Auth::check()` to eliminate static-analyzer warnings in IDEs.

### Added (v4.3.0)
- **Vendor-First `ChangeEmailDialog` & `ChangePasswordDialog` Modals + `Profile` Inline Username Verification (`Idei\Usim\Screens\Auth\{ChangeEmailDialog,ChangePasswordDialog}`, `Profile` + stubs)**:
  - Extracted Profile's email change (current password + OTP + security notice) and password change flows into dedicated vendor-first modal screens (`ChangeEmailDialog`, `ChangePasswordDialog` + `.layout.yaml`), eliminating competing primary buttons and nested verification conflicts while synchronizing `Profile`'s email field live via `UsimEvent('updated_profile')` and aligning `btn_toggle_change_email` (`size: medium`) with `input_email`.
  - Enabled inline `verifyUsername()` + atomic reservation on `Profile`'s `input_username` (`btn_save_profile` with `requires_verification: true`), pre-hydrating the user's existing username as verified so editing name/avatar works immediately while changing username requires verification and consumes the reservation on save.
- **Configurable Password Policy, Live Checklist & Password Reveal Eye Toggle (`PasswordPolicyConfig`, `PasswordPolicyValidator`, `Input::passwordPolicy()`, `Input::revealable()`)**:
  - Added typed `PasswordPolicyConfig` under `config('usim.identity.password')` (defaulting to `min_length: 8`, customizable with `max_length`, `require_uppercase`, `require_lowercase`, `require_numbers`, `require_symbols`, `allow_spaces`, and regex `pattern`) exposed via `UsimConfig::identity()->password`.
  - Added centralized `PasswordPolicyValidator` (`validate()`, `helpText()`, `clientRules()`, `laravelRules()`) wired across `Register`, `RegisterService`, `RepositoryRegisterAction`, `ChangePasswordDialog`, and `ResetPassword` (app + stubs).
  - Enhanced `Input` and modular frontend `UsimInputComponent` (`components/input/index.js`, `ui-components.css`) with an inline SVG eye toggle (`revealable`, enabled by default on `type="password"`) and a real-time password rule checklist (`passwordPolicy()`) evaluating active rules on every keystroke alongside the `?` `help_text` tooltip.
- **Refined `Register` UX & `.ui-button.link` Styling (`ui-components.css`, `register.layout.yaml` + stub)**:
  - Added native `.ui-button.link` transparent text-link styling in `ui-components.css`.
  - Placed `accept_terms` (*"I accept terms"* / *"Acepto los términos"*) and `btn_terms` (*"Read terms"* / *"Leer términos"*) side-by-side in one compact row, relocated `"Have an invitation code?"` to a discreet link below the form fields, and hid empty `lbl_register_result` by default to remove excess whitespace above the footer buttons.
- **Non-Production OTP Debug Toast (`EmailVerificationCodeService`, `HandlesEmailVerification`)**:
  - Included the generated OTP code (`(OTP: XXXXXX)`) with an extended `20000` ms toast duration whenever `! app()->isProduction()` to streamline local/staging debugging without leaking codes in production.
- **Client-Agnostic `Input` JSON Contract & Config-Driven Username Pattern (`Input`, `PasswordPolicyValidator`, `UsimInputComponent`, `docs/usim_json_contract.md`)**:
  - Updated `Input::verifyUsername()` to emit configured `minlength`, `maxlength`, and `pattern` (via `PasswordPolicyValidator::stripPhpRegexDelimiters()`) directly from `config('usim.identity.username')`, updated `UsimInputComponent` to evaluate `this.config.pattern` dynamically (zero hardcoded JS regex), and documented `verify`, `verification_mode`, `pattern`, `revealable`, and `password_rules` in Section 5.7 of [usim_json_contract.md](docs/usim_json_contract.md).

### Changed (v4.3.0)
- **Username Minimum Length (`UsernameConfig`, `config/usim.php`, `UsimInputComponent`)**:
  - Updated the default minimum username length from `8` to `5` characters (`min_length: 5`), keeping password minimum length at `8` characters.
- **Single Revealable Password Field Across Auth UIs (`Register`, `ChangePasswordDialog`, `ResetPassword` + stubs)**:
  - Removed the redundant `Confirm password` UI input from `Register`, `ChangePasswordDialog`, and `ResetPassword` (paired with the new eye reveal toggle and live password policy checklist), while preserving full backend `password_confirmation` compatibility (explicitly supplied confirmation values are still validated; omitted UI submissions default confirmation to `$password` to satisfy backend `confirmed` rules).

### Added (v4.2.0)
- **Inline Username Availability Verification & Atomic Temporary Reservations (`Input::verifyUsername()`, `HandlesUsernameVerification`, `UsernameAvailabilityServiceInterface`, `UsernameAvailabilityService`, `UsernameReservationRepositoryInterface`, `UsimUsernameReservation`, `UsernameReservationRecord`)**:
  - Extended `Input::verify(true)` on non-email inputs (plus explicit `Input::verifyUsername()`, `markUsernameVerified()`, `getVerifiedUsername()`, `isUsernameVerifiedFor()`) and modular frontend `UsimInputComponent` (`components/input/index.js`) to provide inline username availability verification mirroring email OTP UX (`Verificar` -> `✓ Disponible` + `Cambiar`), automatically gating `Button::requiresVerification(true)` alongside email OTP before form submission.
  - Added `HandlesUsernameVerification` trait composed into `Idei\Usim\Screen` (`onUsernameVerificationRequested`, `onUsernameVerificationReset`, `isUsernameInputVerified`, `consumeVerifiedUsername`, `releaseUsernameReservation`) and guarded `HandlesEmailVerification::collectVerifiableInputs()` against matching username-verifiable inputs.
  - Added hexagonal persistence port `UsernameReservationRepositoryInterface` (`usim.repositories.username_reservations`, falling back to `users`) with full 3-driver parity (`EloquentUsernameReservationRepository` with DB `UNIQUE(username)` lock, `PhpFileUsernameReservationRepository` with `flock(LOCK_EX)`, and `InMemoryUsernameReservationRepository`), defensive migration `packages/idei/usim/database/migrations/users/0002_01_05_000004_create_usim_username_reservations_table.php`, and `UsernameAvailabilityService` (lock-first atomic reservation with configurable TTL via `usim.identity.username.reservation_ttl_minutes`, default `15` min) preventing concurrent registration race conditions.
  - Added EN/ES translations under `packages/idei/usim/lang/{en,es}/component/input.php` (`username_verification.*`) and `auth.php` (`no_spaces`, `no_leading_underscore`).

### Changed (v4.2.0)
- **Strict Username Format Policy (`UsernameConfig`, `UsernameNormalizer`, `FakeDataHelper`, `Register` + stubs)**:
  - Tightened default username rules to strictly lowercase, no spaces, no leading underscore (`_`), underscores only (`[a-z0-9_]`, pattern `/^[a-z0-9][a-z0-9_]*$/`), and minimum `8` characters (`min_length = 8`), while keeping system `root` permitted when `allowReserved: true`.
  - Updated `Register` (`app/UI/Screens/Auth/Register.php`, `register.layout.yaml`, and package stubs) so `username` renders visibly with inline `verify: true` when enabled, enforces server-side reservation verification before creating the user, consumes the reservation on registration success, and releases it on dialog cancel/reset.

### Added (v4.1.0)
- **Orthogonal `@username` Identity (`IdentityConfig`, `UsernameConfig`, `UsernameNormalizer`, `UserDirectoryEntry`)**:
  - Added declarative `config('usim.identity.username')` policy independent of Spatie Teams (`permission.teams`), supporting normalized unique handles (`@handle` -> `handle`), reserved system handle protection (`root`, `admin`, `system`, `main`, `lobby`, etc.), optional email-or-`@username` login (`LoginRequest`, `LoginService`, `Login`), registration & profile editing (`Register`, `Profile`, `UsersManager` + installer stubs), and privacy-safe directory search (`UserRepositoryInterface::searchDirectory()` returning only `id`, `name`, `username` — never exposing emails or `root`) across all 3 persistence drivers (`eloquent`, `file`, `memory`).
  - Added defensive package migration `packages/idei/usim/database/migrations/users/0002_01_05_000003_add_username_to_users_table.php` and merged `'username'` into `InteractsWithUsim` `$fillable` + `getUsername()`.
- **Declarative Onboarding & Self-Managed RBAC Units (`UnitsPolicyConfig`, `SelfManagedUnitsConfig`, `RegistrationMode`, `UnitMembershipPolicy`, `RegistrationOnboardingResolver`, `UnitGovernancePolicy`, `UnitWorkspaceService`, `UnitRoleManagementService`, `UnitInvitationService`, `UnitInvitationRepositoryInterface`)**:
  - Added `config('usim.units.predefined')`, `registration_mode` (`'lobby'` vs `'direct'` into `default_unit` with `default_direct_role`), and `self_managed` governance policies (`min_members`, `'invitation'` vs `'direct'` membership, unit `icon`, custom unit-scoped RBAC roles, deny-by-default `assignable_permissions` allowlist, admin delegation, and automatic earliest-joined admin succession on voluntary exit).
  - Extended `RoleRepositoryInterface` (`allForUnit()`, `findByNameForUnit()`, `usim_unit_id` scoping, composite key `guard@unit:name`) across `eloquent`, `file`, and `memory` drivers so unit-scoped custom roles isolate cleanly per unit without colliding or leaking into global `RolesManager`.
  - Added the 10th hexagonal repository port `UnitInvitationRepositoryInterface` (`usim.repositories.unit_invitations`, falling back to `units`) with `EloquentUnitInvitationRepository`, `PhpFileUnitInvitationRepository`, and `InMemoryUnitInvitationRepository`, plus defensive package migrations `0002_01_03_000002_add_metadata_columns_to_usim_units_table.php` and `0002_01_03_000003_create_usim_unit_invitations_table.php`.
  - Extended `UserRepositoryInterface` with `findByUsername()`, `findByIdentifier()`, `usernameExists()`, `searchDirectory()`, and chronologically ordered `membersOfUnit()` (`UnitMemberRecord`) across all 3 drivers.
  - Updated `UnitsSyncService` (`getEffectiveStructure()`, `deletePredefinedNotInSlugs()`) to preserve runtime user-created units (`is_predefined = false`, `created_by != null`) while still pruning obsolete predefined units.
- **Modular Vendor-First `MyUnitsManager` Workspace & Hybrid Unit Switcher (`MyUnitsManager`, `CreateUnitDialog`, `UnitInvitationsDialog`, `UnitMembersPanel`, `UnitRolesPanel`, `UnitSettingsPanel`, `UnitSwitchCoordinator`, `SidebarMenu`, `StatusBar`)**:
  - Added vendor-first `MyUnitsManager` Master-Detail workspace and modular dialogs/panels with declarative `.layout.yaml` definitions, EN/ES translations (`packages/idei/usim/lang/{en,es}/{auth,units}.php`, `screens/units/my_units_manager.php`), and `Checkbox::getSelectedValues()`.
  - Added Hybrid Unit Switcher (`sidebar_unit_menu` at the top of `SidebarMenu` + persistent unit icon/roles/invitations indicator in `StatusBar`) with smart context-preserving navigation (`UnitSwitchCoordinator`).
- **Installer User & Unit Policy Presets & Documentation (`InstallUserPolicyConfigurator`, `InstallCommand`)**:
  - Added `--user-mode=institutional|collaborative`, `--with-username`, `--without-username`, and `--membership-policy=invitation|direct` options and interactive prompts to `php artisan usim:install`, keeping `--no-interaction` 100% retrocompatible.
  - Added [IDENTITY_AND_SELF_MANAGED_UNITS_GUIDE.md](docs/IDENTITY_AND_SELF_MANAGED_UNITS_GUIDE.md) (human Getting Started) and [IDENTITY_AND_SELF_MANAGED_UNITS_AI_REFERENCE.md](docs/IDENTITY_AND_SELF_MANAGED_UNITS_AI_REFERENCE.md) (AI technical reference & guardrails).

### Changed (v4.1.0)
- **Production Laboratory Configuration (`config/usim.php`)**:
  - Migrated the reference lab app to the collaborative production model (`identity.username.enabled = true`, `units.predefined = false`, `registration_mode = 'direct'`, `default_unit = 'general'`, `self_managed.enabled = true`, `min_members = 2`, `membership_policy = 'invitation'`, `assignable_permissions = ['home.access', 'demo.*']`, keeping only `main` + `general` units and `root` user). Package defaults in `packages/idei/usim/config/usim.php` remain retrocompatible.

### Fixed (v4.1.0)
- **Multi-Unit Cached Relation Isolation (`SpatieScreenAuthorizer`, `UsimTestHelpers`)**:
  - Updated `SpatieScreenAuthorizer::can()` and `hasRole()` to clear cached Eloquent `roles` and `permissions` relations whenever evaluating across different Spatie team IDs, preventing stale cross-unit permission evaluations on the same actor instance.
  - Fixed `UsimTestHelpers` (app + stub) to reset `setPermissionsTeamId(null)` after assigning team-scoped roles and before creating global roles.
- **Unit-Scoped Role Validation & Partial Username Updates (`UserMasterDetailService`, `UsersManager`, `Profile`)**:
  - Updated `UserMasterDetailService::validateUpdatedRoles()` to resolve unit-scoped roles alongside global roles via `findByNameForUnit(..., fallbackToGlobal: true)`.
  - Preserved existing `username` on partial `UsersManager` / `Profile` updates when `input_username` is omitted from the event payload.

### Added (v4.0.0)
- **Inline Event-Driven OTP Email Verification (`Input::verify()`, `Button::requiresVerification()`, `HandlesEmailVerification`, `EmailVerificationCodeServiceInterface`, `EmailVerificationCodeService`, `UsimMailable`, `EmailVerificationCodeMail`, `EmailChangedNoticeMail`)**:
  - Added `Input::verify(bool $verify = true)` (and declarative YAML `verify: true`) plus `Button::requiresVerification(bool $requires = true)` (`requires_verification: true` in YAML) so any email input in any Screen can require inline numeric OTP verification before form submission.
  - Added `HandlesEmailVerification` trait included in `Idei\Usim\Screen`, handling `email_verification_requested`, `email_verification_submitted`, and `email_verification_reset` natively over `POST /api/ui-event` (zero extra REST endpoints, works across Web, native clients, and `UiScenario` tests), with optional subclass hooks (`beforeEmailVerificationRequest()`, `onEmailVerified()`, `onEmailVerificationResetHook()`) and server-side proof consumption (`isEmailInputVerified()`, `consumeVerifiedEmail()`).
  - Added Cache-backed `EmailVerificationCodeService` (bound via `EmailVerificationCodeServiceInterface` with `bindIf`) enforcing hashed codes, configurable length, expiration in minutes, resend cooldown, max failed attempts, and verified proof TTL under `config('usim.email_verification')`.
  - Updated modular frontend `components/input/index.js`, `components/button/index.js`, and `ui-components.css` with Verify/Resend live countdown button, collapsible numeric OTP input (`inputmode="numeric"`, `autocomplete="one-time-code"`), verified badge + Change reset link, and automatic submit gating for sibling `requires_verification` buttons.
  - Added vendor-first `UsimMailable` base class (`UsimMailable::resolveEmailView()`) serving `usim::emails.verify-email-code`, `usim::emails.email-changed-notice`, and `usim::emails.reset-password` directly from `packages/idei/usim/resources/views/emails/` with zero-copy app overrides under `resources/views/emails/`.
- **ORM-Agnostic User Invitation Onboarding (`usim_user_invitations`, `UsimUserInvitation`, `UserInvitationRecord`, `UserInvitationRepositoryInterface`, `EloquentUserInvitationRepository`, `PhpFileUserInvitationRepository`, `InMemoryUserInvitationRepository`, `UserInvitationServiceInterface`, `UserInvitationService`)**:
  - Added single-use invitation codes (`INV-XXXX-XXXX`, configurable expiration in `config('usim.invitations.expires_hours')`) backed by a hexagonal repository port supporting `'eloquent'`, `'file'` (`usim_user_invitations.json`), and `'memory'` drivers, plus package migration `packages/idei/usim/database/migrations/users/0002_01_05_000002_create_usim_user_invitations_table.php`.
  - Updated `UsersManager` (`UsersManager.php` + `users-manager.layout.yaml`) so inviting a new user generates and revokes role/unit-scoped invitation codes instead of admins entering user emails/passwords; `Register` accepts invitation codes (inline toggle or `?invitation=` query parameter) and applies pre-assigned roles and unit upon verified registration.
- **Declarative `.layout.yaml` Auth Screens & Profile Inline Security Flows (`Login`, `Register`, `Profile`, `ForgotPassword`, `ResetPassword`)**:
  - Migrated all Auth entry screens and their installer stubs (`login.layout.yaml`, `register.layout.yaml`, `profile.layout.yaml`, `forgot-password.layout.yaml`, `reset-password.layout.yaml`) to USIM's declarative layout system with stable responsive widths (`min(..., 92vw)`), `declare(strict_types=1);`, and `UserRepositoryInterface` DIP.
  - Added optional minimized profile image uploader (`uploader_profile`, `minimized: true`) alongside `name` in both `Profile` and `Register`.
  - Replaced `Profile` email/password link flows with inline collapsible panels: **Change Email** (current password + OTP verification on new email + security alert `EmailChangedNoticeMail` sent to old address) and **Change Password** (current password + new password + repeat password).
- **5-Level Live Refresh & Real-Time Topic Sync in `UsersManager` (`admin.users`)**:
  - Added `UserMasterDetailService::TOPIC` (`'admin.users'`), declarative `refresh:` block (`tmr_auto_refresh`, `interval: 0`, `on_focus: true`, `topics: [admin.users]`), manual `btn_refresh` (`icon: refresh`), `onUpdatedProfile()` cross-screen handler, and `notifyTopicChanged()` emissions from `UsersManager`, `Profile`, and `Register` (enabling same-tab, cross-tab `BroadcastChannel`, and multi-user Reverb/Echo Signal-then-Sync with dirty-form protection).

### Changed (v4.0.0)
- **BREAKING — Registration & User DTO Contracts (`RegisterData`, `RegisterService`, `RepositoryRegisterAction`, `UserDetailDTO`, `UserMasterDetailService`)**:
  - Replaced `RegisterData::$sendVerificationEmail` with `RegisterData::$emailVerified` (default `true`, since emails are verified via OTP before account creation) and merged `'email_verified_at'` into `InteractsWithUsim` `$fillable`.
  - Removed `UserDetailDTO::$sendVerificationEmail`, `UserDetailDTO::$emailVerified`, and the verified/unverified email status/badge split in `UsersManager` (status summary now shows `:name · :email` and `input_email` is read-only when editing users).
- **Vendor-First Email Views & `UsersManager` Translations**:
  - Updated `ResetPasswordNotification` to resolve `usim::emails.reset-password` via `UsimMailable::resolveEmailView()` and stopped copying email Blade templates into consuming apps during `usim:install`.
  - Removed shadowed app-level legacy `lang/{es,en}/screens/admin/users_manager.php` files so `UsersManager` resolves translations exclusively from `packages/idei/usim/lang/`.

### Fixed (v4.0.0)
- **Modular Component `.update()` Delegation Inside Modals (`ui-renderer.js`, `components/input/index.js`)**:
  - Persisted `layer.renderer = modalRenderer` in `openModal()`, added `UIRenderer::findComponentInstance()` across primary and active `modalOverlayStack` renderers, and ensured `releaseModalLayer()` invokes `.destroy()` on modal components (cleaning up countdown timers and listeners cleanly).
- **Modal Login → `ForgotPassword` & `ResetPassword` Access / `url.intended` Loop (`Login`, `ForgotPassword`, `ResetPassword`, `HandlesAuthorization`)**:
  - Updated `Login::onNavigateForgotPassword()` to call `closeModalAndNavigate(ForgotPassword::class)` when opened as a modal, preventing stale modal stacks from re-opening `Login` over `ForgotPassword`.
  - Changed `ForgotPassword` and `ResetPassword` to `Visibility::PUBLIC` (`$showInMenu = false`), added `ResetPassword::postLoadUI()` to hydrate fresh query tokens on cached renders, and logged out any active session upon successful password reset.
  - Added `HandlesAuthorization::isNonIntendedAuthRoute()` so `/auth/login`, `/auth/register`, `/auth/forgot-password`, and `/auth/reset-password` are never stored or followed as `url.intended` post-login destinations.

### Removed (v4.0.0)
- **BREAKING — Legacy Link-Based Email Verification (`MustVerifyEmail`)**:
  - Removed `CustomVerifyEmailNotification`, `EmailVerificationService`, `EmailVerified` screen/stub/translations, `resources/views/emails/verify-email.blade.php`, `InteractsWithUsim::sendEmailVerificationNotification()`, `MustVerifyEmail` interface from `UsimUser` / scaffolded `User`, and REST endpoints `GET /api/email/verify/{id}/{hash}` and `POST /api/email/resend` from `AuthController` / `routes/api.php`.

### Added (v3.9.0)
- **Vendor-First Tracked Async Jobs Port & `usim_jobs` Persistence (`JobStatus`, `JobRecord`, `JobRepositoryInterface`, `UsimJob`, `EloquentJobRepository`, `PhpFileJobRepository`, `InMemoryJobRepository`, `JobCollectionEvaluator`, `PackageMigrationPathResolver`)**:
  - Added the 8th hexagonal repository port `jobs` (`config('usim.repositories.jobs')` / `USIM_JOBS_REPOSITORY`), supporting `'eloquent'` (default, `usim_jobs` table loaded directly from `packages/idei/usim/database/migrations/jobs/0002_01_07_000001_create_usim_jobs_table.php`), `'file'` (`storage/app/usim/usim_jobs.json`), `'memory'`, or any custom `class-string` implementation.
  - Added `JobStatus` (`queued`, `running`, `completed`, `failed`, `cancelled`) and immutable `JobRecord` (`inlineBadgeText()`, `with()`, `toArray()`, `fromArray()`), plus batch resolution queries `latestBySubjects()` (zero N+1 for tables/grids/lists) and `latestByCorrelations()` (AI Chatbot turns), `hasActiveJobs()`, and `pruneTerminalOlderThan()`.
  - Added `PackageMigrationPathResolver::resolveJobsDriver()` so legacy 7-key repository configurations omitting `'jobs'` retain exact migration path counts.
- **Lifecycle Coordinator, Job Trait & Opt-In Email Notifications (`UsimJobTracker`, `TracksUsimJob`, `TrackedJobFinishedNotification`, `lang/{en,es}/jobs.php`)**:
  - Added scoped `UsimJobTracker` persisting `QUEUED` state before calling `Bus::dispatch()` (safe under `QUEUE_CONNECTION=sync`), supporting progressive stage updates, cooperative cancellation, Reflection-based `retry()` reconstruction, Signal-then-Sync `UsimTopicChanged` broadcasts (`['topic', 'version']` only with graceful `try/catch` fallback), and idempotent (`notified_at`) opt-in email notifications for both Eloquent `Notifiable` users and non-Eloquent on-demand mail routes.
  - Added `TracksUsimJob` (intentionally omitting `use Queueable;` to avoid trait collisions) and non-queued `TrackedJobFinishedNotification` (dispatched directly from background queue workers without stalling on non-default queues).
  - Shipped vendor-first EN/ES translations under `packages/idei/usim/lang/{en,es}/jobs.php`.
- **Mode B Inline Collection & Conversational Screen Monitoring (`InteractsWithTrackedJobs`, `Table`/`ServiceTableModel`, `CardGrid`, `ItemList`, `ElementPropertyApplier`, `Screen`, `ScreenLifecycleOrchestrator`)**:
  - Added `job_subject` / `jobSubject()` enrichment across `Table` + `ServiceTableModel` (`job_status` column), `CardGrid`, and `ItemList` (omitted from `getDefaultConfig()` so unused JSON snapshots remain identical), placing `'job_subject'` before `'service'` in `ElementPropertyApplier::PRIORITY_CUSTOM_KEYS`.
  - Added Octane-safe `InteractsWithTrackedJobs` (zero trait collisions with `InteractsWithMasterDetail`), hooked via `Screen::getDeclaredTopics()` (`trackedJobTopics()`) and `ScreenLifecycleOrchestrator::finalizeEventContext()` (`synchronizeTrackedJobsLifecycle()`), managing `lbl_job_status`, `chk_notify_job_email` (opt-in switch), `btn_run_job` (`Button::enabled()`), and adaptive `tmr_auto_refresh` polling (`2000ms` while active, `0` when idle).
- **`php artisan usim:jobs` Command, `--jobs` Flags & Documentation (`UsimJobsScaffoldCommand`, `ScreenJobsPatcher`, `JobsHistoryManager`, `stubs/scaffolding/jobs/*`)**:
  - Added `php artisan usim:jobs` to idempotently instrument existing Screens (AST inspection + line-preserving PHP/YAML patching with automatic `Screen::resolveServiceTopic()` detection for Master-Detail layouts) and/or scaffold tracked Jobs (`--ai` for Laravel 13 AI configuration, `--test`, `--dry-run`, `--interactive`, `--show-command`, and repeatable LIFO `--undo` via `.usim-jobs-history.json`).
  - Added publishable vendor-first stubs (`php artisan vendor:publish --tag=usim-jobs-stubs`: `job.php.stub`, `job_ai.php.stub`, `test.pest.php.stub`).
  - Added `--jobs` flag to both `php artisan usim:screen` and `php artisan usim:crud` (across `table`, `grid`, and `panel` list modes).
  - Added [ASYNC_JOBS_MONITORING_GUIDE.md](docs/ASYNC_JOBS_MONITORING_GUIDE.md) (human Getting Started) and [ASYNC_JOBS_MONITORING_AI_REFERENCE.md](docs/ASYNC_JOBS_MONITORING_AI_REFERENCE.md) (AI technical contract).

### Fixed (v3.8.2)
- **Select Value Reset on Incremental `options` Diffs (`ui-renderer.js`, `components/select/index.js`, `Select`)**:
  - Guarded the legacy `changes.options` and `changes.placeholder` fallback blocks in `UIRenderer.updateComponent()` with `!handledByComponentUpdate` so they no longer overwrite `UsimSelectComponent.update()`, and preserved `changes.value` / current DOM selection in the legacy fallback when no modular `update()` handler is registered.
  - Updated `UsimSelectComponent` to keep `this.config.value` synchronized with DOM `change` events, preserve the current DOM selection when `options` refresh without an explicit `value` diff (e.g., `on_focus` refresh), sync `placeholder` updates without requiring an `options` payload, and cleanly reset/select placeholders or multiple selections.
  - Made `Select::options()` idempotent when the new options array is strictly identical to `$this->config['options']`, avoiding redundant `options` diffs on `item_selected` and `on_focus` refreshes in Master-Detail screens.

### Changed (v3.8.1)
- **Pluggable Remote Push Transport (`ui-renderer.js`, `usim-echo.js`, `shared/ui-event.js`)**:
  - Decoupled `window.USIM_PUSH` from direct `window.Echo` coupling by introducing `setRemoteTransport()`, `clearRemoteTransport()`, and `getSocketId()` (retaining `syncEchoChannels()` and automatic Echo fallback for backwards compatibility), with `usim-echo.js` registering the default Echo transport regardless of script load order.
  - Exposed `window.getUsimSocketHeaders()` and attached `X-Socket-ID` to `/api/ui-event` requests in `ui-renderer.js` and `components/shared/ui-event.js` so Laravel's `toOthers()` broadcasting excludes the originating tab.

### Fixed (v3.8.1)
- **Graceful Broadcast Degradation & Self-Echo Prevention (`Screen`, `ui-renderer.js`)**:
  - Updated `Screen::notifyTopicChanged()` to use `broadcast(new UsimTopicChanged(...))->toOthers()` wrapped in `try/catch` with `Log::warning()`, preventing Reverb/broadcaster outages from aborting HTTP mutations while eliminating redundant self-echo refreshes on the originating tab.
  - Added cross-transport deduplication in `window.USIM_PUSH` (suppressing duplicate remote Echo deliveries immediately after a sibling-tab `BroadcastChannel` message or repeated `(topic, version)` signals).
- **Passive Timer Push Coalescing (`components/timer/index.js`)**:
  - Queued and coalesced `push`/`focus` triggers arriving while `TimerComponent` is `inFlight`, executing one trailing refresh in `finally` instead of dropping concurrent updates in passive (`interval: 0`) mode.
- **Focus Protection & Forced-Render Fingerprinting (`InteractsWithMasterDetail`, `ChatDemo`)**:
  - Included `'focus'` in `InteractsWithMasterDetail::onRefresh()` automatic refresh sources so unnamed `on_focus` timers preserve dirty-form protection in `editing` mode.
  - Updated `ChatDemo::syncViewData()` to evaluate `hasDataChanged($fingerprint)` before the `$force` check so forced renders persist the latest fingerprint and subsequent unchanged push refreshes emit zero diff.

### Added (v3.8.0)
- **Progressive Live Refresh & Version Gating (`Screen`, `HandlesScreenProperties`, `Timer`, `RefreshConfigApplier`, `LayoutDefinitionParser`)**:
  - Added `$state_data_fingerprint`, `Screen::hasDataChanged(string $fingerprint): bool`, and `Screen::resetDataFingerprint(): void`, backed by `HandlesScreenProperties` persisting `state_*` properties declared on base `Screen::class` while skipping `null` base defaults so empty snapshots stay `[]`.
  - Added declarative root `refresh:` YAML block (`LayoutDefinitionParser::extractRefreshConfig()`, `RefreshConfigApplier`, wired in `LayoutOrchestrator`, ignored by `ElementPropertyApplier`) supporting `action`, `interval` (ms, `0` = passive event/focus mode), `repeat`, `pause_when_hidden`, `on_focus` (`bool|int` ms cooldown), `topics`, `enabled`, `immediate`, and `parameters`.
  - Hardened `Timer` (PHP + `components/timer/index.js`) with `pauseWhenHidden()`, `onFocus()`, `topics()`, non-overlapping chained `setTimeout` + `inFlight` lock, automatic `visibilitychange` pause/revalidate, `window.focus` revalidation, exponential backoff capped at `60000ms`, `window.online` recovery, and full `destroy()` listener teardown.
- **Automatic Cross-Screen, Sibling-Tab & Master-Detail CRUD Sync (`InteractsWithMasterDetail`, `UsimEventDispatcher`, `UIChangesCollector`, `ui-renderer.js`, `UiMemoryRenderer`)**:
  - Eliminated stale-cache re-renders in `InteractsWithMasterDetail` (`postLoadUI()` and `onBackToList()` refresh master collections), added `onRefresh()`, `onUnitChanged()`, `refreshView()`, `refreshActiveDetail()` with **dirty-form protection** (warns with toast in `editing` mode on automatic refresh instead of overwriting user inputs, while auto-hydrating `viewing` mode and manual refreshes), and added `afterDetailCreated()` / `afterDetailUpdated()` / `afterDetailDeleted()` hooks.
  - Added domain topic pub/sub (`Screen::resolveServiceTopic()`, `subscribedTopics()`, `getDeclaredTopics()`, `notifyTopicChanged()`, `onTopicChanged()`, `resolveTopicTargetAction()`) with filtered `topic_changed` dispatch in `UsimEventDispatcher` (skipping `source_screen` and unsubscribed screens) plus automatic CRUD emission (`crudMutationTopic()`, `relatedCrudTopics()`, `notifyCrudMutation()`) for `crud.<entity>` and `#[BelongsTo]` topics.
  - Added the `broadcast_topics` reserved response meta-key (`UIChangesCollector::addBroadcastTopic()`, `SPECIAL_UI_KEYS` in `ui-renderer.js`, `RESERVED_KEYS` in `UiMemoryRenderer` + `.stub`) and the `window.USIM_PUSH` bus using `BroadcastChannel('usim:topics')` for zero-infrastructure sibling-tab sync.
- **Vendor-First *Signal-then-Sync* Multi-User Broadcasting (`UsimTopicChanged`, `UsimBroadcastClientConfig`, `UsimServiceProvider`, `usim-echo.js`, `app.blade.php`)**:
  - Added `Idei\Usim\Events\UsimTopicChanged` (`ShouldBroadcastNow`, carrying only `['topic', 'version']`, with dot-safe `channelNameFor()` segment sanitization, `channelPattern()`, and `registerDefaultChannel()`), `UsimBroadcastClientConfig::resolve()` (safe public client config without exposing secrets), and automatic vendor-first registration of `/broadcasting/auth` + default channel authorization (`web` and `device` guards, respecting app-level `routes/channels.php` overrides) in `UsimServiceProvider::registerUsimBroadcasting()`.
  - Bundled browser-ready `pusher.min.js`, `echo.iife.js`, and `usim-echo.js` loaded conditionally in `app.blade.php` only when `usim.broadcasting.enabled` is active and a public key is configured, bridging `window.Echo` into `window.USIM_PUSH`.
- **Live-Refresh CLI Flags in `php artisan usim:screen` and `php artisan usim:crud`**:
  - Added `--refresh`, `--poll=`, `--on-focus`, and `--topics=` to `usim:screen` (and defaulted `--type=kiosk` to 15s polling + `onRefresh()`).
  - Added `--poll=`, `--topics=`, and `--no-refresh-button` to `usim:crud`, generating `btn_refresh`, `refresh:` (`on_focus: true`, entity + `#[BelongsTo]` topics), `relatedCrudTopics()`, and `protected Timer $tmr_auto_refresh;` cleanly by default.
  - Added [LIVE_REFRESH_AND_REALTIME_GUIDE.md](docs/LIVE_REFRESH_AND_REALTIME_GUIDE.md) and [LIVE_REFRESH_AND_REALTIME_AI_REFERENCE.md](docs/LIVE_REFRESH_AND_REALTIME_AI_REFERENCE.md).

### Changed (v3.8.0)
- Updated `config/usim.php` (package + app) with `broadcasting` (`enabled`, `register_routes`, `channel_prefix`, `channel_type`, and `client` settings) and added `"laravel/reverb"` to `packages/idei/usim/composer.json` `suggest`.
- Aligned production Docker/Compose/Deploy/Nginx templates for VPS multi-app isolation (`COMPOSE_PROJECT_NAME`, `REVERB_HOST_PORT`), optional Reverb (`--profile broadcasting`), and Google Cloud Run dynamic `$PORT` / `OCTANE_WORKERS`.

### Fixed (v3.8.0)
- Sanitized dotted topic segments to underscore (`crud.product` ➔ `usim.topics.crud_product`) in `UsimTopicChanged::channelNameFor()` and `ui-renderer.js` so Laravel's `Broadcaster` `{topic}` wildcard (`[^\.]+`) authorizes private topic channels reliably.
- Preserved existing `ScaffoldHistoryManager` and interactive wizard prompt compatibility alongside the new `--refresh`/`--poll`/`--on-focus`/`--topics` scaffolding flags.

### Added (v3.6.0)
- **Environment-Aware Shell Reset Button Configuration (`config/usim.php`, `UsimConfig`, `ConfigReader`, `StatusBar`, `Menu`, `MenuStub.php.stub`, `StatusBar.php.stub`)**:
  - Added the `reset_button` configuration block to `config/usim.php` (`enabled` master toggle + `environments` allowlist defaulting to `['local', 'development', 'staging', 'testing']`, configurable via `USIM_RESET_BUTTON_ENABLED` and `USIM_RESET_BUTTON_ENVIRONMENTS`).
  - Added `UsimConfig::$resetButtonEnabled`, `UsimConfig::$resetButtonEnvironments`, `UsimConfig::isResetButtonEnabled(?string $environment = null)`, and live `UsimConfig::shouldShowResetButton(?string $environment = null)` (backed by `ConfigReader::raw()`), replacing hardcoded `app()->isProduction()` checks in `StatusBar` and `StatusBar.php.stub`.
  - Added the Reset (`R`) button (`btn_reset`, action `reset_app` + `onResetApp()`) to the right side of the top navigation bar (`menu_right_section`) in `App\UI\Screens\Menu` and the installable `stubs/screens/MenuStub.php.stub` so guest screens (`MainLayout` / `Home`) have the same environment-gated reset control as `WorkbenchLayout`'s `StatusBar`.

### Fixed (v3.6.0)
- **Empty `left_panel` on Direct URL Navigation (`AbstractLayout`, `LayoutRenderCoordinator`)**:
  - Exposed `AbstractLayout::clearNonPersistentAuxiliarySlots(bool $emitClearContainer = true)` and added `AbstractLayout::collapseEmptyNonPersistentSlots()`.
  - Updated `LayoutRenderCoordinator::renderWrappedLayout()` to clear and collapse non-persistent auxiliary slots from cached layouts before embedding `main` and to collapse any empty non-persistent collapsible slot as a safety net after slot mounting, preventing stale empty `left_panel` (or `right_panel` / `bottom_panel` / `top_bar`) panes when opening a Screen directly via URL while preserving `$persistOnNavigate = true` panels.

### Added (v3.5.0)
- **Layout-First, Vendor-First `php artisan usim:screen` Scaffolding Architecture (`ScreenLayoutResolver`, `ScreenSlotRegistry`, `ScreenPresetRegistry`, `ScreenStubRenderer`, `ScreenLangFileRenderer`, `ScreenScaffoldPlanner`, `ScreenInteractiveWizard`, `ImperativeScreenPatcher`, `StubTemplateRenderer`)**:
  - Added customizable vendor-first declarative Screen stubs under `stubs/scaffolding/screen/` (`screen.php.stub`, `screen.layout.yaml.stub`, `test.pest.php.stub`), publishable via `php artisan vendor:publish --tag=usim-screen-stubs` (and included in `--tag=usim-stubs`) with file-by-file `stubs/usim/screen/` override resolution and `--package-stubs` opt-out.
  - Introduced Open/Closed extensible registries (`ScreenSlotRegistry` + `SlotDefinitionInterface` for `top_bar`, `left_panel`, `right_panel`, `bottom_panel`, `status_bar`, `status_bar_right`, and `ScreenPresetRegistry` + `PresetDefinitionInterface` for `basic`, `workspace`, `modal`, `kiosk`), keeping `DeclarativeScreenGenerator` as a thin backwards-compatible facade.
- **Safe, Repeatable `php artisan usim:screen --undo` & Shared Scaffolding History (`ScaffoldHistoryManager`, `ScreenHistoryManager`, `ScaffoldFileRecorder`, `ScaffoldUndoRunner`)**:
  - Extracted the LIFO history stack and CLI undo workflow into reusable vendor-first classes shared by `usim:screen` (`.usim-screen-history.json`) and `usim:crud` (`.usim-crud-history.json`).
  - Added `--undo` and full generation `--dry-run` preview to `usim:screen`, supporting `--undo --dry-run`, SHA-256 manual edit protection, `--force` backup restoration, empty-directory pruning, `usim:discover` re-sync, and atomic rollback of sibling `--request` + translation files.
- **Rich `--help` Command Examples & Interactive `--show-command` on `usim:screen` and `usim:crud` (`ScaffoldHelpBuilder`, `ScaffoldCommandLineBuilder`, `CrudCommandLineSpec`, `BaseScaffoldCommand::displayEquivalentCommand()`)**:
  - Added categorized, copy-paste-ready usage examples to `php artisan usim:screen --help` and `php artisan usim:crud --help`.
  - Added `--show-command` to both commands so interactive wizards print the exact reproducible non-interactive Artisan command (`--no-interaction`, safely quoted) and proceed with execution (or preview planned files without writing when combined with `--dry-run`).

### Changed (v3.5.0)
- **Layout-First Default in `php artisan usim:screen` (and `usim:scaf`)**:
  - Default `php artisan usim:screen <Name>` invocations now generate declarative Screens using USIM's unified layout system (`declare(strict_types=1);`, explicit `public static ?string $layout = 'default';`, auto-discovered sibling `<kebab-name>.layout.yaml`, and `i18n: auto` translations when `--i18n` is passed).
  - Preserved `--imperative` as an explicit opt-out for PHP `startingUI()` Screens (updating `basic.php.stub` and `basic_i18n.php.stub` to also declare `public static ?string $layout = 'default';`).

### Fixed (v3.5.0)
- Replaced undefined `$this->input_filter->getValue()` / `$this->input_command->getValue()` calls in scaffolded `left_panel` and `bottom_panel` handlers with PHPStan Level 9-compliant `$this->input_*->get('value', '')`.
- Honored `--no-interaction` when `name` is omitted in `php artisan usim:screen` so non-interactive pipelines fail cleanly instead of attempting to prompt.

### Changed
- Replaced the legacy development launcher references across package and application documentation with the new cross-platform launchers:
  - Linux/macOS/WSL: `./usim.sh` with `-r` / `--reset`.
  - Windows PowerShell: `.\usim.ps1` with `-Reset`.
- Updated the post-install guidance from `usim:install` to show the new launch commands and destructive reset behavior for each platform.

### Added (v3.4.0)
- **Vendor-First Tabular Drill-Down Mode in `php artisan usim:crud --list=table` (`TableListable`, `TableQuery`, `TablePageResult`, `ServiceTableModel`, `Table::service()`, `Table::onRowClick()`, `screen_table.layout.yaml.stub`, `test_table.pest.php.stub`)**:
  - Added `--list=table` (extending `--list=panel|grid|table`, also in `--interactive` and `--undo`) rendering `tbl_items` + `cnt_table_toolbar` (`input_table_search`) in `main` with drill-down into `cnt_detail_form` and `btn_back` (`chevron-left`) in `slots.top_bar`, leaving `left_panel`, `right_panel`, and `bottom_panel` free.
  - Added pure DTO/contract layer (`TableListable`, `TableQuery`, `TablePageResult::fromRows()`) and the vendor-first `ServiceTableModel` adapter (`Table::service()` with automatic fallback to `Listable`-only services and `Table::onRowClick()`), eliminating per-CRUD `*TableModel` boilerplate.
  - Updated `service.php.stub` to implement `TableListable` alongside `Listable` and `CardListable`, and added `onTblItemsColumnClicked()`, `onChangePage()`, and `onTableSearch()` to `InteractsWithMasterDetail`.
- **Explicit Listing Field Control (`--list-fields=` & `#[CrudField(inList: ?bool = null)]`)**:
  - Added `--list-fields="field1,field2,..."` to `php artisan usim:crud` (with strict validation against DTO fields) and `inList: ?bool = null` to `#[CrudField]` / `CrudFieldDescriptor` so developers can keep fields in the stack and detail form while excluding them from (or forcing them into, and ordering) `panel`, `grid`, and `table` listings.

### Added (v3.3.0)
- **CardGrid Drill-Down Presentation Mode in `php artisan usim:crud --list=grid` (`UsimCrudScaffoldCommand`, `CrudStubRenderer`, `InteractsWithMasterDetail`, `MasterDetailScreen`, `screen_grid.layout.yaml.stub`, `test_grid.pest.php.stub`)**:
  - Added `--list=panel|grid` (default `panel`, also available in `--interactive` wizard) allowing CRUD screens to render their master collection inside `main` using `CardGrid` (`grd_items`, `pagination_mode: load_more`, `gap: 16px`, automatic `image_aspect_ratio` inference from the first DTO image field, `on_card_click: item_selected`) with clean drill-down into `cnt_detail_form` and a `chevron-left` Back button (`btn_back` ➔ `onBackToList()`) in `slots.top_bar`.
  - Keeps `left_panel`, `right_panel`, and `bottom_panel` 100% free during detail view so screens can host nested *Master-Detail ➔ Master-Detail* workflows (e.g., Documents with previews ➔ Document Comments) without horizontal crowding.
  - Updated `service.php.stub` so scaffolded services implement `CardListable` (`query(CardQuery): CardPageResult` + `toCardItem()` mapping image previews, title, subtitle, and status badges) alongside `Listable`, while remaining compatible with existing `Listable`-only services via `CardGrid`'s automatic fallback.
  - Decoupled master collection property ownership between `InteractsWithMasterDetail` (resolving `$lst_items`, `$grd_items`, and `$cnt_empty_state` dynamically) and `MasterDetailScreen` / scaffolded screens (declaring exact non-nullable master properties).
  - Updated EN/ES CRUD screen translation stubs with `actions.back` (`Back` / `Volver`) and `grids.items.*` (`load_more_label`: `See more` / `Ver más`).
- **Safe, Repeatable `php artisan usim:crud --undo` with LIFO History & Overwrite Restoration (`CrudHistoryManager`, `UsimCrudScaffoldCommand`)**:
  - Persists a 10-entry LIFO history stack in `storage/framework/cache/.usim-crud-history.json` recording created vs overwritten (`--force`) files, SHA-256 checksums, base64 backups of overwritten contents, and whether `--discover` was executed.
  - Supports `--undo --dry-run` (preview deletions/restorations and modified-file warnings without touching disk), atomic SHA-256 edit protection (aborts without modifying anything if generated files were edited manually unless `--undo --force` is passed), exact restoration of files overwritten with `--force`, safe empty-directory pruning up to standard root boundaries, and automatic `usim:discover` re-sync when applicable.

### Added (v3.2.0)
- **Zero-Code Transparent Flyout Auto-Upgrade for Existing `<= v3.1.1` Apps (`NavTree`, `nav-tree/index.js`)**:
  - Changed `NavTree`'s default `flyout` config to `null` (auto-detect): in `compact` (Activity Bar) mode, `NavTree` now opens the client-side Flyout Drawer automatically even when an existing consumer app's local `SidebarMenu` still emits the legacy `on_group_click: 'open_menu_group'`. Upgrading from `<= v3.1.1` now requires only `composer update idei/usim` + `php artisan vendor:publish --tag=usim-assets --force` with zero PHP code edits.
  - Apps that explicitly want the legacy `left_panel` behavior can opt out via `->flyout(false)`, and custom `onGroupClick(...)` handlers remain unaffected.

### Changed (v3.2.0)
- **Vendor-First (Zero-Copy) Workbench Shell in `php artisan usim:install` (`InstallAppScaffoldingManager`)**:
  - Stopped cloning built-in Workbench shell files (`MainLayout.php`, `WorkbenchLayout.php`, `workbench-layout.layout.yaml`, `HandlesShellActions.php`, `SidebarMenu.php`, `SidebarSubmenuPanel.php`, `StatusBar.php`) into `app/UI/` during installation. Fresh installs now scaffold only app entry points (`MainMenu.php`, `Home.php`, `Menu.php`, `Registered.php`) while serving the Workbench shell directly from `vendor/idei/usim` (matching the Vendor-First Admin Suite introduced in `v3.0.0`), so future shell improvements roll out automatically via `composer update` while still allowing optional per-file overrides in `app/UI/`.

### Added (v3.1.2)
- **Native Client-Side Flyout Drawer for Activity Bar Submenus (`NavTree::flyout()`, `nav-tree/index.js`, `nav-tree/index.css`, `SidebarMenu`)**:
  - Added a dedicated client-side Flyout Drawer (`.usim-nav-flyout`) anchored to the right edge of the Activity Bar so top-level submenu groups open instantaneously (`0ms`, no server round-trip) without hijacking or overwriting `WorkbenchLayout`'s `left_panel` slot (keeping Master-Detail lists and screen-owned explorer panels intact).
  - Supports recursive multi-level nested submenus (inline accordions), active screen/route highlighting, automatic close on item selection / outside click / `Escape` (restoring trigger focus) / close button, and full cleanup in `destroy()`.

### Fixed (v3.1.1)
- **Missing `globe` SVG icon for `LanguagesManager` (`resources/icons/globe.svg`, `content-render.js`, `docs/ICONS_GUIDE.md`)**:
  - Added `globe.svg` to the standard publishable icon library (now **84 SVG icons**) and added `globe: '🌐'` to the client-side Unicode fallback map in `content-render.js` so `LanguagesManager` renders its icon consistently whether icons are published or skipped.
- **Installation `Home` typography and layout polish (`stubs/screens/HomeStub.php.stub`, `stubs/views/landing.blade.php`, `stubs/lang/{es,en}/landing.php`)**:
  - Removed redundant *Sign in* and *Create account* buttons from the hero section (already available in the top bar).
  - Fixed stretched hero badge (`alignItems('flex-start')`) and removed unintended secondary-label box styling on body copy, enabling `NewLabel::markdown()` and larger typography across the hero, capability cards, and developer playbook code blocks.

### Changed (v3.1.1)
- **Deterministic Language List Ordering (`LanguageMasterDetailService::list()`)**:
  - Sorted languages consistently across all repository drivers (`eloquent`, `file`, `memory`): fallback language first, followed by active languages in alphabetical order, and inactive languages last in alphabetical order (covered by `tests/Feature/I18nRepositoriesAndManagersTest.php`).

### Added (v3.1.0)
- **Automatic SVG Icon Library Publication in `php artisan usim:install` (`InstallCommand`, `InstallWorkflowBuilder`, `InstallScaffoldingManager`)**:
  - Integrated `bootstrap.publish-icons` into the `usim:install` workflow right after `bootstrap.publish-assets`, automatically detecting the `usim-icons` publish tag (`ServiceProvider::pathsToPublish(null, 'usim-icons')`) and publishing all **83 standard SVG icons** to `public/vendor/idei/usim/icons/`.
  - Added `--skip-icons` CLI flag to `php artisan usim:install` for automated or custom setups that want to skip icon publication without affecting the rest of the installer.
  - Added non-destructive reinstall semantics: running `usim:install` without `--force` publishes only missing standard icons while preserving existing files and never modifying or deleting custom application icons in `public/images/icons/`; passing `--force` refreshes the standard icons in `public/vendor/idei/usim/icons/` while still leaving `public/images/icons/` untouched.
  - Added `InstallScaffoldingManager::ensureIconsConfig()` to verify or append the default `usim.icons` (`paths` + `aliases`) section in `config/usim.php` without overwriting existing user-configured paths or aliases.
  - Added unit and integration tests in `tests/Feature/InstallIconsTest.php` and updated `docs/ICONS_GUIDE.md`, `README.md`, `docs/GETTING_STARTED.md`, and `docs/package-update-and-consumer-upgrade-guide.md`.

### Changed (v3.1.0)
- **Interactive Developer-Playbook `Home` Screen for Fresh Installations (`stubs/screens/HomeStub.php.stub`, `stubs/views/landing.blade.php`, `stubs/lang/{es,en}/landing.php`, `stubs/tests/Feature/HomeMenuScreenTest.php.stub`)**:
  - Redesigned the scaffolded `Home` screen using native USIM components (`Container` with `elevated()`/`card()`/`grid()`/`flexRow()`, `NewLabel` with standard SVG icons, `Button`, and reactive `$state_topic` + `onSelectTopic()` incremental diffs).
  - Included ready-to-use, bilingual (ES/EN) developer examples covering: (1) customizing `App\Models\User` via `InteractsWithUsim` or connecting an existing user model/repository, (2) scaffolding CRUDs (`usim:crud --model=...` / `--with-stack=...`) with `User`/`UsimDevice` relations, and (3) configuring units, languages, devices, and Screen-level permissions/roles.
- **Clean Default Units & Devices in Package Config (`packages/idei/usim/config/usim.php`, `stubs/lang/{es,en}/unit.php`)**:
  - Removed institution-specific sample units (`idei`, `ingeo`, `oafa`, `comunicación`) and hardcoded lab devices (`tv-idei`, `sensor-hall`) from the package defaults, keeping only mandatory system units (`main`, `lobby`) plus a single generic example unit (`general`) and a commented-out device example.

### Fixed (v3.0.1)
- **Clean-install `Trait "Spatie\Permission\Traits\HasRoles" not found` during `composer require idei/usim` (`packages/idei/usim/composer.json`, `UsimServiceProvider`, `config/usim.php`)**:
  - Declared `"spatie/laravel-permission": "^6.0|^7.0|^8.0"` in `packages/idei/usim/composer.json` (matching supported Laravel `10.x`–`13.x` versions) and updated `README.md` requirements.
  - Updated `UsimServiceProvider::injectUsimAuthGuards()` to avoid invoking `class_exists(UsimDevice::class)` during `boot()` when the default package device model is used.
  - Replaced `class_exists('App\Models\User')` / `class_exists('App\Models\Device')` in `packages/idei/usim/config/usim.php` with `is_file(app_path(...))` so `App\Models\User` is not autoloaded before `usim:install` attaches `InteractsWithUsim` in the same process.
- **Missing Spatie `teams` / `usim_unit_id` configuration on fresh `php artisan usim:install` (`InstallScaffoldingManager`)**:
  - Updated `InstallScaffoldingManager::publishConfig()` to publish `config/permission.php` (`permission-config`) when missing, configure `'teams' => true` and `'team_foreign_key' => 'usim_unit_id'` (preserving any custom foreign key), and synchronize runtime `config('permission.*')` + `PermissionRegistrar::initializeCache()` prior to running package migrations and access seeding.

### Added (v3.0.0)
- **Hexagonal Persistence Ports & Multi-Driver Adapters across All 7 Framework Aggregates (`Idei\Usim\Contracts\Repositories\*`, `Idei\Usim\DTOs\Persistence\*`, `Idei\Usim\Persistence\{Eloquent,File,Memory}\*`, `config/usim.php['repositories']`)**:
  - Defined pure POPO repository contracts (`LanguageRepositoryInterface`, `TranslationRepositoryInterface`, `UnitRepositoryInterface`, `PermissionRepositoryInterface`, `RoleRepositoryInterface`, `UserRepositoryInterface`, `DeviceRepositoryInterface`) exchanging immutable `readonly` records (`LanguageRecord`, `TranslationKeyRecord`, `TranslationValueRecord`, `TranslationEntryRecord`, `UnitRecord`, `PermissionRecord`, `RoleRecord`, `UserRecord`, `DeviceRecord` with extensible `$attributes`).
  - Shipped three built-in drivers per aggregate (`'eloquent'`, `'file'` backed by deterministic PHP/JSON manifests in `storage/app/usim/` and `lang/`, and `'memory'`) plus custom `class-string` resolution via `config('usim.repositories.*')` / `USIM_*_REPOSITORY` environment variables.
  - Added lightweight POPO `Authenticatable` + `AuthorizableActorInterface` / `PairableActorInterface` runtime actors (`Idei\Usim\Auth\UsimUserActor`, `Idei\Usim\Auth\UsimDeviceActor`), `RepositoryRegisterAction`, `EmailVerificationService`, and `RepositoryUnitContextResolver` (including `availableOperationalUnits()` and `userUnitsWithRoles()`) so authentication, email verification, unit scoping, screen authorization, and device PIN/token pairing run identically with zero SQL tables when using `'file'` or `'memory'`.
- **Vendor-First (Zero-Copy) Built-in Admin Suite & Multi-Root Screen Discovery (`Idei\Usim\Screens\Admin\*`, `Idei\Usim\Services\Admin\*`, `Idei\Usim\DTOs\Admin\*`, `ScreenRootRegistry`)**:
  - Packaged `UsersManager`, `DevicesManager`, `AdminDevicePairingScreen` (`ApprovePairingRequest`), `RolesManager`, `UnitsManager`, `LanguagesManager`, `TranslateManager`, `EditTranslationDialog`, `DevicePairingScreen`, and `KioskScreen`—along with their `MasterDetail` / `Listable` services, `DetailMutationResult` value object, `.layout.yaml` files, `ComponentIdGenerator` built-in contexts, and EN/ES translations—directly inside `idei/usim`.
  - Introduced `ScreenRootRegistry` (including `registerRoot()` / `clearAdditionalRoots()`) scanning both app (`App\UI\Screens`) and package (`Idei\Usim\Screens`) screen roots while giving automatic override precedence to host application screens sharing the same route slug.
- **`InteractsWithUsim` Lifecycle Trait & Built-in `UsimUser` / `UsimDevice` Models (`Idei\Usim\Models\*`)**:
  - Added `Idei\Usim\Models\Concerns\InteractsWithUsim` using Eloquent's `initializeInteractsWithUsim()` hook (`mergeFillable(['profile_image', 'terms_accepted_at'])` and `mergeCasts(['terms_accepted_at' => 'datetime'])`) alongside `HasRoles`, `HasApiTokens`, `usimUnits()`, `globalRoles()`, and password/verification notifications—keeping consumer `App\Models\User` classes clean and extensible.
  - Added `Idei\Usim\Models\UsimUser` and `Idei\Usim\Models\UsimDevice` as ready-to-use package Eloquent actor models.
- **Modular, Idempotent, Driver-Aware Package Migrations (`packages/idei/usim/database/migrations/*`, `PackageMigrationPathResolver`)**:
  - Organized USIM SQL migrations into modular subdirectories (`core`, `i18n/languages`, `i18n/translations`, `units`, `access`, `users`, `devices`) guarded by `Schema::hasTable()` / `Schema::hasColumn()` checks and loaded selectively from `UsimServiceProvider` only for domains configured with `'eloquent'` (fixing the legacy `usim_role_settings` → `roles` foreign-key ordering bug and publishable optionally via `--tag=usim-migrations`).
- **Getting Started Guide (`docs/GETTING_STARTED.md`)**:
  - Added a dedicated Getting Started guide covering 3-step Eloquent installation, zero-SQL / hybrid `file` & `memory` setup, Vendor-First Admin Suite overrides, and first CRUD scaffolding.

### Changed (v3.0.0)
- **Slimmed `php artisan usim:install` (`InstallCommand`, `InstallAppScaffoldingManager`, `InstallsDatabaseScaffolding`, `InstallsActorsManagerScaffolding`, `InstallMigrationStatusChecker`, `SeedAccessControl`)**:
  - `configureUserModel()` now attaches `InteractsWithUsim` and actor interfaces via AST (`ClassModifier`) instead of cloning 80+ lines of stub methods, `$fillable`, and `casts()` into `app/Models/User.php` (and skips model modification altogether when `repositories.users !== 'eloquent'`).
  - `InstallsDatabaseScaffolding`, `InstallMigrationStatusChecker`, and `SeedAccessControl` are now driver-aware: SQL connectivity checks and `php artisan migrate` run directly against package migrations only when at least one domain uses `'eloquent'`.
- **Decoupled Core Services from Direct Eloquent Queries**:
  - Refactored `TranslationService`, `LangSyncService`, `RoleAndPermissionSyncService`, `UnitsSyncService`, `UnitTranslationGenerator`, `UsersSyncService`, `DeviceSyncService`, `ScreenDiscoveryService`, `SpatieScreenAuthorizer`, `DeviceSecurityGuard`, `HandlesAuthorization`, and `HandlesPackageShellActions` to operate exclusively through repository ports (`UnitContextResolverInterface` now returns `UsimUnit|UnitRecord|null`).

### Removed (v3.0.0)
- Removed obsolete installer stubs and legacy app-level duplicates (`stubs/migrations/*`, `stubs/models/Device.php.stub`, `stubs/screens/Admin/*`, `stubs/screens/Device/*`, `stubs/services/{User,Role,Units,Device,Permissions}/*`) and eliminated the unused legacy `usim_unit_user` pivot table from unit migrations.

### Added (v2.30.0)
- **Minimized `Uploader` Mode with Standalone JS Overlay (`Uploader::minimized()`, `uploader/index.js`, `uploader/index.css`)**:
  - Added `'minimized' => false` default config and fluent `Uploader::minimized(bool $minimized = true)` (usable declaratively in `.layout.yaml` as `minimized: true`).
  - When enabled, renders a compact thumbnail button (`42px` height, aspect-aware width) inside the form—displaying the stored/uploaded image preview or a clean SVG placeholder—while keeping `<input type="hidden" name="*_temp_ids">` inside the form container so `collectContextValues()` submits pending uploads unchanged.
  - Clicking the button opens a lightweight, client-side JS overlay (`z-index: 9000`, layered below `ImageCropEditor` at `10000` and completely independent of USIM's server-driven modal protocol) hosting the full dropzone (drag & drop, crop editor, preview, `remove_action`), with close via `×`, backdrop click, or `Escape` (guarded while `ImageCropEditor` is open), real-time thumbnail synchronization across uploads/removals/diffs, and DOM cleanup in `destroy()`.
  - Adopted `minimized: true` in `UsersManager` (`app/UI/Screens/Admin/users-manager.layout.yaml`) using a 3-column grid (`cols: [1fr, 1fr, auto]`) with `upl_profile_image` aligned inline to the right of `input_email`, alongside always-visible `txt_other_units` and contextual `chk_roles` unit labels.

### Fixed (v2.30.0)
- **Incremental `label` diffs wiping out form component DOM & reactive `Checkbox` updates (`ui-renderer.js`, `checkbox/index.js`)**:
  - Fixed `UIRenderer::updateComponent()` fallback for `changes.label`, which previously executed `element.textContent = changes.label` directly on non-button container elements (wiping out all child `<input type="checkbox">` elements when a checkbox group's label changed dynamically). It now skips components defining `update()` and otherwise targets only inner `<label>` elements.
  - Implemented `UsimCheckboxComponent::update(changes)` supporting incremental diffs for `label`, `options`, `selected_values`, `value`, `checked`, `disabled`, `required`, `layout`, and `error_message` without destroying checkbox inputs (covered by `tests/js/checkbox-component.test.mjs`).

### Added (v2.29.0)
- **Single-Component `Uploader` Media UX & Configurable Aspect Ratios in `usim:crud` / `usim:dto` (`Uploader`, `ImageWidget`, `FieldSpecificationParser`, `CrudField`, `InteractsWithMasterDetail`)**:
  - Replaced the composite `cnt_media_<field>` (`Image` + `Uploader` side-by-side) layout on mutable Master-Detail screens with a **single `Uploader` component** (`protected Uploader $upl_<snake>;`) that renders the stored image preview directly inside the dropzone (`existingFile($dto-><prop>)`), shows a `×` remove button (`e.stopPropagation()`), and reserves `Image` (`protected Image $img_<snake>;`) strictly for read-only explorers or `readonly: true` fields.
  - Added configurable aspect ratio tokens in `--fields` supporting both **unconstrained images** (`photo:image?` → `aspect: null`, `object-fit: contain`, no forced cropper) and **fixed aspect ratios** via CLI-friendly `image_{x}_{y}` aliases (`avatar:image_1_1?`, `banner:image_16_9?`) or parameterized `image(x:y)` / `image(x_y)` modifiers (`banner:image(16:9)?`, `photo(4:3)?`), with strict fail-fast positive integer ratio validation (`1..100`) and lossless DTO `#[CrudField(type: 'image', aspect: '16:9')]` emission.
  - Changed `#[CrudField]` and `CrudFieldDescriptor` default `$aspect` from `'1:1'` to `null` (unconstrained unless explicitly declared).
  - Added `Uploader::storage(string $directory)` (delegating 100% DRY to `ImageSourceResolver::normalizeStorageDirectory()` / `resolveStoredSource()` with `_storage_path` snapshot deserialization), `Uploader::removeAction(?string $action)`, `Uploader::aspect(AspectRatio|string|null $ratio)`, and `Uploader` support in `TranslationAutoHydrator`.
  - Added 100% USIM-protocol deferred media removal in `InteractsWithMasterDetail`: `protected array $state_cleared_media = []` + `onClearMedia(string $component = '')` (`remove_action: clear_media`), deferring physical `UploadService::deleteFile()` execution until `onSaveDetail()` so cancelling or switching rows safely preserves existing files on disk.

### Fixed (v2.29.0)
- **Eloquent `--model` image column inference marking `image` fields as read-only (`EloquentModelInspector`)**:
  - Fixed `EloquentModelInspector::buildColumnDescriptor()` so inferred `image` columns remain mutable (`readonly: false`) and scaffold `Uploader` + `resolveUploadedImage()` on editable `--model` screens instead of a static read-only `Image`.

### Added (v2.28.0)
- **Eloquent Model Scaffolding (`--model=` & `--except=` on `usim:crud` and `usim:dto`, `Idei\Usim\Console\Commands\Support\Crud\Eloquent\*`)**:
  - Added `EloquentModelInspector`, `ModelColumnSchemaReader`, `ModelCastResolver`, `ModelRelationInspector`, and `EloquentRepositoryRenderer` plus publishable stubs `repository_eloquent.php.stub` and `lookup_service.php.stub` (all PHPStan Level 9 clean and Octane-safe).
  - Running `php artisan usim:crud [Name] --model=<Model>` (auto-inferring `<Model>Manager` when `[Name]` is omitted) inspects DB schema columns (`Schema::getColumns()` with automatic `$fillable`/`$casts` fallback when unmigrated), `$casts` (detecting `BackedEnum` → `Select` + `Rule::enum(...)`, booleans, numbers, dates/datetimes), and `BelongsTo`/`BelongsToMany` relations to generate the full Clean-Architecture stack (`DTO` + `RepositoryInterface` + `Eloquent*Repository` with `snake_case`↔`camelCase` mapping, eager loading without N+1, and `sync()` + `Service` + `Screen`/`YAML`/`UIRequest`/i18n/test) while keeping `Screen` 100% decoupled from Eloquent.
  - Automatically reuses existing `Listable` Services for related `BelongsTo`/`BelongsToMany` models or scaffolds lightweight `*LookupService` classes so relational `Select`/`ItemList` controls work out-of-the-box.
  - Added partial `--fields` widget override support (e.g. promoting `TEXT` to `richtext` or adding a display-only `badge`) and `--except` column exclusions on both `usim:crud --model` and `usim:dto --model`.
  - Added Getting Started Eloquent example (Example 5), CLI reference, AI reference updates, and full SQLite Eloquent lifecycle tests (`tests/Feature/UsimCrudEloquentModelTest.php`).

### Added (v2.27.0)
- **Standalone DTO Scaffolding Command (`php artisan usim:dto`, `UsimDtoScaffoldCommand`, `UsimConfig::$dtosNamespace`/`$dtosPath`)**:
  - Added `php artisan usim:dto <name> [--fields=...] [--package-stubs] [--force]` generating immutable, PHPStan Level 9-compliant `readonly` DTOs (`Arrayable<string, mixed>`, `fromArray()`, `withId()`, `toArray()`) in the configurable standard DTOs folder (`config/usim.php['dtos_namespace']` / `['dtos_path']`, defaulting to `App\DTOs` / `app/DTOs`, also reused by `usim:crud`).
  - Added case-insensitive canonical suffix enforcement in `BaseScaffoldCommand::applyForceSuffix()` so `Product`, `ProductDTO`, `ProductDto`, `product_dto`, and `product-dto` always produce `ProductDTO` without suffix duplication.
  - When `--fields` is omitted, generates a ready-to-use showcase DTO demonstrating every USIM-supported field type (`image`, `string`, `string?`, `email`, `password`, `url`, `tel`, `date`, `datetime`, `time`, `color`, `text?`, `richtext?`, `badge`, `int`, `float`, `bool`, `enum(Style)`, `one(Listable)`, `many(Listable)`).
- **Extensible Open/Closed `CrudWidgetRegistry` & Hardened Shared `--fields` DSL (`FieldSpecificationParser`, `Idei\Usim\Console\Commands\Support\Crud\Widgets\*`)**:
  - Extracted `FieldSpecificationParser` as the single source of truth shared between `usim:dto` and `usim:crud`, enforcing strict validation (rejecting unknown/typo types, invalid or duplicate PHP property names, empty/trailing commas, unbalanced/nested parentheses, extra colons, prefix `?type`, double `??`, `bool?`, and `many(...)?`).
  - Introduced `CrudWidgetInterface`, `AbstractCrudWidget`, and `CrudWidgetRegistry` (registered as a singleton in `UsimServiceProvider`), enabling host apps and packages to register custom field widgets via `app(CrudWidgetRegistry::class)->register(new CustomWidget)` without modifying core parser, inspector, or stub renderer classes.
  - Added built-in widget strategies integrated end-to-end across `usim:dto`, `usim:crud`, `#[CrudField]`, `CrudSchemaInspector`, `CrudStubRenderer`, `InteractsWithMasterDetail`, and CRUD stubs (`lang_screen_{es,en}.php.stub`):
    - **`RichTextWidget`** (`richtext`, `rich_text`, `rte`, `html` → `RichText` `rte_*`, `span: 2`, configurable `toolbar`, `string|max:50000`).
    - **`LabelWidget`** (`label`, `badge`, `pill`, `chip`, `tag` → display-only `NewLabel` `lbl_*`, excluded from `UIRequest`, hydrated via `->text(...)`, with `labels_lang_{es,en}` entries and automatic preservation of existing values in `onSaveDetail()`).
    - **`EnumSelectWidget`** (`enum(BackedEnum)` + automatic native PHP `BackedEnum` property reflection → `Select` `sel_*`, hydrated via `InteractsWithMasterDetail::loadSelectOptionsFromEnum()`, validated with `Rule::enum(...)`).
    - **`InputWidget`** extended with native `url`, `tel`/`phone`, `date`, `datetime`/`datetime-local`, `time`, and `color` HTML5 input flavors alongside `text`, `email`, and `password`.
  - Expanded `MASTER_DETAIL_CRUD_GUIDE.md` Getting Started with 5 practical end-to-end examples (E-Commerce Catalog, Editorial CMS, CRM & Events, DTO-First `usim:dto`, and custom `CrudWidgetRegistry` extension) and synced `MASTER_DETAIL_CRUD_AI_REFERENCE.md`, `usim_context_prompt.md`, `docs/README.md`, and `README.md`.

### Fixed (v2.27.0)
- **Master-Detail `Image` & `Uploader` reactive diff updates, reset synchronization, and single-image replacement (`UsimImageComponent`, `Uploader`, `UploaderComponent`, `InteractsWithMasterDetail`)**:
  - Added `UsimImageComponent::update()` to apply incremental diffs (`src`, `alt`, `caption`, dimensions, styling) directly to the live DOM without requiring full remounts.
  - Added monotonic `reset_version` counter to `Uploader::clear()` and `UploaderComponent::update()` so clearing pending uploads reliably triggers client-side dropzone resets even when `existing_file` was already `null`, plus 404 delete recovery and clean single-image replacement.
- **Required `Select` validation errors and `Checkbox`/`Select` `TypeError` on `UIRequest` error binding (`Select`, `Checkbox`, `UIRequest`, `CrudStubRenderer`, `select/index.js`, `ui-components.css`)**:
  - Updated `Select::errorMessage(?string)` and `Checkbox::errorMessage(?string)` to accept `null` (normalizing empty strings to `null`) and aligned `UIRequest::passedValidation()` to call `errorMessage(null)`, eliminating the HTTP 500 `TypeError` when clearing passing fields during validation failures.
  - Added inline error rendering and clearing (`error_message` / `error`, `.ui-select-error`, `.ui-select-error-message`, `aria-invalid`) in `UsimSelectComponent` and `ui-components.css`.
  - Fixed `CrudStubRenderer` to emit `$this->t('.attributes.…')` and `$this->t('.toast.fix_errors')` (instead of global `t(...)`) in generated `UIRequest` classes.
- **Cropped image MIME/extension mismatch causing broken `<img>` rendering (`image-crop-editor/index.js`, `UploadController`)**:
  - Updated `ImageCropEditor` to preserve transparency (`image/png` / `.png` for SVG/PNG sources, `image/webp` / `.webp` for WebP, `image/jpeg` / `.jpg` for JPEG) and rewrite the output filename extension to match the actual exported MIME type.
  - Hardened `UploadController::uploadTemporary()` and `serveFile()` to inspect real file bytes via `finfo` (`detectUploadedMimeType()`, `resolveSafeExtension()`, `detectServedMimeType()`), preventing mismatched extensions on upload and serving mismatched legacy files with their true `Content-Type` while preserving `image/svg+xml` for genuine SVGs.

### Added (v2.26.0)
- **Configurable Folder-Based Permission-Aware Navigation Auto-Discovery (`config/usim.php['navigation']`, `UsimConfig::$navigation`, `Idei\Usim\Support\Config\*`, `Idei\Usim\Navigation\Discovery\*`)**:
  - Added typed immutable configuration DTOs (`NavigationConfig`, `MenuGroupConfig`, `MenuScreenConfig`, `NavigationDiscoveryMode`) parsed once via `ConfigReader` and exposed as `UsimConfig::$navigation`, supporting `discovery_mode` (`auto` | `only`), `collapse_single_item` (`false` by default so permitted folders retain their dropdown), `max_depth` (recursive multi-level subfolders), configurable `exclude_folders`/`exclude_screens`/`exclude_suffixes`, per-folder `groups` (`label` runtime i18n key or literal, SVG/emoji `icon`, `order`, `enabled`, `flatten`, `collapse_single`, `items_order`), and per-`screens` overrides (`order`, `icon`, `label`, `visible`, `modal`, virtual `group` relocation).
  - Decomposed `AutoDiscoveredMenuProvider` into a SOLID, Octane-safe, PHPStan Level 9 pipeline (`ScreenCandidateSourceInterface` / `ManifestScreenCandidateSource`, `ScreenEligibilityPolicy`, `MenuTextResolver`, `MenuIconResolver`, `ScreenMenuMetaResolver`, `MenuGroupResolver`, `FolderNavigationOrganizer`) keeping CRAP Load at `0`.
  - Added optional `Screen::$menuOrder` (`?int`, `getMenuOrder()`) and `Screen::$menuIcon` (`?string`, SVG registry name or emoji) static metadata overrides on `Idei\Usim\Screen`.
  - Upgraded `MenuBuilder` & `MenuItem` with `autoDiscover()`, `extendGroup(string $groupKey, Closure $callback)`, `registeredScreenClasses()` (deduplicating manual items), automatic `checkAccess()` enforcement on `screenShow()`, and automatic pruning of empty submenus across all navigation targets (`MenuDropdown` and `NavTree`).
  - Added stable `group_key` (`key`) routing across `MenuTargetInterface`, `NavTree`, `MenuDropdown`, `nav-tree/index.js`, `SidebarMenu`, and `SidebarSubmenuPanel` (plus their install stubs) with backward-compatible `group_label` fallback and translated `lbl_panel_title` resolution.
  - Refactored `MainMenu`, `DemosMenuProvider` (using `extendGroup('demo', ...)`), `Demo\*` screens (`RightPanelDemo::shouldShowInMenu()`, `SlotProjectionDemo::shouldShowInMenu()`, `$showInMenu = false` on embedded helpers), and `stubs/navigation/Menus/MainMenu.php.stub` to use `$menu->autoDiscover()` by default.
  - Added developer guidelines (`docs/guidelines/NAVIGATION_AUTO_DISCOVERY_GUIDELINES.md`), AI technical reference (`docs/NAVIGATION_AUTO_DISCOVERY_AI_REFERENCE.md`), updated agent rules & context prompts, and added comprehensive Pest unit/feature tests (`tests/Unit/NavigationAutoDiscoveryTest.php`).

### Fixed (v2.26.0)
- **Package CI PHP stub linter false failure on standalone block placeholders (`.github/workflows/package-ci.yml`)**:
  - Updated the `Lint generated PHP stubs` workflow step to clear standalone block placeholder lines (`{{ imports }}`, `{{ dto_import }}`, etc.) prior to replacing inline placeholders with `StubPlaceholderTest` (mirroring `BaseScaffoldCommand::renderStubContent()` and preserving exact line numbers) and to emit `::error file=...` annotations on real syntax errors.

### Added (v2.25.0)
- **Native `1:1` Image + Uploader Field Support in `usim:crud` (`CrudField`, `CrudFieldDescriptor`, `CrudSchemaInspector`, `CrudStubRenderer`, `InteractsWithMasterDetail`)**:
  - Added `image` widget support via `#[CrudField(type: 'image', storage: 'uploads/images', aspect: '1:1')]`, `--fields="image:image"`, and automatic property-name inference (`image`, `photo`, `avatar`, `thumbnail`, `cover`, `picture`).
  - Mutable screens scaffold `cnt_media_<field>` pairing a `1:1` (`192px × 192px` by default) `Image` component (with USIM deterministic placeholder fallback) alongside a `1:1` `Uploader` (`aspect: "1:1"`, automatic cropper), plus `InteractsWithMasterDetail::resolveUploadedImage()` to confirm temporary uploads or preserve existing images on save; read-only explorers scaffold `Image` only.
  - Added `alt` and `caption` to `ElementPropertyApplier::TRANSLATABLE_TEXT_PROPERTIES` for declarative `.key` / `t:` resolution on `Image` components.
  - Expanded `MASTER_DETAIL_CRUD_GUIDE.md` Getting Started tutorial and `MASTER_DETAIL_CRUD_AI_REFERENCE.md` with the complete `Category` (`1:N`) + `Tags` (`M:N`) + `Product` (`1:1` image) example.

### Fixed (v2.25.0)
- **`Uploader` dark-theme contrast, single-image width collapse, and `setExistingFile(null)` handling (`resources/assets/css/components/uploader/index.css`, `resources/assets/js/components/uploader/index.js`)**:
  - Replaced legacy light-only CSS fallback variables with USIM `--ui-*` theme tokens (`--ui-text-strong`, `--ui-text`, `--ui-text-muted`, `--ui-surface`, `--ui-border-strong`), added `width: 100%` base sizing on `.ui-uploader-dropzone` so single-image uploaders never collapse to `0px`, and guarded `setExistingFile(null)` to restore `.ui-uploader-dropzone-content` instead of inserting `<img src="null">`.
- **PHPStan Level 9 & PHP 8.5 strictness on `usim:crud` generated classes (`Detailable`, `request.php.stub`, `CrudStubRenderer`, `CrudSchemaInspector`)**:
  - Marked `Detailable` `@template-covariant TDetail of object`, renamed the generated `UIRequest` builder method to `toDetailDto()` so it never collides with `UIRequest::toDto(string $dtoClass)`, added `@var list<int|string>` docblocks on array request properties, ensured PHP 8.5 parameter default consistency on generated DTO constructors, and honored non-nullable `one(...)` rules in `--fields`.

### Added (v2.24.0)
- **Capability-Driven Master-Detail CRUD Scaffolding (`php artisan usim:crud`, `UsimCrudScaffoldCommand`, `CrudSchemaInspector`, `CrudStubRenderer`)**:
  - Added `php artisan usim:crud` supporting three workflows:
    1. **Existing Service (`--service=...`):** inspects any predefined Service via PHP Reflection, detects implemented capabilities (`Listable`, `Detailable`, `CreatableDetail`, `UpdatableDetail`, `DeletableDetail`), infers field widgets and validation rules directly from the detail `DTO` constructor/properties, and scaffolds the declarative `Screen` + `<kebab-name>.layout.yaml` + `UIRequest` + `en`/`es` `i18n: auto` translations + Pest feature test. Automatically generates clean read-only Master-Detail explorers (`screen_readonly.php.stub`, omitting `UIRequest` and mutation buttons) when the Service only implements `Listable` + `Detailable`.
    2. **Rapid Mock-Stack Prototyping (`--with-stack=json|session|memory --fields=...`):** scaffolds a complete Eloquent-agnostic `Screen ➔ Service ➔ RepositoryInterface` stack backed by immutable `readonly` DTOs and seed-populated flat-file JSON (`storage/app/usim/*.json`), `session()`, or in-memory repositories.
    3. **Interactive Wizard:** launched automatically when running `php artisan usim:crud` without arguments (while honoring `--no-interaction` in CI/automation pipelines), plus `--dry-run`, `--discover`, and `--force` flags.
- **DTO-Oriented Master-Detail Contracts & Relation Attributes (`Idei\Usim\Contracts\MasterDetail\*`, `Idei\Usim\Attributes\Crud\*`)**:
  - Added `Detailable` (`findDetail()`), `CreatableDetail` (`createDetail()`), `UpdatableDetail` (`updateDetail()`), and `DeletableDetail` (`deleteDetail()`), keeping central-panel DTO operations cleanly decoupled from Eloquent and preventing unintended inline single-label inputs inside the left-panel `ItemList`.
  - Added `#[BelongsTo(Service::class)]` (`1:N` `Select` auto-hydrated from any `Listable` service), `#[BelongsToMany(Service::class)]` (`M:N` multi-select searchable `ItemList` wired to any `Listable` service), and `#[CrudField(...)]` for optional widget, validation rule, grid span, `readonly`, or `ignore` overrides.
- **Octane-Safe Reusable Master-Detail Screen Engine (`Idei\Usim\Concerns\InteractsWithMasterDetail`, `Idei\Usim\Screens\MasterDetailScreen`)**:
  - Encapsulated the Master-Detail state machine (`empty` | `viewing` | `editing` | `creating`) in per-instance `state_*` properties over `WorkbenchLayout` (`slots.left_panel` + `slots.top_bar` + `main`), handling initial empty state, selection hydration, `+ New` creation mode, change reset/cancellation, `ConfirmDialog` deletion confirmation, and ghost-free `ItemList` refresh synchronization.
- **Publishable & Cascading Scaffolding Stubs (`BaseScaffoldCommand`, `UsimServiceProvider`)**:
  - Added `php artisan vendor:publish --tag=usim-crud-stubs` (`stubs/usim/crud/*`) and `--tag=usim-stubs` (`stubs/usim/*`).
  - Upgraded `BaseScaffoldCommand::stubsPath()` and `renderStubContent()` with file-by-file cascading lookup (`stubs/usim/...` overriding package defaults without stub drift on untouched files), indent-preserving multiline block injection, and `--package-stubs` bypass flag.
- **Visibility Test Assertions (`Idei\Usim\Testing\ScreenTestHarness`)**:
  - Added `assertComponentVisible(string $name)` and `assertComponentHidden(string $name)` to `ScreenTestHarness`.

### Fixed (v2.23.1)
- **`404 Screen not found for this component` on built-in `WorkbenchLayout` shell screens (`Idei\Usim\Support\ComponentIdGenerator`, `ComponentIdGeneratorInterface`, `UIIdGenerator`):**
  - Registered built-in package contexts (`Idei\Usim\Screens\SidebarMenu`, `SidebarSubmenuPanel`, `StatusBar`, `Idei\Usim\Layout\WorkbenchLayout`, `MainLayout`, and `Idei\Usim\Modals\ConfirmDialog`) directly in `ComponentIdGenerator::ensureServicesLoaded()` after loading `bootstrap/cache/usim_screens.php`, so `POST /api/ui-event` and `GET /api/ui-data` resolve built-in component IDs across separate HTTP requests without requiring `usim:discover` or app-level copies.
  - Added `ComponentIdGeneratorInterface::registerContext()` / `UIIdGenerator::registerContext()` and a defense-in-depth `loadDynamicClientContexts()` fallback on bucket miss that probes configured layouts/shell screens, active/opened client screens, and stacked modals (`ClassName@layer`).
  - Added cross-request regression tests in `tests/Feature/WorkbenchLayoutAndNavigationTest.php` resetting `ComponentIdGeneratorInterface` between initial `GET /api/ui/*` and subsequent `POST /api/ui-event` calls.

### Added (v2.22.0)
- **Enhanced `php artisan usim:screen` Scaffolding (`UsimScreenScaffoldCommand`, `DeclarativeScreenGenerator`)**:
  - Added `--layout=` (`default`, `workbench`, `main`, `none`, or FQCN), `--slots=` (`top_bar,left_panel,right_panel,bottom_panel,status_bar,status_bar_right`, `all`, `none`, plus aliases), `--visibility=` (`public`, `authenticated`, `guest`), `--yaml`, `--imperative`, `--test`, `--discover`, and `--interactive` (also triggered automatically when omitting the `name` argument).
  - Added modern declarative presets (`--type=workspace`, `--type=modal`, `--type=kiosk`) generating both the PHP Screen and its auto-discovered sibling `<kebab-name>.layout.yaml`, synchronized `i18n: auto` language files (`en`/`es`) when `--i18n` is passed, matching Pest feature tests (`--test`), and route URL preview while preserving 100% backwards compatibility with existing `usim:screen <Name>` / `usim:scaf` workflows.
- **Built-in Package Layouts (`Idei\Usim\Layout\WorkbenchLayout` & `Idei\Usim\Layout\MainLayout`), Built-in Fallback Workbench Shell (`SidebarMenu`, `SidebarSubmenuPanel`, `StatusBar` with SVG Icons & Auto-Discovered Navigation), Short Layout Aliases & Complete `usim:install` Scaffolding**:
  - Shipped `Idei\Usim\Layout\WorkbenchLayout` (+ sibling `workbench-layout.layout.yaml`) and `Idei\Usim\Layout\MainLayout` directly inside `packages/idei/usim/src/Layout/`, enabling zero-config usage in any consuming application.
  - Shipped built-in fallback Workbench shell screens (`Idei\Usim\Screens\SidebarMenu`, `Idei\Usim\Screens\SidebarSubmenuPanel`, `Idei\Usim\Screens\StatusBar`, and `HandlesPackageShellActions`) resolved automatically via `Screen::resolveShellScreenClass()` in `ScreenLifecycleOrchestrator` and `UsimEventDispatcher` whenever `App\UI\Screens\SidebarMenu` or `App\UI\Screens\StatusBar` are not present in a consuming app.
  - Added `Idei\Usim\Navigation\AutoDiscoveredMenuProvider` (and `Screen::$showInMenu` opt-out): automatically scans accessible navigable screens (`checkAccess()['allowed']`, excluding layouts, `$layout = null` modals/kiosks, auth/device/testing/shell screens) when `App\UI\Navigation\Menus\MainMenu` is absent, placing `Home` first with the SVG `home` icon and grouping multi-screen subdirectories cleanly.
  - Upgraded `UsimNavTreeComponent` (`js/components/nav-tree/index.js`) and `UsimMenuDropdownComponent` (`js/components/menudropdown/index.js`) to render semantic SVG icons (`home`, `user`, `settings`, `bolt`, `sun`, `moon`, `info`, `logout`, `sliders`, etc.) via `USIM_COMPONENT_HELPERS.createIconElement()` so Activity Bar and dropdown icons are crisp and theme-adaptive (light/dark).
  - Extended `ContainerLayoutLoader::hasDefaultLayout()` and `resolvePath()` to walk concrete parent classes so subclasses of `Idei\Usim\Layout\WorkbenchLayout` inherit the package's `workbench-layout.layout.yaml` automatically unless overridden by a sibling file.
  - Added `Screen::resolveLayoutClass()` supporting short aliases (`'workbench'`, `'main'`, `'none'`) and resilient fallbacks to built-in package layouts when `App\UI\Layouts\*` overrides have not been published, used consistently across `Screen::getLayoutClass()`, `Screen::getLayout()`, and `UIStateRepository::clearAllForClient()`.
  - Updated `usim:install` (`InstallAppScaffoldingManager`, `InstallContextResolver`, `InstallCommand`, `config/usim.php`) to publish `WorkbenchLayout.php`, `workbench-layout.layout.yaml`, `MainLayout.php`, shared `App\UI\Navigation\Menus\MainMenu`, `Concerns/HandlesShellActions`, `SidebarMenu` (using SVG icons), `SidebarSubmenuPanel`, `StatusBar`, and their `en`/`es` language stubs, defaulting `default_layout` to `WorkbenchLayout` and `guest_layout` to `MainLayout`.

### Fixed (v2.21.0)
- **Invisible `0px × 0px` SVG icons inside `CardGrid` and `ItemCard` (`js/components/shared/content-render.js`, `css/ui-components.css`, `css/components/card-grid/index.css`, `css/components/item-card/index.css`):** updated `createIconElement()` to honor `options.size` (`width`/`height` on `.ui-icon-svg`/`.ui-icon-img`, `font-size` on `.ui-icon-text`), added base dimensions to `.ui-icon-svg`/`.ui-icon-img` in `ui-components.css` (without overriding `.ui-button-icon`/`.ui-label-icon`), and added explicit `.usim-cg-icon`/`.usim-ic-icon` rules so published SVG icons render visibly across toolbars, header actions, card attributes, and action buttons.
- **`CardGrid` static-mode `static_items` desynchronization (`Idei\Usim\Components\CardGrid`):** synchronized `$this->config['static_items']` in `prependCard()`, `removeCard()`, and `patchCard()` (and omitted internal server-only `static_items` from client wire diffs in `ComponentDiffer`) so subsequent search, sort, filter, or pagination queries preserve inserted, patched, and deleted cards.
- **Icon-only action accessibility and `⋮` overflow menu fallback (`js/components/item-card/index.js`):** set `aria-label` from `tooltip` on icon-only inline action buttons (`!label && tooltip`), and fell back to `act.label || act.tooltip || ''` inside the `⋮` overflow menu so icon-only actions always display readable text.
- **Level 1 declarative i18n parity for `CardGrid` and `ItemCard` (`Idei\Usim\Support\ContainerLayoutLoader`):** added `load_more_label`, `clear_filters_label`, `subtitle`, `eyebrow`, `badge`, and `footer_text` to `TRANSLATABLE_TEXT_PROPERTIES` (matching Level 2 `i18n: auto` schemas) and resolved `.key`/`t:key` strings inside `header_actions`.

### Added (v2.21.0)
- **Image storage & placeholder pipeline parity for `CardGrid`, `ItemCard`, and `CardItemDTO` (`Idei\Usim\Support\ImageSourceResolver`, `ItemCard`, `CardGrid`, `CardItemDTO`, `js/components/item-card/index.js`):**
  - Added `imageStorage(?string $dir)`, `imagePlaceholder(...)`, `imagePlaceholderAspect(...)`, `imagePlaceholderColors(...)` on both `ItemCard` and `CardGrid` (plus `imagePlaceholderId()` on `ItemCard` and optional per-item fields on `CardItemDTO`), delegating relative filename resolution to `UploadService::fileUrl()` and empty-image placeholder generation to `ImagePlaceholderGeneratorInterface` identically to `UI::image()`.
  - Added `'scale-down'` support to `imageFit` alongside `'cover'` and `'contain'` across `CardItemDTO`, `ItemCard`, and `UsimItemCardComponent`.
- **Multiple header actions & semantic title styling on `CardGrid` (`CardGrid`, `js/components/card-grid/index.js`, `css/components/card-grid/index.css`):**
  - Added `headerActions(array $actions)` and `addHeaderAction(...)` (accepting `CardActionDTO` or arrays, supporting `variant`, `style`, `icon`, `url`, `disabled`, `tooltip`) while keeping `headerAction()` fully backward compatible.
  - Added `titleStyle(Style|string $style)` for semantic header title coloring (`primary`, `secondary`, `muted`, `success`, `warning`, `danger`, `info`).
- **`CardGrid` / `ItemCard` testing helpers & `Container` tree traversal (`ScreenTestHarness`, `Container`, `CardGrid`):**
  - Extended `Container::findByName()` and `Container::findById()` to search already-mounted child `ItemCard`s inside `CardGrid` without triggering premature lazy service hydration.
  - Added `getCardGrid()`, `findCard()`, `getCard()`, `assertHasCard()`, `assertMissingCard()`, `assertCardCount()`, `assertCardBadge()`, `assertCardHasAction()`, `assertCardMissingAction()`, `clickCardAction()`, and `clickCard()` to `ScreenTestHarness`.

### Fixed (v2.20.1)
- **Dynamically added components missing `component.element` reference (`js/ui-renderer.js`):** updated `UIRenderer::addComponent()` to assign `component.element = element` after `component.render()` (matching `UIComponent::mount()`). Previously, `ItemCard` children mounted incrementally during pagination, search, filtering, or `load_more` had `this.element === null`, causing subsequent `density` or `layout` updates to skip those dynamically added cards while only updating initially mounted cards.
- **Resilient `ItemCard` DOM binding & local layout toggle sync (`js/components/item-card/index.js`, `js/components/card-grid/index.js`, `tests/Feature/CardGridServiceWiringTest.php`):** assigned `this.element` directly in `UsimItemCardComponent::render()`, added a `[data-component-id]` DOM fallback in `update()`, synchronized `childComp.config.layout` when toggling layout from `CardGrid`'s inline toolbar button so subsequent single-card updates preserve the active orientation, and added regression tests verifying `density_changed` and `card_layout_changed` diffs across all mounted cards after `load_more`.

### Added (v2.20.0)
- **New `UI::itemCard()` First-Class Standardized Card Component (`Idei\Usim\Components\ItemCard`, `type: 'item_card'`)**:
  - Added modern, theme-safe card component usable both **standalone** (in any `Screen`, `Container`, `Modal`, or `.layout.yaml`) and **managed as child components inside `CardGrid`**.
  - Closed, typed 6-zone visual anatomy rendered safely via `textContent` (no raw `innerHTML`): media (`image`, `aspectRatio`, `imageFit`, lazy loading + automatic fallback) or `icon`/`avatar`; header (`eyebrow`, `title`, `subtitle`, `badge`/`badgeStyle`); highlight `metric`/`metricLabel`/`metricStyle`; body (`description`, `attributes`, `tags`); bottom-aligned footer (`footerText` + `actions` with automatic `⋮` overflow kebab menu); and semantic styling (`Style` enum with native `border-top` / `border-left` rounded accents, `featured`, `disabled`, `accentColor`, `vertical`/`horizontal`, `elevated`/`outlined`/`flat`, `compact`/`comfortable`/`spacious`).
  - Client-side `UsimItemCardComponent` (`js/components/item-card/index.js`, `css/components/item-card/index.css`) reuses existing `<img>` DOM nodes on `update()` when the image URL is unchanged (zero visual flicker) and supports `.layout.yaml` auto-instantiation (`icrd_` prefix, `item_card`/`itemcard` aliases, `i18n: auto`).
- **New `UI::cardGrid()` Pure Server-Driven Responsive Card Grid (`Idei\Usim\Components\CardGrid`, `type: 'card_grid'`)**:
  - Added responsive 2D CSS Grid container (`--usim-cg-min-width`, optional `maxColumns()`, `gap()`, `cardLayout()`, `variant()`, `density()`, `showLayoutToggle()`) that mounts and manages child `ItemCard` components with **deterministic per-item IDs** (`<grid>__card_<itemId>`) and explicit `card_order` tracking.
  - Added typed domain contract `Idei\Usim\Contracts\CardGrid\CardListable` (`query(CardQuery $query): CardPageResult`), automatic fallback adapter for existing `ItemList\Listable` services, server-side static collection support via `items()`, and immutable DTOs: `CardQuery`, `CardPageResult`, `CardItemDTO`, and `CardActionDTO`.
  - Added integrated responsive toolbar inside `CardGrid`: debounced live search, sort selector + direction toggle, declarative filters (`select`, `multi_select`, `toggle`, `chips`), removable active-filter chips with "Limpiar filtros", collapsible mobile filter bar, and dual pagination (`pages` with `perPageOptions` and incremental `load_more`).
  - Wired all `CardGrid` queries and mutations natively over **`POST /api/ui-event`** (`__usim_card_grid:<target>:query` resolved automatically by `ScreenLifecycleOrchestrator::handleEvent()`) so `ComponentDiffer` produces minimal native `ADD` / `UPDATE` / `DELETE` (`parent: null`) diffs:
    - Single-card mutations (`$grid->card($id)->badge(...)` or `$grid->patchCard($id, ...)`) emit **only** the mutated properties of that `ItemCard` (zero diff on `CardGrid` or sibling cards).
    - `removeCard($id)` emits `{ "<card_id>": { "parent": null } }`, `prependCard()` emits only the new card + shifted `card_order`, and `load_more` keeps already-mounted cards untouched (zero diff) while emitting only newly appended `ItemCard`s.
  - Integrated `UI::itemCard()`, `UI::cardGrid()`, lazy initial service hydration, `ScreenLifecycleOrchestrator` (`connectChild`/`postConnect` reconstruction, dirty-state traversal, event routing), `ContainerLayoutLoader` (`grd_`/`icrd_` prefixes, `card_grid`/`item_card` aliases, `i18n: auto`), `UsimCardGridComponent::getChildMountTarget()`, and `app.blade.php` assets.
  - Added interactive `CardGridDemo` (`app/UI/Screens/Demo/CardGridDemo.php`, `card-grid-demo.layout.yaml`, `MovieCardGridService`, `en`/`es` translations, registered in `DemosMenuProvider`), comprehensive unit/feature tests (`CardGridComponentTest`, `CardGridServiceWiringTest`), user guide (`docs/CARD_GRID_GUIDE.md`), AI technical reference (`docs/CARD_GRID_AI_REFERENCE.md`), and updated JSON contract/context docs.

### Deprecated (v2.20.0)
- **Deprecated legacy `Idei\Usim\Components\Card` (`UI::card()`)**:
  - Marked `@deprecated` in favor of `UI::itemCard()` (`Idei\Usim\Components\ItemCard`) for standardized cards and `UI::container()->card()` for card-styled containers. Existing screens (`Registered`, `EmailVerified`) remain fully backward compatible until migrated.

### Added (v2.19.0)
- **Workbench Center `bottom_panel` (Vertical `Split`) & Sticky `top_bar` Slots**:
  - Extended `WorkbenchLayout` (`app/UI/Layouts/workbench-layout.layout.yaml` and package stub) so the center column (`center_column_container`, `.usim-workbench-center`) hosts:
    - **`top_bar`** (`top_bar_container`, aliases `[header, toolbar]`, `visible: false` by default, `persist_on_navigate: false`): sticky contextual header row (`auto`) directly above `main` that occupies `0px` when unused.
    - **`bottom_panel`** (`bottom_panel_container`, aliases `[bottom, panel, console, terminal]`, `persist_on_navigate: false`) inside a vertical `Split` (`split_center`, `split_size: 240px`, `split_size_target: second`, `collapse_target: second`, `collapse_size: 0px`, `collapsed_panel: second`, `hide_divider_when_collapsed: true`, `min_first_size: 200px`, `min_second_size: 120px`) ideal for consoles, logs, batch output, or AI prompt bars.
  - Extended `AbstractLayout::expandSlot()`, `collapseSlot()`, and `isSlotExpanded()` to toggle `visible` seamlessly on non-Split auxiliary local slots (such as `top_bar`), added `bottom_panel` / `top_bar` alias resolution, and added `.usim-workbench-center` / `top_bar` / `bottom_panel` CSS rules.
  - Extended `SlotProjectionDemo` (PHP, `.layout.yaml`, `en`/`es` translations), `WorkbenchLayoutAndNavigationTest`, `ScreenSlotProjectionTest`, `LAYOUTS_COMPOSITION_GUIDE.md`, `WORKBENCH_AND_UNIFIED_LAYOUTS_AI_REFERENCE.md`, and `usim_context_prompt.md`.

### Fixed (v2.19.0)
- **Split drag size persistence with `split_size_target: 'second'`** (`js/components/split/index.js`): updated `UsimSplitComponent::_startDrag()` to compute and store the second pane's size in `lastExpandedSize` when `split_size_target === 'second'`, preventing vertical/horizontal secondary panes (`bottom_panel`, `right_panel`) from snapping to the wrong size on resize after manual dragging.

### Added (v2.18.0)
- **New `UI::richText()` WYSIWYG HTML Editor Component (`Idei\Usim\Components\RichText`, `type: 'rich_text'`)**:
  - Added dedicated server-driven rich text editor powered by **SunEditor v3.4.3** (MIT, zero dependencies), vendored locally under `resources/assets/lib/suneditor/` and **lazy-loaded** on demand only when a screen renders a `rich_text` component (zero payload overhead on other screens).
  - Fluent PHP builder API in `RichText`: `label()`, `placeholder()`, `value()`, `getValue()`, `toolbar()` (`'basic' | 'standard' | 'full'` or custom SunEditor `buttonList` array), `basicToolbar()`, `standardToolbar()`, `fullToolbar()`, `allowImages()` (base64 data URIs with interactive resize, rotate, mirror, align, and caption editing by default), `imageUploadUrl()`, `maxLength()`, `charCounter()`, `wordCounter()`, `statusbar()`, `lang()`, `required()`, `disabled()`, `readonly()`, `error()`, `helpText()`, `onChange()`, `onInput()`, `debounce()`, and border/sizing helpers.
  - Full USIM integration: `UI::richText()`, client value synchronization & deserialization in `ScreenLifecycleOrchestrator`, declarative `.layout.yaml` support (`rte_` prefix, `rich_text` / `richtext` aliases, and `i18n: auto` hydration in `ContainerLayoutLoader`), automatic light/dark theme synchronization via `usim:theme-changed` (`editor.$.ui.setTheme()`), synced hidden `<textarea>` for form submissions with internal SunEditor modal controls excluded in `UsimButtonComponent::collectContextValues()`, and outer wrapper height override so SunEditor chrome never overlaps sibling components.
  - Added `window.USIM_ASSET_BASE` in `resources/views/app.blade.php`, interactive `RichTextDemo` screen (`en`/`es` translations, registered in `DemosMenuProvider` and `ButtonDemo`), unit/JS tests (`RichTextComponentTest`, `tests/js/rich-text-component.test.mjs`), user guide (`docs/RICH_TEXT_GUIDE.md`), and AI technical reference (`docs/RICH_TEXT_AI_REFERENCE.md`).

### Removed / Breaking Changes (v2.18.0)
- **Removed incomplete Markdown split-view mode from `UI::textarea()`**:
  - Removed `Textarea::mode()`, `Textarea::plainText()`, and `Textarea::markdown()`, along with the split-view editor/preview UI, toolbar, CSS, and bundled `marked.min.js` (`resources/assets/js/lib/marked.min.js`).
  - `UI::textarea()` is now focused exclusively on multi-line plain text input; rich content editing should use `UI::richText()`.

### Fixed (v2.17.1)
- **StatusBar unit selector not updating on unit switch (`UIChangesCollector::add()`):** merged incremental component property deltas (entries without a `parent` key) instead of shallowly overwriting them with `array_replace()`. Previously, when `StatusBar::onChangeUnit()` updated `unit_menu` (`trigger` + `items`) and queued `UsimEvent('unit_changed')`, the subsequent `StatusBar::onUnitChanged()` pass emitted only `{ visible: true, type: 'menudropdown' }` against the already-cached snapshot and clobbered the `trigger` and `items` diff in the response.
- **Activity Bar `NavTree` layout collision on `Home` landing page** (`resources/views/welcome-usim.blade.php`, `css/components/nav-tree/index.css`): scoped global `nav`, `*`, `a`, `code`, `pre`, `h1`, `h2`, `section`, and `footer` rules in `welcome-usim.blade.php` under `.wf` and hardened `nav.usim-nav-tree` positioning/backdrop styles so embedded HTML fragments cannot hijack the Workbench Activity Bar.
- **Stale active screen & Home vs. Role Landing consistency** (`UIController.php`, `AbstractLayout.php`, `ScreenLifecycleOrchestrator.php`, `app/UI/Navigation/Menus/MainMenu.php`, `lang/*/screens/home.php`): updated `UIController::show()` to set `UIStateManager::setClientCurrentScreen()` before `render()`, fixed `AbstractLayout::postLoadUI()` and `ScreenLifecycleOrchestrator::render()` so explicit `main` slot renders are never overwritten by stale cached `state_active_screens`, and switched `MainMenu`'s `🏠` Home item to SPA `screenShow(Home::class)` so clicking `🏠` loads the landing page without colliding with the role's default screen (e.g. `Users`) in `NavTree`.
- **Activity Bar footer icon alignment** (`css/ui-components.css`): cleared the inherited `margin-right: 8px` on `.trigger-icon` and normalized `.trigger-image` / `.menu-dropdown-trigger` box alignment inside `.usim-activity-bar .usim-sidebar-footer` (and collapsed Split sidebars) so the `⚙️` settings icon aligns centered directly beneath circular user profile avatars.

### Added (v2.17.0)
- **Declarative Screen Slot Projections (`slots:` in `.layout.yaml`)**:
  - Extended `ContainerLayoutLoader` and `HandlesScreenProperties` to support a root `slots:` section alongside `grid:` and `timers:`, allowing a single `Screen` to project containers, components, or Sub-Screens into any slot of the active `AbstractLayout` (`left_panel`, `right_panel`, `status_bar` / `status_bar_center`, `status_bar_left`, `status_bar_right`, or custom layout slots) while keeping all projected inline/`include:` components under the host `Screen`'s PHP properties, `$state_*`, `i18n: auto`, and `on*()` event handlers.
  - Added symmetric `slots.main` / `slots.center` / `slots.content` support as an alternative to root `grid:` (with fail-fast `InvalidArgumentException` if both are declared simultaneously), direct `children:` shorthand on non-grid flex/stack containers, `include:` partials, and declarative `screen:` + `params:` Sub-Screen mounting inside `slots:`.
  - Added per-slot control options: `open` (default `true`), `size` (temporary Split width/height override restored automatically on navigation), `fallback` (`ignore` default → `portal_unmounted: true`, plus `inline`, `inline_top`, `inline_bottom` for graceful degradation on `MainLayout` or `$layout = null`), and `persist_on_navigate` (default `false`).
  - Added portal metadata APIs on `Container` (`portalSlot()`, `getPortalSlot()`, `getPortalMeta()`, `portalTargetId()`, `portalUnmounted()`, `clearPortalTarget()`, `setDeclaredSlotScreens()`, `getDeclaredSlotScreens()`, `collectPortalContainers()`, `moveChildToStart()`) and persisted `_layout_slot_meta` across snapshot serialization/deserialization.
- **Contextual `StatusBar` Sub-Slots**:
  - Extended `App\UI\Screens\StatusBar` and `css/ui-components.css` with three non-persistent contextual projection slots (`status_bar_left`, `status_bar_center` with aliases `status_bar` / `status_bar_items`, and `status_bar_right`) that preserve permanent shell controls (`unit_menu` and dev-only `btn_reset`) and automatically hide `lbl_status_message` (`visible: false`) while a Screen projects into `status_bar` / `status_bar_center` (restoring it on clear or navigation).
- **Second-Pane `Split` Sizing, Slot Ownership & Runtime Helpers**:
  - Added `Split::splitSizeTarget('first'|'second')`, `getSplitSize()`, `getSplitSizeTarget()`, and matching JS support in `js/components/split/index.js` so `size:` works identically in `px` or `%` on both `left_panel` (`first`) and `right_panel` (`second`).
  - Extended `LayoutInterface` and `AbstractLayout` with `isSlotExpanded()`, `setSlotSize()`, `restoreSlotSize()`, `registerExternalSlotsFromTree()`, `resolveProjectionSlot()`, `prepareScreenPortals()`, `mountDeclaredSlotScreens()`, slot ownership tracking (`$state_slot_owners`), and seamless coexistence with `SidebarSubmenuPanel` in `left_panel`.
  - Added `Screen` (`HandlesNavigation`) helpers: `openSlot()`, `closeSlot()` (collapses own portals while preserving component state unless `clear: true`), `toggleSlot()`, `isSlotOpen()`, and `slotContainer()`.
  - Extended `UIChangesCollector` with `patchComponent()` (merges incremental component patches without clobbering initial full payloads) and multi-target `clear_containers` accumulation, and updated `ui-renderer.js` to mount `portal_slot` / `portal_target_id`, skip `portal_unmounted` subtrees, and process `clear_containers`.
- **Demo, Tests & Documentation**:
  - Added interactive `SlotProjectionDemo` (`app/UI/Screens/Demo/SlotProjectionDemo.php` + `slot-projection-demo.layout.yaml` + `en`/`es` translations), comprehensive feature test suite `tests/Feature/ScreenSlotProjectionTest.php`, and updated `LAYOUTS_COMPOSITION_GUIDE.md`, `DECLARATIVE_LAYOUTS_AND_I18N.md`, `WORKBENCH_AND_UNIFIED_LAYOUTS_AI_REFERENCE.md`, `usim_context_prompt.md`, and `docs/README.md`.

### Fixed (v2.17.0)
- **Viewport clamping & scroll for tall `MenuDropdown` submenus** (`js/components/menudropdown/index.js`, `css/ui-components.css`): prevented long submenus (such as `Demos` in guest `MainLayout`) from overflowing above the top edge of the viewport; submenus now clamp strictly within `[8px, innerHeight - 8px]` and scroll vertically when taller than the viewport.
- **Unit selector lingering in `Menu` after logout** (`app/UI/Screens/Menu.php`): updated `updateUnitMenu()`, `resetToGuestState()`, and `buildBaseUI()` so `unit_menu` is cleared and hidden (`visible: false`) whenever `!Auth::check()`, even when `Menu` is restored from its preserved shell snapshot after logging out from `WorkbenchLayout`.
- **Guest menu visibility for Workbench panel demos** (`app/UI/Navigation/Menus/DemosMenuProvider.php`): gated `RightPanelDemo` and `SlotProjectionDemo` behind `when: Auth::check()` so demos requiring Workbench side panels only appear once authenticated.
- **IDE static analysis on `Screen` traits** (`HandlesNavigation.php`, `HandlesScreenProperties.php`, `Screen.php`): declared explicit `abstract` host method contracts on traits and replaced `static::getCurrentQueryParams()` / `static::$autoTranslate` with `Screen::getCurrentQueryParams()` / `$this->isAutoTranslateEnabled()` to eliminate `intelephense(P1013)` warnings.

### Added (v2.16.0)
- **Decoupled VS Code-style Activity Bar & Independent Collapsible `left_panel` Split**:
  - Refactored `WorkbenchLayout` (`app/UI/Layouts/workbench-layout.layout.yaml` and package stub) into a 2-column declarative grid (`cols: [52px, 1fr]`, `rows: [1fr, auto]`):
    - Fixed `52px` Activity Bar (`sidebar_container`, `layout_slot: sidebar`, aliases `[activity_bar, menu]`) rendered outside any `Split`.
    - Independent collapsible `left_panel` Split (`split_shell`, `collapse_size: 0px`, `collapsed_panel: first`, `hide_divider_when_collapsed: true`, aliases `[left, explorer]`) alongside `split_workspace` (`main` + `right_panel`) and full-width `status_bar` (`span: full`).
  - Added `Screen::$persistOnNavigate` / `Screen::shouldPersistOnNavigate()` and updated `AbstractLayout::showInto()` so navigation panels mounted in `left_panel` remain open across `main` navigation while screen-owned contextual left panels automatically clear and collapse to `0px` when navigating away.
  - Added `NavTree::onGroupClick()`, `NavTree::activeGroup()`, `NavTree::getItems()`, and `NavTree::setItems()` (plus JS/CSS support in `js/components/nav-tree/index.js` and `css/components/nav-tree/index.css`) so top-level Activity Bar groups delegate clicks to the backend with VS Code-style left-border active indicators while nested `NavTree` instances render arbitrary sub-sub-menu depth.
  - Added `App\UI\Screens\SidebarSubmenuPanel` (Explorer-style header, close button, hover-fade scrollbar, `$persistOnNavigate = true`), registered it as a shell caller in `UIController`, updated `SidebarMenu` to operate as the fixed Activity Bar toggling/recovering `left_panel`, and extended `AbstractLayout::expandSlot()` to re-emit expanded state for client-desync resilience.
  - Added end-to-end feature and HTTP `/api/ui-event` tests in `WorkbenchLayoutAndNavigationTest`.

### Changed (v2.15.1)
- **Subtle `Split` dividers with auto-fading three-dot handles** (`css/components/split/index.css`, `js/components/split/index.js`, `css/ui-components.css`):
  - Replaced solid divider bars and circular arrow collapse buttons with subtle `1px` inset hairline channels and centered three-dot handles (`.ui-split-dot`, stacked vertically for horizontal splits and horizontally for vertical splits).
  - Split handles now start hidden (`opacity: 0; pointer-events: none`), fade in (`0.2s`) upon window `mousemove` activity, and fade out (`0.35s`) after 2 seconds of inactivity while remaining visible on hover, drag, or keyboard focus (`:focus-visible`).
  - Added `UsimSplitComponent::destroy()` to clean up shared pointer listeners, timers, `MutationObserver`, and `ResizeObserver` on unmount, and removed redundant sidebar/`right_panel` borders adjacent to split dividers.
- **Hover-only fade scrollbars on Workbench Sidebar & `ItemList`** (`css/ui-components.css`, `css/components/item-list/index.css`):
  - Added slim `6px` transparent-track scrollbars using `@property` color transitions (`0.2s` fade in on panel/list hover, `0.35s` fade out on leave) with light/dark theme adaptation and Firefox `@supports` fallback (preserving `scrollbar-always` and `scrollbar-hidden` overrides on `ItemList`).

### Fixed (v2.15.1)
- **Removed radio button clutter in `ItemList` single-selection mode** (`js/components/item-list/index.js`, `css/components/item-list/index.css`, `lang/*/screens/demo/item_list_demo.php`):
  - Removed the visual `.usim-item-list-row-radio` indicator in `SelectionMode::SINGLE` so rows toggle selection cleanly via direct click (or `Enter`/`Space`), while keeping hidden form inputs synchronized for form submission.
  - Refined `.usim-item-list-row.is-selected` (accent border, tinted background, subtle inset borders, dedicated selected-hover state, and `user-select: none`) and updated `ItemListDemo` option labels in English and Spanish.

### Added
- **Unified Declarative Layout Engine (`AbstractLayout` + `.layout.yaml`)**:
  - `AbstractLayout` now natively supports sibling `.layout.yaml` definitions via `ContainerLayoutLoader`, automatically discovering and registering layout slots (`layout_slot`, `slot_aliases`, `screen`, `persist_on_navigate`) recursively across grids and nested `Split` panes, and restoring all slots generically across cached requests (`$state_slot_map`).
  - Added declarative `component: split` support with `first:` / `second:` panes (including nested splits), `hide_divider_when_collapsed` (`Split::hideDividerWhenCollapsed()`), deterministic `data-split-pane` routing, and `custom_class` box property support (`UIComponent::customClass()` and `ContainerLayoutLoader`).
  - Added `LayoutInterface` / `AbstractLayout` slot orchestration API (`expandSlot()`, `collapseSlot()`, `clearSlot()`, `getSlotDefaultScreen()`) and `Screen::closeSlot()`.
  - Added client active layout tracking (`UIStateManager::setClientActiveLayout()`, `getClientActiveLayout()`, `hasClientActiveLayout()`, `clearClientActiveLayout()`) with automatic SPA layout transitions (`MainLayout <-> WorkbenchLayout <-> null`) in `HandlesNavigation::showInto()`, strict `$layout = null` standalone/kiosk guardrails in `Screen::getLayout()`, and automatic collapse of non-persistent auxiliary slots (`persist_on_navigate: false`) on `main` navigation.
- **VS Code-style `WorkbenchLayout`, `SidebarMenu`, `NavTree` & `StatusBar`**:
  - Added `Idei\Usim\Components\NavTree` (`UI::navTree()`, `js/components/nav-tree/index.js`, `css/components/nav-tree/index.css`) with inline collapsible accordions (`accordion(true)`), active screen highlighting, and automatic `52px` Activity Bar icon-only adaptation when inside a collapsed `Split` pane (auto-expanding the sidebar when clicking a group icon).
  - Added `Idei\Usim\Navigation\Contracts\MenuTargetInterface`, `MenuBuilder::renderNavTree()`, and `MenuBuilder::populateNavTree()` so existing `MenuProviderInterface` providers render transparently into either `MenuDropdown` or `NavTree`.
  - Added `MenuDropdown::floating(true)` with viewport-portaled (`document.body`, `position: fixed`) popovers (`right-top`, `right-bottom`, `top-left`, `top-right`) and viewport-clamped nested submenus so menus inside `Split` panes and `StatusBar` never clip.
  - Added `config/usim.php` / `UsimConfig` keys: `guest_layout`, `default_sidebar_menu_screen`, and `default_status_bar_screen`.
  - Added `WorkbenchLayout` + `workbench-layout.layout.yaml` (and package stubs), `SidebarMenu` (brand header, `NavTree`, user account + settings floating popovers with theme toggle & `🌐` language submenu), `StatusBar` (organizational unit switcher left, `UsimEvent('status_bar_message')` center, dev-only `R` reset button right omitted in `production`), shared `HandlesShellActions` trait, and `RightPanelDemo` + `RightPanelInspector` showcase.
  - Added comprehensive AI/LLM technical documentation in `packages/idei/usim/docs/WORKBENCH_AND_UNIFIED_LAYOUTS_AI_REFERENCE.md` and updated `usim_context_prompt.md`, `LAYOUTS_COMPOSITION_GUIDE.md`, `docs/README.md`, and `README.md`.
  - Added end-to-end feature test suite `WorkbenchLayoutAndNavigationTest`.

### Changed
- Removed hardcoded `#reset-btn` from `packages/idei/usim/resources/views/app.blade.php` (dev reset now lives exclusively in `StatusBar` and is omitted when `app()->isProduction()`, keeping standalone/kiosk screens and production builds clean).
- Removed legacy hardcoded container ID `104921240` and unused `loadMenuUI()` from `ui-renderer.js`.
- Scoped `Split` pane container styles in `css/components/split/index.css` to direct children (`.ui-split-pane > .ui-container`) so embedded screen cards preserve borders, padding, and sizing.

### Fixed
- Fixed `ItemList` row icon rendering (`resources/assets/js/components/item-list/index.js` and `css/components/item-list/index.css`):
  - Row icons (`item.icon`) now resolve dynamically via `helpers.createIconElement` into standard SVG (`span.ui-icon-svg`) or Unicode fallback elements rather than outputting raw icon name strings as plain text.
  - Sized `.usim-item-list-row-icon` proportionally (`1.2em`) with muted color and primary accent when selected, and added infinite spin animation (`usimComponentSpin`) for `loader` and `refresh` row icons.
  - Updated `createIconElement()` in `content-render.js` to preserve `data-usim-icon-name` attribute on SVG icons for icon-name-targeted CSS rules.
  - Added `loader.svg`, `alert-circle.svg`, and `check-circle.svg` standard vector icons in `resources/icons/` along with Unicode fallback definitions (`loader: '⏳'`, `'alert-circle': '⚠️'`, `'check-circle': '✅'`).

### Added
- Capability-based Service Wiring for `ItemList`:
  - Added `Idei\Usim\DTOs\ListItemDTO` (`make()`, `fromArray()`, `toArray()`, `jsonSerialize()`) to type visual row presentation (`id`, `label`, `subtitle`, `icon`, `badge`, `badgeStyle`, `style` via `Idei\Usim\Enums\Style`, `disabled`, `editable`, `deletable`, `meta`) while keeping selection state solely on `ItemList`, plus semantic `.style-*` row styling in `UsimItemListComponent` and `css/components/item-list/index.css`.
  - Added segregated contracts under `Idei\Usim\Contracts\ItemList`: `Listable` (returning `Collection<int, ListItemDTO>`), `Creatable` (returning `ListItemDTO`), `Updatable` (returning `?ListItemDTO`), `Deletable`, and `BulkDeletable`.
  - Added `ItemList::service(object|string $service)`, `getService()`, `serviceFeedback()`, `onServiceMutated()`, `useServiceDeleteHandlers()`, `serviceActionFor()`, `supportsServiceOperation()`, `queryServiceItems()`, `refreshFromService()`, `handleServiceAction()`, `performServiceDelete()`, and `performServiceBulkDelete()`.
  - Automatically infers CRUD flags and default internal service actions (`__usim_item_list_service__:<target>:<op>`) from the contracts implemented by the bound service, without clobbering explicit PHP or `.layout.yaml` overrides.
  - Added priority ordering for the `service` key in `ContainerLayoutLoader::orderCustomRuleProperties()`.
  - Added `ScreenLifecycleOrchestratorInterface::supportsComponentHandler()` and unified component-bound service resolution inside `ScreenLifecycleOrchestrator::handleAction()`, `ScreenLifecycleOrchestrator::handleQuery()`, `UIDataController`, `UIEventController`, and `Screen::callAction()`.
  - Added `SessionMovieCatalogService` (`App\Services\Movie\SessionMovieCatalogService`) implementing all five `ItemList` contracts with session-isolated demo data, updated `ItemListDemo` / `item-list-demo.layout.yaml` / demo translations, and documented the feature in `packages/idei/usim/docs/ITEM_LIST_SERVICE_WIRING.md` and `ItemListServiceWiringTest`.
- Agnostic Icon System (`Idei\Usim\Concerns\HasIcon`, `Idei\Usim\Support\UsimIconRegistry`) supporting semantic icon names, `BackedEnum`, emojis, or explicit SVG/PNG URLs across `Button`, `NewLabel`, `Label`, and `Table` cell buttons.
- Standard publishable library of **48 SVG icons** (`packages/idei/usim/resources/icons/`) via `php artisan vendor:publish --tag=usim-icons` (`public/vendor/idei/usim/icons/`), plus user-defined overrides/custom icons in `public/images/icons/`, optional `-light`/`-dark` theme variants, and `usim.icons.paths` / `usim.icons.aliases` configuration in `config/usim.php`.
- Automatic client theme, `style`, `variant`, and `ContainerAppearance` (`plain`, `subtle`, `card`, `elevated`, `highlight`, `contrast`) adaptation via CSS `mask-image` + `currentColor` (`1.2em` proportional sizing), automatic *icon-only* detection on `Button` when `label` is empty, and Unicode fallback when the icon pack is not published.
- Framework icon documentation in `packages/idei/usim/docs/ICONS_GUIDE.md` and `IconSystemTest`.

### Removed (Breaking)
- Removed `iconColor()`, `iconSize()`, and `iconOnly()` builder methods (and `icon_color`, `icon_size`, `icon_only` serialized keys) from `Button`, `NewLabel`, and `Label` to preserve client agnosticism and centralize styling in themes and container appearances.

### Added (Earlier Unreleased)
- Declarative YAML Container Layouts (`.layout.yaml`) via `Idei\Usim\Support\ContainerLayoutLoader`, `Container::layoutFile(?string $path = null)`, `Container::layoutDefinition(array $definition)`, and `Container::layout('file.layout.yaml')`:
  - Supports CSS Grid auto-flow definitions (`grid.cols`, `grid.rows`, `grid.gap`, `grid.row_gap`, `grid.column_gap`, `grid.padding`, `grid.max_width`, `grid.appearance`, `grid.default_span`, `grid.align`, `grid.justify`) and ordered `grid.children` slot rules (`slot`, `span`, `at`, `row` / `row_height`, `align`, `justify`), plus Flex (`flex`) and Stack (`vertical` / `horizontal`) layouts.
  - Automatically computes `grid_template_rows` when any child slot defines a row track (`row: 1fr`, `row_height: 120px`, etc.) and stretches `Textarea` bodies inside flexible grid rows.
  - Automatically mounts unparented `Screen` component properties referenced in `grid.children` slots during `HandlesScreenProperties::reconcileComponentProperties()`.
- Explicit Layout Slot API on `UIComponent` and `Container`:
  - Added `->slot(int|string|null $slot)` and `->getSlot(): int|string|null` on `UIComponent` and `Container`.
  - Updated `Container::add()` with an optional `$slot` parameter (`$container->add($element, slot: 'slot_name')`) and added `Container::addToSlot($slot, $element)` (supporting both argument orders).
  - Updated `Container::reorderChildrenByNames()` and `ContainerLayoutLoader::applyGridChildrenConfig()` to resolve slot placement and rules by priority: explicit `getSlot()` (by slot name or 1-based position) -> component `getName()` -> insertion order `1..N`.
- Slot-aware Screen Embedding (`Container::embed()`, `Container::embedToSlot()`, `Screen::embedInto()`):
  - `Container::embed(string $screenClass, array $params = [], int|string|null $slot = null)` and `Container::embedToSlot($slot, $screenClass, $params)` allow embedding multiple nested `Screen` instances into specific layout slots of a single `Container`.
  - Added `Container::clearSlot(int|string $slot)` and `Container::getChildOrder(int|string $elementId)`: when embedding into a specific `$slot`, only the previous occupant of that slot is removed (emitting `parent => null` for clean DOM unmounting on hot swaps), preserving sibling components and other embedded screens, re-applying the parent's layout definition, and persisting the embedded screen's snapshot with its resolved slot/grid configuration.
- Grid item placement helpers on `UIComponent` and `Container`: `gridColumn()`, `gridRow()`, `gridArea()`, `columnSpan()`, `rowSpan()`, `justifySelf()`, and `alignSelf()`, along with `justify_self` and `align_self` rendering in `ui-renderer.js`.
- Updated `FormDemo` (`App\UI\Screens\Demo\FormDemo` and `app/UI/Screens/Demo/form-demo.layout.yaml`) to use declarative YAML grid layout and added a `btn_reset` (`onResetForm`) action next to `btn_submit`.
- New `ItemList` component (`Idei\Usim\Components\ItemList`, `UI::itemList()` / `UI::list()`, `UsimItemListComponent`, and `css/components/item-list/index.css`) for vertical interactive item lists with:
  - Selection modes via `SelectionMode` (`NONE`, `SINGLE`, `MULTIPLE`), "Select All" support, and automatic hidden input synchronization (`name="field[]"` / `name="field"`) for form submission via `UsimButtonComponent`.
  - Live search (`searchable()`, `minSearchChars()`, `debounce()`) and asynchronous data querying over `GET /api/ui-data` (`action()`, `parameters()`, `autoFetch()`, `reload()`) with non-intrusive body loading spinner (`.ui-component-spinner`) that preserves search input focus while typing and pins previously selected items (`keepSelectedVisible()`).
  - Built-in CRUD support (`creatable()`, `editable()`, `deletable()`, `crud()`) with inline quick-create/inline-edit modes as well as delegated modal events (`onCreate()`, `onUpdate()`, `onEdit()`, `onDelete()`, `onBulkDelete()`), plus server-side item mutation helpers (`addItem()`, `updateItem()`, `removeItem()`, `removeItems()`).
- New `ItemListDemo` screen (`App\UI\Screens\Demo\ItemListDemo`) showcasing the Movies catalog with live `/api/ui-data` search, dynamic `SelectionMode` switching, inline CRUD, optional `ConfirmDialog` deletion flow, and form value collection.
- Strongly-typed parameter injection and automatic rehydration for Screen lifecycle methods: `buildBaseUI(Container $container, ...)` and `postLoadUI(...)` can now declare strongly-typed parameters (including Eloquent models, PHP 8.1+ `BackedEnum`s, native scalars `int`, `float`, `string`, `bool`, and `array`), container-provided dependencies (`Container $container`), or nullable/default values. Subclasses are no longer constrained by PHP LSP contravariance rules on abstract declarations. Parameters are automatically resolved from in-memory navigation parameters, URL query strings, or incoming state via `MethodParameterResolver`.
- Eloquent Model and Enum parameter normalization for browser navigation: `Screen::normalizeParamsForUrl()`, `navigate()`, `show()`, `showInto()`, and modal helpers now automatically serialize Eloquent models (`$model->getKey()`) and `BackedEnum` instances into scalar query parameters for browser URLs while preserving rich object instances in-memory during lifecycle dispatch.
- URL query string propagation in UI interactions: `POST /api/ui-event` (actions) and `GET /api/ui-data` (queries) now automatically attach the browser's active URL query parameters (`window.location.search` / `window.QUERY_PARAMS`). Handlers can inspect query parameters through `$request->query('param')` in `UIRequest`, `$this->query('param')` on `Screen`, or `$this->getQueryParams()`. Reserved internal routing parameters (`component_id`, `action`, `parameters`, `storage`) are isolated and stripped from `$queryParams`.
- Automatic Method Parameter Resolution and Type-Hydration for Screen Action (`on*()`) and Query (`get*()`) methods via `Idei\Usim\Support\MethodParameterResolver`. Handlers can declare strongly-typed parameters (`int`, `float`, `string`, `bool`, `array`), PHP 8.1+ BackedEnums (`tryFrom()`), Eloquent models (resolving model instances by `{param}_id` or `id`), container dependencies, or `UIRequest` objects with automatic coercion, default values, and nullable support. Missing required parameters return structured HTTP 422 JSON validation errors. 100% backward compatible with legacy `array $params` signatures and parameterless methods.
- Backend-generated `Image` placeholders with optional `AspectRatio`, caption, colors, stable IDs, a local SVG generator, a Picsum seeded generator, and an extensible `ImagePlaceholderGeneratorInterface`.
- `UIDataController` and route `GET /api/ui-data` for read-only component data queries, decoupling component data retrieval from the full UI diff engine (CQRS read channel).
- Screen query methods with `get*` prefix (`getUserData()`, `getImage()`, etc.) returning polymorphic payloads: JSON (`array`, `Collection`, `stdClass`), plain text, HTML, SVG, and binary/streaming media (images, audio, video, `BinaryFileResponse`, `StreamedResponse`).
- Read-only lifecycle orchestration via `ScreenLifecycleOrchestrator::handleQuery()` and `Screen::handleQuery()`, enforcing UI state integrity with `UsimReadOnlyLifecycleException` (HTTP 422) if UI component mutation is attempted during GET.
- Frontend data fetching methods in `UIComponent`: `fetchData()`, `getDataUrl()`, `setLoading()`, and automatic fetch cancellation via `AbortController` on unmount.
- Visual loading states with CSS class `.ui-is-loading`, `.ui-component-spinner` and animation keyframe `@keyframes usimComponentSpin`.
- New `Image` component (`Idei\Usim\Components\Image`, `UI::image()`, `UsimImageComponent`) with automatic fetch, loading spinner overlay, fallback support, and responsive styling.
- New `ImageDemo` screen (`App\UI\Screens\Demo\ImageDemo`) displaying public image API integration via `getImage()`.
- `usim:install` now recursively publishes all files under `stubs/resources` into the consuming application's `resources` directory while preserving their relative paths and existing files.
- Promoted `triggerAction()` to base class `UIComponent` (`ui-renderer.js`), enabling all components to dispatch actions via `sendUiEvent` and `applyUiUpdate` with fallback to `sendEventToBackend`, preventing method omission errors across custom components.
- Support for `X-UI-Client-Id` request header in `UIStateManager::getOrCreateClientId()`, prioritizing per-tab UUIDs over the shared `ui_client_id` cookie to isolate UI state trees in the backend cache.
- Per-tab authentication isolation in `PrepareUIContext`: when requests provide `X-UI-Client-Id` without a valid `store_token`, the web guard user is cleared (`clearWebGuardUser()`) and resolved as guest, preventing cross-tab session leakage from shared browser session cookies (`laravel_session`).
- Added `Device::isPaired(): bool` contract to `App\Models\Device` and package stubs, establishing pairing symmetry where pairing $\equiv$ login and unpairing $\equiv$ logout.
- Declared `protected string $store_token = '';` on `KioskScreen` and stub to preserve `sessionStorage` device authentication token across screen reloads and polling ticks.

### Changed
- `Image::storage()` now resolves relative source filenames through USIM's upload URL helper while leaving absolute image sources unchanged.
- `Uploader::aspect()` now requires an `AspectRatio` enum case and serializes its backing string to `aspect_ratio`.
- Unified published package configuration into `config/usim.php` (includes `users.roles`), replacing the previous split publish target (`config/ui-services.php` + `config/users.php`) for new installs.
- Runtime config resolution now uses `usim.*` keys only; legacy `ui-services.*` fallbacks were removed.
- Migrated web client storage from `localStorage` to `sessionStorage` (`ui-renderer.js`, `components/storage`, `components/shared/ui-event`, `components/uploader`), isolating `X-USIM-Storage` and `store_*` variables per browser tab.
- `Screen::getStorageVariables()` now safely collects nullable typed primitive properties (`?string`, `?int`, etc.) without throwing uninitialized property errors.
- `Screen::checkAccess()` and `PrepareUIContext` now enforce active device pairing: when an authenticated device is unpaired or tokens are deleted, the session guard (`device`) is terminated (`forgetUser()` and `loggedOut = true`), immediately returning a redirect response to `/device/device-pairing-screen`.
- `Screen::showInto()` and `AbstractLayout::showInto()`: passing `force: true` now automatically purges the target screen's cached snapshot (via `clearCachedScreenSnapshot()`) and state variables in `UIStateRepository`, ensuring fresh UI reconstruction without manual `Screen::make()->clearCachedScreenSnapshot()` boilerplate.

### Fixed
- Fixed initial rendering of hidden components: `applyCommonAttributes()` in `ui-renderer.js` now evaluates `this.config.visible === false` and applies `display: none !important`, ensuring containers and components configured with `->visible(false)` remain hidden on initial DOM mount without being overridden by structural layout CSS classes (`.ui-container.vertical`, etc.). Also synchronized dynamic visibility updates in `updateComponent()` and `UsimContainerComponent.update()` to properly restore layout styles (`grid`, `flex`, or default) when visibility is toggled back to `true`.
- Fixed stale screen data during navigation with cached snapshots: `ScreenLifecycleOrchestrator::embedInto()` and `render()` now execute `$screen->callPostLoadUI($params)` forwarding navigation parameters and effective query strings even when the screen tree is restored from cache, ensuring dynamic component data is refreshed for the target entity.
- Fixed loss of target URL and query parameters during unauthenticated screen redirection: `HandlesAuthorization::checkAccess()` now captures the intended URI and query string (stripping internal framework parameters `reset` and `parent`) into `session(['url.intended' => $intendedUrl])`. Upon successful authentication, `Login::onLoggedUser()` retrieves the intended target via `$this->query('redirect') ?? session()->pull('url.intended')`, validates against open redirects, and safely navigates to the originally requested destination.
- Fixed stale layout and menu snapshots on page reload (F5): dynamic slot rehydration in `ScreenLifecycleOrchestrator`, decoupled slot mounting in `AbstractLayout`, and cache invalidation via `UIStateManager::clearClientSnapshots()` on authentication boundary changes (login/logout).
- Fixed parameter loss in Screen navigation and embedding: `$params` passed via `$this->showInto($targetScreen, params: $params)` or `Screen::embedInto($screen, $container, $params)` and `Container::embed($screen, $params)` are now forwarded through `ScreenLifecycleOrchestrator::embedInto()`, properly providing `buildParams` to `initializeEventContext()` and `buildBaseUI($container, ...$params)`. Non-empty parameters also purge any stale cached screen snapshot and avoid skipping reload when the screen class is currently active.
- Action handler resolution (`Screen::actionToMethodName()`, `UIEventController::resolveActionHandler()`, `UsimEventDispatcher`, and `HandlesModals`): normalized action names prefixed with `on_` (e.g. `on_plain_saved` -> `onPlainSaved`), preventing redundant double `on` prefixing (`onOnPlainSaved`) and false HTTP 404 "Action not implemented" errors when action handlers are registered with an `on_` prefix.
- `UsimTextareaComponent` (`js/components/textarea/index.js`): implemented `triggerAction()` and parameter builder (`buildActionParameters()`), fixing `Uncaught TypeError: this.triggerAction is not a function` when emitting `onChange` (on blur) and debounced `onInput` events to the backend.
- `Container::reindexChild()` (`src/Components/Container.php`): preserved array key insertion order when reindexing a child component during property reconciliation (`reconcileComponentProperties()`), preventing auto-named components (such as an unnamed `UI::textarea()`) from being shifted to the end of the container instead of maintaining their declared position.
- `UI::textarea()` (`src/UI.php`): updated declared return type from `UIComponent` to `Textarea` and imported `Idei\Usim\Components\Textarea`, resolving static analysis warnings and restoring full IDE autocomplete and chaining for textarea-specific builder methods (`label()`, `placeholder()`, `onChange()`, etc.).
- `Uploader::aspect()` (`src/Components/Uploader.php`): accepted `AspectRatio|string` to maintain backwards compatibility with string aspect ratio values (e.g. `'16:9'`).
- Fixed image URL diff resolution in `ScreenLifecycleOrchestrator::buildDiffResponse()`: dirty component properties now prioritize transformed values present in `$newUI` rather than injecting raw configuration values, preventing relative storage paths (`Image::storage()`) from overwriting canonical URLs during reactive events.
- Preserved `Image::storage()` directory configuration across UI tree cache serialization and deserialization via internal `_storage_path`.
- Toast position styles now apply to the toast container rather than each toast, keeping `top-middle` centered; centered positions also remain centered on mobile.
- `stubs/services/Auth/RegisterService.php.stub`: users registering with only the default pending role (`usim.default_registering_role`, e.g. `registered`) are now placed in the `lobby` unit instead of `main` when no explicit `$unit` is given. Previously they landed in `main`, so the lobby-cleanup logic (removing the `registered` role and detaching `lobby`) never triggered once an admin later assigned them a role in an operational unit, leaving `registered` stuck on the user.
- Fixed static analysis warning in `PrepareUIContext::clearWebGuardUser()` by validating `Illuminate\Auth\SessionGuard` before calling `forgetUser()`.
- Fixed kiosk polling session persistence after device unpairing: background ticks (`carousel_tick`) now detect revoked credentials and redirect immediately instead of looping indefinitely on invalid session state.

## [v0.12.0] - 2026-04-30

### Added
- New landing translation stub files for scaffolded apps: `stubs/lang/en/landing.php` and `stubs/lang/es/landing.php`.
- Initial localized copy keys for the package landing experience, including hero badge/lead, CTA labels, feature highlights, and quick-start checklist entries.

### Changed
- `UIEventController` now defers processing of `UsimEvent` listeners while a screen action handler is executing, then flushes queued events after `finalizeEventContext()` to preserve deterministic event ordering in the same request.
- `UsimEventDispatcher` now separates enqueue and drain responsibilities and adds explicit deferred-processing controls (`beginDeferredProcessing()`, `endDeferredProcessing()`, `flushQueuedEvents()`).
- The generic landing stub (`stubs/views/landing.blade.php`) was redesigned into a more professional, responsive first-run page with a two-column layout, polished visual styling, and better onboarding content hierarchy.
- The landing stub now uses i18n keys (`t('landing.*')`) instead of hardcoded strings so generated projects render localized content out of the box.
- `stubs/screens/Menu.php.stub` now uses a more robust generic language-switch flow: it ignores no-op language changes, updates language/menu state coherently, emits `UsimEvent('reset_screen')`, and redirects while preserving the current route/query context.

### Fixed
- Prevented nested/dispatched-in-handler events (for example `reset_screen` emitted from `onChangeLang`) from executing before the parent screen handler completes its event context finalization.
- Added request-state reset safeguards in the deferred event flow to avoid stale static dispatcher state in persistent worker runtimes.

## [v0.11.0] - 2026-04-27

### Added
- New `Split` component (`UI::split()`) with `horizontal()`/`vertical()` orientation, draggable divider, collapsible panel support, configurable first-panel size (`splitSize`) and divider thickness (`splitterSize`).
- Registered `split` type end-to-end: PHP component class, `UI::split()` factory, `Screen::mapTypeToClass()` mapping, modular frontend renderer (`js/components/split/index.js`) and component styles (`css/components/split/index.css`).
- New **Tabs component** for `Container` (`tabs()`, `tabItem()`, `activeTab()`, `onTabChange()`, `onTabClose()`, `tabColors()`), including disabled tabs, closable tabs, and per-tab color overrides.
- `Container` now supports tabbed layouts through `tabs()`, `tabItem()`, `activeTab()`, `onTabChange()`, `onTabClose()` and `tabColors()`.
- `Container::add()` now accepts `tab:` as a named argument, so child components can be assigned to tabs by id or visible name while preserving the existing incremental JSON tree.

### Changed
- The modular `container` frontend renderer now mounts child components into tab panels, respects theme tokens by default, and supports per-tab colors, disabled tabs, and closable tabs.
- Tabbed container styles were modularized to `css/components/container/index.css`, and tab visual polish was improved (active tab continuity with panel + consistent tab height for closable/non-closable tabs).
- **Tab configuration simplified**: `id` field is now the sole unique identifier for tabs; redundant `name` field removed. Backend events (`tabs_on_change`, `tabs_on_close`) now send only `tab_id` parameter.
- `Container::tabs()` now also supports associative tab definitions keyed by id (for example: `['overview' => ['label' => 'Resumen']]`) while preserving compatibility with the existing list format.

## [v0.10.0] - 2026-04-26

### Added
- **Textarea component**: new `Textarea` builder (`UI::textarea()`) with plain-text and markdown modes.
- Textarea supports configurable `width`, `height`, `maxLength` (or unlimited), `placeholder`, `label`, `required`, `disabled`, `readonly`, `error`, `helpText`, `onChange`, `onInput`, and `debounce`.
- Markdown mode includes split-view editor with live preview and formatting toolbar (bold, italic, strikethrough, inline code, headings H1-H3, bullet list, numbered list, blockquote, code block, links, and horizontal rule).
- Added Textarea visual customization API: `borderColor()`, `borderWidth()`, `borderRadius()`, and `backgroundColor()`.
- Added contextual help indicator on textarea labels: when `helpText()` is defined, a help icon appears next to the label and shows a tooltip on hover.
- Bundled `marked.min.js` v9 as static package asset for markdown rendering.
- Registered `textarea` type end-to-end: PHP component class, `UI::textarea()` factory, `Screen::mapTypeToClass()` mapping, modular frontend renderer (`js/components/textarea/index.js`) and component styles (`css/components/textarea/index.css`).

### Changed
- **Frontend renderer refactor**: completed migration to modular component architecture (`js/components/<component>/index.js` and `css/components/<component>/index.css`) with registry-first resolution via `window.USIM_COMPONENTS`.
- Simplified `ComponentFactory.create()` to registry-first lookup with fallback warning, removing legacy switch-case paths.
- Removed legacy monolithic component bodies and duplicate top-level legacy assets after modular migration.
- Expanded shared frontend helpers (`shared/ui-event.js`, `shared/content-render.js`) and refactored modular components to reuse them, reducing duplicated render/event boilerplate.
- `ui-renderer.js` reduced significantly in size after extracting component ownership to modular files.

### Fixed
- **Protocol/response optimization**: removed redundant `_id` from USIM JSON payloads. Backend and frontend no longer emit/consume `_id`; component identity is resolved using structural diff keys and canonical `id` where applicable.
- Textarea default visual behavior is now theme-compatible when border/background overrides are not provided, aligning with existing form-control tokens.


## [0.7.0] - 2026-03-28

### Added
- `Container` appearance API: `appearance(string $appearance)`, `card()`, and `plain()` fluent methods to control container visual style; default appearance is `card`.
- Carousel and calendar components now consume CSS theme tokens for consistent light/dark styling.

### Changed
- `ConfirmDialog` and `RegisterDialog` scaffolding updated to use `plain()` container appearance.
- Admin UsersManager stub significantly refined: improved user feedback handling, clearer table layout, and role management flow.
- `UserService` stub enhanced with stronger field validation and role management logic.
- All auth screen stubs (`Login`, `EmailVerified`, `ForgotPassword`, `ResetPassword`) updated to use `plain()` container appearance for a consistent look.
- `EditUserDialog` and `Admin\UsersManager` stubs updated to use `plain()` appearance.

### Fixed
- `Screen` now always persists the container state after `postLoadUI()`, including on `?reset=true` reloads, preventing stale cache snapshots.
- Checkbox `checked` state now syncs correctly in the UI renderer when the server sends incremental changes.

## [0.6.0] - 2026-03-26

### Added
- Theme-switching support in the backend/frontend contract via `Screen::changeTheme()` and UI renderer handling for light/dark mode updates.
- Persistent theme tokens and assets for light/dark mode (`resources/assets/css/ui-theme-tokens.css`, `resources/assets/images/theme-icon-*.svg`).
- New package landing view stub with dynamic theme-aware styling (`stubs/views/landing.blade.php`).
- Rich label HTML rendering through `Label::html()`, including safe rendering of existing backend Blade views into label content.
- New positioning helpers for components and containers, including anchor-based positioning and offset APIs such as `position()`, `positionMode()`, `offsetX()`, `offsetY()`, and directional helpers like `top()` / `right()` / `bottom()` / `left()`.
- Card theme variants and theme assets for light/dark UI toggles in the default package UI.
- New `front_store_key` package configuration (from `FRONT_STORE_KEY`) to scope client storage keys per application.

### Changed
- Default USIM styles now rely more heavily on CSS variables for more consistent theming across renderer components and package-provided screens.
- Package screen scaffolding was refreshed with simplified layouts, updated button styling, theme toggle support, and richer label rendering for auth and home flows.
- Storage variables declared with the `store_` prefix are now serialized in plain JSON by default instead of being encrypted as a full opaque payload.
- Sensitive persisted values must now opt in to protection by using the `_crypt` suffix, for example `store_token_crypt` or `store_password_crypt`.
- The storage contract now supports finer-grained client synchronization, allowing clients to inspect plain values such as `store_theme` and update local storage using incremental changes instead of replacing the entire encrypted blob on every response.
- `PrepareUIContext` and `UIChangesCollector` were aligned with the new storage contract to simplify state handling and incremental updates.

### Fixed
- UI styling now accepts numeric shadow values in refreshed screen scaffolding without requiring string-only shadow configuration.

## [0.5.0] - 2026-03-20

### Added
- Email verification and password reset Blade view stubs (`stubs/views/emails/verify-email.blade.php`, `stubs/views/emails/reset-password.blade.php`).
- Terms and conditions Blade view stub (`stubs/views/terms.blade.php`) with a migration stub `add_terms_accepted_at_to_users_table.php.stub` that adds a nullable `terms_accepted_at` datetime column to the users table.
- `EventServiceProvider` stub (`stubs/providers/EventServiceProvider.php.stub`) for app-level event/listener registration.
- `ClassModifier` utility now exposes four new static methods: `addTraitToClass()`, `addInterface()`, `addPropertyArrayValue()`, and `addCast()` — enabling programmatic, AST-based modification of any PHP class during installation.
- `Screen` component lookup helpers: `findComponentAs()` and `findRootComponentAs()` for typed retrieval of child components.
- Test scaffolding stubs: `stubs/tests/Support/usim_bootstrap.php.stub` and `stubs/tests/Traits/UsimTestHelpers.php.stub`.
- Default access provisioning now runs from `usim:install`, which upserts roles, permissions, users, and languages from configuration.
- New required composer dependencies: `nikic/php-parser: ^5.7`, `symfony/var-dumper: ^6.0|^7.0`, `illuminate/contracts: ^10.0|^11.0|^12.0`.
- `UserService` stub emits email verification and profile update events for UI synchronization.
- UI renderer (`ui-renderer.js`) now supports comprehensive CSS grid properties (`grid-template-columns/rows/areas`, `grid-auto-columns/rows/flow`) and flex layout properties (`flex-direction`, `flex-wrap`), as well as background image/size/position styling.

### Changed
- **Breaking:** Seeder stubs renamed from `RoleSeeder` → `UsimRoleSeeder` and `UserSeeder` → `UsimUserSeeder` to avoid class-name collisions in consumer projects.
- The installer now provisions the default root/admin/user access data directly from configuration and no longer depends on package seeder stubs.
- User model stub now uses the `UsimUser` trait for password reset and email verification notifications instead of inline method overrides.
- User model stub adds `terms_accepted_at` to `$fillable` and `$casts` (as `datetime`).
- `usim:install` now programmatically modifies the consumer's `User` model (adds traits, interfaces, properties, casts) via `ClassModifier` instead of overwriting the file.
- `usim:install` post-install guidance now reflects config-driven provisioning and migration-first installation.
- API auth routes installation commented out in `InstallCommand` pending a dedicated auth-routes refactor.

### Removed
- Seeder scaffolding and installer references for `UsimSeeder`, `UsimRoleSeeder`, and `UsimUserSeeder`.

## [0.4.0] - 2026-03-15

### Added
- Admin UsersManager screen stub (`App\UI\Screens\Admin\UsersManager`) with full user management: search, paginated user table, create, edit, and delete users with role assignment.
- `EditUserDialog` modal component stub for inline user editing from the Admin UsersManager.
- `UserTableModel` data table component stub (`App\UI\Components\DataTable`) for paginated, searchable user lists backed by `UserService`.
- `upload_disk` configuration key (`config/ui-services.php`) to set the filesystem disk used for uploads. Defaults to `local`; override via `UPLOAD_DISK` env variable.
- `UPLOAD_DISK=local` entry added to the published `.env` template.

### Changed
- `usim:install` now exposes a single unified installation flow; the `minimal` preset and `--preset` option were removed.
- `usim:install` now scaffolds the Admin UsersManager screen in `App\UI\Screens\Admin` alongside the core Home, Menu, and auth screens.
- Menu scaffold updated to show a link to the Admin UsersManager for authenticated users.
- `UserService` stub significantly expanded with `findUser`, `getUser`, `updateUser`, and `createUser` methods including field validation, role management, and email notification handling.
- `UploadController` and `UploadService` now use the configurable `upload_disk` key instead of the hardcoded `uploads` disk name.

### Removed
- `MenuMinimal.php.stub` — removed alongside the minimal preset.

## [0.3.2] - 2026-03-13

### Fixed
- USIM routes now always include `PrepareUIContext` middleware from the package to avoid host-app bootstrap coupling.
- Initial UI loads now normalize missing or invalid storage payloads to an empty array, preventing `UIChangesCollector::setStorage()` type errors.
- `usim:install` now disables the default Laravel `/` welcome route when adding the USIM catch-all route to avoid route conflicts.

## [0.3.1] - 2026-03-13

### Fixed
- Package CI stub lint now validates only `*.php.stub` files and replaces template placeholders before running `php -l`.

## [0.3.0] - 2026-03-13

### Added
- Service-layer scaffolding stubs for auth and user flows: `App\Services\Auth\AuthSessionService`, `LoginService`, `RegisterService`, `PasswordService`, and `App\Services\User\UserService`.
- Test scaffolding stubs under `stubs/tests` including `Pest.php`, `TestCase.php`, UI test support helpers, and feature test templates for home/menu, login, password recovery, and auth event contracts.
- Full preset installer publishing for test scaffolding files into the consumer `tests/` directory.

### Changed
- Refreshed core scaffolding stubs to match the current working app architecture: `Home`, `Menu`, auth screens, `AuthController`, `User` model, and web catch-all route stubs.
- Installer full preset now publishes service stubs before auth screens to keep generated code dependencies coherent.
- Seeder scaffolding was removed; default access provisioning is handled by `usim:install`.
- User model scaffolding no longer injects the `UsimUser` trait automatically; default model stub now uses explicit notification methods for reset/verification flows.

## [0.2.0] - 2026-03-12

### Added
- `usim:install` command with `minimal` and `full` presets.
- Scaffolding stubs for screens, auth screens, modals, routes, config, and migrations.
- `Idei\Usim\Traits\UsimUser` trait for user notification integration.
- Carousel, uploader, calendar, image crop editor, and expanded table/form UI components.
- Upload handling, temporary upload cleanup job, and package routes/controllers for UI and upload flows.
- Package CI workflow, release checklist, release automation script, and consumer upgrade guide.
- Comprehensive package README, testing guide, contract docs, and mobile client templates.

### Changed
- `UIEventController` now extends `Illuminate\Routing\Controller` to avoid app-level namespace coupling.
- Installer `.env` handling now appends only missing keys to avoid duplicated environment variables.
- Demo mode handling now relies on environment configuration for local testing.
- Table pagination and loading-state behavior were improved in `Table` and the UI renderer.
- Package metadata, dependencies, and public release structure were updated for Packagist distribution.

### Fixed
- Request-scoped `UIChangesCollector` reset to stabilize UI scenario event flow.
- Dynamic internal URL/port handling for notifications and verification flows.
- Installer test coverage and generated screen validation for `Menu.php` and related scaffolding outputs.
