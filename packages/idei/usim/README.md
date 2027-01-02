# USIM — UI Services Implementation Model

A **Server-Driven UI** framework for Laravel. Define your entire user interface in PHP — screens, menus, forms, tables, modals — and let the framework render, diff, and update everything automatically on the client.

## Table of Contents

- [Requirements](#requirements)
- [What Is New in v5.2](#what-is-new-in-v52)
- [What Is New in v5.1](#what-is-new-in-v51)
- [What Is New in v5.0](#what-is-new-in-v50)
- [What Is New in v4.10](#what-is-new-in-v410)
- [What Is New in v4.8](#what-is-new-in-v48)
- [What Is New in v4.1](#what-is-new-in-v41)
- [What Is New in v4.0](#what-is-new-in-v40)
- [What Is New in v3.8](#what-is-new-in-v38)
- [What Is New in v3.0](#what-is-new-in-v30)
- [Installation & Getting Started](#installation)
    - [Quick Start (Eloquent Default)](#quick-start)
    - [Zero-SQL or Hybrid Mode (`file` / `memory`)](#zero-sql-or-hybrid-mode-file--memory)
- [Documentation](#documentation)
- [Core Concepts](#core-concepts)
  - [Screens](#screens)
    - [Screen Operational Model](#screen-operational-model)
  - [UI — The Component Factory](#uibuilder--the-component-factory)
  - [Event Handlers](#event-handlers)
  - [State Management](#state-management)
- [Available Components](#available-components)
- [Screens in Depth](#screens-in-depth)
  - [Creating a Screen](#creating-a-screen)
  - [Screen Discovery](#screen-discovery)
  - [Authorization](#authorization)
  - [Menu Integration](#menu-integration)
  - [Lifecycle Hooks](#lifecycle-hooks)
- [Event System](#event-system)
  - [Handling Button Actions](#handling-button-actions)
  - [Cross-Service Events](#cross-service-events)
- [Built-in UI Helpers](#built-in-ui-helpers)
- [Database Translations](#database-translations)
- [Modals & Dialogs](#modals--dialogs)
- [Data Tables](#data-tables)
- [File Uploads](#file-uploads)
- [Authentication Scaffolding](#authentication-scaffolding)
- [Testing Screens](#testing-screens)
- [Core Contracts & Mockable Architecture](#core-contracts--mockable-architecture)
- [Configuration](#configuration)
- [Headless Mode](#headless-mode)
- [API Endpoints](#api-endpoints)
- [Artisan Commands](#artisan-commands)
- [Octane / RoadRunner Support](#octane--roadrunner-support)
- [Directory Structure](#directory-structure)
- [Release & Upgrade Guide](docs/package-update-and-consumer-upgrade-guide.md)
- [License](#license)

---

## Requirements

| Dependency | Version |
|---|---|
| PHP | `~8.5.0` (8.5.x; 8.6.x not yet targeted) |
| Laravel | `13.x` |
| laravel/sanctum | `^3.0` / `^4.0` |
| spatie/laravel-permission | `^6.0` / `^7.0` / `^8.0` |
| symfony/finder | `^6.0` / `^7.0` / `^8.0` |
| symfony/yaml | `^6.0` / `^7.0` / `^8.0` |
| nikic/php-parser | `^5.7` |
| symfony/var-dumper | `^6.0` / `^7.0` / `^8.0` |
| illuminate/contracts | `^13.0` |

---

## What Is New in v5.5

- **Full Eloquent Stack Scaffolding (`--with-stack=eloquent`) & `--domain=` Sync (`v5.5.0`):** `php artisan usim:crud` now scaffolds a complete Clean-Architecture Eloquent stack directly from `--fields` — generating the Eloquent **Model** (`$table`, `$fillable`, `casts()`, `BelongsTo`/`BelongsToMany`), **Migration** (including FKs and M:N pivot tables), idempotent generic **Seeder** (`updateOrCreate`/`firstOrCreate`), `DTO`, `RepositoryInterface`, `Eloquent*Repository`, `Service`, auto-generated `*LookupService`s for direct Model relations (`one(User)`), and full UI/i18n/tests, all cleanly reversible via `--undo`. Added `--domain=` (mandatory for `--with-stack` unless prefixed as `Domain/Screen`, normalized to StudlyCase, auto-registered in `usim-map.yaml`), plus `:min(N)` and `:pattern(...)` DSL modifiers emitting `minlength`/`maxlength`/`pattern` in `.layout.yaml` and `regex:` array rules in `UIRequest`.
- **Visual CRUD Field List Builder in `/design` (`v5.5.0`):** Upgraded the **Master-Detail CRUD** modal in USIM Architecture Map with an interactive row-based field builder (for `eloquent`, `json`, `session`, and `memory` stacks) featuring grouped field types, reordering, smart name/type inference, contextual option drawers (`image` aspect chips `Free`/`1:1`/`16:9`/`4:3`/`3:2`/`9:16`/custom, `string` min/max/regex presets + `Unique`/`Index`, `BackedEnum` picker, `1:N`/`M:N` Eloquent Model & Service picker), and live CLI DSL preview (`Raw DSL` toggle).
- **UML Class Diagram (`Classes`) & Relational Data Model (`Data Model` / ERD) Views in `/design` (`v5.5.0`):** Added two new Architecture Map perspectives powered by `DesignMapScanner` + `DesignDataModelExtractor`: **`Classes`** (3-compartment UML class boxes with `+`/`#`/`-` visibility, methods, Eloquent Models `«model»`, and inheritance/association/dependency edges) and **`Data Model`** (ERD table cards merging live DB `Schema` introspection with Eloquent Model AST for unmigrated models & pivot tables, `PK`/`FK`/`UQ`/`IX` badges, `N:1`/`1:1`/`N:M` cardinality edges, `⚙ System Tables` toggle, and dedicated ERD Inspector).

---

## What Is New in v5.4

- **Architecture Map Enums, `usim:enum` & Reusable Folders/Domains (`v5.4.3`):** Added `php artisan usim:enum` (and the **🏷 Enum** palette action in `/design`) to scaffold selection-ready PHP `BackedEnum` classes with `label(): string` and `static options(): array` for `Select::options()` and `usim:crud` `enum(...)` fields. Extended `DesignMapScanner` (`Enum_` AST nodes + `uses_enum` edges), `DesignCodeLocator`, Layered/Slice contract badges (`🏷 Domain Enums`), and `CRUD`/`DTO` quick Enum chips. Added transversal **Folders / Domains** persisted in `usim-map.yaml` (`folders:`) with a sidebar manager, a **Folder / Domain** selector + inline `+ New folder…` (StudlyCase normalization & similar-folder warnings), and live target file/namespace previews across all artifact creation modals without creating empty folders in `app/`.
- **Web Installer Guided Next Steps, Local Mail Selector & Windows Cleanup (`v5.4.2`):** Hardened `usim:install --web` with a non-blocking execution lock (`409 Conflict`), post-install hiding of `Run Install`, direct `php -S` + `sapi_windows_set_ctrl_handler` cleanup on Windows, active-server token probing (`probeUsimInstallerServer()`) with automatic free-port fallback, a **Local Email Delivery** toggle (`Mailpit` vs `MAIL_MAILER=log`), OS-aware **Next Steps** (in UI & terminal, including RoadRunner first-run download notice), and a one-click **Finish & Stop Installer** button (`POST /_usim/install/api/shutdown`).
- **Web Installer Real CLI Subprocess, Live Terminal Streaming & Root Credentials (`v5.4.1`):** Fixed `php artisan usim:install --web` (`/_usim/install`) to run `usim:install` and post-install `usim:sync` in a real CLI subprocess (`InstallWebCommandRunner`, ensuring `runningInConsole() === true` so assets, SVG icons, and Spatie `config/permission.php` publish reliably), streamed real-time colored output directly to the terminal via `InstallWebStream` + `LocalWebSessionLauncher` (both for temporary and already-running local servers), added a **Root User Credentials** sidebar section & confirmation modal (supporting `ROOT_FIRST_NAME`, `ROOT_LAST_NAME`, `ROOT_USERNAME`, `ROOT_EMAIL`, and optional `ROOT_PASSWORD` with defaults/auto-generation via `USIM_INSTALL_ROOT_*` env overrides), added a Day-2 **Run Full Install** button + `--force` toggle + **Execution Output** console panel, and hardened preflight detection (`ui.catchall`).
- **Real-Time & Email Permission-Change Notifications (`v5.4.0`):** `UserPermissionsChanged` + `PermissionChangeNotifier` + `HandleUserPermissionsChanged` emit diff-verified updates across `UserMasterDetailService`, `RoleMasterDetailService`, `UnitWorkspaceService`, and `UnitRoleManagementService`. Delivers versioned cache notices, owner-authorized `UsimTopicChanged` broadcasts (`user.{id}.permissions`), and vendor-first `UserPermissionsChangedMail` (`usim::emails.permissions-changed`, EN/ES) controlled by `USIM_NOTIFY_PERMISSIONS_REALTIME` and `USIM_NOTIFY_PERMISSIONS_EMAIL`. `StatusBar` (`tmr_permissions_sync`) and `SidebarMenu` update live—toggling `btn_debug_logs` / `btn_debug_client_sim`, clearing `debug_client_context` overrides, closing unauthorized modals, redirecting revoked active screens to `homeScreen`, and rebuilding `NavTree`.
- **Built-In `developer` Role & Root Protection:** Added the default `developer` role (`['home.access', 'debug']`) across blueprint config, `InstallPlan`, and `install-studio.js`, restricted its assignment/revocation (and any role with `debug`/`manage.roles`/`admin.roles_manager.access`) strictly to `root`, and blocked it in `UnitGovernancePolicy`. Isolated `root` users from non-root visibility/access and blocked `root` deletion across all 3 `UserRepositoryInterface` drivers and `InteractsWithUsim`.
- **Split Local Collapse Handle Fix:** `hide_divider_when_collapsed: true` now hides the divider only for server-collapsed unused slots, keeping the restore handle visible and clickable when collapsed locally by the user.

---

## What Is New in v5.2

- **Two-Axis `ClientContext` (`X-USIM-Client-Context`) & Safe Mobile Orientation Switching:** Clients report discrete Material 3 `width_class` + `height_class`, `orientation`, `input_mode`, `locale`, IANA `timezone`, and passive `capabilities.hardware` via `ClientContext` (readonly PHP 8.5 DTO, Octane-safe). Screens access `$this->clientContext()`, `$this->isCompactWidth()`, `$this->isCompactHeight()`, `$this->isPortrait()`, `$this->isLandscape()`, `$this->isTouch()`, `$this->clientTimezone()`, and `$this->hasHardware(...)`. Opt-in screens (`protected static array $responsiveContextDimensions`) rebuild lazily via `_client_context` while preserving `state_*`, active modals, and unsaved form values, paired with a virtual-keyboard-safe web orientation observer.
- **Device-Persistent `local_*` Variables & `'system'` Theme:** Declare `protected string $local_*` (or `local_*_crypt`) on any `Screen` to persist preferences in `localStorage` (with cross-tab sync in web / durable store natively), keeping `store_*` (`store_token*`) isolated per tab in `sessionStorage`. Adds `'system'` theme support alongside `'dark'` (default) and `'light'`, with anti-FOUC `<head>` bootstrap.
- **Layout Studio Portrait ↔ Landscape Preview & Octane Hygiene:** Layout Studio (`php artisan usim:design`) now simulates `portrait` ↔ `landscape` dimensions (`390×844` ↔ `844×390`, `768×1024` ↔ `1024×768`) with live `ClientContext` compilation. Hardened Octane request isolation (`Screen`, `AbstractLayout`, `UsimEventDispatcher`, `TranslationResolver`, locale reset) and fixed `agent_context` with layouts, toast/modal `z-index`, `Carousel.destroy()`, `ImageCropEditor` listener cleanup, and SPA `popstate`.

---

## What Is New in v5.1

- **Vendor-First Debug Log Viewer Modal (`LogViewerDialog` + `ApplicationLogService`):** Inspect and clear `storage/logs/*.log` directly from a `StatusBar` button (`btn_debug_logs`) with dynamic file selection, level filtering (`all`/`error`/`warning`/`notice`/`info`/`debug`), last-N lines tailing (`50`–`1000`), configurable auto-refresh polling (`2s`–`60s` via `UI::timer`), XSS-safe color-coded light/dark output, level summary counters, and safe in-place truncation (`flock` + `ftruncate`, never unlinking active worker logs).
- **`debug` Permission & Security Boundaries:** Added the core `debug` permission assigned by default exclusively to `root` (with EN/ES translations), registered in `InstallPlan`, and explicitly forbidden in self-managed unit custom role delegation (`UnitGovernancePolicy`) and personal delegated devices (`DevicesPolicyConfig`).

---

## What Is New in v5.0

- **Breaking — Relicensed to GNU AGPLv3 + Dual Commercial Licensing (`AGPL-3.0-or-later`):** Replaced `MIT` with `AGPL-3.0-or-later` under the institutional copyright of **Instituto de Informática (IDEI), Facultad de Ciencias Exactas, Físicas y Naturales (FCEFyN) — Universidad Nacional de San Juan (UNSJ)**. Added bilingual governance documents: [COMMERCIAL_LICENSE.md](COMMERCIAL_LICENSE.md), [TRADEMARK.md](TRADEMARK.md), and [CLA.md](CLA.md), and updated bilingual Terms & Conditions (`LegalTerms` + `stubs/resources/legal/terms.{es,en}.md`).
- **Breaking — Minimum Platform Requirements (`PHP ~8.5.0`, `Laravel ^13.0`):** Narrowed PHP to `8.5.x` (8.6.x not yet supported) and raised `illuminate/console`, `illuminate/filesystem`, `illuminate/support`, and `illuminate/contracts` to `^13.0`.
- **Official Project Creator (`idei/usim-project`):** Start new Laravel 13+ / PHP 8.5.x projects cleanly with `composer create-project idei/usim-project Project`.
- **Right-Aligned Guest Auth Buttons (`MenuStub.php.stub`):** Guest `Login` and `Register` actions now appear as direct right-bar buttons (`btn_login`, `btn_register`) aligned to `flex-end` instead of inside the `user_menu` dropdown, which stays hidden until authenticated.

---

## What Is New in v4.10

- **Unified `usim:extend` Lifecycle Wiring & `--fields` Modifiers:** `FieldSpecificationParser` now supports length (`string(13)`, `email(120)`, `tel(20)`, etc.) and trailing constraints (`:unique`, `:index`), omitting `->default('')` on non-nullable unique string columns and emitting `maxlength`, `max:N`, and `unique:<table>,<col>`. `php artisan usim:extend user` adds `--on-register=`, `--in-users-manager=`, `--with-request` (`UpdatePersonalDataRequest` with `Rule::unique(...)->ignore(Auth::id(), 'user_id')`), and `--test` for `auth:register`, while Day-2 commands accept `--profile-fields=` on `auth:register` and `admin:users-manager` — all reversible with a single atomic `usim:extend --undo`.
- **Vendor-First `UsersManager` Extension & Mirror Hooks:** Introduces optional `Idei\Usim\Contracts\UserDetailExtensionInterface` (`detailFieldsFor()`, `searchUserIds()`), `UserDetailDTO::$profile`, the dedicated `cnt_extended_profile` container slot, and mirror hooks (`afterHydrateDetail()`, `afterResetDetail()`, `afterSaveDetail()`) in `Idei\Usim\Screens\Admin\UsersManager`, plus automatic `bindIf()` registration for `App\Services\Account\UserProfileUsersManagerExtension` in `UsimServiceProvider`.
- **Inline Email OTP Test Helper (`verifyEmail()`):** Added `verifyEmail(string $inputName, string $email)` to `Idei\Usim\Testing\ScreenTestHarness`, `tests/Support/UiScenario.php`, and `stubs/tests/Support/UiScenario.php.stub` to drive `Mail::fake()` + `EmailVerificationCodeMail` OTP verification in a single line.
- **Low-Token AI Reference (`USER_EXTENSION_AI_REFERENCE.md`):** Added `docs/USER_EXTENSION_AI_REFERENCE.md` (linked from `docs/README.md`, `docs/usim_context_prompt.md`, and `.agents/rules/usim-framework-rules.md`) documenting the decision matrix, unified CLI playbook, LSP/i18n/DI contracts, and guardrails for extending user fields and registration.

---

## What Is New in v4.9

- **Vendor-First Declarative `Registered` Screen:** Moved `Registered` to `Idei\Usim\Screens\Registered` with a declarative `registered.layout.yaml` (editable in Layout Studio), EN/ES package translations (including single-unit role-approval wording), automatic `isFeatureEnabled()` HTTP `404` gating when registration approval is off, and on-demand override via `php artisan usim:extend auth:registered`.
- **Modular `usim:install` with Implicit Single-Unit Mode (`InstallFeatureRegistry` + `InstallPlan`):** `php artisan usim:install` now supports `--user-mode=none|single|institutional|collaborative` (keeping Spatie `permission.teams = true` with invisible system unit `main` when groups are disabled), `--with/--without-approval`, `--with/--without-devices`, `--with/--without-device-api-keys`, `--with/--without-personal-devices`, `--with/--without-i18n-management`, `--with/--without-invitations`, `--with/--without-username` (defaulting to `true` for collaborative invitation units and `false` otherwise), `--roles=`, and `--permissions=`, plus extensible custom features under `config('usim.install.features')`.
- **Devices v2 — IoT API Keys & Personal Delegated Devices:** Adds hashed API key provisioning (issue/rotate/revoke/expiry/`last_used_at`) and the `usim.device[:role_or_scope]` middleware for headless IoT devices alongside PIN pairing. Adds user-bound personal devices (VR, accessibility, elder care) with self-pairing (`PersonalDevicesDialog` from `Profile`) and caregiver/admin assisted pairing (`DevicesManager`), enforcing scoped delegated identity (`DeviceDelegatedContext` + `SpatieScreenAuthorizer`) so forbidden scopes (`admin.*`, `manage.roles`, `auth.change_email`, etc.) are denied even when owned by `root`.
- **Local Web Installer & Live Actors/Devices/Use-Cases Modeler (`php artisan usim:install --web`):** Launch a local-only Day-0 installer & Day-2 Access/Features modeler at `/_usim/install` (also linked from `/design` as **`🧩 Access & Features`**) with 4 archetype presets, live UML-style Actors/Devices/Use-Cases diagram, palette, Inspector, **Root User Credentials** configuration (with defaults/auto-generated password), real CLI subprocess execution with live terminal feedback + Web Execution Output console, `.env` preview, and reproducible CLI command export.

---

## What Is New in v4.8

- **Vendor-First Auth Suite (`UIRequest` + DTOs + Zero-Copy `usim:install`):** All Auth screens (`Login`, `Register`, `Profile`, `ForgotPassword`, `ResetPassword`, `LegalTerms`, `ChangeEmailDialog`, `ChangePasswordDialog`), their `.layout.yaml` definitions, `UIRequest`s, services, contracts, and EN/ES translations now ship directly from `vendor/idei/usim` using typed `UIRequest`s and DTOs instead of legacy `array $params` callbacks. `usim:install` no longer clones Auth stubs into `app/`.
- **Inheritance-Based Extension (`usim:extend` + Studio/Map `"✨ Extend in App"`):** Extend any vendor screen on demand via `php artisan usim:extend auth[:<screen>]` or `screen:<RelativePath> [--with-service]` (with LIFO `--undo`), or click **`✨ Extend in App`** directly inside **Layout Studio** (`/_usim/design`) or **Architecture Map** (`/design`).
- **Minimized `Uploader` Confirm/Cancel UX & `UIRequest` Support:** `Uploader::getTempId()`, `getTempIds()`, and `confirm()` accept `array|UIRequest`, and the minimized overlay now includes an explicit `Cancel` / `Confirm` footer with snapshot/rollback and deferred deletions.
- **Layered USIM Architecture Map (`/design`):** Added 4 perspectives (**`Layered`** 5-layer × Feature Swimlanes matrix by default | **`User Flow`** | **`Slice`** | **`Free`**), orthogonal routing, transitive upstream/downstream hover + click focus, DTO/Provider contract badges, clickable layer-skip detection, strict `Screen` inheritance scanning (excluding helpers & `TableModels`), and non-deselecting canvas panning.
- **Auth Logout & Abort Reliability:** Fixed Sanctum token revocation (`getQuery()`) and `globalRoles()` forwarding in `AuthSessionService`, emitted `clear_auth: true` on logout to clear client `store_token`, and closed active modals in `UIRenderer::handleAbort()` before rendering `.ui-error-screen`.

---

## What Is New in v4.1

- **Orthogonal `@username` Identity (`config('usim.identity.username')`):** Enable unique normalized `@username` handles independently of Spatie Teams (`permission.teams`), supporting email-or-`@username` login, registration/profile management, reserved system handle protection, and privacy-safe directory search (`UserDirectoryEntry` — never exposing emails or `root`) across `eloquent`, `file`, and `memory` drivers.
- **Configurable Onboarding & Self-Managed RBAC Units (`config('usim.units')`):** Switch declaratively between institutional mode (`predefined = true`, `registration_mode = 'lobby'`) and collaborative mode (`predefined = false`, `registration_mode = 'direct'` into `general` with `member`), while `root` remains active in `main`. Users can create and govern real Spatie Teams units (`min_members = 2`, custom `icon`, `'invitation'` vs `'direct'` membership, unit-scoped custom roles with deny-by-default `assignable_permissions`, strict unit isolation, and automatic earliest-joined admin succession on exit).
- **Vendor-First `MyUnitsManager` Workspace & Hybrid Unit Switcher:** Built-in modular Master-Detail screens under `Idei\Usim\Screens\Units\*`, Hybrid Unit Switcher (`sidebar_unit_menu` in `SidebarMenu` + persistent icon/roles/invitations indicator in `StatusBar` + smart `UnitSwitchCoordinator` navigation), 10th hexagonal repository port (`UnitInvitationRepositoryInterface`), and interactive/CLI presets in `php artisan usim:install` (`--user-mode`, `--with-username`, `--membership-policy`). See **[Identity & Self-Managed Units Guide](docs/IDENTITY_AND_SELF_MANAGED_UNITS_GUIDE.md)** and **[AI Technical Reference](docs/IDENTITY_AND_SELF_MANAGED_UNITS_AI_REFERENCE.md)**.

---

## What Is New in v4.0

- **Inline Event-Driven OTP Email Verification (`Input::verify()`, `Button::requiresVerification()`):** Native `/api/ui-event` numeric OTP verification replacing legacy `MustVerifyEmail` link flows, plus single-use admin invitation codes (`usim_user_invitations`), declarative `.layout.yaml` Auth screens, inline Profile email/password security flows, and live `admin.users` sync in `UsersManager`.

---

## What Is New in v3.8

- **Automatic Live Refresh & Cross-Screen CRUD Sync:** Screens generated by `php artisan usim:crud` now eliminate stale cache on navigation/unit switches, include a manual `btn_refresh` + dirty-form protection in `editing` mode, revalidate on `on_focus`, and automatically synchronize sibling open CRUD screens (`UsimEvent('topic_changed')`) and sibling browser tabs (`BroadcastChannel('usim:topics')`).
- **Declarative `refresh:` YAML & Adaptive `Timer`:** Any declarative `.layout.yaml` can configure `refresh:` (`interval`, `on_focus`, `topics`, `pause_when_hidden`) powered by a hardened non-overlapping `Timer` with `Screen::hasDataChanged()` version gating.
- **Scaffolding Flags:** `php artisan usim:screen` supports `--refresh`, `--poll=<sec>`, `--on-focus`, and `--topics=...` (`--type=kiosk` defaults to `15s` polling); `php artisan usim:crud` supports `--poll=<sec>`, `--topics=...`, and `--no-refresh-button`.
- **Vendor-First Multi-User Real-Time Broadcasting (Signal-then-Sync):** Optional `UsimTopicChanged` (`ShouldBroadcastNow`) + conditional `window.Echo` client bootstrap (`app.blade.php` + `usim-echo.js`) + automatic `/broadcasting/auth` and `usim.topics.{topic}` channel authorization in `UsimServiceProvider` without requiring boilerplate `routes/channels.php` or published Reverb configs.

---

## What Is New in v3.0

- **Hexagonal Persistence Ports & Multi-Driver Architecture (`eloquent`, `file`, `memory`, or custom class)**: Languages, Translation Keys, Units, Permissions, Roles, Users, and Devices are now 100% decoupled behind `Idei\Usim\Contracts\Repositories\*` and immutable POPO records (`Idei\Usim\DTOs\Persistence\*`). Run USIM on SQL, versioned PHP/JSON files, ephemeral memory, or a hybrid mix per domain.
- **Vendor-First (Zero-Copy) Built-in Admin Suite**: `UsersManager`, `DevicesManager`, `AdminDevicePairingScreen`, `RolesManager`, `UnitsManager`, `LanguagesManager`, and `TranslateManager` (plus their Master-Detail services, DTOs, `.layout.yaml` definitions, and EN/ES translations) run directly from `vendor/idei/usim`—while still allowing seamless override by creating a matching class under `App\UI\Screens\Admin\*` (`ScreenRootRegistry`).
- **Clean `User` & `Device` Evolution via `InteractsWithUsim`**: `usim:install` no longer clones 80+ lines of methods, `$fillable`, or `casts()` into `app/Models/User.php`, nor copies `Device.php`. Instead, it attaches `Idei\Usim\Models\Concerns\InteractsWithUsim` (which merges `profile_image` and `terms_accepted_at` at boot via `initializeInteractsWithUsim()`) and provides `Idei\Usim\Models\UsimDevice` out of the box.
- **Modular, Driver-Aware Package Migrations**: USIM migrations live inside `vendor/idei/usim/database/migrations/` and are loaded selectively only for domains configured with the `'eloquent'` driver—keeping consumer `database/migrations/` completely clean.

For the full release details, see `CHANGELOG.md`.

---

## Installation

**Recommended (new project with Laravel 13+ and PHP 8.5.x):**

```bash
composer create-project idei/usim-project Project
cd Project
```

**Or add to an existing Laravel 13+ application:**

```bash
composer require idei/usim
```

Laravel's package auto-discovery registers `UsimServiceProvider` automatically.

### Quick Start

Run the installer in a fresh Laravel project to configure `.env` root credentials, attach `InteractsWithUsim` to `app/Models/User.php`, execute active package migrations, seed roles/permissions/units/languages, scaffold entry screens, and discover routes in one step:

```bash
php artisan usim:install

# Or install directly with collaborative self-managed units + @username enabled:
php artisan usim:install --user-mode=collaborative --with-username --membership-policy=invitation
```

Start your server with `./usim.sh` on Linux/macOS/WSL or `.\usim.ps1` on Windows for the recommended RoadRunner/Octane development launcher. Open `http://localhost:8000`.

### Zero-SQL or Hybrid Mode (`file` / `memory`)

Set any or all domain repository drivers in `.env` before running `php artisan usim:install`:

```dotenv
USIM_LANGUAGES_REPOSITORY=file
USIM_TRANSLATIONS_REPOSITORY=file
USIM_UNITS_REPOSITORY=file
USIM_PERMISSIONS_REPOSITORY=file
USIM_ROLES_REPOSITORY=file
USIM_USERS_REPOSITORY=file
USIM_DEVICES_REPOSITORY=file
```

Domains using `file` or `memory` automatically skip SQL migrations and persist manifests in `storage/app/usim/` and `lang/`. See the full **[Getting Started Guide](docs/GETTING_STARTED.md)** for details.

## Documentation

Complete framework documentation ships with the package inside `vendor/idei/usim/docs/` ([index](docs/README.md)). You can also publish a copy directly into your application's `docs/usim/` directory:

```bash
php artisan vendor:publish --tag=usim-docs --force
```

Key guides included:

- **[Getting Started Guide](docs/GETTING_STARTED.md)** — Fresh Laravel setup in 3 commands, `InteractsWithUsim`, built-in Vendor-First Admin & Units Suite, and `eloquent` / `file` / `memory` / hybrid persistence setup
- **[Identity (`@username`) & Self-Managed RBAC Units Guide](docs/IDENTITY_AND_SELF_MANAGED_UNITS_GUIDE.md)** & **[AI Technical Reference](docs/IDENTITY_AND_SELF_MANAGED_UNITS_AI_REFERENCE.md)** — Orthogonal `@username` login/directory, `lobby` vs `direct` onboarding, self-managed Spatie Teams units (`MyUnitsManager`), unit-scoped custom roles, invitations, automatic admin succession, and Hybrid Unit Switcher
- **[User Fields & Auth Registration Extension (AI Technical Reference)](docs/USER_EXTENSION_AI_REFERENCE.md)** — Unified `usim:extend user` playbook (`string(13):unique`, `--on-register`, `--in-users-manager`, `--with-request`, `auth:register` / `admin:users-manager --profile-fields`), `UserDetailExtensionInterface`, LSP/i18n contracts, and `verifyEmail()` OTP test helper
- [Declarative Layouts & i18n](docs/DECLARATIVE_LAYOUTS_AND_I18N.md) — `.layout.yaml` syntax, CSS Grid, slots, `Spacing`, `Screen::layoutContainer()`, optional `startingUI()`, and two-level i18n (`t:` / `.key` & `i18n: auto`)
- [Master-Detail CRUD Guide & Getting Started](docs/MASTER_DETAIL_CRUD_GUIDE.md) & [AI Technical Reference](docs/MASTER_DETAIL_CRUD_AI_REFERENCE.md) — `php artisan usim:crud`, Eloquent-agnostic `Screen ➔ Service ➔ Repository` + `DTO` architecture, `1:N` (`#[BelongsTo]`) & `M:N` (`#[BelongsToMany]`) relations, mock stacks (`json`/`session`/`memory`), and customizable stubs (`--tag=usim-crud-stubs`)
- [Layouts Composition Guide](docs/LAYOUTS_COMPOSITION_GUIDE.md) — Practical catalog of grid, nested inline layouts, external `include:`, `embedToSlot()`, and `AbstractLayout` patterns
- [Workbench & Unified Layouts (AI Technical Reference)](docs/WORKBENCH_AND_UNIFIED_LAYOUTS_AI_REFERENCE.md) — Unified `.layout.yaml` page layouts, `WorkbenchLayout`, `NavTree`, Activity Bar (`52px`), collapsible `right_panel` (`0px`), `StatusBar`, `guest_layout`, and automatic SPA layout transitions
- [RichText Editor Guide](docs/RICH_TEXT_GUIDE.md) & [AI Technical Reference](docs/RICH_TEXT_AI_REFERENCE.md) — WYSIWYG HTML editing (`UI::richText()`), SunEditor v3 lazy loading, toolbar presets, editable images, and security best practices
- [CardGrid & ItemCard Guide](docs/CARD_GRID_GUIDE.md) & [AI Technical Reference](docs/CARD_GRID_AI_REFERENCE.md) — First-class `UI::itemCard()` (standalone or grid-managed) and responsive `UI::cardGrid()`, `CardListable` contract, integrated search/sort/filters toolbar, `pages` & `load_more` pagination, and native `ComponentDiffer` diffs
- [Icons Guide](docs/ICONS_GUIDE.md) — Agnostic icon API (`HasIcon`), standard 83-SVG library (auto-published by `usim:install` / `--tag=usim-icons`), custom user icons (`public/images/icons/`), theme/container adaptation, and full icon catalog
- [Events System](docs/USIM_EVENTS_SYSTEM.md) — UI & domain event lifecycle, handlers, and diffs
- **[Live Refresh & Real-Time Guide](docs/LIVE_REFRESH_AND_REALTIME_GUIDE.md)** & **[AI Technical Reference](docs/LIVE_REFRESH_AND_REALTIME_AI_REFERENCE.md)** — 5-level screen updates (`hasDataChanged()`, `refresh:` YAML, `on_focus`, `Timer` polling, `BroadcastChannel` sibling-tab sync, and vendor-first Reverb/Echo *Signal-then-Sync*)
- **[USIM Layout Studio & In-App Design Overlay](docs/USIM_DESIGN_STUDIO_GUIDE.md)** & **[AI Technical Reference](docs/USIM_DESIGN_STUDIO_AI_REFERENCE.md)** — Local-only WYSIWYG `.layout.yaml` designer (`php artisan usim:design`, `--new`), live in-app overlay (`⚡ Design` / `Alt+Shift+D`), direct VS Code code jumps, inline `lang/` translation editing, and LIFO rollback
- **[USIM Architecture Map (`/design`)](docs/USIM_ARCHITECTURE_MAP_GUIDE.md)** & **[AI Technical Reference](docs/USIM_ARCHITECTURE_MAP_AI_REFERENCE.md)** — Interactive 2D app map (`usim-map.yaml`) with 4 perspectives (`Layered` 5-layer × Feature Swimlanes / `User Flow` / `Slice` / `Free`), orthogonal routing, transitive upstream/downstream focus, layer-skip detection, strict `Screen` scanning, 3-mode vendor visibility (`Hidden` / `Referenced` / `All`), UML folder packages, and extensible `usim:extend` scaffolding
- [Screen Testing Guide](docs/SCREEN_TESTING_GUIDE.md) — Testing screens with `ScreenTestHarness`, `uiScenario()`, and Pest
- [USIM JSON Contract](docs/usim_json_contract.md) — Protocol specification for client renderers
- [Consumer Upgrade Guide](docs/package-update-and-consumer-upgrade-guide.md) — Safe upgrade steps across package versions

## Starting the Application

The `./usim.sh` script (and its Windows equivalent `.\usim.ps1`) uses **RoadRunner** instead of Laravel's `artisan serve` command. This is necessary because `artisan serve` is single-threaded and does not properly support the framework's concurrent execution requirements.

### Usage

```bash
./usim.sh
./usim.sh --reset
```

```powershell
.\usim.ps1
.\usim.ps1 -Reset
```

Visit `http://localhost:8000` — you have a working USIM app.

> Use `--force` to overwrite existing files.

---

## Core Concepts

### Screens

A **Screen** is a PHP class that defines a full page. Each screen extends `Screen` and builds its UI inside `buildBaseUI()`:

### Screen Operational Model

In USIM, treat a Screen as a **stateful backend UI service**, not as a passive template:

- A Screen owns UI structure, interaction rules, and persisted state.
- `buildBaseUI()` defines the initial component tree.
- `getRoutePath()` derives the canonical URL from namespace/class naming.
- Event actions resolve to `on<ActionName>(array $params)` handlers on the same class.
- Request cycle is: restore state -> run handler -> compute diff -> send only delta.
- Authorization is part of the Screen contract (`authorize`, `checkAccess`).
- Menu metadata also belongs to the Screen contract (`getMenuLabel`, `getMenuIcon`, `getRoutePath`).

This model keeps backend as the source of truth and avoids business-logic duplication across client and server.

Important clarification: USIM does not register one Laravel route per Screen class. Instead, it uses a catch-all web route plus a generic `/api/ui/{screen}` loader and resolves `URL <-> Screen class` through naming convention.

```php
<?php

namespace App\UI\Screens;

use Idei\Usim\UI;
use Idei\Usim\Enums\LayoutType;
use Idei\Usim\Screen;
use Idei\Usim\Components\Container;

class HelloScreen extends Screen
{
    protected function buildBaseUI(Container $container, ...$params): void
    {
        $container
            ->layout(LayoutType::VERTICAL)
            ->padding(20);

        $container->add(
            UI::label('title')
                ->text('Welcome to the UsersManager')
                ->style('h1')
        );

        $container->add(
            UI::button('hello_btn')
                ->label('Hello USIM!')
                ->primary()
                ->action('hello_button_clicked')
        );
    }

    public function onHelloButtonClicked(array $params): void
    {
        $this->toast('Data refreshed!', 'success');
    }
}
```

After creating the file, register it:

```bash
php artisan usim:discover
```

Then visit `/hello-screen` in your browser.

### UI — The Component Factory

`UI` is a static factory that creates component builders. Every builder uses a **fluent API**:

```php
// Labels
UI::newLabel('greeting')->text('Hello World')->h2()->center()->icon('star', Align::LEFT);
UI::label('legal_copy')->html('legal.terms-snippet');

// Buttons (with semantic icon name, emoji, or icon-only auto-detection)
UI::button('save')->label('Save')->icon('save', Align::LEFT)->style('primary')->action('save_form');
UI::button('settings_btn')->icon('settings')->tooltip('Settings')->action('open_settings');
UI::button('floating_help')
    ->label('Help')
    ->style('secondary')
    ->position('BOTTOM_RIGHT')
    ->offsets(24, 24)
    ->action('open_help');

// Inputs
UI::input('email')->label('Email')->type('email')->required(true)->placeholder('you@example.com');

// Containers (layouts)
$row = UI::container('toolbar')
    ->layout(LayoutType::HORIZONTAL)
    ->gap('10px');

$row->add(UI::button('btn_a')->label('A'));
$row->add(UI::button('btn_b')->label('B'));

$container->add($row);

$tabs = UI::container('workspace_tabs')
    ->tabs([
        ['id' => 'overview', 'label' => 'Overview', 'color' => '#dbeafe', 'active_color' => '#2563eb'],
        ['id' => 'reports', 'label' => 'Reports', 'disabled' => true, 'disabled_color' => '#e2e8f0'],
        ['id' => 'settings', 'label' => 'Settings', 'closable' => true],
    ], 'overview')
    ->onTabChange('workspace_tab_changed')
    ->onTabClose('workspace_tab_closed')
    ->tabColors([
        'active_tab_color' => 'var(--ui-surface)',
        'active_tab_text_color' => 'var(--ui-text-strong)',
    ]);

$tabs->add(UI::label('overview_copy')->text('Overview content'), tab: 'overview');
$tabs->add(UI::label('reports_copy')->text('Reports content'), tab: 'Reports');

$container->add($tabs);
```

### Declarative Container Layouts (`.layout.yaml`) & Slots

Containers can separate visual geometry (CSS Grid tracks, gaps, spans, alignment, and slot ordering) into a companion `.layout.yaml` file while keeping component behavior in PHP:

```yaml
# app/UI/Screens/Demo/form-demo.layout.yaml
grid:
  cols: [1fr, 1fr]
  gap: 24
  padding: 24
  default_span: 2
  children:
    - slot: lbl_instruction
      justify: center
    - slot: input_name
    - slot: input_email
    - slot: input_message
      row: 1fr
    - slot: btn_submit
      span: 1
      justify: end
    - slot: btn_reset
      span: 1
      justify: start
    - slot: lbl_result
```

In your `Screen`, load the layout with `->layoutFile()` (or `->layout('form-demo.layout.yaml')`). Protected component properties whose names match a `slot` in `children` are automatically mounted and ordered:

```php
$wrapper = UI::container('form_wrapper')
    ->card()
    ->layoutFile('form-demo.layout.yaml');

//Explicit slot targeting when component name differs from slot name:
$this->btn_limpiar = UI::button('btn_limpiar')->label('Reset')->slot('btn_reset');
// Or when adding to the container:
$wrapper->add($this->btn_limpiar, slot: 'btn_reset');
$wrapper->addToSlot('btn_reset', $this->btn_limpiar);

// Embedding nested Screens into specific layout slots (replaces only the target slot):
$wrapper->embed(StatsScreen::class, $params, slot: 'left_panel');
$wrapper->embedToSlot('right_panel', ActivityScreen::class, $params);
```

### Event Handlers

When a button or interactive component fires an action (e.g. `->action('save_form')`), the framework calls a handler method on the same screen class. The convention is **`on` + PascalCase action name**:

| Action string | Handler method |
|---|---|
| `save_form` | `onSaveForm(SaveUserRequest $request)` or `onSaveForm(array $params)` |
| `delete_item` | `onDeleteItem(int $item_id)` |
| `select_tab` | `onSelectTab(string $tab = 'main')` |
| `navigate_home` | `onNavigateHome()` |

#### Method Signature & Parameter Hydration

Action handlers (`on*()`) and query methods (`get*()`) support automatic parameter resolution and type hydration via `MethodParameterResolver`:

1. **Typed Primitive Parameters:** Declaring typed parameters (`int $id`, `string $name`, `bool $is_active`, `float $amount`, `array $items`) automatically hydrates and coerces values from component parameters, active URL query parameters, or client storage.
   ```php
   public function onEditUser(int $user_id, string $tab = 'profile'): void
   {
       // $user_id is cast to int; $tab uses 'profile' if not provided
   }
   ```
2. **BackedEnums (PHP 8.1+):** Automatically cast using `tryFrom()`:
   ```php
   public function onChangeStatus(UserStatus $status): void
   ```
3. **Eloquent Model Binding:** Automatically resolves models by `{param}_id` or `id`:
   ```php
   public function onDeleteUser(User $user): void
   ```
4. **Form Requests (`UIRequest`):** Fully validated request classes with attribute mapping and auto-binding of component errors:
   ```php
   public function onSaveForm(SaveProfileRequest $request): void
   ```
5. **URL Query String Propagation:** Browser URL query parameters are automatically attached to `POST /api/ui-event` and `GET /api/ui-data`. Access them via:
   - `$this->query('param', $default)` or `$this->getQueryParams()` directly on the `Screen`.
   - `$request->query('param', $default)` inside `UIRequest`.
6. **Legacy & Parameterless Signatures:** Methods accepting `array $params` or `array $parameters` receive the full parameters array. Parameterless methods (`public function onRefresh(): void`) invoke cleanly without arguments.

If a required parameter is missing or has an incompatible type, the framework automatically returns an `HTTP 422 Unprocessable Content` response with structured error messages.

### State Management

Screen state is **server-side**. The framework automatically:

1. Builds the UI tree on first load
2. Stores the serialized state
3. On events, restores state → runs your handler → diffs old vs new → sends only the **delta** to the client

Properties prefixed with `store_` are persisted across requests and mirrored on the client as part of the USIM storage payload.

Persistence is now plain by default:

- `store_*` values are serialized as regular JSON values so the client can inspect and use them directly.
- Add the `_crypt` suffix only for sensitive values that must be protected before being sent to client storage.
- Browser clients persist storage in `sessionStorage` (scoped per browser tab) and send `X-UI-Client-Id` alongside `X-USIM-Storage`, guaranteeing state and authentication isolation across tabs.
- This makes client-side decisions possible for non-sensitive state such as `store_theme`, and also enables finer-grained storage synchronization because the client can apply only the changed keys instead of replacing one fully encrypted blob each time.

```php
class MyScreen extends Screen
{
    protected string $store_username = '';       // persisted in plain text
    protected int $store_page = 1;              // persisted in plain text
    protected string $store_theme = 'light';    // readable by the client
    protected string $store_token_crypt = '';   // persisted encrypted
    protected string $tempValue = '';           // NOT persisted
}
```

Use `_crypt` only when the value should not be readable from client storage.

---

## Available Components

| Factory Method | Builder Class | Description |
|---|---|---|
| `UI::newLabel()` / `UI::label()` | `NewLabel` / `Label` | Text labels, headings, pills, badges, markdown/HTML, and agnostic icons |
| `UI::button()` | `Button` | Action buttons with styles, variants, and agnostic/auto icon-only icons |
| `UI::input()` | `Input` | Text, email, password, hidden inputs |
| `UI::textarea()` | `Textarea` | Multi-line plain text input with length constraints and live character counter |
| `UI::richText()` | `RichText` | WYSIWYG HTML editor (lazy-loaded SunEditor v3) with toolbar presets, editable base64/upload images, and theme sync |
| `UI::select()` | `Select` | Dropdown selects with static or dynamic `/api/ui-data` options |
| `UI::itemList()` / `UI::list()` | `ItemList` | Vertical interactive list with single/multiple selection, live `/api/ui-data` search, and inline/delegated CRUD |
| `UI::cardGrid()` | `CardGrid` | Responsive 2D card grid managing child `ItemCard` components with `CardListable` binding, integrated search/sort/filters, `pages`/`load_more` pagination, and native `ComponentDiffer` diffs |
| `UI::itemCard()` | `ItemCard` | First-class standardized card component (standalone or inside `CardGrid`) with typed slots, theme-safe semantic styles, and overflow actions (replaces deprecated `UI::card()`) |
| `UI::checkbox()` | `Checkbox` | Checkboxes and toggles |
| `UI::form()` | `Form` | Form grouping |
| `UI::table()` | `Table` | Data tables with pagination |
| `UI::card()` *(deprecated)* | `Card` | Legacy card builder (`@deprecated` since v2.20.0; use `UI::itemCard()` or `UI::container()->card()`) |
| `UI::image()` | `Image` | Static or dynamic `/api/ui-data` images with placeholders and loading state |
| `UI::container()` | `Container` | Layout container (vertical/horizontal/grid) with `card()` / `plain()` appearance and optional server-driven tabs |
| `UI::menuDropdown()` | `MenuDropdown` | Navigation dropdown menus |
| `UI::uploader()` | `Uploader` | File upload with preview and crop |
| `UI::calendar()` | `Calendar` | Calendar/date picker |
| `UI::carousel()` | `Carousel` | Media carousel for image/audio/video with manual/auto modes |
| `UI::split()` | `Split` | Resizable/collapsible split panel layout |
| `UI::timer()` | `Timer` | Autonomous timer for polling, delays, and scheduled events |

Builders share a fluent API across `UIComponent` and `Container` with common methods like:

```php
->visible(bool $visible)
->width(string $width)
->padding(mixed $padding)
->margin(mixed $margin)
// ... and many more styling options
```

---

## Screens in Depth

### Creating a Screen

1. Create a class in `app/UI/Screens/` (or a subdirectory):

```php
// app/UI/Screens/Products/List.php
namespace App\UI\Screens\Products;

use Idei\Usim\Screen;
use Idei\Usim\Components\Container;
use Idei\Usim\UI;

class List extends Screen
{
    protected function buildBaseUI(Container $container, ...$params): void
    {
        $container->add(
            UI::label('title')->text('Products')->style('h1')
        );

        // Add your table, filters, etc.
    }
}
```

2. Run discovery:

```bash
php artisan usim:discover
```

3. Visit `/products/list` — the URL is automatically derived from the namespace path.

### Screen Discovery

USIM uses Symfony Finder to scan the configured screens directory and generates a manifest cache:

```bash
php artisan usim:discover
# Output: Found 12 screens. USIM manifest generated successfully!
```

The manifest maps URL slugs to screen classes using a CRC32-based offset system for deterministic component IDs.

### Authorization

Override `authorize()` to control access:

```php
// Public screen (default)
public static function authorize(): bool
{
    return true;
}

// Authenticated users only
public static function authorize(): bool
{
    return self::requireAuth();
}

// Guests only (e.g. login screen)
public static function authorize(): bool
{
    return !self::requireAuth();
}

// Role-based
public static function authorize(): bool
{
    return self::requireRole('admin');
}

// Permission-based
public static function authorize(): bool
{
    return self::requirePermission('manage-users');
}
```

When authorization fails, the framework automatically redirects to login (for guests) or shows a 403 (for insufficient permissions).

### Menu Integration

Screens integrate with the navigation menu via static methods:

```php
public static function getMenuLabel(): string
{
    return 'My Screen';
}

public static function getMenuIcon(): ?string
{
    return '📊';
}
```

Then in your Menu screen, use `$menu->screen(MyScreen::class)` for automatic linking with permission checks:

```php
$menu->screen(UsersManager::class);                          // auto label + icon
$menu->screen(Products\List::class, 'All Products', '📦'); // custom label + icon
```

### Lifecycle Hooks

| Method | When |
|---|---|
| `buildBaseUI($container)` | Called on first load to build the initial UI tree |
| `postLoadUI()` | Called after state is restored — update components with live data |
| `onResetScreen()` | Called when `?reset=true` is passed in the URL |

```php
protected function postLoadUI(): void
{
    // Update components with current data after state restoration
    $user = Auth::user();
    $this->input_name->value($user->name);
    $this->input_email->value($user->email);
}
```

> **Strongly-Typed Parameter Injection**: Lifecycle methods support direct dependency injection and automatic type-hydration. You can declare strongly-typed signatures such as `buildBaseUI(Container $container, Post $post, int $tab = 1)` and `postLoadUI(Post $post)`. Models are automatically resolved from in-memory navigation parameters, URL query strings (`?post=1` or `?post_id=1`), or database lookups.
>
> **Navigation Model Normalization**: When calling `$this->navigate(EditPost::class, ['post' => $post])`, USIM normalizes Eloquent models (`$model->getKey()`) and `BackedEnum` cases into browser query strings (`/edit_post?post=123`) while passing rich model instances directly into `buildBaseUI()` and `postLoadUI()`.

> Component auto-injection: If you declare a typed property with the same name as a component ID, USIM automatically injects the builder instance. For example, `protected Input $input_name;` will be populated with the input created as `UI::input('input_name')`.
>
> **Internal Lifecycle Architecture**: Screen rendering, layout wrapping, snapshot caching, state synchronization, and action/query dispatching are coordinated by `Idei\Usim\Support\ScreenLifecycleOrchestrator` (`ScreenLifecycleOrchestratorInterface`) through cohesive phase collaborators in `Idei\Usim\Support\Lifecycle\` (`LayoutRenderCoordinator`, `EmbeddedScreenMounter`, `ScreenSnapshotManager`, `ComponentTreeStateSynchronizer`, `ScreenHandlerDispatcher`, and `ComponentServiceBindingResolver`). See [`docs/USIM_EVENTS_SYSTEM.md`](docs/USIM_EVENTS_SYSTEM.md#33-arquitectura-interna-del-orquestador-de-ciclo-de-vida-supportlifecycle) for the full phase diagram and responsibility breakdown.

---

## Event System

### Handling Button Actions

```php
// In buildBaseUI:
$container->add(
    UI::button('btn_save')
        ->label('Save')
        ->action('save_item')    // → calls onSaveItem()
);

// Handler:
public function onSaveItem(array $params): void
{
    $name = $params['input_name'] ?? '';
    $email = $params['input_email'] ?? '';

    // Save to database...

    $this->toast('Item saved!', 'success');
}
```

### Cross-Service Events

Emit events that ALL active screen services receive using `UsimEvent`:

```php
use Idei\Usim\Events\UsimEvent;

// Emit from anywhere:
event(new UsimEvent('user_logged_in', ['user' => $user]));
```

Any screen with a matching handler will react:

```php
// In Menu screen or any other screen:
public function onUserLoggedIn(array $params): void
{
    $user = $params['user'];
    $this->updateMenuForUser($user);
}
```

---

## Built-in UI Helpers

Available inside any `Screen` handler:

```php
// Show a toast notification
$this->toast('Operation successful', 'success');  // types: success, error, info, warning

// Navigate to another URL
$this->redirect('/products');
$this->redirect();           // reload current screen

// Close the currently open modal
$this->closeModal();

// Update modal fields
$this->updateModal([
    'field_name' => ['error' => 'This field is required']
]);

// Show an error page
$this->abort(404, 'Not found');

// Switch theme on the client
$this->changeTheme('dark');

// Switch language on the client and set application locale
$this->changeLanguage('es');
```

> **Locale-Aware Lazy Snapshot Invalidation**: USIM stamps each cached screen snapshot on the server with the locale in which it was built (`_locale`, internal metadata never sent to the client). When the active locale changes (via `$this->changeLanguage()` + `store_lang` / `PrepareUIContext`), cached UI trees rebuild lazily in the new locale on the next render **without wiping `state_*` variables or active modals**, and without requiring `?reset=true` or `UsimEvent('reset_screen')`.

Labels can now render raw HTML or an existing Blade view:

```php
UI::label('welcome_copy')
    ->html('usim::emails.verify-email-code', ['code' => '482910', 'expiresMinutes' => 10, 'appName' => config('app.name')]);
```

Most components also support anchor-based positioning helpers for floating or pinned UI:

```php
UI::container('floating_panel')
    ->position('TOP_RIGHT')
    ->positionMode('fixed')
    ->offsets(16, 16);
```

---

## Database Translations

USIM now supports package-level database translations with key-based identifiers and language fallback.

Published migration stubs create these tables:

- `usim_languages`
- `usim_text_keys`
- `usim_text_values`

The `TranslationService` manages CRUD for languages, keys, and values (including optional media fields).

Global utility helper:

```php
t('app.welcome', ['name' => 'Emilio']);
```

Resolution order:

1. current locale in DB
2. fallback locale in DB (`en` by default)
3. key literal

Translation values support placeholders (`:name`, `:count`, etc.) and optional media metadata (`media_url`, `media_meta`).

Auto-key behavior for human-readable text (`t('Some text')`):

- key length limit is configurable via `usim.i18n.auto_key_max_length` (env: `USIM_I18N_AUTO_KEY_MAX_LENGTH`, default `20`)
- when truncation is needed, USIM tries to continue to the next separator so the current word is not cut mid-word
- escaped and real line breaks are normalized before key generation and fallback text storage

I18n suggestion logging:

- when a key is auto-generated from human-readable text, USIM emits an i18n warning suggesting to replace the literal text with the generated key
- log context includes generated key, source text, group, file, line, and best-effort character position
- configure channel with `usim.i18n.log_channel` (env: `USIM_I18N_LOG_CHANNEL`, default `i18n`)
- enable/disable with `usim.i18n.log_autokey_suggestions` (env: `USIM_I18N_LOG_AUTOKEY_SUGGESTIONS`, default `true`)

Recommended key naming for package and scaffolded code:

- `usim.component.*` for reusable package component defaults.
- `usim.dialog.*` and `usim.time_unit.*` for framework-level dialog and timer labels.
- `usim.common.*` for shared scaffold labels/placeholders.
- `usim.auth.*`, `usim.admin.*`, `usim.menu.*` for generated screen/component UI text.
- `usim.service.*` for scaffolded service response and validation messages.

When adding or changing scaffold text, prefer `t('...')` with one of the namespaces above and include the key in `UsimTranslationSeeder`.

---

## Modals & Dialogs

### Quick Confirmation Dialogs

Use `ConfirmDialog` for standard dialogs:

```php
use Idei\Usim\Modals\ConfirmDialog;
use Idei\Usim\Enums\DialogType;

public function onDeleteItem(array $params): void
{
    ConfirmDialog::open(
        caller: $this,
        type: DialogType::CONFIRM,
        title: 'Delete Item',
        message: 'Are you sure you want to delete this item?',
        confirmAction: 'confirm_delete',
        cancelAction: 'cancel_delete',
    );
}

public function onConfirmDelete(array $params): void
{
    // Perform the delete...
    $this->closeModal();
    $this->toast('Item deleted', 'success');
}
```

Dialog types: `INFO`, `CONFIRM`, `WARNING`, `ERROR`, `SUCCESS`, `CHOICE`, `TIMEOUT`.

### Custom Modals

Build custom modal content using any component and set `->parent('modal')`:

```php
$modal = UI::container('my_modal')
    ->parent('modal')
    ->padding('20px');

$modal->add(UI::input('field_a')->label('Name'));
$modal->add(
    UI::button('btn_submit')
        ->label('Submit')
        ->action('submit_modal')
);
```

---

## Data Tables

For paginated server-side data tables, extend `AbstractTableModel`:

```php
use Idei\Usim\DataTable\AbstractTableModel;

class ProductsTable extends AbstractTableModel
{
    public function getColumns(): array
    {
        return [
            ['name' => 'id', 'type' => 'int'],
            ['name' => 'name', 'type' => 'string'],
            ['name' => 'price', 'type' => 'float'],
        ];
    }

    public function getFormattedPageData(int $currentPage, int $perPage): array
    {
        return Product::paginate($perPage, ['*'], 'page', $currentPage)
            ->items();
    }
}
```

Then use it in your screen:

```php
$table = UI::table('products_table');
$dataModel = new ProductsTable($table);
// configure columns, pagination, etc.
$container->add($table);
```

---

## Interactive Lists (`ItemList`)

Use `UI::itemList()` (or alias `UI::list()`) for vertical item lists that support `SelectionMode` (`NONE`, `SINGLE`, `MULTIPLE`), live search via `GET /api/ui-data`, and inline or modal CRUD operations:

```php
use Idei\Usim\UI;

$list = UI::itemList('invited_users')
    ->label('Invite Users')
    ->multipleSelect()
    ->keepSelectedVisible(true)
    ->selectedFirst(true) // Optional: live-sort selected items to the top
    ->searchable(true, 'Search by name or email...')
    ->minSearchChars(0)
    ->debounce(250)
    ->action('getUsers', ['limit' => 25]) // Calls Screen::getUsers(string $search = '', int $limit = 25) via GET /api/ui-data
    ->crud(creatable: true, editable: true, deletable: true)
    ->onSelect('select_user')
    ->onCreate('create_user')
    ->onUpdate('update_user')
    ->onDelete('delete_user')
    ->onBulkDelete('bulk_delete_users');

$container->add($list);
```

Selected IDs are automatically synchronized into hidden inputs (`invited_users[]` in multiple mode or `invited_users` in single mode) so any form submission button collects them without extra wiring, and items selected in previous searches remain pinned and visible across subsequent queries. Enabling `->selectedFirst(true)` (`selected_first: true` in `.layout.yaml`) keeps selected rows at the top in real time while preserving relative order inside the selected and unselected groups. In `SelectionMode::SINGLE`, rows toggle selection cleanly by clicking the row directly (highlighted with accent border and tint, without radio circles), while `SelectionMode::MULTIPLE` renders checkboxes and an optional "Select All" control. By default (`scrollbar: 'auto'`), the list scrollbar fades in smoothly only while hovering the list body.

You can also bind an `ItemList` directly to a capability-based service implementing one or more contracts under `Idei\Usim\Contracts\ItemList` (`Listable`, `Creatable`, `Updatable`, `Deletable`, `BulkDeletable`) via `->service(...)` or `service:` in `.layout.yaml`, automatically inferring CRUD flags and routing `GET /api/ui-data` and `POST /api/ui-event` actions without writing pass-through methods on the `Screen`:

```php
$list = UI::itemList('movies_list')
    ->service(\App\Services\Movie\SessionMovieCatalogService::class)
    ->searchable(true)
    ->multipleSelect()
    ->onServiceMutated('catalog_mutated');
```

See [ITEM_LIST_SERVICE_WIRING.md](docs/ITEM_LIST_SERVICE_WIRING.md) for the full contracts reference and partial override hooks (such as `ConfirmDialog` deletion confirmation).

---

## Responsive Card Grids (`CardGrid`) & `ItemCard`

Use `UI::itemCard()` for standardized standalone cards (replacing deprecated `UI::card()`) and `UI::cardGrid()` for responsive 2D catalogs backed by a `CardListable` (or adapted `Listable`) service. `CardGrid` manages real child `ItemCard` components with deterministic IDs over `POST /api/ui-event`, so USIM's native `ComponentDiffer` emits minimal `ADD`/`UPDATE`/`DELETE` diffs automatically:

```php
$grid = UI::cardGrid('movies_grid')
    ->title('Featured Catalog')
    ->service(\App\Services\Movie\MovieCardGridService::class)
    ->searchable(true, 'Search by title, director, or tag...')
    ->sortOptions(['rating' => 'IMDb Rating', 'year' => 'Year', 'title' => 'Title'])
    ->defaultSort('rating', 'desc')
    ->addSelectFilter('genre', 'Genre', ['sci-fi' => 'Sci-Fi', 'drama' => 'Drama'])
    ->addToggleFilter('featured', 'Featured only')
    ->paginationMode('pages') // or 'load_more'
    ->perPage(12)
    ->onCardClick('view_movie');

// In an event handler, mutate the mounted child ItemCard directly:
// ComponentDiffer automatically emits ONLY the changed keys for that single ItemCard.
$this->movies_grid->card($movieId)
    ?->badge('★ Favorite', Style::WARNING)
    ->footerText('In your list');
```

See [CARD_GRID_GUIDE.md](docs/CARD_GRID_GUIDE.md) and [CARD_GRID_AI_REFERENCE.md](docs/CARD_GRID_AI_REFERENCE.md) for the full guide and JSON protocol.

---

## File Uploads

Use the `Uploader` for file uploads with temporary storage, preview, and image cropping:

```php
use Idei\Usim\Enums\AspectRatio;

$uploader = UI::uploader('avatar')
    ->label('Profile Photo')
    ->allowedTypes(['image/*'])
    ->maxFiles(1)
    ->maxSize(2)       // MB
    ->aspect(AspectRatio::_1_1)    // crop ratio
    ->size(1);         // display size

$container->add($uploader);
```

In your event handler, confirm the upload to move it from temporary to permanent storage:

```php
public function onSaveProfile(array $params): void
{
    if ($filename = $this->uploader_avatar->confirm($params, 'images', $oldFilename)) {
        $user->avatar = $filename;
        $user->save();
    }
}
```

> Temporary uploads are automatically cleaned up hourly via a scheduled job.

---

## Image placeholders

An `Image` without a `src` receives a generated placeholder by default. The default
generator creates an SVG locally using the component caption and configured colors.
Its dimensions use pixel-sized `width`/`height` when provided, or the configured
placeholder dimensions; `AspectRatio` fills in a missing dimension:

```php
use Idei\Usim\Enums\AspectRatio;
use Idei\Usim\ValueObjects\Size;

$image = UI::image('post_image')
    ->width(Size::px(640))
    ->placeholderAspect(AspectRatio::_16_9)
    ->placeholderId($post->id)
    ->placeholderColors('#e2e8f0', '#475569')
    ->caption($post->title);
```

For images saved by USIM's upload flow, `storage()` resolves a relative filename
with `UploadService::fileUrl()`. Absolute URLs and root-relative paths remain
unchanged:

```php
$image = UI::image("post_img_{$post->id}")
    ->src($post->image ?? '')
    ->storage('uploads/images')
    ->placeholderAspect(AspectRatio::_16_9)
    ->placeholderId($post->id);
```

`placeholderId()` provides a stable identity for seeded image services. To use
Picsum, set `USIM_IMAGE_PLACEHOLDER_GENERATOR` to
`Idei\Usim\Services\ImagePlaceholders\PicsumImagePlaceholderGenerator`; the URL
uses the configured seed prefix and the same identity to return a stable image.
To integrate another image API (including one requiring an API key), implement
`ImagePlaceholderGeneratorInterface` and configure its fully-qualified class in
`USIM_IMAGE_PLACEHOLDER_GENERATOR`, or bind that interface in the application.

The available `.env` settings are `USIM_IMAGE_PLACEHOLDER_ENABLED`,
`USIM_IMAGE_PLACEHOLDER_WIDTH`, `USIM_IMAGE_PLACEHOLDER_HEIGHT`,
`USIM_IMAGE_PLACEHOLDER_BACKGROUND`, `USIM_IMAGE_PLACEHOLDER_TEXT_COLOR`, and
`USIM_IMAGE_PLACEHOLDER_SEED_PREFIX`. An explicit `src` always takes precedence;
an action-based image shows its placeholder while the request is in progress.
`fallback()` remains the separate behavior for a source that fails to load.

---

## Authentication & Built-in Admin Suite

Both the **Authentication Suite** and the **Master-Detail Admin Suite** are served **Vendor-First (Zero-Copy)** natively from `vendor/idei/usim` (`php artisan usim:install` no longer clones Auth screens, services, requests, or lang files into `app/`). Customize any Auth or vendor screen on demand via `php artisan usim:extend auth[:<screen>]` / `php artisan usim:extend screen:<RelativePath> [--with-service]` or by clicking **`✨ Extend in App`** in Layout Studio / Architecture Map:

| Screen | Origin | Path | Description |
|---|---|---|---|
| `Login` | `Idei\Usim\Screens\Auth\Login` | `/auth/login` | Declarative email-or-username/password login with `UIRequest` & Sanctum tokens |
| `Register` | `Idei\Usim\Screens\Auth\Register` | `/auth/register` | Declarative registration with typed `RegisterRequest`, inline OTP email & username verification, optional minimized avatar (`Uploader` Confirm/Cancel), and invitation code support |
| `ForgotPassword` | `Idei\Usim\Screens\Auth\ForgotPassword` | `/auth/forgot-password` | Declarative password reset link request (`ForgotPasswordRequest`) |
| `ResetPassword` | `Idei\Usim\Screens\Auth\ResetPassword` | `/auth/reset-password` | Declarative password reset form (`ResetPasswordRequest` / `ResetPasswordData`) |
| `Profile` | `Idei\Usim\Screens\Auth\Profile` | `/auth/profile` | Declarative profile (`UpdateProfileRequest` / `UpdateProfileData`) with minimized avatar uploader and modal `ChangeEmailDialog` / `ChangePasswordDialog` |
| `LegalTerms` | `Idei\Usim\Screens\Auth\LegalTerms` | `/auth/legal-terms` | Terms and conditions modal screen |
| `UsersManager` | `Idei\Usim\Screens\Admin\UsersManager` | `/admin/users-manager` | Master-Detail user administration, invitation code onboarding, and real-time topic sync (`admin.users`) |
| `DevicesManager` | `Idei\Usim\Screens\Admin\DevicesManager` | `/admin/devices-manager` | Master-Detail hardware device & PIN pairing administration |
| `RolesManager` | `Idei\Usim\Screens\Admin\RolesManager` | `/admin/roles-manager` | Master-Detail roles & permissions administration |
| `UnitsManager` | `Idei\Usim\Screens\Admin\UnitsManager` | `/admin/units-manager` | Master-Detail organizational units hierarchy |
| `LanguagesManager` | `Idei\Usim\Screens\Admin\LanguagesManager` | `/admin/languages-manager` | Master-Detail active & fallback languages |
| `TranslateManager` | `Idei\Usim\Screens\Admin\TranslateManager` | `/admin/translate-manager` | Translation key/value editor with review tracking |

Supporting architecture:

- **`InteractsWithUsim` trait (`Idei\Usim\Models\Concerns\InteractsWithUsim`)** — Attached surgically to `App\Models\User` when `repositories.users === 'eloquent'`; automatically merges `profile_image`, `terms_accepted_at`, and `email_verified_at` into `$fillable` and `$casts` via `initializeInteractsWithUsim()` and provides `usimUnits()`, `globalRoles()`, `HasRoles`, `HasApiTokens`, and vendor-first password reset notifications without cloning methods into `app/`.
- **Inline Event-Driven OTP Verification & User Invitations (`v4.0.0+`)** — Any `Input` with `type: email` and `verify: true` (`->verify(true)`) handles OTP requests, cooldowns, and confirmation natively over `/api/ui-event` via `HandlesEmailVerification` and `EmailVerificationCodeServiceInterface`, while `Button::requiresVerification(true)` gates submission. Admins onboard users via single-use invitation codes (`UserInvitationServiceInterface` + ORM-agnostic `UserInvitationRepositoryInterface`). All email templates (`usim::emails.*`) are served vendor-first with zero-copy app override support.
- **`UsimDevice` (`Idei\Usim\Models\UsimDevice`) & POPO Actors (`UsimUserActor`, `UsimDeviceActor`)** — Built-in Eloquent and non-Eloquent actors out of the box.
- **Driver-Aware Package Migrations** — Loaded directly from `vendor/idei/usim/database/migrations/` only for domains using the `'eloquent'` driver (publishable optionally via `--tag=usim-migrations`).
- **Override by Convention (`ScreenRootRegistry`)** — Creating a screen in `app/UI/Screens/Admin/<ScreenName>.php` and running `php artisan usim:discover` automatically overrides the built-in package screen.

### Default Users (via `.env`)

After install, configure your `.env`:

```env
ADMIN_FIRST_NAME=Admin
ADMIN_LAST_NAME=User
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=your-secure-password

USER_FIRST_NAME=Regular
USER_LAST_NAME=User
USER_EMAIL=user@example.com
USER_PASSWORD=your-secure-password
```

The installer now provisions the default access data during `php artisan usim:install`; no separate package seeder is required.

---

## Testing Screens

This package ships a self-contained testing guide under `docs/`:

- `docs/SCREEN_TESTING_GUIDE.md` — Human-oriented guide with patterns, helpers, and examples.
- `docs/tests_prompt.md` — Copy/paste prompt template to ask any agent/chat to generate new screen tests.

Recommended workflow:

1. Read the guide to follow the project conventions (`uiScenario`, component-level assertions, response contracts).
2. Use `docs/tests_prompt.md` as a base when delegating test generation to an AI agent.
3. Validate locally with `php artisan test` (or file-level execution first).

Core approach used across this project:

```php
$ui = uiScenario($this, SomeScreen::class, ['reset' => true]);

$ui->component('btn_submit')->expect('action')->toBe('submit_form');

$response = $ui->click('btn_submit', ['field' => 'value']);
$response->assertOk();
expect($response->json('toast.type'))->toBe('success');

$ui->assertNoIssues();
```

---

## Core Contracts & Mockable Architecture

USIM is decoupled from the host application using **Dependency Inversion (DIP)**. The core package never depends on host models like `App\Models\User` or concrete database libraries directly. Instead, it relies on strict interfaces in `Idei\Usim\Contracts`:

| Interface | Namespace | Purpose |
|---|---|---|
| `AuthorizableActorInterface` | `Idei\Usim\Contracts` | Entities that can be checked for permissions (`getAuthIdentifier()`) |
| `UsimUserInterface` | `Idei\Usim\Contracts` | User profile representation (`getEmail()`, `getName()`) |
| `PairableActorInterface` | `Idei\Usim\Contracts` | Kiosk and physical device actor abstraction (`isPaired()`, `getPairingIdentifier()`) |
| `ScreenAuthorizerInterface` | `Idei\Usim\Contracts` | Evaluates permissions/roles for screens without tight coupling to Spatie or DB |
| `UnitsServiceInterface` | `Idei\Usim\Contracts` | Contract for organizational units synchronization |
| `UnitContextResolverInterface` | `Idei\Usim\Contracts` | Resolves active operational unit (`UsimUnit\|UnitRecord\|null`) |
| `UnitSyncResult` | `Idei\Usim\Contracts` | Readonly, strongly-typed result DTO for unit synchronizations |
| `LanguageRepositoryInterface` | `Idei\Usim\Contracts\Repositories` | Persistence port for active/fallback languages (`eloquent`, `file`, `memory`, or custom) |
| `TranslationRepositoryInterface` | `Idei\Usim\Contracts\Repositories` | Persistence port for translation keys & localized values (`eloquent`, `file`, `memory`, or custom) |
| `UnitRepositoryInterface` | `Idei\Usim\Contracts\Repositories` | Persistence port for organizational units hierarchy (`eloquent`, `file`, `memory`, or custom) |
| `PermissionRepositoryInterface` | `Idei\Usim\Contracts\Repositories` | Persistence port for guard-scoped permissions (`eloquent`, `file`, `memory`, or custom) |
| `RoleRepositoryInterface` | `Idei\Usim\Contracts\Repositories` | Persistence port for roles, priority, `home_screen`, and permissions (`eloquent`, `file`, `memory`, or custom) |
| `UserRepositoryInterface` | `Idei\Usim\Contracts\Repositories` | Persistence port for users, unit roles, lobby state, and extensible `$attributes` |
| `DeviceRepositoryInterface` | `Idei\Usim\Contracts\Repositories` | Persistence port for hardware devices, unit scopes, roles, and PIN/token pairing |

### In-Memory Testing with Mocks

Because screens authorize via `ScreenAuthorizerInterface`, you can test authorization in unit tests without database migrations, seeds, or Spatie permissions:

```php
use App\Models\User;
use Idei\Usim\Contracts\ScreenAuthorizerInterface;
use Idei\Usim\Screens\Admin\UsersManager;
use Mockery;

it('authorizes admin via mock authorizer', function () {
    $user = new User(['name' => 'Admin', 'email' => 'admin@example.com']);

    $authorizer = Mockery::mock(ScreenAuthorizerInterface::class);
    $authorizer->shouldReceive('can')->with(Mockery::any(), 'admin.users_manager.edit_user', 'main')->once()->andReturn(true);
    app()->instance(ScreenAuthorizerInterface::class, $authorizer);

    $this->actingAs($user);
    $screen = app(UsersManager::class);
    expect($screen->userCan('edit_user', 'main'))->toBeTrue();
});
```

---

## Configuration

Publish the config file (done automatically by `usim:install`):

```bash
php artisan vendor:publish --tag=usim-config
```

This creates `config/usim.php`:

```php
return [
    'front_store_key'           => env('FRONT_STORE_KEY', 'my-app'),
    'screens_namespace' => 'App\\UI\\Screens',
    'screens_path'      => app_path('UI/Screens'),
    'api_url'           => env('API_BASE_URL', env('APP_URL')),
    'upload_disk'       => env('UPLOAD_DISK', 'local'),
    'users'             => [
        'roles' => [
            // admin/user role metadata + seed_user defaults
        ],
    ],
    'i18n'              => [
        'default_locale'  => env('USIM_DEFAULT_LOCALE', env('APP_LOCALE', 'en')),
        'fallback_locale' => env('USIM_FALLBACK_LOCALE', 'en'),
    ],
    'icons'             => [
        'paths'   => [
            'images/icons',           // App overrides & custom SVG/PNG icons
            'vendor/idei/usim/icons', // Standard library published via --tag=usim-icons
        ],
        'aliases' => [],
    ],
];
```

| Key | Description | Default |
|---|---|---|
| `front_store_key` | Unique application identifier used to scope persisted UI storage keys | `my-app` (override via `FRONT_STORE_KEY`) |
| `default_layout` | Default `AbstractLayout` class wrapping `'default'` screens | `App\UI\Layouts\WorkbenchLayout` |
| `guest_layout` | Optional `AbstractLayout` used for unauthenticated users on `'default'` screens (`null` falls back to `default_layout`) | `App\UI\Layouts\MainLayout` |
| `default_menu_screen` | Default Screen mounted into `top_menu` / `menu` slot (`MainLayout`) | `App\UI\Screens\Menu` |
| `default_sidebar_menu_screen` | Default Screen mounted into `sidebar` slot (`WorkbenchLayout`) | `App\UI\Screens\SidebarMenu` |
| `default_status_bar_screen` | Default Screen mounted into `status_bar` slot (`WorkbenchLayout`) | `App\UI\Screens\StatusBar` |
| `reset_button` | Controls the shell Reset (`R`) button in `StatusBar` and guest top-bar `Menu` via `enabled` (bool) and `environments` (list of `APP_ENV` values) | `['enabled' => true, 'environments' => ['local', 'development', 'staging', 'testing']]` (override via `USIM_RESET_BUTTON_ENABLED` / `USIM_RESET_BUTTON_ENVIRONMENTS`) |
| `screens_namespace` | PSR-4 namespace where screens live | `App\UI\Screens` |
| `screens_path` | Filesystem path to scan for screens | `app/UI/Screens` |
| `api_url` | Base URL for internal HTTP calls | `APP_URL` |
| `upload_disk` | Laravel filesystem disk for uploaded files | `local` (override via `UPLOAD_DISK`) |
| `users.roles` | Role metadata and default seeded users | `admin` / `user` roles scaffold |
| `i18n.default_locale` | Preferred locale for DB translation lookup | `APP_LOCALE` or `en` |
| `i18n.fallback_locale` | Fallback locale for DB translations | `en` |
| `icons.paths` | Public directories scanned in priority order for named SVG/PNG icons (`UsimIconRegistry`) | `['images/icons', 'vendor/idei/usim/icons']` |
| `icons.aliases` | Explicit semantic name-to-URL icon overrides | `[]` |
---

## Headless Mode

USIM can run in **headless mode**, serving API endpoints only without requiring a web renderer.

### Configuration

Set the environment variable:

```bash
USIM_HEADLESS_MODE=true
```

### Behavior

- When `USIM_HEADLESS_MODE=true`: Requests to the web catch-all route return `406 Not Acceptable` with JSON error
- All clients must consume `/api/ui/{screen}` and `/api/ui-event` endpoints directly
- API endpoints function identically in both modes
- Ideal for backend-driven applications, AI agents, mobile apps, or multi-client architectures

### Example (Node.js/JavaScript Client)

```javascript
// Load a screen
const screenResponse = await fetch('/api/ui/login');
const screen = await screenResponse.json();

console.log(screen);
// {
//   "10": { "type": "container", "parent": "root", ... },
//   "11": { "type": "input", "parent": 10, ... },
//   "agent_context": {
//     "purpose": "User login with email/password",
//     "inputs": ["email", "password"],
//     "outputs": ["redirect", "toast", "abort"]
//   }
// }

// Extract agent context (if present)
if (screen.agent_context) {
    console.log('Screen purpose:', screen.agent_context.purpose);
}
```

### Example (PHP Client)

```php
// Use Laravel HTTP client or GuzzleHttp to consume API directly
$response = Http::get(config('usim.api_url') . '/api/ui/admin/dashboard');
$screen = $response->json();

if (isset($screen['agent_context'])) {
    // Agent access to metadata
    $context = $screen['agent_context'];
}
```

---

---

## API Endpoints

USIM registers these routes automatically:

| Method | URI | Description |
|---|---|---|
| `GET` | `/api/ui/{screen}` | Load a screen (returns JSON UI tree) |
| `POST` | `/api/ui-event` | Handle an event (returns JSON diff) |
| `POST` | `/api/upload/temporary` | Upload a file to temporary storage |
| `DELETE` | `/api/upload/temporary/{id}` | Remove a temporary upload |
| `GET` | `/files/{path}` | Serve uploaded files |
| `GET\|POST` | `/broadcasting/auth` | Authenticate private USIM topic channels (registered vendor-first by `UsimServiceProvider`) |

The client-side JavaScript (`ui-renderer.js`) handles these calls automatically.

---

## Artisan Commands

| Command | Description |
|---|---|
| `php artisan usim:discover` | Scan app & package screen roots (`ScreenRootRegistry`) and generate manifest cache |
| `php artisan usim:sync [target]` | Synchronize roles, permissions, units, users, devices, and languages through active repository drivers |
| `php artisan usim:install` | Install USIM cleanly (config, assets, 83 SVG icons, `InteractsWithUsim` on `User`, active package migrations, entry screens, seed & discover) |
| `php artisan usim:install --force` | Overwrite existing files (including refreshing standard SVG icons without touching `public/images/icons/`) |
| `php artisan usim:install --skip-icons` | Run installation without publishing standard SVG icons |
| `php artisan usim:screen [Name]` | Scaffold a layout-driven Screen by default with sibling `.layout.yaml` and explicit `$layout` (supports `--layout=default\|workbench\|main\|none\|<FQCN>`, `--slots=...`, `--type=basic\|workspace\|modal\|kiosk`, `--visibility=public\|authenticated\|guest`, `--refresh`, `--poll=<sec>`, `--on-focus`, `--topics=...`, `--imperative`, `--request`, `--i18n`, `--test`, `--package-stubs`, `--discover`, `--undo`, `--dry-run`, `--show-command`, `--interactive`, `--help`) |
| `php artisan usim:dto [Name]` | Scaffold an immutable USIM `readonly` DTO in `config('usim.dtos_path')` (`app/DTOs`) with automatic `DTO` suffix enforcement (`--model=<Model>`, `--fields=...`, `--except=...`, or all-types showcase when omitted) |
| `php artisan usim:enum <Name>` | Scaffold a selection-ready PHP `BackedEnum` (`label(): string` + `static options(): array`) in `config('usim.enums_path')` (`app/Enums`) with `--type=string\|int`, `--cases="CASE=val:Label,..."`, `--package-stubs`, `--force` |
| `php artisan usim:crud [Name]` | Scaffold a capability-driven Master-Detail Screen from an Eloquent Model (`--model=<Model>` + optional `--fields`/`--except`), a DTO-based Service (`--service=...`), or a mock stack (`--with-stack=json\|session\|memory --fields=...`) using extensible `CrudWidgetRegistry` (supports `--list=panel\|grid\|table`, `--list-fields`, `--poll=<sec>`, `--topics=...`, `--no-refresh-button`, `--undo`, `--dry-run`, `--show-command`, `--interactive`, `--help`) |
| `php artisan usim:request <Name>` | Scaffold a matching `UIRequest` (supports `--i18n`, `--force`) |
| `php artisan vendor:publish --tag=usim-screen-stubs` | Publish customizable declarative Screen stubs (`screen.php.stub`, `screen.layout.yaml.stub`, `test.pest.php.stub`) to `stubs/usim/screen/` (file-by-file fallback) |
| `php artisan vendor:publish --tag=usim-crud-stubs` | Publish customizable Master-Detail CRUD stubs to `stubs/usim/crud/` (file-by-file fallback) |
| `php artisan vendor:publish --tag=usim-stubs` | Publish all scaffolding stubs (`screen`, `request`, `crud`) to `stubs/usim/` |
| `php artisan vendor:publish --tag=usim-icons` | *(Optional/standalone)* Publish or refresh the standard 83-SVG icon library to `public/vendor/idei/usim/icons/` (run automatically by `usim:install`) |
| `php artisan vendor:publish --tag=usim-docs` | Publish package documentation into `docs/usim/` |
| `php artisan vendor:publish --tag=usim-assets --force` | Publish updated frontend JS/CSS assets to `public/vendor/idei/usim/` |
| `php artisan vendor:publish --tag=usim-migrations` | *(Optional)* Publish USIM modular SQL migrations to `database/migrations/usim/` for custom schema inspection |

### Scaffolding Declarative Workbench & Master-Detail CRUD Screens

```bash
# Declarative Screen framed by WorkbenchLayout with sibling .layout.yaml, slots, live refresh, i18n: auto, and Pest test
php artisan usim:screen Orders/OrderExplorer \
  --layout=workbench \
  --slots=top_bar,left_panel,right_panel,status_bar \
  --visibility=authenticated \
  --on-focus --topics=crud.order \
  --i18n --test --discover

# Kiosk or polling screen (kiosk defaults to 15s polling; --poll sets seconds -> ms in .layout.yaml)
php artisan usim:screen Sales/LiveBoard --poll=10 --i18n
php artisan usim:screen Displays/LobbyKiosk --type=kiosk

# Standalone immutable DTO (omitting --fields generates an all-types showcase DTO)
php artisan usim:dto Billing/Invoice
php artisan usim:dto Catalog/Product \
  --fields="image:image,sku:string,name:string,price:float,active:bool,categoryId:one(Catalog/CategoryService),tagIds:many(Catalog/TagService)"

# Selection-ready BackedEnum with label() and static options() for Select & CRUD enum(...) fields
php artisan usim:enum Editorial/ArticleStatus \
  --type=string \
  --cases="DRAFT=draft:Borrador,REVIEW=review:En revisión,PUBLISHED=published:Publicado,ARCHIVED=archived:Archivado"

# Full Clean-Architecture CRUD stack directly from an existing Eloquent Model (with optional widget overrides & exclusions)
php artisan usim:crud --model=Product --discover
php artisan usim:crud Editorial/ArticleManager \
  --model=Article \
  --fields="body:richtext,auditBadge:badge" \
  --except="internal_score" \
  --discover

# Master-Detail CRUD from an existing DTO-based Service (inspects capabilities & DTO relations via Reflection)
php artisan usim:crud Catalog/ProductManager --service=Catalog/ProductService --discover

# Editorial CMS Master-Detail CRUD with RichText, NewLabel badge, date, url, and BackedEnum Select
php artisan usim:crud Editorial/ArticleManager \
  --with-stack=json \
  --fields="cover:image,title:string,content:richtext,statusBadge:badge,publishedAt:date?,website:url?,tone:enum(Idei\Usim\Enums\Style),active:bool" \
  --discover

# Modal or kiosk presets ($layout = null + sibling .layout.yaml)
php artisan usim:screen Orders/EditOrderDialog --type=modal --i18n
php artisan usim:screen Displays/LobbyKiosk --type=kiosk

# Interactive step-by-step wizards (omitting Name or passing --interactive; add --show-command to print the reproducible command, --dry-run to preview)
php artisan usim:screen --show-command
php artisan usim:crud --show-command --dry-run

# Rich CLI help with categorized examples & safe LIFO undo for both commands
php artisan usim:screen --help
php artisan usim:crud --help
php artisan usim:screen --undo --dry-run
php artisan usim:screen --undo
php artisan usim:crud --undo
```

---

## Octane / RoadRunner Support

USIM is compatible with long-running processes. The service provider automatically resets the component ID generator on each request when `laravel/octane` is detected:

```php
// Automatic — no configuration needed
$events->listen(\Laravel\Octane\Events\RequestReceived::class, function () {
    UIIdGenerator::reset();
});
```

The `UIChangesCollector` is registered as a **scoped** singleton, ensuring clean state per request.

---

## Directory Structure

After `usim:install`, your application stays lean and free of duplicated admin screens, models, or framework migrations:

```
app/
├── Http/Controllers/Api/
│   └── AuthController.php           # Auth API endpoints
├── Models/
│   └── User.php                     # Clean Laravel User + InteractsWithUsim trait
├── Services/                        # Scaffolded only when repositories.users === 'eloquent'
│   └── Auth/                        # Login, Register, Password & Session services
└── UI/
    ├── Navigation/
    │   └── Menus/
    │       └── MainMenu.php             # Shared navigation provider ($menu->autoDiscover())
    └── Screens/
        ├── Home.php                     # Landing page
        ├── Menu.php                     # Top-bar navigation menu (MainLayout)
        ├── Registered.php               # Lobby waiting screen
        └── Auth/                        # Login, Register, Profile, Forgot/ResetPassword (+ .layout.yaml), LegalTerms
config/
└── usim.php                         # USIM configuration (units, roles, permissions, repositories, i18n, navigation)
database/
└── migrations/                      # Only your own app migrations! (USIM migrations load from vendor/idei/usim)
routes/
└── web.php                          # Catch-all SPA route for USIM screens
```

All built-in Workbench Shell screens & layouts (`WorkbenchLayout`, `MainLayout`, `SidebarMenu`, `StatusBar`), Admin & Device Screens (`UsersManager`, `DevicesManager`, `AdminDevicePairingScreen`, `RolesManager`, `UnitsManager`, `LanguagesManager`, `TranslateManager`, `DevicePairingScreen`, `KioskScreen`), `UsimDevice`, POPO repositories, and modular migrations run directly from `vendor/idei/usim/` (or `packages/idei/usim/` during monorepo development) — and can still be overridden selectively in `app/UI/` whenever needed.

---

## License

Copyright (c) 2026 **Instituto de Informática (IDEI), Facultad de Ciencias Exactas, Físicas y Naturales (FCEFyN) — Universidad Nacional de San Juan (UNSJ)**.

USIM Framework is distributed under a **Dual Licensing** model:

- **Free Software:** [GNU AGPLv3 (`AGPL-3.0-or-later`)](LICENSE.md) — free for academic, research, public-sector, and open-source projects (including network/SaaS copyleft under Section 13).
- **Commercial / Institutional License:** [COMMERCIAL_LICENSE.md](COMMERCIAL_LICENSE.md) — available for proprietary or closed-source SaaS use via agreement with IDEI — FCEFyN — UNSJ (`idei.cefn@gmail.com`).
- **Trademarks & Logos:** [TRADEMARK.md](TRADEMARK.md) — the *USIM*, *IDEI*, *FCEFyN*, and *UNSJ* names and logos are not licensed under AGPLv3.
- **Contributions (CLA):** [CLA.md](CLA.md) — external contributions require accepting the Contributor License Agreement.
