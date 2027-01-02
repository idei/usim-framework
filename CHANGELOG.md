# Changelog — USIM Framework (Monorepo)

All notable changes to the `usim-framework` workspace and showcase application are documented here.
The format is based on Keep a Changelog, and this project follows Semantic Versioning.

For detailed package-level history (`idei/usim`), see [packages/idei/usim/CHANGELOG.md](packages/idei/usim/CHANGELOG.md).

## [5.5.1] - 2027-01-02

### Fixed
- **Day-0 Architecture Map Assets & Web Installer Navigation (`DesignMapController::asset()`, `routes/design.php`, `design-map.blade.php`, `install-studio.{blade.php,js}`)**:
  - Streamed `/design` CSS/JS assets directly from the package via `/_usim/design/assets/{file}` (`ui-theme-tokens.css`, `ui-components.css`, `design-map.css`, `design-map.js`) so Architecture Map renders styled and interactive even on Day-0 before `vendor:publish --tag=usim-assets` runs.
  - Hid the `🗺 Architecture Map` topbar button (`#is-map-link`) in `/_usim/install` during `Day-0 Setup` and revealed it automatically once installation completes (`Day-2 Config`).

### Changed
- **Assets, Version Badges & Tests (`v5.5.1`)**:
  - Synced `public/vendor/idei/usim/js/install-studio.js`, bumped showcase version badges (`About`, bilingual landing, `HomeMenuScreenTest`) to `v5.5.1`, and added Pest regression coverage in `UsimDesignMapTest`.

## [5.5.0] - 2027-01-02

### Added
- **Full Eloquent Stack Scaffolding from Scratch & Domain Enforcement (`php artisan usim:crud --with-stack=eloquent --domain=...`, `EloquentStackRenderer`, `CrudDomainResolver`, `stubs/scaffolding/crud/{model,migration,seeder}.php.stub`)**:
  - Added `--with-stack=eloquent` to `php artisan usim:crud` to generate an entire Clean-Architecture persistence stack directly from `--fields`: Eloquent `Model` (`$table`, `$fillable`, `casts()`, typed `BelongsTo`/`BelongsToMany` methods), Laravel `Migration` (lengths, nullability, `unique()`, `index()`, `foreignId()->constrained()`, and automatic M:N pivot tables with ordered `down()`), idempotent generic `Seeder` (`updateOrCreate`/`firstOrCreate` with FK resolution and `syncWithoutDetaching`), `DTO`, `RepositoryInterface`, `Eloquent*Repository`, `Service`, and full UI/i18n/test layer—all safely reversible via `--undo` (protecting `app/Models`, `database/migrations`, and `database/seeders` roots).
  - Added `--domain=` (normalized to StudlyCase, equivalent to `<Domain>/<Screen>` prefix, mandatory for `--with-stack` stacks with conflict detection and singular/plural typo warnings) synchronized bidirectionally with `usim-map.yaml` (`folders:`) via `DesignMapStore::ensureFolder()` / `removeFolder()`, plus interactive domain picker in the `usim:crud` wizard.
  - Extended `--fields` DSL (`FieldSpecificationParser`, `CrudFieldDescriptor`, `InputWidget`, `BelongsToWidget`) with `:min(N)` and `:pattern(...)` modifiers (emitting `minlength`, `maxlength`, and `pattern` in `.layout.yaml` and array `regex:/.../u` validation rules in `UIRequest`), plus direct Eloquent Model references in `one(User)` / `many(Catalog/Tag)` with automatic `*LookupService` generation when no `Listable` Service exists yet.
- **Visual CRUD Field List Builder in Architecture Map (`/design`, `DesignMapScaffolder`, `design-map.{js,css}`)**:
  - Replaced the plain text `Fields` input in `/design`'s **Master-Detail CRUD** modal with an interactive row-based **Field List Builder** (available across all stack drivers `eloquent`, `json`, `session`, `memory`) featuring grouped field types, row reordering, smart type/name auto-suggestions, `Nullable` toggling, live CLI DSL preview (+ `Raw DSL` toggle), and type-aware option drawers: image aspect presets (`Free`, `1:1`, `16:9`, `4:3`, `3:2`, `9:16`, custom `W:H`), `string` min/max length + regex presets (`SKU`, `Slug`, letters, digits, custom) + `Unique`/`Index`, `BackedEnum` picker (`app/Enums`), and `1:N`/`M:N` Eloquent Model & Service picker.
- **UML Class Diagram (`Classes`) & Relational Data Model (`Data Model` / ERD) Perspectives in Architecture Map (`/design`, `DesignDataModelExtractor`, `DesignMapScanner`, `DesignMapStore`, `design-map.{blade.php,js,css}`)**:
  - Added **`Classes`** perspective (`computeClassDiagramLayout`) rendering 3-compartment UML class boxes (stereotype + inheritance header, attributes/enum cases with `+`/`#`/`-` visibility, and typed methods) including Eloquent Models (`«model»`) grouped by domain with UML inheritance (`extends`), association (`N..1`, `N..M`, `calls`, `maps`), and dependency edges.
  - Added **`Data Model`** perspective (`computeDataModelLayout` + `DesignDataModelExtractor`) combining live DB schema introspection (`Schema::getColumns`, `getIndexes`, `getForeignKeys`) with Eloquent Model AST fallback (unmigrated models & pivot tables) to render ERD table cards (`PK`/`FK`/`UQ`/`IX` badges, SQL types, cardinality labels `N:1`/`1:1`/`N:M`), a `⚙ System Tables` toggle, and a dedicated ERD Table Inspector with direct **`↗ Open Model`** code jump.

### Changed
- **Assets, Documentation & Version Badges (`v5.5.0`)**:
  - Synced `public/vendor/idei/usim/{js,css}/design-map.*`, updated human and AI documentation (`packages/idei/usim/README.md`, `MASTER_DETAIL_CRUD_GUIDE.md`, `MASTER_DETAIL_CRUD_AI_REFERENCE.md`, `USIM_ARCHITECTURE_MAP_GUIDE.md`, `USIM_ARCHITECTURE_MAP_AI_REFERENCE.md`, `usim_context_prompt.md`), bumped showcase version badges (`About`, bilingual landing, `HomeMenuScreenTest`) to `v5.5.0`, and added Pest & Node JS tests (`UsimCrudEloquentStackAndDomainTest`, `FieldSpecificationParserTest`, `DesignMapTest`, `design-map.test.mjs`).

## [5.4.3] - 2026-12-31

### Added
- **Selection-Ready Enum Scaffolding (`php artisan usim:enum`, `EnumScaffoldRenderer`, `stubs/scaffolding/enum.php.stub`, `UsimConfig::$enumsNamespace/$enumsPath`)**:
  - Added `php artisan usim:enum <Name> [--type=string|int] [--cases=...] [--package-stubs] [--force]` generating PHP `BackedEnum` classes with `label(): string` and `public static function options(): array` (`[['value' => ..., 'label' => ...]]`) ready for `Select::options()` and `usim:crud` `enum(...)` fields.
- **Enums & Reusable Folders/Domains in USIM Architecture Map (`/design`, `DesignMapScanner`, `DesignMapScaffolder`, `DesignMapStore`, `DesignMapController`, `DesignCodeLocator`, `design-map.{blade.php,js,css}`)**:
  - Extended `DesignMapScanner` to parse `app/Enums` (`Enum_` AST nodes, backing type, cases, methods, folder/group metadata) while excluding vendor enums, and to detect `uses_enum` edges from typed properties, constructor params, PHP attributes (`#[CrudField(type: 'enum', enum: ...)]`), `Rule::enum(...)`, static calls, and enum case references.
  - Extended `DesignCodeLocator` to locate `Enum_` declarations and methods, added `kind: 'enum'` to `DesignMapScaffolder`, and added an interactive **New Enum** modal (Case / Value / Label builder with auto-suggestion), `Enums` auxiliary layer filter, `🏷 N Enum` contract pills, `🏷 Domain Enums` Vertical Slice panel, Inspector case list + usage snippets, and clickable Enum quick-insert chips in the `CRUD` and `DTO` creation modals.
  - Added `folders` persistence in `usim-map.yaml` (`DesignMapStore` + `DesignMapController::saveLayout()`), a **Folders / Domains** sidebar panel (`+ New`, active default folder toggle, empty-folder removal), and a **Folder / Domain** selector + inline `+ New folder…` (StudlyCase normalization + similar-folder typo warnings) + live target file/namespace preview across all artifact creation modals without creating empty directories in `app/`.

### Changed
- **Assets, Documentation & Version Badges (`v5.4.3`)**:
  - Synced `public/vendor/idei/usim/{js,css}/design-map.*`, updated human and AI documentation (`packages/idei/usim/README.md`, `USIM_ARCHITECTURE_MAP_GUIDE.md`, `USIM_ARCHITECTURE_MAP_AI_REFERENCE.md`, `usim_context_prompt.md`), bumped showcase version badges (`About`, bilingual landing, `HomeMenuScreenTest`) to `v5.4.3`, and added PHP & JS unit/feature tests (`DesignMapTest`, `UsimDesignMapTest`, `design-map.test.mjs`).

## [5.4.2] - 2026-12-31

### Fixed
- **Duplicate Web Install Prevention & Windows Server Cleanup (`InstallStudioController`, `LocalWebSessionLauncher`, `InstallCommand`, `install-studio.js`)**:
  - Added a non-blocking exclusive file lock (`409 Conflict` on concurrent runs), in-flight button guards, and post-success hiding of `Run Install` (replacing it with Next Steps + Finish/Open controls).
  - Fixed Windows `Ctrl+C` cleanup and port collisions in `LocalWebSessionLauncher` (direct `php -S` single child process, `sapi_windows_set_ctrl_handler`, `probeUsimInstallerServer()`, and automatic fallback to the next free localhost port when another process occupies port 8000).

### Added
- **Guided Post-Install Next Steps, Local Mail Driver Selector & One-Click Shutdown (`POST /_usim/install/api/shutdown`, `InstallPlanStateReader::runtimeStatus()`, `InstallEnvironmentManager::applyLocalMailDriver()`)**:
  - Added a **Local Email Delivery** toggle (`Mailpit 127.0.0.1:1025` with live status badge vs `MAIL_MAILER=log`) persisted to `.env`, an OS-aware **Next Steps** card (and synchronized terminal summary on exit) with copyable `.\usim.ps1 -OpenBrowser` / `./usim.sh --open-browser` / `php artisan serve` command, RoadRunner first-run download notice, and a **Finish & Stop Installer** button to cleanly stop the temporary server.

### Changed
- **Assets, Documentation & Version Badges (`v5.4.2`)**:
  - Synced `public/vendor/idei/usim/{js,css}/install-studio.*`, updated `packages/idei/usim/README.md`, `GETTING_STARTED.md`, and `usim_context_prompt.md`, bumped showcase version badges (`About`, bilingual landing, `HomeMenuScreenTest`) to `v5.4.2`, and added Pest regression tests for the execution lock, port probing, `mail_mode`, and shutdown API.

## [5.4.1] - 2026-12-31

### Fixed
- **Web Installer (`usim:install --web`) Subprocess Execution & Error Reporting (`InstallStudioController`, `InstallWebCommandRunner`, `InstallPlan`, `InstallPlanStateReader`, `install-studio.js`)**:
  - Switched `/_usim/install/api/apply` (`action: 'install'`) from in-process `Artisan::call` (where `runningInConsole()` was `false`, skipping `usim-assets`, `usim-icons`, and Spatie `permission-config` publication) to real CLI subprocess execution (`php artisan usim:install ... --ansi`) followed by visual plan persistence and subprocess `usim:sync roles` / `usim:sync units`.
  - Fixed `InstallPlanStateReader::preflight()` false-positive Day-2 detection by verifying `ui.catchall` in `routes/web.php` when `.usim-install-state.json` is absent, added explicit `try`/`catch` error handling in `install-studio.js`, and stopped silently swallowing sync exceptions in `InstallStudioController::syncAccessAndUnits()`.

### Added
- **Real-Time Terminal Feedback & Web Execution Console (`InstallWebStream`, `LocalWebSessionLauncher`, `InstallCommand`, `install-studio.{blade.php,js,css}`)**:
  - Streamed browser connections, executed commands, and live colored CLI output from `/_usim/install` to the terminal running `php artisan usim:install --web` (both for auto-started temporary servers and attached active local servers, with graceful `Ctrl+C` handling).
  - Added an **Execution Output** panel in `/_usim/install`, a `--force` option, and a **Run Full Install** trigger in Day-2 mode.
- **Root User Credentials Prompt with Defaults (`InstallEnvironmentManager`, `ConfiguresRootEnvironment`, `InstallPlanStateReader`, `stubs/env.stub`, `install-studio.{blade.php,js,css}`)**:
  - Added `ROOT_USERNAME` support and `USIM_INSTALL_ROOT_*` subprocess overrides (never passing passwords on CLI args or returning plaintext passwords from `/api/state`).
  - Added **Root User Credentials** inputs in the sidebar and a confirmation modal pre-filled with current/default values (`Root`, `User`, `root`, `root@example.com`, optional password with visibility toggle and **Reset Defaults**).

### Changed
- **Assets, Documentation & Version Badges (`v5.4.1`)**:
  - Synced published `public/vendor/idei/usim/{js,css}/install-studio.*`, updated human and AI documentation (`packages/idei/usim/README.md`, `GETTING_STARTED.md`, `usim_context_prompt.md`, `IDENTITY_AND_SELF_MANAGED_UNITS_AI_REFERENCE.md`), bumped showcase version badges (`About`, bilingual landing, `HomeMenuScreenTest`) to `v5.4.1`, and expanded Pest tests in `UsimInstallWebStudioTest` and `InstallSupportCrossPlatformTest`.

## [5.4.0] - 2026-12-31

### Added
- **Real-Time & Email Permission-Change Notifications (`UserPermissionsChanged`, `PermissionChangeNotifier`, `HandleUserPermissionsChanged`, `UserPermissionsChangedMail`, `StatusBar`, `SidebarMenu`)**:
  - Added diff-verified domain event and listener dispatching versioned `Cache` notices, user-scoped `UsimTopicChanged` broadcasts (`user.{id}.permissions`, owner-authorized in `UsimTopicChanged::registerDefaultChannel()`), and queued/sync `UserPermissionsChangedMail` (`usim::emails.permissions-changed`, EN/ES) across `UserMasterDetailService`, `RoleMasterDetailService`, `UnitWorkspaceService`, and `UnitRoleManagementService`.
  - Added `usim.notifications.permissions_changed.{realtime,email}` flags in `config/usim.php` and `packages/idei/usim/config/usim.php`.
  - Added passive `tmr_permissions_sync` to `StatusBar` plus `onPermissionsUpdated` in `StatusBar` and `SidebarMenu` to refresh Spatie cache/actor permissions, toggle `btn_debug_logs` / `btn_debug_client_sim`, clear `debug_client_context` overrides on `debug` revocation, close unauthorized modals, redirect away from revoked screens to `homeScreen`, and rebuild `NavTree`.
- **Built-In `developer` Role & Root-Only Privilege Guards (`config/usim.php`, `packages/idei/usim/config/usim.php`, `InstallPlan`, `install-studio.js`, `UnitGovernancePolicy`, `UserMasterDetailService`, `UsersManager`)**:
  - Added default `developer` role (`priority: 3`, `home_screen: Home`, `permissions: ['home.access', 'debug']`) and restricted assigning/revoking `developer` and other privileged roles (`debug`, `manage.roles`, `admin.roles_manager.access`) exclusively to `root` (preserving hidden privileged roles during non-root edits).
  - Marked `developer` as a reserved system role in `UnitGovernancePolicy` and added it to `BUILT_IN_HUMAN_ROLES` in `install-studio.js`.

### Changed
- **Showcase `admin` Role Alignment, Assets, Docs & Version (`v5.4.0`)**:
  - Removed `admin.roles_manager.access` and `manage.roles` from the showcase `admin` role (`config/usim.php`, `lang/{en,es}/role.php`) to match the package blueprint, and synced the local dev database.
  - Republished `public/vendor/idei/usim/{js,css}/components/split/index.*` and `public/vendor/idei/usim/js/install-studio.js`.
  - Updated docs (`packages/idei/usim/README.md`, `GETTING_STARTED.md`, `WORKBENCH_AND_UNIFIED_LAYOUTS_AI_REFERENCE.md`, `usim_context_prompt.md`, `docs/TUTORIAL_CREAR_APP_CON_USIM.md`), bumped showcase version badges (`About`, bilingual landing, `HomeMenuScreenTest`) to `v5.4.0`, and added/updated Pest & JS tests (`PermissionsChangedNotificationTest`, `AdminScreensSeparationAndPermissionsTest`, `FeatureGatingAndSingleUnitTest`, `UsersAndDevicesRepositoriesAndManagersTest`, `split-responsive.test.mjs`, `install-studio.test.mjs`).

### Fixed
- **Root User Isolation & Non-Deletable Protection**:
  - Hid `root` from other users in `UsersManager` and `UnitWorkspaceService`, tracked `UserDetailDTO::$isRoot` / `$state_selected_is_root`, guarded `UsersManager::onRequestDelete()`, and blocked deleting `root` (even by `root`) across all 3 `UserRepositoryInterface` drivers and `InteractsWithUsim`'s `deleting` hook.
- **Split Panel Local Collapse Handle Visibility**:
  - Kept the divider/collapse button visible and clickable (`opacity: 0.85; pointer-events: auto;` when collapsed) on local user collapse even with `hide_divider_when_collapsed: true`, reserving full divider hiding for server-collapsed unused slots; prevented `0px` saved widths and allowed dragging open from a collapsed edge.

## [5.3.0] - 2026-12-30

### Added
- **`ItemList` Live `selected_first` Ordering (`Idei\Usim\Components\ItemList`, `DesignComponentPalette`, `resources/assets/js/components/item-list/index.js`)**:
  - Added opt-in `selected_first` (default `false`) and fluent `selectedFirst(bool $selectedFirst = true)` setter (supported declaratively via `selected_first: true` in `.layout.yaml`), plus the `Selected First` boolean toggle in the Layout Studio `item_list` inspector.
  - Updated `UsimItemListComponent._getDisplayItems()` to stably move selected items ahead of unselected items in real time while preserving relative order inside each group and keeping `keep_selected_visible` pinned items at the top during searches; republished `public/vendor/idei/usim/js/components/item-list/index.js`.
  - Added JS and PHP regression tests (`tests/js/item-list-component.test.mjs`, `tests/Unit/ItemListComponentTest.php`, `tests/Feature/UsersManagerRolesSortTest.php`).

### Changed
- **`RolesManager` Permissions List (`packages/idei/usim/src/Screens/Admin/roles-manager.layout.yaml`)**:
  - Enabled `selected_first: true` on `lst_permissions` while keeping the left roles list (`lst_items`) ordered by priority.
- **Documentation & Showcase Version (`v5.3.0`)**:
  - Updated ItemList docs (`packages/idei/usim/docs/usim_json_contract.md`, `packages/idei/usim/README.md`, `docs/framework/UI_BUILDER_REFERENCE.md`, `packages/idei/usim/docs/ITEM_LIST_SERVICE_WIRING.md`) and bumped showcase version badges (`About`, bilingual landing, and `HomeMenuScreenTest`) to `v5.3.0`.

## [5.2.0] - 2026-12-30

### Added
- **Client-Agnostic Phase 1 — Two-Axis `ClientContext`, `local_*` Persistence, Safe Rotation & Layout Studio Orientation Preview**:
  - Added `X-USIM-Client-Context` (`width_class`, `height_class`, `orientation`, `input_mode`, `locale`, `timezone`, `capabilities.hardware`), `ClientContext` readonly DTO + `ClientContextHolder` (Octane-safe), and `Screen` responsive helpers.
  - Added device-persistent `local_*` / `local_*_crypt` storage variables (`localStorage` + cross-tab sync) alongside session-scoped `store_*` (`sessionStorage`), plus `'system'` theme support and anti-FOUC `<head>` bootstrap (preserving `'dark'` default).
  - Added virtual-keyboard-safe orientation tracker (`shared/client-context.js`), `_usim_client_context_changed` fast no-op/opt-in handler, lazy `_client_context` snapshot invalidation preserving `state_*` + editable form values + `MasterDetail` `editing` mode, `ComponentIdGenerator::resetContext()`, and `ComponentDiffer` `_replace: true` on type change.
  - Added Portrait ↔ Landscape toggle (`390×844` ↔ `844×390`, `768×1024` ↔ `1024×768`) and simulated `ClientContext` preview in USIM Layout Studio.
  - Extended `ScreenTestHarness`, `UiScenario`, `UiMemoryRenderer`, and added `tests/Unit/ClientContextTest.php`, `tests/Feature/ClientContextAndOrientationTest.php`, and `tests/js/client-context-and-local-storage.test.mjs`.
- **Debug Client Context Simulator & Visual Device Frame (`StatusBar`, `ClientSimulatorDialog`, `shared/client-context.js`, `split/index.js`, `ui-renderer.js`, `ui-components.css`)**:
  - Added `btn_debug_client_sim` (gated by `debug` permission) opening `ClientSimulatorDialog` with 1-click device presets, `X-USIM-Client-Context` controls, `theme`/`language`/`dir` (`LTR`/`RTL`), 10 hardware capability toggles, and a read-only JSON inspector with redacted `local_*` / `store_*` storage.
  - Added `debug_client_context` directive (`set`/`clear`), tab-scoped `sessionStorage` isolation, auto-clear on logout or non-debug render, centered emulated phone/tablet viewport frame with mirrored compact responsive CSS rules, `UsimSplitComponent` compact drawer integration, `tests/Feature/DebugClientSimulatorModalTest.php`, and extended JS tests.

### Changed
- **Showcase Landing & About Screen (`v5.2.0`)**:
  - Updated bilingual landing (`lang/{es,en}/landing.php`, `resources/views/landing.blade.php`) to `v5.2.0` (`X-USIM-Client-Context`, `local_*`, `system` theme, Layout Studio Portrait/Landscape preview).
  - Modernized `App\UI\Screens\About` (`VERSION = '5.2.0'`), `resources/views/about/about.blade.php`, and bilingual `lang/{es,en}/screens/about.php` with a responsive layout, `v5.2.0` overview, and explicit credit to **Instituto de Informática (IDEI), FCEFyN — UNSJ**.

### Fixed
- **Octane Hygiene & Frontend Overlays**:
  - Closed request-scoped static leaks (`Screen`, `AbstractLayout`, `UsimEventDispatcher`, `TranslationResolver`), switched `UsimServiceProvider`'s `RequestReceived` listener to a `static` closure forgetting `ClientContext::class` on `$event->sandbox` without invoking `$this->app->setLocale()` (preventing `Target class [config] does not exist` RoadRunner soft worker errors on consecutive requests, with regression test in `tests/Feature/ClientContextAndOrientationTest.php`), fixed `agent_context` emission with `AbstractLayout`, unified `abort` (`code` + `status_code`), fixed toast `z-index` (`>= 20000`) & `#modal-root` stacking context, fixed themed SVG `maskImage` updates, added `CarouselComponent.destroy()`, cleaned up `ImageCropEditor` `window` listeners, fixed `Uploader` Escape handling, and added `popstate` support for SPA `navigate`.

## [5.1.1] - 2026-12-30

### Changed
- **Locale-Aware Lazy Snapshot Invalidation (`ScreenSnapshotManager`, `Container`, `AbstractLayout`, `ComponentDiffer`)**:
  - Stamped server-side `_locale` metadata onto cached root container snapshots (never serialized to frontend JSON payloads and guarded in `ComponentDiffer::INTERNAL_KEYS` and `Container::deserialize()`), and routed `AbstractLayout::persistLayoutState()` through `cacheScreenSnapshot()` so layout snapshots retain `_locale` consistently.
  - Automatically invalidates and rebuilds cached UI trees lazily when `app()->getLocale()` differs from the snapshot's build locale while **preserving `state_*` variables** and restoring active modal stacks in the new locale.
- **Streamlined Language Switching Without `?reset=true` (`App\UI\Screens\Menu`, `Idei\Usim\Screens\SidebarMenu`, `HandlesPackageShellActions`, stubs)**:
  - Removed the redundant `event(new UsimEvent('reset_screen'))` broadcast and `?reset=true` query parameter from `onChangeLang()`, eliminating double screen reconstruction on language switches and keeping `?reset=true` dedicated to explicit UI state resets (`onResetApp`).
  - Redirects cleanly to the current URL (`buildCurrentRedirectUrl()`), triggering a single reload where layout, active screen, shell menus, embedded screens, and active modals rebuild once in the new locale.

### Fixed
- **Dynamic `<html lang>` Synchronization (`app.blade.php`, `ui-renderer.js`, `public/vendor/idei/usim/js/ui-renderer.js`)**:
  - Replaced the hardcoded `<html lang="es">` in `usim::app` with `<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">`.
  - Synchronized `document.documentElement.lang` in `ui-renderer.js` on initial bootstrap, storage updates, screen load, and `change_language` directives.
- **Tests (`tests/Feature/LanguageTest.php`)**:
  - Added regression coverage for same-tab `en → es → en` round-trips without `reset=true` / `reset_screen`, `state_*` preservation on lazy locale invalidation, `_locale` non-leakage in client payloads, active modal restoration in the new locale, and dynamic `<html lang>` rendering.

## [5.1.0] - 2026-12-29

### Added
- **`debug` Permission & Security Boundaries (`config/usim.php`, `packages/idei/usim/config/usim.php`, `lang/{en,es}/permission.php`)**:
  - Added the core `debug` permission assigned by default exclusively to the `root` role (not `admin`), with bilingual `en`/`es` translations in both host app and package stubs.
  - Explicitly blocked `debug` from being assigned to unit-scoped custom roles (`UnitGovernancePolicy`) and delegated personal devices (`DevicesPolicyConfig`).
- **Vendor-First Debug Log Viewer Modal (`Idei\Usim\Screens\Debug\LogViewerDialog`, `ApplicationLogService`, `StatusBar`)**:
  - Added a `btn_debug_logs` button in the right zone of `StatusBar` visible only when `self::requirePermission('debug')` passes, dynamically synchronized on load, login, logout, and unit switch.
  - Added `ApplicationLogService` for path-traversal-safe discovery of `storage/logs/*.log` (sorting `laravel.log` first), bounded tail reads (2 MB window), Monolog & heuristic plain-log level classification (preserving stack traces under their parent level), XSS-safe colorized HTML rendering, level summary counters, and safe in-place truncation (`flock` + `ftruncate`, never unlinking open worker logs).
  - Added `LogViewerDialog` modal with log file selector, level filter (`all`/`error`/`warning`/`notice`/`info`/`debug`), last-N lines selector (`50`/`100`/`200`/`500`/`1000`), auto-refresh switch + interval selector (`2s`/`5s`/`10s`/`30s`/`60s`) wired to `UI::timer`, manual refresh, inline clear confirmation banner (`cnt_clear_confirm`), and light/dark CSS themes published to `public/vendor/idei/usim/css/ui-components.css`.
- **Tests (`tests/Unit/Debug/ApplicationLogServiceTest.php`, `tests/Feature/DebugLogViewerModalTest.php`)**:
  - Added unit coverage for file discovery, path-traversal protection, Monolog/heuristic parsing, stack-trace inheritance, tail limiting, XSS escaping, and in-place truncation.
  - Added feature coverage for guest/unauthorized 403/root/`debug` access control, filtering, file switching, auto-refresh timer updates, inline clear confirmation, `InstallPlan`, and security policy guards.

## [5.0.0] - 2026-12-29

### Breaking Changes
- **Relicensed to GNU AGPLv3 + Dual Commercial Licensing (`AGPL-3.0-or-later`)**:
  - Replaced `MIT` with `AGPL-3.0-or-later` in both root and package `composer.json` and `LICENSE.md`, under the institutional ownership of **Instituto de Informática (IDEI), Facultad de Ciencias Exactas, Físicas y Naturales (FCEFyN) — Universidad Nacional de San Juan (UNSJ)**.
  - Added bilingual governance documents in root and `packages/idei/usim/`: `COMMERCIAL_LICENSE.md`, `TRADEMARK.md`, and `CLA.md`.
- **Platform Requirements Raised**:
  - Requires **PHP `~8.5.0`** (8.5.x; 8.6.x not targeted yet) and **Laravel `13+`** (`illuminate/*: ^13.0` in `packages/idei/usim/composer.json`).

### Added
- **Modernized Bilingual Landing Page (`resources/views/landing.blade.php`, `lang/{es,en}/landing.php`)**:
  - Complete responsive, theme-aware redesign (Dark default + *Muted Daylight Slate* Light theme) scoped strictly under `.wf`.
  - Interactive Hero code preview (`OrderOverview.php`, `order-overview.layout.yaml`, `Terminal`), 5-layer architecture SVG diagram, filterable 11-command Artisan CLI grid, 5-tab practical examples (pure declarative screens without `buildBaseUI()`), 4-step Getting Started (`composer create-project idei/usim-project Project`), 5 application profiles matrix, and IDEI / Gamification Lab / AGPLv3 institutional section (`Idei-circular.png`).
  - Interactive **Screen Design Tools** showcase (`#design-tools`: Layout Studio, In-App Overlay, Architecture Map, Web Modeler) with all direct links (`/design`, `/_usim/design`, `/?usim_design=1`, `/_usim/install?mode=day2`) strictly gated to local localhost requests via `DesignOverlayConfig::enabled()` and `DesignSessionManager::isLoopbackRequest()`.
- **Updated Bilingual Terms & Conditions**:
  - Updated `resources/legal/terms.{es,en}.md`, `packages/idei/usim/stubs/resources/legal/terms.{es,en}.md`, and `packages/idei/usim/lang/{es,en}/screens/auth/legal_terms.php` (December 2026) with UNSJ ownership, `@username`/OTP registration details, AGPLv3 + commercial dual licensing, `TRADEMARK.md`, and `CLA.md`.
  - Added feature test verifying `LegalTerms` modal and `GET /terms` in `es`/`en` expose AGPLv3, UNSJ, `TRADEMARK.md`, and `CLA.md` with no `MIT` references.

### Changed
- **Unified Landing View & Retired `welcome-usim`**:
  - Pointed `App\UI\Screens\Home` and `GET /welcome` (`routes/web.php`) to `resources/views/landing.blade.php`.
  - Removed obsolete `resources/views/welcome-usim.blade.php` and `lang/{es,en}/welcome/`.
- **Guest Top Menu UX (`App\UI\Screens\Menu`, `stubs/screens/MenuStub.php.stub`)**:
  - Moved guest **Login** and **Register** actions out of `user_menu` into direct right-bar buttons (`btn_login`, `btn_register`), aligned `menu_right_section` with `justifyContent(JustifyContent::END)` (`theme_toggle`, `unit_menu`, `lang_menu`, `btn_login`, `btn_register`, `user_menu`, `btn_reset`), and hid `user_menu` while unauthenticated.
  - Updated affected feature tests (`HomeMenuScreenTest`, `LoginMenuSpaTest`, `AuthMenuF5WorkflowTest`, `LayoutMenuF5AuthenticationTest`, `MenuRegisterDialogTest`, `RegistrationSpaNavigationTest`, `EmailVerificationOtpFlowTest`).
