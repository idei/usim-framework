# USIM Context Prompt (Template for AI Chats)

Use this prompt at the beginning of any AI chat so the assistant understands how USIM works, how the team develops with it, and what conventions to follow.

---

You are assisting on a project built with **USIM (UI Services Implementation Model)** for Laravel.
Treat this as a **server-driven UI** framework where the backend defines UI structure, behavior, and state.

## 1) High-Level Framework Model

USIM is backend-driven:

- UI is declared in PHP using builders (`UI::*`).
- Screens are classes (services) that extend `Screen`.
- Client (JS renderer) is generic and applies JSON UI trees + JSON diffs.
- User interactions are sent to `/api/ui-event`.
- Backend restores screen state, executes event handlers, computes diffs, and returns only changes.

Do not assume React/Vue component architecture. The source of truth is the backend service state.

## 2) Core Architecture

### Screens
- Implemented as classes in screen namespaces (commonly `App\\UI\\Screens\\...`).
- Each screen builds UI in `buildBaseUI(Container $container, ...$params)`.
- Optional lifecycle hooks may run after initial build.
- Route-like access maps to screen path conventions.

### UI components
Created with fluent builders, for example:
- `UI::container(...)` (supports `appearance()` / `ContainerAppearance`: `plain`, `subtle`, `card`, `elevated`, `highlight`, `contrast`)
- `UI::newLabel(...)` (preferred over deprecated `UI::label(...)`)
- `UI::button(...)`
- `UI::input(...)`
- `UI::textarea(...)` (plain multi-line text only; do NOT call removed `markdown()`/`plainText()`/`mode()` methods)
- `UI::richText(...)` (WYSIWYG HTML editor powered by lazy-loaded SunEditor v3 with `basicToolbar()`/`standardToolbar()`/`fullToolbar()`, editable base64 or upload images, char/word counters, `rte_` YAML prefix, and automatic light/dark theme sync; see `RICH_TEXT_AI_REFERENCE.md`)
- `UI::select(...)`
- `UI::checkbox(...)` (single checkbox or checkbox group via `options()`/`selectedValues()`/`getSelectedValues()`; supports reactive incremental `update()` for dynamic `label`, `options`, `selected_values`, `checked`, `disabled`, `required`, and `error_message` without clobbering DOM inputs)
- `UI::table(...)`
- `UI::itemList(...)`
- `UI::itemCard(...)` (preferred over deprecated `UI::card(...)`; first-class standardized card usable standalone or managed inside `CardGrid`, closed typed slots with no raw HTML, theme-safe `Style` borders, `icrd_` YAML prefix; see `CARD_GRID_AI_REFERENCE.md`)
- `UI::cardGrid(...)` (pure server-driven responsive 2D card grid managing child `ItemCard` components with deterministic IDs `<grid>__card_<itemId>`, wired to `CardListable` or adapted `Listable` over `POST /api/ui-event` so `ComponentDiffer` natively diffs single-card mutations via `$grid->card($id)`, `removeCard()`, `prependCard()`, and `load_more` appends; `grd_` YAML prefix; see `CARD_GRID_AI_REFERENCE.md`)
- `UI::image(...)`
- `UI::uploader(...)` (supports `storage()`, `existingFile()`, `removeAction('clear_media')`, nullable `aspect()`, `size(1..4)`, and `minimized(true)` / YAML `minimized: true` compact `42px` thumbnail button opening the full dropzone in a standalone client-side JS overlay independent of USIM modals)
- `UI::menuDropdown(...)` (supports `->floating(true)` and `right-top`/`top-left`/`top-right` viewport-portaled popovers)
- `UI::navTree(...)` (vertical sidebar navigation with recursive inline collapsible accordions, `getItems()`/`setItems()`, and Activity Bar mode via `compact(true)` + `flyout(true)` client-side Flyout Drawer keeping `left_panel` free; populated via `MenuBuilder::renderNavTree()`)
- `UI::split(...)` (resizable/collapsible two-pane container; supports declarative `first:`/`second:` panes, `split_size_target` (`first`/`second`), `collapse_size`, and `hide_divider_when_collapsed` in `.layout.yaml`)
- `UI::carousel(...)`

### Unified Layouts & Workbench Shell
- **Built-in Vendor-First Layouts & Workbench Shell (do NOT recreate `WorkbenchLayout`, `MainLayout`, `SidebarMenu`, or `StatusBar` from scratch):** USIM serves `Idei\Usim\Layout\WorkbenchLayout` (with sibling `workbench-layout.layout.yaml`), `Idei\Usim\Layout\MainLayout`, and the Workbench shell screens (`Idei\Usim\Screens\SidebarMenu`, `StatusBar`) directly from `vendor/idei/usim` using theme-safe SVG icons (`bolt`, `home`, `user`, `settings`, `sun`, `moon`, `info`, `logout`) and configurable folder-based permission-aware navigation auto-discovery (`MenuBuilder::autoDiscover()` / `Idei\Usim\Navigation\AutoDiscoveredMenuProvider`, driven by `config('usim.navigation')` ➔ `UsimConfig::$navigation`, supporting `discovery_mode`, `groups` with runtime i18n `label`, SVG/emoji `icon`, `order`, `enabled`, `flatten`, `collapse_single`, `items_order`, `max_depth`, per-`screens` overrides `order`/`icon`/`label`/`visible`/`modal`/`group`, `Screen::$showInMenu` / `$menuOrder` / `$menuIcon` / `shouldShowInMenu()`, `MenuBuilder::extendGroup()`, automatic `checkAccess()` on `screenShow()`, and automatic empty-submenu pruning; full AI reference: `NAVIGATION_AUTO_DISCOVERY_AI_REFERENCE.md`). `usim:install` keeps the Workbench shell zero-copy (scaffolding only app entry points `MainMenu`, `Home`, and `Menu`; `Registered` and `Auth/*` are vendor-first), while optional overrides in `app/UI/Layouts/` or `app/UI/Screens/` still take automatic precedence.
- **Prefer scaffolding new Screens via CLI before editing by hand:**
  - `php artisan usim:screen Orders/OrderExplorer --layout=workbench --slots=top_bar,left_panel,right_panel,status_bar --visibility=authenticated --on-focus --topics=crud.order --i18n --test --no-interaction`
  - `usim:screen` is **layout-first by default** (`v3.5.0`): every scaffolded Screen (including `usim:screen SimpleScreen`) generates both `<Name>.php` with an explicit `$layout` declaration and its auto-discovered sibling `<kebab-name>.layout.yaml` using vendor-first customizable stubs (`stubs/scaffolding/screen/`, publishable via `--tag=usim-screen-stubs` with `--package-stubs` opt-out), plus `i18n: auto` lang files with `--i18n`, a Pest test with `--test`, optional `--discover`, full `--dry-run` preview, rich `--help` examples, interactive `--show-command` (also available on `usim:crud --help` and `usim:crud --show-command`), safe LIFO revert via `php artisan usim:screen --undo`, and composable live-refresh flags (`--refresh`, `--poll=<sec>`, `--on-focus`, `--topics=...`, with `--type=kiosk` defaulting to 15s polling; see `LIVE_REFRESH_AND_REALTIME_AI_REFERENCE.md`). Use `--imperative` only when a PHP-only `startingUI()` screen is explicitly required.
  - **For immutable DTOs (`php artisan usim:dto`) and Master-Detail CRUDs (`php artisan usim:crud`):**
    - Architecture is strictly `Screen ➔ Service (Listable + Idei\Usim\Contracts\MasterDetail\*) ➔ RepositoryInterface` passing immutable `readonly` DTOs (zero Eloquent coupling in UI/Service contracts; repositories may be backed by JSON flat files, `session()`, in-memory arrays, APIs, or Eloquent).
    - Standalone DTO scaffolding (`config('usim.dtos_path')` = `app/DTOs`, canonical `DTO` suffix auto-enforced without duplication): `php artisan usim:dto Catalog/Product --fields="..." --no-interaction` or `php artisan usim:dto --model=Product --no-interaction` (omitting both scaffolds a PHPStan L9 showcase DTO covering all supported USIM types).
    - Selection-ready BackedEnum scaffolding (`v5.4.3+`, `config('usim.enums_path')` = `app/Enums`): `php artisan usim:enum Editorial/ArticleStatus --type=string --cases="DRAFT=draft:Borrador,PUBLISHED=published:Publicado"` generates a PHP `BackedEnum` with `label(): string` and `static options(): array` (`[['value' => ..., 'label' => ...]]`) ready for `Select::options()` and `usim:crud` `enum(...)` fields.
    - Full Eloquent stack from scratch (`v5.5.0+`, creates Model + Migration [+ pivot tables] + idempotent Seeder + DTO + RepositoryInterface + EloquentRepo + Service + auto `*LookupService` + UI; `--domain=` or `<Domain>/<Screen>` required for `--with-stack` and auto-synced with `usim-map.yaml`): `php artisan usim:crud ProductManager --domain=Catalog --with-stack=eloquent --fields="cover:image(16:9)?,sku:string(40):min(3):pattern(^[A-Z0-9-]+$):unique,name:string,price:float,categoryId:one(Catalog/Category),tagIds:many(Catalog/Tag),active:bool" --discover --no-interaction`.
    - From an existing Eloquent Model (generates immutable `DTO` + `RepositoryInterface` + `Eloquent*Repository` + `Service` + auto-generated `*LookupService`s for missing `BelongsTo`/`BelongsToMany` targets + full UI while keeping `Screen` 100% decoupled from Eloquent): `php artisan usim:crud Editorial/ArticleManager --model=Article --fields="body:richtext,auditBadge:badge" --except="rating" --discover --no-interaction` (screen name auto-inferred as `<Model>Manager` when omitted).
    - Existing Service + DTO: `php artisan usim:crud Catalog/ProductManager --service=Catalog/ProductService --discover --no-interaction` (inspects `Detailable`, `CreatableDetail`, `UpdatableDetail`, `DeletableDetail` and DTO properties/native `BackedEnum`s/`#[BelongsTo]`/`#[BelongsToMany]`/`#[CrudField]` via Reflection).
    - Rapid mock stack from scratch: `php artisan usim:crud Editorial/ArticleManager --with-stack=json --fields="cover:image,title:string,content:richtext,statusBadge:badge,publishedAt:date?,website:url?,tone:enum(Idei\Usim\Enums\Style),active:bool" --discover --no-interaction`.
    - Master list presentation modes, field scoping, live refresh & safe undo (`v3.3.0`–`v3.8.0`): `--list=panel` (default `ItemList` in `left_panel`), `--list=grid` (`CardGrid` in `main` with `pagination_mode: load_more`, `CardListable` image previews), or `--list=table` (`Table` in `main` via vendor-first `TableListable` + `ServiceTableModel` + `Table::service()` + `onRowClick()`, zero `*TableModel` boilerplate). Both `grid` and `table` use `btn_back` (`chevron-left`) drill-down in `top_bar` leaving `left_panel`/`right_panel`/`bottom_panel` free for nested Master-Detail. All CRUDs include zero-config live refresh (`btn_refresh`, `refresh:` YAML with `on_focus: true`, dirty-form protection in `editing` mode, automatic `crud.<entity>` + `BelongsTo` topic sync across screens and browser tabs) plus optional `--poll=<sec>`, `--topics=...`, and `--no-refresh-button` flags. Control visible listing fields and exact column order via `--list-fields="a,b,c"` or `#[CrudField(inList: false|true)]`. Revert generations safely in LIFO order via `php artisan usim:crud --undo`.
    - Supported `--fields` DSL (strictly validated by shared `FieldSpecificationParser` + extensible Open/Closed `CrudWidgetRegistry`): `string`, `string(N)`, `:min(N)`, `:pattern(...)`, `:unique`, `:index`, `email`, `password`, `url`, `tel`, `date`, `datetime`, `time`, `color`, `int`, `float`, `text`, `richtext` (`RichText`), `label`/`badge`/`pill`/`chip`/`tag` (`NewLabel`, display-only & preserved on save), `bool`, `image` / `image(W:H)`, `enum(BackedEnum)`, `one(Model|Service)`, `many(Model|Service)` (plus custom app widgets registered via `app(CrudWidgetRegistry::class)->register(...)`).
    - Screens compose `Idei\Usim\Concerns\InteractsWithMasterDetail` (or extend `Idei\Usim\Screens\MasterDetailScreen`), always calling `parent::__construct()` when overriding `__construct()`. Customizable stubs publish via `php artisan vendor:publish --tag=usim-crud-stubs` into `stubs/usim/crud/` with file-by-file fallback. Full AI reference: `MASTER_DETAIL_CRUD_AI_REFERENCE.md`.
    - **Day-2 field evolution (`usim:field`) & 1:1 User extension (`usim:extend`, `v4.5.0+`):** Prefer `php artisan usim:field list|add|remove <Screen> [fields] [--after=<field>|--before=<field>] [--migration] [--no-i18n] [--dry-run] [--undo]` to add or remove synchronized fields across Layout YAML, Screen PHP, DTO, UIRequest, Repository, Model, Migration, and EN/ES lang dictionaries. When an app needs extra personal/business fields on users (documents, marital status, phone, etc.), ALWAYS prefer `php artisan usim:extend user --fields="..." [--admin-crud] [--onboarding] [--test] [--dry-run] [--undo]` to scaffold a decoupled 1:1 `user_profiles` table + `User::profile(): HasOne` + `Account/PersonalData` screen (evolvable later with `usim:field`) instead of bloating `users` or modifying `InteractsWithUsim`.
    - **Visual Layout Designer, In-App Overlay & i18n Editor (`usim:design`, `v4.6.0`–`v4.8.0+`):**
      - Standalone CLI (auto-serves local `php artisan serve` when port is idle unless `--no-serve`): `php artisan usim:design [Screen] [--new] [--type=basic] [--visibility=public] [--layout=] [--slots=] [--request] [--i18n] [--list] [--vendor] [--no-open] [--no-serve] [--undo] [--dry-run] [--force]`. Example: `php artisan usim:design Orders/OrderSummary --new --type=workspace --visibility=authenticated --request --i18n`.
      - In-App Overlay (auto-enabled in `APP_ENV=local`, toggled via `⚡ Design` / `Alt+Shift+D`, never active in `production`/`staging`): docks the real `UsimDesignStudio.mount()` drawer over live `[data-usim-screen]` containers (and visible modals) with `isolateIds: true` (`900000000+`), safe orphaned PHP property cleanup, `+ New` screen modal (`POST /_usim/design/api/screens`), one-click **`✨ Extend in App`** (`POST /_usim/design/api/extend-screen`), inheritance-aware `DesignPhpSynchronizer`, resizable side panels (`--usim-ds-left-w`/`--usim-ds-right-w`), Undo/Redo reset on save + `confirm()` on `⟲ Rollback`, direct code jumps (`DesignCodeLocator` + `DesignEditorLinker` with `USIM_EDITOR_OPEN_MODE=auto` trying remote VS Code IPC CLI then local `USIM_EDITOR` CLI via `PATH`/`PATHEXT`, and honest `Launching <scheme>://…` toast on URL fallback), and direct `lang/` editing including `i18n: auto` Inspector/inline support (`DesignTranslationCatalog` reusing `TranslationAutoHydrator` + read-only vendor fallback + `DesignLangPatcher` — NEVER call `t()` in design tools to avoid DB `registerMissingKey` side-effects). On save/rollback (`v4.8.4`), `DesignSaveOrchestrator` invalidates stat/OPcache and Laravel's in-memory translator cache while `design-studio.js` commits focused Inspector inputs, discards stale out-of-order `/preview` responses (`previewSeq` + `AbortController`), and refreshes preview right after saving. Full AI reference: `USIM_DESIGN_STUDIO_AI_REFERENCE.md`.
    - **USIM Architecture Map (`/design`, `v4.7.0`–`v5.5.0`):**
      - Local-only (`APP_ENV=local|testing`, excluded from `routes/web.php` catch-all) interactive diagram (`GET /design`, `/_usim/design/api/map{,/layout,/open-code,/scaffold}`) powered by `DesignMapScanner` + `DesignDataModelExtractor` (scans `app/` + `vendor/idei/usim/src/` excluding vendor `DTOs/` & `Enums/`, parses `app/Enums` `Enum_` declarations and `uses_enum` edges, extracts property visibility, Eloquent Model metadata `models`, and live DB + Model AST relational ERD `data_model`), `DesignMapStore` (root `usim-map.yaml`, defaulting `vendor_mode: 'hidden'` and persisting reusable `folders:` synced with `usim:crud --domain=`), `DesignCodeLocator` (supports `Class_` and `Enum_`), and `DesignMapScaffolder` (`screen`, `crud` with `eloquent`/`json`/`session`/`memory`, `extend`, `dto`, `enum`, `request`, `service`, `repository`).
      - UX defaults: 6-perspective View Switcher (**`Layered`** default 5-layer × Feature Swimlanes matrix | **`User Flow`** | **`Slice`** defaulting to `'Core'` and revalidating on `vendor_mode`/`show_testing` changes | **`Classes`** UML Class Diagram with 3-compartment boxes including Eloquent Models | **`Data Model`** Relational ERD with `PK`/`FK`/`UQ`/`IX` columns, `N:1`/`1:1`/`N:M` cardinality edges, `⚙ System Tables` toggle & ERD Inspector | **`Free`**, stored in `localStorage` `usim_dm_perspective`), **Folders / Domains** sidebar manager (`+ New`, active default folder toggle, StudlyCase normalization + similar-folder warnings, Folder selector + live file/namespace preview across all creation modals without empty `app/` folders), interactive **Master-Detail CRUD Visual Field List Builder** (grouped types, type-aware option drawers for `image` aspect chips, `string` min/max/regex presets + `Unique`/`Index`, `BackedEnum` picker, `1:N`/`M:N` Model & Service picker, live CLI DSL preview), interactive **🏷 Enum** modal (Case/Value/Label builder) + quick Enum chips in `DTO` modal, resizable side panels (`--usim-dm-left-w`/`--usim-dm-right-w`), orthogonal edge routing with upper bypass corridors for skip-column edges, ambient cross-lane dimming, transitive bidirectional upstream/downstream focus on click & hover, non-deselecting canvas pan (`Esc` clears), DTO/Enum/Provider contract pills & Inspector sections (excluding vendor DTOs/Enums in all modes and vendor/synthetic vendor-only providers/datastores when `vendorMode === 'hidden'`), redesigned Vertical Slice with split conditional bottom panels (`📦 Data Contracts (DTOs)`, `🏷 Domain Enums` & `🔌 Dependency Wiring (Providers)`), hover/click staggered link reveal + `📦 Show DTO links` toggle and readable banner (`classes · DTOs · providers · links`), clickable `layer skip` warnings (`Screen → Repository/DataStore`), 3-mode **Vendor** filter (`hidden` default | `referenced` | `all`), **UML folder packages**, **Testing** hidden by default, and **semantic zoom (LOD)**.
      - Built-in `usim:extend` targets include `'user'`, `'auth'`, `'auth:*'`, `'screen:<RelativePath>'` (with `--with-service`); future on-demand targets (`notifications`, `quests`, `activities`, etc.) plug into `UsimExtendScaffoldCommand::supportedTargets()` via `config('usim.extend.targets')` and appear automatically in the `/design` **Extend Feature** modal. Whenever modifying `packages/idei/usim/resources/assets/{js,css}/design-map.*`, publish copies to `public/vendor/idei/usim/{js,css}/`. Full AI reference: `USIM_ARCHITECTURE_MAP_AI_REFERENCE.md`.
- Page layouts (`AbstractLayout`) share the **same declarative `.layout.yaml` engine** (`ContainerLayoutLoader`) as screen containers, with `layout_slot`, `slot_aliases`, `screen`, `persist_on_navigate`, nested `component: split` panes, and parent-class YAML inheritance.
- Layout resolution precedence in `Screen::getLayoutClass()` / `Screen::resolveLayoutClass()`:
  1. `$layout = null` (or `'none'`) -> standalone/kiosk (no layout, no status bar, no reset button). Always wins.
  2. `$layout = 'workbench' | 'main' | CustomLayout::class` -> explicit layout (`'workbench'` / `'main'` prefer `App\UI\Layouts\*` when present and fall back automatically to `Idei\Usim\Layout\WorkbenchLayout` / `MainLayout`).
  3. `$layout = 'default'` -> `config('usim.guest_layout')` when unauthenticated (if set), otherwise `config('usim.default_layout')` (defaults to `WorkbenchLayout` for authenticated users and `MainLayout` for guests).
- `showInto()` automatically handles SPA layout transitions (`MainLayout <-> WorkbenchLayout <-> null`) via `clear_container: 'main'`.
- Auxiliary slots `left_panel`, `right_panel`, `bottom_panel` (all collapsed to `0px` by default in `Split` panes) and `top_bar` (sticky contextual header above `main`, `visible: false` by default) can be driven in two complementary ways:
  1. **Declarative Screen slot projections (`slots:` root section in `.layout.yaml`):** project inline containers (`grid:`, `layout:`/`children:`), `include:` partials, or declarative `screen:` Sub-Screens into `top_bar` (aliases `header`, `toolbar`), `left_panel`, `right_panel`, `bottom_panel` (aliases `bottom`, `panel`, `console`, `terminal`), `status_bar` (`status_bar_center`), `status_bar_left`, `status_bar_right`, or custom layout slots, with `open` (default `true`), `size` (temporary Split override restored on navigate), `fallback` (`ignore` default or `inline`/`inline_top`/`inline_bottom`), and `persist_on_navigate` (default `false`). Inline/`include:` components stay inside the host Screen's PHP class (`protected` properties, `$state_*`, `i18n: auto`, `on*()` handlers). Control at runtime with `$this->openSlot()`, `$this->closeSlot()` (preserves own-portal state unless `clear: true`), `$this->toggleSlot()`, `$this->isSlotOpen()`, and `$this->slotContainer()`. Screens may use root `grid:` OR `slots.main` / `slots.center` (never both).
  2. **Imperative Sub-Screens:** `$this->showInto($screen, slot: 'left_panel' | 'right_panel' | 'bottom_panel' | 'top_bar')` and `$this->closeSlot(...)`. Contextual screens auto-close when navigating `main`, while persistent navigation panels opt in via `public static bool $persistOnNavigate = true;`.
- `SidebarMenu` renders the fixed `52px` VS Code-style Activity Bar (outside `split_shell`) with the Hybrid Unit Switcher (`sidebar_unit_menu` at top), compact `NavTree` icons + floating footer popovers (`user_menu` + `settings_menu`), opening top-level submenu groups in a native client-side Flyout Drawer (`.usim-nav-flyout`) so `left_panel` remains dedicated to the active Screen.
- `StatusBar` hosts the persistent organizational unit indicator/switcher (`unit_menu` with unit icon, name, user roles, and pending invitations badge, coordinated via `UnitSwitchCoordinator` for smart context-preserving navigation) + `status_bar_left`, dynamic status messages via `UsimEvent('status_bar_message', ['text' => ...])` + `status_bar_center` (alias `status_bar`, automatically hiding `lbl_status_message` while active), and `status_bar_right` + the shell Reset button `btn_reset` (`action: 'reset_app'`, right). Top-bar `Menu` (`App\UI\Screens\Menu` / `MenuStub.php.stub`, used on `MainLayout` / guest screens) also renders `btn_reset` at the far right of `menu_right_section`. Both are gated by `UsimConfig::shouldShowResetButton()` driven by `config('usim.reset_button')` (`enabled` + `environments`, defaulting to `['local', 'development', 'staging', 'testing']`, overridable via `USIM_RESET_BUTTON_ENABLED` and `USIM_RESET_BUTTON_ENVIRONMENTS`).
- Direct URL navigation through `LayoutRenderCoordinator::renderWrappedLayout()` clears and collapses non-persistent auxiliary slots (`AbstractLayout::clearNonPersistentAuxiliarySlots()` + `collapseEmptyNonPersistentSlots()`), preventing stale empty `left_panel` / `right_panel` / `bottom_panel` panes from cached layouts while preserving `$persistOnNavigate = true` panels.
- Full AI technical reference: `WORKBENCH_AND_UNIFIED_LAYOUTS_AI_REFERENCE.md` in `packages/idei/usim/docs/` (published to `docs/usim/`).

### Agnostic Icons (`HasIcon`)
- Components (`Button`, `NewLabel`, `Label`) accept `->icon('check', Align::LEFT)` with semantic names (from the 83-icon library auto-published by `php artisan usim:install` or standalone via `php artisan vendor:publish --tag=usim-icons`, or custom files in `public/images/icons/`), `BackedEnum`, emojis (`'🚀'`), or explicit URLs/URIs.
- **Do NOT use or reintroduce** `iconColor()`, `iconSize()`, or `iconOnly()` (`icon_color`, `icon_size`, `icon_only`): theme/style/container-appearance color, size, and icon-only detection are handled automatically by the client renderer. See `ICONS_GUIDE.md` in `vendor/idei/usim/docs/` (or published `docs/usim/`).

### Event handling
- Components expose actions (`->action('save_item')`).
- Handler naming convention: `on` + PascalCase action name.
  - `save_item` -> `onSaveItem(...)`
- Handlers support automatic typed parameter resolution and hydration:
  - Strongly-typed arguments resolved by attribute name (`int $user_id`, `string $tab = 'main'`, `BackedEnum $status`, `User $user`).
  - Request injection via `UIRequest $request` or `$this->request()`.
  - Legacy signature `array $params` is fully supported for backwards compatibility.
- Automatic query string propagation:
  - Client JS (`ui-renderer.js` and `ui-event.js`) sends `window.location.search` with `/api/ui-event` and `/api/ui-data`.
  - Available in Screen via `$this->query('param', $default)` or `$this->getQueryParams()`, and via `$request->query('param')`.

### State model
- Screen state is server-side.
- Properties prefixed with `store_` are persisted between requests.
- Request lifecycle:
  1. load screen JSON
  2. keep state snapshot
  3. event request
  4. execute handler
  5. return diff JSON + meta contracts

### Live Refresh, Cross-Screen Sync & Vendor-First Broadcasting (`v3.8.0+`)
- **Version Gating:** Use `Screen::hasDataChanged(string $fingerprint)` / `resetDataFingerprint()` inside `syncViewData()` (always calling `hasDataChanged()` before checking `! $force`) so unchanged polls return empty diffs.
- **Declarative `refresh:` YAML:** Configures `tmr_auto_refresh` (`action`, `interval` in **ms**, `pause_when_hidden`, `on_focus`, `topics`). `interval: 0` configures passive event/focus-only timers (with `inFlight` push coalescing).
- **Domain Topics & Cross-Tab Sync:** `$this->notifyTopicChanged('domain.topic')` dispatches intra-tab `UsimEvent('topic_changed')`, appends `broadcast_topics` for sibling tabs (`window.USIM_PUSH` / `BroadcastChannel('usim:topics')`), and (when `usim.broadcasting.enabled` is `true`) dispatches `broadcast(new UsimTopicChanged(...))->toOthers()` with graceful `try/catch` warning fallback (`ShouldBroadcastNow`, carrying only `{topic, version}` — Signal-then-Sync).
- **Vendor-First Broadcasting:** `UsimServiceProvider` automatically registers `/broadcasting/auth` and authorizes `usim.topics.{topic}` for `web` and `device` guards (overridable in `routes/channels.php`), `ui-renderer.js` sends `X-Socket-ID` and supports pluggable transports via `window.USIM_PUSH.setRemoteTransport()`, and `app.blade.php` conditionally loads Echo scripts (`usim-echo.js`). Do not scaffold `routes/channels.php` or published Reverb configs unless custom logic is needed. Full reference: `LIVE_REFRESH_AND_REALTIME_AI_REFERENCE.md`.

### Vendor-First Async Job Monitoring (`v3.9.0+`)
- **Non-Blocking Queues & Mode B Inline Status:** Never block Octane workers waiting on AI/LLM calls, video rendering, or heavy compute. Compose `TracksUsimJob` in `ShouldQueue` jobs and `InteractsWithTrackedJobs` in Screens (zero collisions with `InteractsWithMasterDetail`).
- **Batch Inline Enrichment:** Set `job_subject` / `jobSubject()` on `Table` (`ServiceTableModel` adds `job_status` column), `CardGrid`, or `ItemList` for single-query `latestBySubjects()` enrichment; use `trackedJobsForCorrelationIds()` for AI Chatbot turns.
- **Opt-In Email & Signal-then-Sync:** `UsimJobTracker` emits `UsimTopicChanged` (`{topic, version}` only) over `jobs.<subject>`, drives adaptive `tmr_auto_refresh` polling (`2000ms` while active, `0` when idle), and sends `TrackedJobFinishedNotification` strictly when `notify_email === true`.
- **Scaffolding:** Use `php artisan usim:jobs <Screen> --job=<Job> [--ai] [--test] --no-interaction`, `usim:screen --jobs`, or `usim:crud --jobs`. Full reference: `ASYNC_JOBS_MONITORING_AI_REFERENCE.md`.

## 3) Main Contracts Returned to Client

In addition to component diffs, backend may return meta keys such as:

- `toast`
- `redirect`
- `abort`
- `change_theme`
- `change_language`
- `modal`
- `update_modal`
- `clear_container` / `clear_containers`
- `clear_uploaders`
- `set_uploader_existing_file`
- `broadcast_topics`
- `navigate`
- `agent_context`

When implementing features, preserve these contracts and avoid introducing breaking payload shape changes.

## 4) Hexagonal Persistence Ports, Built-in Admin Suite & `InteractsWithUsim`

- **Vendor-First Built-in Admin & Units Suite (do NOT scaffold or duplicate `Admin/*` or `Units/*` screens in `app/` unless explicitly overriding one):** `Idei\Usim\Screens\Admin\{UsersManager,DevicesManager,AdminDevicePairingScreen,RolesManager,UnitsManager,LanguagesManager,TranslateManager}` and `Idei\Usim\Screens\Units\{MyUnitsManager,CreateUnitDialog,UnitInvitationsDialog,UnitMembersPanel,UnitRolesPanel,UnitSettingsPanel}` (+ their `.layout.yaml`, services, DTOs, and EN/ES translations) run directly from `idei/usim`. `ScreenRootRegistry` gives automatic precedence to `App\UI\Screens\*` when an app explicitly overrides a built-in screen.
- **Modular Feature Gating (`v4.4.0+`) — Menus AND Direct URLs (`Screen::isFeatureEnabled()`):**
  - `HandlesAuthorization::checkAccess()` evaluates `static::isFeatureEnabled()` as step 0 (BEFORE `authorize()`, returning `abort` code `404` even for `root`), and `Screen::shouldShowInMenu()` checks `static::$showInMenu && static::isFeatureEnabled()`.
  - Built-in live config gates on `UsimConfig`:
    - **Implicit Single-Unit & Units Topology (`UsimConfig::unitsPolicy()`)**: `permission.teams` stays `true` permanently (at least one implicit system unit `main` always exists). Omitting `'units'` from a published `config/usim.php` (handled in `UsimServiceProvider::register()`) or setting `'units' => ['enabled' => false]` puts the app in single-unit mode (`main` only, `RegistrationOnboardingResolver` assigns `main` + `default_registering_role`, unit switchers hidden, `UnitsManager` + `MyUnitsManager` return `404`). Set `units.allow_admin_management => false` for fixed config-only units (`UnitsManager` returns `404`).
    - **Devices / IoT (`UsimConfig::devicesEnabled()`, `usim.devices_enabled`)**: gates `DevicesManager`, `AdminDevicePairingScreen`, `DevicePairingScreen`, `KioskScreen`, and `DeviceSyncHandler`.
    - **i18n Management (`UsimConfig::i18nManagementEnabled()`, `usim.i18n.management_enabled`)**: gates `LanguagesManager`, `TranslateManager`, and `EditTranslationDialog` while keeping runtime multi-language switching (`EN`/`ES`) active.
    - **User Invitations (`UsimConfig::invitationsEnabled()`, `usim.invitations.enabled`)**: hides `+ Invite` in `UsersManager`, hides `"Have an invitation code?"` and ignores `?invitation=` in `Register`, and rejects creation/lookup in `UserInvitationService`.
  - **Supported App Configuration Profiles (quick selector for AI):**
    - *Simple / Open SaaS (no visible units)*: omit `'units'`, `devices_enabled: false`, `i18n.management_enabled: false`, `invitations.enabled: false`, roles `['root', 'admin', 'user']`, `default_registering_role: 'user'`.
    - *Flat Multi-Role + Invitations*: omit `'units'`, `invitations.enabled: true`, roles `['root', 'editor', ..., 'user']`.
    - *Institutional Fixed Units*: `units.enabled: true`, `predefined: true`, `allow_admin_management: false`, `registration_mode: 'lobby'|'direct'`, `self_managed.enabled: false`.
    - *Collaborative Self-Managed RBAC Units*: `units.enabled: true`, `predefined: false`, `registration_mode: 'direct'`, `default_unit: 'general'`, `self_managed.enabled: true`, explicit `assignable_permissions`.
    - *IoT / Kiosk & Live i18n*: add `devices_enabled: true` (`smart_tv`/`sensor` guard `device`) and/or `i18n.management_enabled: true`.
  - **UsersManager Read-Only Identity & `root` Protection (`v4.4.0`–`v4.5.0`)**: `Full name`, `Username`, `Email address`, and `Profile image` (`img_profile_image`) render in a single adaptive row (`cnt_identity_row`) and are strictly read-only in `UsersManager`; admins only edit role assignments (`UserMasterDetailService::getRoleOptions()` only excludes `default_registering_role` when `unitsPolicy()->usesLobby()` is `true`), and `root` users cannot be modified or deleted via `UsersManager` / `UserMasterDetailService`.
  - **Strict Username-Only Directory Search (`v4.5.0+`)**: When `identity.username.enabled = true`, `UserRepositoryInterface::searchDirectory()` matches strictly on `username` (accepting `handle` or `@handle`, never matching `name` or `email`, excluding `root`) across all 3 drivers (`eloquent`, `file`, `memory`).
- **Hexagonal Persistence Ports (`Idei\Usim\Contracts\Repositories\*` + `Idei\Usim\DTOs\Persistence\*`):**
  - All 10 framework aggregates (`languages`, `translations`, `units`, `unit_invitations`, `permissions`, `roles`, `users`, `invitations`, `devices`, `jobs`) resolve through `config('usim.repositories.*')` supporting `'eloquent'` (default), `'file'` (JSON/PHP manifests in `storage/app/usim/` and `lang/`), `'memory'` (ephemeral in-memory), or any custom `class-string`.
  - Never hardcode `UsimUnit::query()`, `UsimUnitInvitation::query()`, `UsimRole::query()`, `UsimLanguage::query()`, `UsimJob::query()`, `UsimUserInvitation::query()`, or `App\Models\User::query()` inside framework/shared services when a repository port exists.
- **`User` & `Device` Models & Driver-Aware Migrations:**
  - `App\Models\User` uses `Idei\Usim\Models\Concerns\InteractsWithUsim` (which merges `username`, `profile_image`, `terms_accepted_at`, and `email_verified_at` into `$fillable` and `$casts` via `initializeInteractsWithUsim()` and includes `HasRoles`, `HasApiTokens`, `usimUnits()`, `globalRoles()`, `getUsername()`, and vendor-first password reset notifications—never clone those methods into `app/Models/User.php`).
  - `Idei\Usim\Models\UsimDevice` provides the default Eloquent device actor, while `Idei\Usim\Auth\{UsimUserActor,UsimDeviceActor}` back non-Eloquent `'file'`/`'memory'` runtimes.
  - Package SQL migrations live in `packages/idei/usim/database/migrations/` and are selectively registered via `PackageMigrationPathResolver` only for domains using `'eloquent'`.

## 5) Authentication and Security Patterns

Typical stack used with USIM projects:

- Laravel Sanctum for tokens (when using Eloquent actors) or POPO actors (`UsimUserActor` / `UsimDeviceActor`) via `ScreenAuthorizerInterface` & `DeviceSecurityGuardInterface`.
- Spatie Permission or `RoleRepositoryInterface` / `PermissionRepositoryInterface` for roles and permissions.
- Auth suite (`Login`, `Register`, `Profile`, `ForgotPassword`, `ResetPassword`, `LegalTerms`, `ChangeEmailDialog`, `ChangePasswordDialog` + `.layout.yaml`, `UIRequest`s, services, contracts, DTOs, and EN/ES translations) is **Vendor-First (`Idei\Usim\Screens\Auth\*`)** since `v4.8.0` (`usim:install` does NOT clone Auth stubs into `app/`). Since **`v4.9.0`**, the waiting screen **`Idei\Usim\Screens\Registered`** (`registered.layout.yaml`, EN/ES package translations including single-unit role-approval wording, gated by `isFeatureEnabled()`) is also **Vendor-First** and extendable via `php artisan usim:extend auth:registered`. `usim:install` (`v4.9.0+`) uses `InstallFeatureRegistry` (`config('usim.install.features')`), `InstallPlan`, and `InstallConfigPatcher` with `--user-mode=none|single|institutional|collaborative`, `--with/--without-approval`, `--with/--without-devices`, `--with/--without-device-api-keys`, `--with/--without-personal-devices`, `--with/--without-i18n-management`, `--with/--without-invitations`, `--with/--without-username`, `--roles=`, and `--permissions=` while always preserving Spatie `permission.teams = true`. **Devices v2 (`v4.9.0+`):** `UsimConfig::devicesPolicy()` (`DevicesPolicyConfig`) governs dual provisioning (`pairing` + hashed `api_key` via `DeviceApiKeyServiceInterface` and `usim.device[:role_or_scope]` middleware) and user-bound `personal` devices (`PersonalDeviceServiceInterface`, `PersonalDevicesDialog` extendable via `usim:extend auth:personal-devices`, self & assisted pairing, `DeviceDelegatedContext` scoped acting-as that denies forbidden/unscoped permissions even for `root`). **Web Installer & Access Modeler (`v4.9.0+`, hardened in `v5.4.1`–`v5.4.2`):** `php artisan usim:install --web` (or **`🧩 Access & Features`** in `/design`) opens `/_usim/install` (local-only via `EnsureLocalDesignSession`, Day-0 asset streaming, 4 presets, live Actors/Devices/Use-Cases diagram, palette, Inspector, Root User Credentials sidebar & modal with defaults/auto-generation, `--force`, Day-2 `Run Full Install`, Execution Output console, and reproducible CLI export). Since `v5.4.1`–`v5.4.2`, `InstallStudioController::apply()` (`action: 'install'`) executes `php artisan usim:install` + `usim:sync {roles,units}` in a real CLI subprocess via `InstallWebCommandRunner` (`InstallPlan::toCliArguments()`, ensuring `runningInConsole() === true` for `vendor:publish` of assets, icons, and Spatie `permission.php`) behind a non-blocking file lock (`409 Conflict` on concurrent runs), passes root credentials exclusively via subprocess env vars `USIM_INSTALL_ROOT_{FIRST_NAME,LAST_NAME,USERNAME,EMAIL,PASSWORD}` (`ConfiguresRootEnvironment` + `InstallEnvironmentManager`, never leaking plaintext passwords in CLI args or `/api/state`), supports local `mail_mode` (`mailpit` vs `log`), exposes `runtime` detection (`InstallPlanStateReader::runtimeStatus()`) + `POST /_usim/install/api/shutdown` (**Finish & Stop Installer** + OS-aware Next Steps in UI & terminal), streams live ANSI progress to the terminal via `InstallWebStream` (`storage/framework/usim-install-web.log`) + `LocalWebSessionLauncher` (direct `php -S`, `sapi_windows_set_ctrl_handler`, `probeUsimInstallerServer()` + free-port fallback), and checks `ui.catchall` in `InstallPlanStateReader::preflight()`. Extend any Auth or vendor screen on demand via `php artisan usim:extend auth[:<screen>]` / `screen:<RelativePath> [--with-service]` or **`✨ Extend in App`** in Studio / Map. `UsimServiceProvider` auto-binds `App\UI\Requests\Auth\*` subclasses when present.
- **Inline Event-Driven OTP Verification (`v4.0.0+`):** Email verification uses `Input::verify(true)` (`verify: true` in YAML) + `Button::requiresVerification(true)` handled natively by `HandlesEmailVerification` on `Screen` via `/api/ui-event` (`email_verification_requested`, `email_verification_submitted`, `email_verification_reset`) and `EmailVerificationCodeServiceInterface` (Cache-backed hashed OTPs, cooldown, max attempts, single-use server proof). Legacy `MustVerifyEmail` link verification has been removed.
- **User Invitations (`v4.0.0+`):** Admins generate single-use invitation codes (`INV-XXXX-XXXX`) in `UsersManager` via `UserInvitationServiceInterface` / `UserInvitationRepositoryInterface`; invited users complete self-registration in `Register` with OTP-verified email and their own password.
- **Profile Security & Vendor-First Mailables (`v4.5.0+` Queued Delivery):** `Profile` delegates email/password security changes to vendor-first modals (`ChangeEmailDialog`, `ChangePasswordDialog`) and sends `UsimMailable` (`usim::emails.*` with zero-copy app overrides) via `UsimMailable::dispatchTo($email)`. Setting `config('usim.mail.queue')` (`USIM_MAIL_QUEUE=true`, optional `USIM_MAIL_QUEUE_NAME=emails`, `USIM_MAIL_QUEUE_CONNECTION`) queues OTP and security mailables while preserving the active `locale` (aligned with `ResetPasswordNotification`). Password recovery (`ForgotPassword` / `ResetPassword`) uses signed expiring URLs and is `Visibility::PUBLIC` (`$showInMenu = false`).
- **Permission-Change Notifications, `developer` Role & `root` Isolation (`v5.4.0+`):** `PermissionChangeNotifier` emits `UserPermissionsChanged` on diff-verified changes in `UserMasterDetailService`, `RoleMasterDetailService`, `UnitWorkspaceService`, and `UnitRoleManagementService`; `HandleUserPermissionsChanged` updates versioned cache notices, broadcasts owner-authorized `UsimTopicChanged` (`user.{id}.permissions`), and sends `UserPermissionsChangedMail` (toggled via `USIM_NOTIFY_PERMISSIONS_REALTIME` / `USIM_NOTIFY_PERMISSIONS_EMAIL`). `StatusBar` (`tmr_permissions_sync`) and `SidebarMenu` sync live (including `btn_debug_*`, `debug_client_context` clear, modal closure, and redirect on revoked screen). Built-in `developer` (`['home.access', 'debug']`) is root-only assignable and reserved in `UnitGovernancePolicy`; `root` users are hidden from non-root users and non-deletable across all repositories and Eloquent.
- **Configurable Password Policy, Modal Profile Security & Inline `@username` Verification (`v4.2.0`–`v4.4.0`):**
  - `UsimConfig::identity()->password` (`PasswordPolicyConfig`, default `min_length: 8`) + `PasswordPolicyValidator` enforce password rules consistently across `Register`, `ChangePasswordDialog`, and `ResetPassword` (single revealable password field with `Input::revealable()` eye toggle + live client checklist via `Input::passwordPolicy()`, no hardcoded JS regex).
  - `Input::verifyUsername()` + `HandlesUsernameVerification` + `UsernameReservationRepositoryInterface` provide atomic temporary username reservations (default `min_length: 5`, `/^[a-z0-9][a-z0-9_]*$/`) on `Register` and `Profile`.
  - `Profile` delegates email/password security changes to vendor-first modals `Idei\Usim\Screens\Auth\{ChangeEmailDialog,ChangePasswordDialog}`.
- **Orthogonal `@username` Identity, Direct Onboarding & Self-Managed RBAC Units (`v4.1.0+`):**
  - Always read identity/unit policies through Octane-safe typed accessors `UsimConfig::identity()` and `UsimConfig::unitsPolicy()`.
  - `@username` (`UsernameNormalizer`) is orthogonal to `permission.teams` and supports email-or-`@username` login (`UserRepositoryInterface::findByIdentifier()`), privacy-safe directory search (`searchDirectory()` returning `UserDirectoryEntry` without email or `root`), and partial-update preservation in `Profile` and `UsersManager`.
  - Self-registration onboarding resolves via `RegistrationOnboardingResolver` (`lobby` + `registered` vs `direct` -> `general` + `member`, while explicit pre-registration invitations take precedence).
  - Self-managed RBAC units (`UnitWorkspaceService`, `UnitRoleManagementService`, `UnitInvitationService`, `UnitGovernancePolicy`) enforce `min_members`, unit `icon`, `is_predefined = false` sync protection, unit-scoped custom roles (`roles.usim_unit_id`, `RoleRepositoryInterface::allForUnit()` / `findByNameForUnit()`), deny-by-default `assignable_permissions`, strict unit isolation, and earliest-joined automatic admin succession on voluntary `leaveUnit()`. `SpatieScreenAuthorizer` resets cached `roles`/`permissions` relations when switching Spatie team IDs. Full reference: `IDENTITY_AND_SELF_MANAGED_UNITS_AI_REFERENCE.md`.
- **Real-Time Users Sync:** `UsersManager` subscribes to `UserMasterDetailService::TOPIC` (`'admin.users'`) via declarative `refresh:` (`on_focus: true`, `interval: 0`) and manual `btn_refresh`; `Profile`, `Register`, and `UsersManager` emit `notifyTopicChanged('admin.users', ...)`.

When adding auth features:
- keep validation backend-first,
- keep messages consistent,
- ensure tokens/links can expire,
- avoid exposing sensitive internal state.

## 6) Development Workflow Expectations

When implementing or modifying features:

1. Respect existing screen architecture and naming conventions.
2. Reuse existing services and helpers before adding new abstractions.
3. Keep components and actions explicit and readable.
4. Prefer incremental diffs and minimal side effects.
5. Keep backward compatibility when possible (especially for payload contracts).

## 7) Testing Strategy (Important)

Preferred test style is screen-contract testing with Pest:

- Use `uiScenario(...)` for browser-like event flow.
- Assert component contracts with `component(...)->expect(...)`.
- Trigger actions using `click/action/change/input` helpers.
- Assert response contracts (`toast`, `redirect`, etc.).
- Assert domain side effects (DB changes, notifications, auth status).
- End with `assertNoIssues()` when applicable.

For notification/email tests:
- Use `Notification::fake()`.
- Extract generated links from `toMail(...)->viewData`.
- Avoid dependency on external mail tools (Mailpit/SMTP) in tests.

## 7) Coding Conventions for This Project

- Favor clear, explicit code over clever abstractions.
- Keep comments concise and only where they add real value.
- Avoid changing unrelated files.
- Do not break existing route or payload contracts.
- If behavior differs from assumptions, inspect code before proposing changes.

## 8) Response Style for This Project

When asked to implement something:

- provide concrete code changes,
- validate with tests/commands,
- summarize modified files and outcomes,
- call out trade-offs or compatibility impacts.

If blocked by missing context, ask focused questions with minimal ambiguity.

## 9) Extending User Fields & Registration (Progressive Disclosure, `v4.10.0+`)

- When asked to add personal/business fields to users, registration, profile, or `UsersManager` (e.g. CUIL, DNI, phone), read `vendor/idei/usim/docs/USER_EXTENSION_AI_REFERENCE.md` immediately before inspecting `vendor/idei/usim/src/`.
- Never add domain columns directly to `users` or edit `vendor/idei/usim/` unless explicitly requested; use `usim:extend user` (`--fields="...:string(N):unique"`, `--on-register`, `--in-users-manager`, `--with-request`, `--test`, `--discover`), `UserDetailExtensionInterface` / `UsersManager` mirror hooks, and `verifyEmail()` in OTP tests.

## 10) Ready-to-Use Task Block (Fill Before Sending)

Task objective:
- `<describe feature or fix>`

Files likely involved:
- `<file_1>`
- `<file_2>`

Expected contracts:
- `<toast/redirect/modal/etc>`

Validation required:
- `<tests to run>`

Constraints:
- `<performance/security/backward compatibility requirements>`

---

Use this context as baseline for all decisions in this chat.
If code and this prompt conflict, trust the current repository code as source of truth and report the mismatch.
