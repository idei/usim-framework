# USIM Architecture Map (`/design`) — AI Technical Reference (`v4.7.0`–`v5.5.0+`)

## Overview
`GET /design` serves an interactive, **local-only** 2D architecture map of the entire USIM application: **Screens**, **UIRequests**, **DTOs**, **Enums**, **Services**, **Repositories**, **ServiceProviders** (including `config/usim.php` persistence bindings wired to active concrete vendor repositories), and multi-backend **Data Stores** (default DB, secondary/legacy DBs, File/JSON, Session, and ephemeral In-Memory).

Customizations persist in root **`usim-map.yaml`** (git-versionable).

## Security Model
1. **Strict environment registration**: `packages/idei/usim/routes/design.php` is loaded by `UsimServiceProvider` **only** when `$this->app->environment(['local', 'testing'])`. Routes do not exist (`404`) in `production`/`staging`.
2. **Loopback & token guard**: `EnsureLocalDesignSession` protects `GET /design` and `/_usim/design/api/map*` (allowing loopback requests automatically when `DesignOverlayConfig::enabled()`).
3. **Catch-all exclusion**: `routes/web.php` excludes `design` from the `ui.catchall` regex so `GET /design` always resolves to `DesignMapController@show`.
4. **Path traversal guard**: `DesignMapController::openCode()` validates `realpath()` starts inside `base_path()` (`403` otherwise).
5. **Read-only vendor nodes**: Vendor classes (`Idei\Usim\*`) always have `meta.read_only = true` and vendor screens force `meta.editable = false`. Double-click never opens Screen Designer on vendor screens.

## Backend Architecture (`Idei\Usim\Design\Map\*`)
- **`DesignMapScanner`**:
  - Scans `app/` and (when `appDir === null` or explicit 4th constructor arg `$vendorDir` is passed) `vendor/idei/usim/src/` (`packages/idei/usim/src/`) subdirs `Screens`, `Services`, `Persistence`, `Models`, `Http/Requests`, plus `UsimServiceProvider.php` using `nikic/php-parser` (internal vendor `DTOs/` and `Enums/` are intentionally excluded so framework DTOs/styling enums never clutter app contracts or `Summary`).
  - Parses PHP `Enum_` statements (`app/Enums/**/*.php`) extracting `backing_type`, `cases` (`[{name, value, line}]`), and `methods` (`label()`, `options()`, etc.), classifying them as `type: 'enum'` with `folder`/`group_id` metadata and emitting `uses_enum` edges from typed properties, constructor params, PHP attributes (`#[CrudField(type: 'enum', enum: ...)]`), `Rule::enum(...)`, static calls, and `Enum::CASE` references.
  - Extracts property visibility (`public`/`protected`/`private`), full Eloquent Model metadata (`models` catalog: `fqcn`, `name`, `folder`, `ref`, `table`, `service_ref`, `extends`, `implements`, `fillable`, `casts`, `properties`, `methods`, `relations`), and relational ERD metadata (`data_model`: `tables` + `relations`) via `DesignDataModelExtractor` (merging live `Schema::getColumns`/`getIndexes`/`getForeignKeys` with Eloquent Model AST for unmigrated models and pivot tables).
  - Records full class inheritance in `$parsedExtendsMap` (including `abstract` classes) and enforces `inheritsFromScreen()` in `classifyNodeType()` so only concrete subclasses of `Idei\Usim\Screen` are classified as `'screen'` nodes (helpers and `AbstractTableModel` / `/TableModels/` classes are excluded for both `app` and `vendor`).
  - Emits per-node metadata: `origin` (`'app' | 'vendor'`), `folder` (relative subdir below layer root, `''` if root), `group_id` (`"group:{origin}:{type}:{folder}"` or `null`), `is_testing` (`true` when any folder segment matches `testing`), `meta.read_only`, and override cross-links (`meta.vendor_counterpart` / `meta.overridden_by`) when an `app` class shares `(type, folder, short_name)` with a `vendor` class.
  - Emits `extends` edges (including `app` → `vendor` inheritance), constructor dependencies, UIRequest validation links, DTO/Enum usage (`uses_dto`, `uses_enum`), navigation targets (`showInto`, `openModal`, `closeModalAndNavigate`), ServiceProvider bindings (`bind`, `bindIf`, `singleton`, `scoped`, `alias`), and Data Store edges.
  - Only `origin === 'app'` classes and active `config('usim.repositories')` bindings flip `hasDefaultDb` / `hasFileStore` / `hasSessionStore` / `hasMemoryStore` flags (unused vendor repository implementations never emit phantom Data Stores). Parallel `$hasApp*` and `$usimRepoHasAppTarget` flags annotate `provider:usim_repositories` and built-in datastores (`datastore:db:default`, `datastore:store:{files,session,memory}`) with `meta.synthetic = true` and `meta.vendor_only = true|false` while keeping `origin: 'app'`.
  - Wires virtual node `provider:usim_repositories` directly to the active concrete vendor repository classes via `USIM_REPO_MAP` (`languages`, `translations`, `units`, `permissions`, `roles`, `users`, `invitations`, `unit_invitations`, `username_reservations`, `devices`, `jobs`).
  - Secondary/legacy DB connections not present in `config('database.connections')` are emitted as separate nodes with `meta.offline = true`.
  - Summary includes all layer counts plus `vendor`, `testing`, and `edges`.
- **`DesignMapStore`**:
  - Loads, normalizes, merges, and persists root `usim-map.yaml` (keys sorted on save: `groups`, `nodes`, `edge_labels`, `edge_ports`; `folders` deduplicated case-insensitively and sorted naturally). Supports `ensureFolder()` / `removeFolder()` for CLI `--domain=` synchronization and `--undo` rollback.
  - Persists `version`, `viewport`, `view` (defaulting `vendor_mode` to `'hidden'`), `folders` (reusable StudlyCase folder/domain names without creating empty directories in `app/`), `groups`, `nodes`, `edge_labels`, `edge_ports` (validated against the 8 port IDs: `top-1`, `top-2`, `right-1`, `right-2`, `bottom-1`, `bottom-2`, `left-1`, `left-2`), `manual_edges`, and `manual_stores`.
  - `mergeWithGraph()` returns `models`, `data_model`, `folders`, and `edge_ports`, and attaches `source_port` / `target_port` onto matching auto and manual edges.
- **`DesignMapScaffolder`**:
  - Handles `kind`: `screen`, `crud`, `extend`, `dto`, `enum`, `request`, `service`, `repository`.
  - Delegates `screen`, `crud`, `extend`, `dto`, `enum`, and `request` to Artisan (`usim:screen`, `usim:crud`, `usim:extend`, `usim:dto`, `usim:enum`, `usim:request`), with isolated direct file rendering for `enum` via `EnumScaffoldRenderer` + `stubs/scaffolding/enum.php.stub` when `$appDir` is provided in tests.
  - Writes standalone PSR-4 `service` and `repository` (+ interface) directly for `eloquent` (with optional legacy DB `$connection`), `file`, `session`, and `memory`.
  - `availableExtendTargets()` delegates to `UsimExtendScaffoldCommand::supportedTargets()`, which combines built-in `'user'`, `'auth'`, `'auth:*'`, `'screen:<RelativePath>'` (with optional `--with-service`), and any extra targets configured in `config('usim.extend.targets', [])`.
- **`DesignMapController`**:
  - `GET /design` → `show()` renders `usim::design-map` with `apiBase`, `studioUrl`, `csrfToken`, and `extendTargets`.
  - `GET /_usim/design/api/map` → `graph()` returns merged `{ nodes, edges, viewport, view, folders, groups, summary, map_file, has_saved_map }`.
  - `POST /_usim/design/api/map/layout` → `saveLayout()` writes `viewport`, `view`, `folders`, `groups`, `nodes`, `edge_labels`, `edge_ports`, `manual_edges`, `manual_stores` to `usim-map.yaml`.
  - `POST /_usim/design/api/map/open-code` → `openCode()` accepts `{ file, method?, property?, line? }`, validates paths via `DesignScreenCatalog::extractRelativePath()` (Windows case-insensitive safe), resolves location via `DesignCodeLocator` (supports both `Class_` and `Enum_`), and opens via `DesignEditorLinker::open()` (`auto` remote-CLI → local CLI preset via `PATH`/`PATHEXT` → URL deep-link / clipboard fallback).
  - `POST /_usim/design/api/map/scaffold` → `scaffold()` accepts `{ kind, params }`, schedules best-effort `octane:reload` when `LARAVEL_OCTANE` is active, and returns refreshed `graph`.

## `usim-map.yaml` Schema Example
```yaml
version: 1
viewport:
  x: 40
  y: 40
  zoom: 0.85
view:
  vendor_mode: hidden       # hidden | referenced | all (default: hidden)
  group_by_folder: true
  show_testing: false
  spotlight: true
folders:
  - Catalog
  - Editorial
groups:
  'group:app:screen:Auth':
    collapsed: true
    x: 60
    y: 80
  'group:app:service:Auth':
    collapsed: false
nodes:
  'screen:App\UI\Screens\Auth\Login':
    x: 80
    y: 120
edge_labels:
  'auto:screen:App\UI\Screens\Auth\Login-->service:App\Services\Auth\LoginService:calls': authenticates
manual_edges:
  - id: 'manual:1798190000000'
    from: 'service:App\Services\Auth\LoginService'
    to: 'datastore:manual:legacy_erp_1798190000000'
    label: 'syncs identity'
    kind: manual
manual_stores:
  - id: 'datastore:manual:legacy_erp_1798190000000'
    label: 'Legacy ERP DB'
    subtitle: 'legacy_erp'
    store_kind: database
    connection: legacy_erp
    offline: true
    ephemeral: false
    x: 1940
    y: 480
```

## Frontend Graph Engine (`window.UsimDesignMapGraph`)
Located in `packages/idei/usim/resources/assets/js/design-map.js` (published to `public/vendor/idei/usim/js/design-map.js`) and styled by `design-map.css` (published to `public/vendor/idei/usim/css/design-map.css`):
- **Perspectives** (`localStorage` key `usim_dm_perspective`): `'layered'` (default 5-layer × Feature Swimlanes matrix), `'flow'` (BFS `Screen` navigation/modals), `'slice'` (isolated end-to-end pipeline + bottom DTO/Enum/Provider rail), `'classes'` (UML Class Diagram with 3-compartment class boxes including Eloquent Models, visibility `+`/`#`/`-`, inheritance/association/dependency edges), `'data_model'` (Relational ERD with live DB + Model AST tables, `PK`/`FK`/`UQ`/`IX` badges, `N:1`/`1:1`/`N:M` cardinality edges, `⚙ System Tables` toggle, and ERD Table Inspector), and `'free'` (saved `usim-map.yaml` 2D coordinates).
- `LAYER_DEFINITIONS` — 5 strict execution columns (`screen`, `request`, `service`, `repository`, `datastore`).
- `resolveNodeDomain(node, allNodes, allEdges, options = {})` — assigns feature swimlanes (aligning single-caller driver repositories and data stores; grouping shared ones into `Shared Persistence` / `Shared Infrastructure`). Filters callers by `{ vendorMode, showTesting }` via `isNodeHiddenByVendorMode()` so hidden vendor callers (e.g., `Idei\Usim\Services\Auth\*`) never leak a phantom domain onto shared datastores.
- `isSyntheticVendorOnly(node, allNodes, allEdges, options = {})` — returns `true` for synthetic nodes (`meta.vendor_only === true`, virtual `provider:usim_repositories`, or built-in `datastore:{db:default,store:files|session|memory}`) with no linked non-vendor classes, allowing `Vendor: Hidden` to suppress them cleanly without affecting manual stores or generic test fixtures.
- `pickDefaultSliceDomain(domains)` — explicitly prioritizes `'Core'` when available, otherwise falls back to the first non-shared domain, then `domains[0] || 'Core'`.
- `computeContractsMetadata(allNodes, allEdges, options = {})` — attaches DTOs, Enums, and ServiceProvider bindings (`{ dtos, enums, providers }`) to execution nodes and computes shared DTO lists for edges while excluding vendor DTOs/Enums (`isVendorDto()` / `isVendorEnum()`), hidden testing nodes, and (when `options.vendorMode === 'hidden'`) vendor and synthetic vendor-only providers.
- `isLayerSkipEdge(fromNode, toNode, edge)` — detects direct `screen → repository|datastore` edges bypassing the `service` layer.
- `computeEdgePath(fromNode, toNode, options = {})` — Bezier paths honoring custom card `width`/`height` (used in `free` mode). Preserves legacy 2-arg center-side routing when no port options are passed; delegates to `computePortEdgePath()` when `{ sourcePort, targetPort }` are provided.
- `GRID_SIZE` / `snapToGrid(value, gridSize = 24)` — snaps `Free` mode drags and auto-layout coordinates to the `24px` stage dot grid (synced via `backgroundSize`/`backgroundPosition` in `applyViewportTransform()`, bypassed with `Alt`, toggled via `#dm-toggle-snap` / `localStorage` key `usim_dm_snap_to_grid`).
- `NODE_PORTS` / `getNodePortPosition(node, portId)` / `computePortEdgePath(fromNode, toNode, sourcePortId, targetPortId)` / `assignEdgePorts(displayNodes, displayEdges, portOverrides = {})` — 8 uniform ports (`top-1`, `top-2`, `right-1`, `right-2`, `bottom-1`, `bottom-2`, `left-1`, `left-2`) with outward-normal cubic Bézier tangents, orientation-aware & overflow-aware distribution, pinned `edge_ports` overrides from `usim-map.yaml` / Inspector, and `.usim-dm-node-port` handles for hover/connect mode.
- `computeSliceAuxCardHeight(itemCount, hasFooter = false)` — computes dynamic card heights for Vertical Slice DTO and Provider cards (`min 128px`, preventing flex text clipping alongside `flex-shrink: 0` in CSS).
- `saveMapLayout({ silent })` / `flushPendingSave()` — debounced auto-save (`700ms`) with serialized in-flight writes, sticky-right topbar save status (`#dm-save-status`), `beforeunload` guard, `state.freeViewport` preservation across perspective switches, and `state.manualStores` coordinate sync.
- `computeOrthogonalEdgePath(fromNode, toNode, options = {})` — rounded-corner stepped Manhattan routing for forward, same-column, and backward edges (used in structured views). Supports `bypassY` / `gutterOffset` (upper bypass corridor for forward skip-column edges so lines clear intermediate cards) and `auxLaneY` (vertical staggered connectors between upper slice cards and bottom panels).
- `computeLayeredMatrixLayout(nodes, edges, options = {})` — aligns 5 execution columns across collapsible horizontal Feature Swimlanes (forwarding `{ vendorMode, showTesting }`), hides `dto`/`provider` nodes into badges/Inspector, reserves a lane corridor for intra-lane forward skip-column edges, excludes `navigates`/`modal` screen edges, flags layer skips, and emits ambient/intra-lane metadata.
- `computeUserFlowLayout(nodes, edges, options = {})` — keeps only `screen` nodes and `navigates`/`modal` edges layered by BFS depth from `inDeg === 0` roots (+ *Standalone Screens* band).
- `computeVerticalSliceLayout(allNodes, allEdges, target, options = {})` — isolates a Screen or Feature domain's bidirectional transitive execution pipeline (respecting `{ vendorMode, showTesting }` and hiding synthetic vendor-only nodes), attaches connected `dto`/`enum`/`provider` nodes (including transitive `DTO → Enum` references), reserves an upper bypass corridor for skip-column edges, splits bottom items into conditional `contractsPanels` (`dto` with `sliceFields` + ordered `sliceUsers` footer, `enum` with `sliceCases` + `sliceUsers`, `provider` with filtered `Interface → Implementation` `sliceBindings`; union `contractsRail` kept for `fitToView()`), and assigns staggered `auxLaneY` values to auxiliary edges.
- **Folder, Enum, CRUD Field Builder & UML/ERD helpers (`v5.4.3`–`v5.5.0+`)**: `normalizeFolderName`, `findSimilarFolder`, `collectAvailableFolders`, `composeArtifactName`, `buildArtifactPreview`, `slugifyEnumCase`, `suggestEnumValue`, `CRUD_FIELD_TYPE_GROUPS`, `CRUD_IMAGE_ASPECT_PRESETS`, `CRUD_PATTERN_PRESETS`, `getCrudFieldTypeCapabilities`, `suggestFieldTypeFromName`, `suggestRelationFieldName`, `serializeCrudFieldRow`, `serializeCrudFieldsSpec`, `computeClassDiagramLayout(nodes, edges, models, options)`, and `computeDataModelLayout(dataModel, options)`.
- `filterGraph(nodes, edges, activeLayers, searchTerm, options = {})` — always drops vendor DTOs (`isVendorDto()`), drops synthetic vendor-only nodes in `vendorMode === 'hidden'`, enforces `vendorMode` (`'hidden' | 'referenced' | 'all'`, where `'referenced'` excludes `type === 'datastore'` as a reference trigger), and applies `showTesting`.
- `buildDisplayGraph(nodes, edges, options = {})` — groups nodes with non-empty `folder` + `group_id` into 1-level UML packages; auto-collapses folders with `>= autoCollapseMin` (`2`) members by default; suppresses internal edges and bundles cross-boundary edges with count labels (`calls (3)`) and `underlyingEdges`.
- `computeFocusSet(selectedNodeId, selectedGroupId, displayNodes, displayEdges, groups, options = {})` — 1-hop Spotlight by default; when `{ transitive: true }` is passed, runs bidirectional BFS returning `upstreamNodeIds`, `downstreamNodeIds`, `upstreamEdgeIds`, and `downstreamEdgeIds` (used for both click selection and zero-rerender hover spotlight).
- `applyAutoLayout(nodes, options = {})` — preserves 1-arg legacy column layout; with `{ groupByFolder: true }`, arranges columns cleanly by package (2-column mini-grid for expanded groups with `>= 4` members).
- **Vertical Slice panels, links & banner**: `ensureValidSliceTarget()` revalidates `state.sliceTarget` (and clears hidden `state.selectedNodeId`) when switching perspectives or toggling `vendor_mode`/`show_testing`. Auxiliary DTO/Provider edges are hidden by default (`is-perspective-slice:not(.is-show-dto-links)`) and revealed dynamically on hover/click of DTO/Provider cards or `📦 N DTO` / `🔌 N DI` pills (`.is-dto-revealed` / `.is-focused`), plus a `📦 Show DTO links` banner toggle (`#dm-slice-dto-links-toggle`). The Slice banner displays plain-language counts (`classes · DTOs · providers · links`) and an `L → R` legend tooltip.
- **Resizable panels & editor URL bridge**: left/right sidebars resize via `--usim-dm-left-w`/`--usim-dm-right-w` (`localStorage` keys `usim_dm_left_w`/`usim_dm_right_w`, double-click reset), `openCode` displays an interactive `Launching <scheme>://…` toast on `url` fallback, and a same-origin `message` listener handles `usim:open-editor-url` forwarded from `#dm-designer-frame`.
- **Non-deselecting pan**: viewport drag (`> 4px`) from empty background, over cards in structured views, or via middle mouse button preserves active selection; plain background click (`≤ 4px`) or `Esc` clears selection.
- **Semantic Zoom (LOD)** classes applied to `#dm-world`: `is-lod-low` (`zoom < 0.58`, hides subtitles and edge labels), `is-lod-far` (`zoom < 0.35`, hides headers/tabs/counts).

## AI Guardrails & Extensibility
- **Registering future on-demand `usim:extend` targets** (e.g., `notifications`, `quests`, `activities`) in `config/usim.php`:
  ```php
  'extend' => [
      'targets' => [
          'notifications' => [
              'label' => 'User Notifications',
              'description' => 'Per-user notification inbox, DTO, repo, service & screen.',
              'default_fields' => 'title:string,body:text,read_at:datetime?',
              'supports_admin_crud' => true,
              'supports_onboarding' => false,
              'available' => true,
          ],
          'activities' => [
              'label' => 'Activity Log',
              'description' => 'Per-user activity stream and timeline screen.',
              'default_fields' => 'event:string,context:text?',
              'supports_admin_crud' => false,
              'supports_onboarding' => false,
              'available' => true,
          ],
      ],
  ],
  ```
- **Asset sync rule**: whenever editing `packages/idei/usim/resources/assets/{js,css}/design-map.*`, always copy to `public/vendor/idei/usim/{js,css}/` and verify empty `diff -q`.
- **Octane / RoadRunner**: PHP changes under `src/Design/Map/` or `DesignMapController` require restarting `./usim.sh` (or `octane:reload`); `scaffold` automatically requests `octane:reload` on terminating.
- **No DB writes during scan**: `DesignMapScanner` uses `Schema::getTableListing()` inside a `try/catch` only when `appDir === null` and never mutates the database or calls `t()`.
- **Testing**: pass a temp `$vendorDir` as the 4th argument of `new DesignMapScanner($fs, $tmpApp, null, $tmpVendor)` for isolated unit tests; back up and restore `base_path('usim-map.yaml')` in feature tests.
