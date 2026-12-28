# USIM Layout Studio & In-App Overlay (`usim:design`) — AI Technical Reference (`v4.6.0`–`v4.8.0+`)

## Overview
`php artisan usim:design` launches a **local-only visual IDE** (`/_usim/design`) for declarative `.layout.yaml` USIM screens. It uses USIM's authentic server-side `LayoutOrchestrator` + frontend `UIRenderer` for true WYSIWYG rendering without any Vite/NPM build requirement.

## CLI Signatures
```bash
php artisan usim:design [screen] [--new] [--type=basic] [--visibility=public] [--layout=] [--slots=] [--request] [--i18n] [--list] [--vendor] [--url=] [--port=] [--no-open] [--no-serve] [--undo] [--dry-run] [--force]
```
- Automatically probes local HTTP `host:port` targets and reuses any active server (e.g. Octane / `./usim.sh`); if nothing is listening and `--no-serve` is not set (outside `testing`), spawns a temporary `php artisan serve` process until `Ctrl+C`.
- `--new`: delegates to `usim:screen --yaml --discover` (forwarding `--type`, `--visibility`, `--layout`, `--slots`, `--request`, `--i18n`, `--force`, `--dry-run`) and immediately opens the scaffolded screen in Studio.
- `--list` (`--vendor`): lists app `.layout.yaml` screens (and optionally read-only built-in package screens) with linked `UIRequest`.
- `--undo` (`--dry-run`, `--force`): LIFO rollback backed by `DesignHistoryManager` (`.usim-design-history.json`) + `ScaffoldUndoRunner`.

## Security Model (Triple Guard)
1. `UsimServiceProvider::boot()` loads `packages/idei/usim/routes/design.php` **strictly** when `$this->app->environment(['local', 'testing'])`. Routes do not exist in `production`/`staging`.
2. `EnsureLocalDesignSession` middleware enforces: `local|testing` env + loopback/private local IP (`DesignSessionManager::isLoopbackRequest()`) + valid ephemeral 4h SHA-256 token (`storage/framework/usim-design-session.json`, `0600`) via `?token=`, `X-USIM-Design-Token`, or `HttpOnly; SameSite=Strict` cookie `usim_design_token`.
3. Built-in `Idei\Usim\Screens\*` screens are read-only (`editable: false`); `DesignSaveOrchestrator::save()` rejects writes to non-editable screens. Clicking **`✨ Extend in App`** (`#ds-extend-screen-btn`, `POST /_usim/design/api/extend-screen`) scaffolds an inheritance-based override under `app/UI/Screens/` via `VendorScreenExtendGenerator` (`usim:extend`).

## Backend Architecture (`Idei\Usim\Design\*`)
- `DesignEditorLinker`: builds IDE deep-link URLs (`vscode`, `vscode-insiders`, `cursor`, `windsurf`, `antigravity`, `phpstorm`, `idea`, `sublime`, or custom `USIM_EDITOR_URL_TEMPLATE`) with `USIM_EDITOR_PATH_MAP` support. `open()` defaults to `auto` mode: first tries `detectRemoteCli()` (locating VS Code `remote-cli/code` + a live `/tmp/vscode-ipc-*.sock` socket) inside devcontainers / Remote-SSH / WSL; when no remote session is active, resolves the local CLI preset matching `USIM_EDITOR` (`code`, `code-insiders`, `cursor`, `windsurf`, `antigravity`, `phpstorm`, `idea`, `subl`) via `ExecutableFinder` (handling Windows `PATH`/`PATHEXT`) and executes it via `Process` argv arrays without shell splitting; falls back to deep-link URLs only when the CLI is absent or fails (returning `opened_via: 'url'` so the frontend renders an interactive `Launching <scheme>://…` toast with `Open in IDE` link + `Copy path`, forwarding `usim:open-editor-url` via same-origin `postMessage` when embedded in `#dm-designer-frame`), or returns `opened_via: 'none'` on remote-CLI failure so the frontend copies `file:line`. `runShellCli()` quotes compound `{path}:{line}:{column}` and `{path}:{line}` placeholders as a single argument. Supports explicit `USIM_EDITOR_OPEN_MODE=url|cli` and `USIM_EDITOR_REMOTE_CLI`.
- `DesignCodeLocator`: AST-based 1-based `{file, line, column}` locator for Screen PHP properties, `onXxx()` methods, class declarations, linked `UIRequest` `rules()`/`$map` entries, and YAML nodes.
- `DesignOverlayConfig`: typed access to `config('usim.design')` (`overlay`, `editor`, `editor_url_template`, `editor_path_map`, `editor_open_mode`, `editor_cli`); automatically enabled when `APP_ENV=local` and never outside `local|testing`.
- `DesignSessionManager`: ephemeral token generation, SHA-256 verification, cookie/header extraction, loopback check.
- `DesignScreenCatalog`: discovers `app/UI/Screens/**/*.layout.yaml` (and optional vendor screens), extracts PHP properties/methods via `nikic/php-parser`, resolves linked `UIRequest` via `FieldTargetContextResolver` (which also resolves `App\UI\Requests\*` overrides by convention for extended vendor screens).
- `DesignAssetCatalog`: discovers local image assets in `public/images/**` and (when configured) a node's `storage` directory on `usim.upload_disk` for the Inspector `image_src` combobox.
- `DesignComponentPalette`: authoritative catalog of 14 draggable widgets (`container`, `grid_row`, `input`, `textarea`, `select`, `checkbox`, `rich_text`, `uploader`, `button`, `new_label`, `image`, `item_list`, `table`, `card_grid`) with prefixes, defaults, and Property Inspector schemas.
- `LayoutAstNormalizer`: bidirectional `.layout.yaml` ↔ normalized AST (`root` + `slots` + preserved `i18n`/`refresh`/`timers`), clean canonical YAML serializer, and `flattenNodes()`.
- `DesignPreviewCompiler`: mounts AST children on a preview `Container`, runs `LayoutOrchestrator::createDefault()`, strips live side-effects (`service`, `timers`, `refresh`), seeds sample `ItemList` items, stamps `data_attributes` (`design-uid`, `design-type`, `design-name`, `design-container`, `design-root`, `design-hidden`), and supports `isolateIds: true` (`900000000+` remapping) for in-app overlay previews without colliding with the live Screen's IDs.
- `ScreenSnapshotManager::buildRootContainer()` emits `data_attributes['usim-screen']` (`data-usim-screen="<FQCN>"`) when `DesignOverlayConfig::enabled()` so the overlay detects live Screens and modals.
- `DesignPhpSynchronizer`: inheritance-aware (`ReflectionClass`) AST inspector (`nikic/php-parser`) for Screen PHP that injects missing `use` imports, `protected <Component> $<name>;` properties, and `public function on<Action>(array $params = []): void` stubs for new buttons, safely detects orphaned `UIElement` properties (removing unused ones + orphaned `use` imports when enabled, and warning about method-referenced ones), and patches linked `UIRequest` (`$map`, `rules()`, `attributes()`) for new editable inputs.
- `DesignTranslationCatalog`: reads/indexes `lang/{locale}/` PHP files directly via `PhpArrayFileExporter::load(..., fresh: true)` (with read-only fallback to package `packages/idei/usim/lang/{locale}/` for vendor-first keys, never registering missing keys in DB), resolves keys & target files, scans usage across layouts and `app/**/*.php`, suggests conflict-free relative keys, applies draft literals to preview AST copies without mutating the global translator, and reports diffs/placeholder/plural warnings. Also supports `i18n: auto` screens via `isAutoI18n()` and `autoKeysForAst()` (reusing `TranslationAutoHydrator::schemaForComponentClass()`, `candidatePathsForAttribute()`, and `resolveMatchingRelativePath()`), including auto-hydrated keys in `entriesForAst()`, `buildUsageIndex()`, and `applyDraftTexts()` / `applyDraftsToNode()` so omitted YAML props display full per-locale editors and live draft previews.
- `DesignLangPatcher`: validates locales/key conflicts (refusing scalar intermediates and paths outside `lang/`) and builds atomic `{path => phpSource}` writes using `PhpArrayFileExporter` (`load(..., fresh: true)`).
- `DesignDiffGenerator`: LCS line-level unified diff between disk YAML and draft YAML.
- `DesignHistoryManager` & `DesignSaveOrchestrator`: validates unique PHP identifier names, captures file snapshots, writes atomically, runs `invalidatePhpCaches()` (`clearstatcache(true, $path)`, `opcache_invalidate($path, true)`, and resetting Laravel translator's loaded lines via `$translator->setLoaded([])`) on both `save()` and `undoLast()`, flushes UI cache, and supports LIFO `undoLast()`. `PhpArrayFileExporter::write()` and `DesignStudioController::codeTarget()` also invalidate stat/OPcache on modified PHP files.

## HTTP API (`/_usim/design`)
- `GET /_usim/design` → `usim::design` Blade shell (`window.USIM_DISABLE_AUTO_BOOT = true` prevents `ui-renderer.js` auto-fetching `/api/ui/*`).
- `GET /_usim/design/api/screens?include_vendor=0|1`
- `POST /_usim/design/api/screens` (`name`, `type`, `visibility`, `layout`, `slots`, `request`, `i18n`, `force`) → scaffolds via `usim:screen --yaml --discover` and returns `201 { created, screen, url, worker_reload }`.
- `POST /_usim/design/api/extend-screen` (`screen`, `with_service`) → extends a read-only vendor screen into `app/UI/Screens/` via `usim:extend` (`VendorScreenExtendGenerator`) and returns `{ extended, screen, files, message, worker_reload }`.
- `GET /_usim/design/api/document?screen=<id>&slot=main&show_hidden=1&isolate_ids=0|1` → includes `i18n: { prefix, locales, active_locale, translatable_props, auto_mode, auto_keys, entries }`.
- `GET /_usim/design/api/assets/images?storage=<optional-dir>` → `{ images: [{ value, preview_url, label, source }] }`.
- `POST /_usim/design/api/preview` (`screen`, `ast`, `slot`, `show_hidden`, `isolate_ids`, `locale`, `translations`) → `preview_ui`, `yaml`, `diff`, `validation_errors`, `sync_plan`, `translation_changes`, `translation_warnings`.
- `POST /_usim/design/api/save` (`screen`, `ast`, `sync_php_properties`, `sync_php_handlers`, `sync_remove_orphaned_properties`, `sync_ui_request`, `translations`) → `saved`, `history_id`, `updated_files`, `yaml`, `worker_reload`.
- `POST /_usim/design/api/translations/lookup` (`screen`, `keys`) → `{ entries }`.
- `POST /_usim/design/api/translations/suggest-key` (`screen`, `component`, `prop`, `text`) → `{ relative, full_key, entry }`.
- `POST /_usim/design/api/code-target` (`screen`, `target`: `handler|property|request_rule|yaml|screen`, `component`, `action`, `create_if_missing`) → `{ file, relative_file, line, column, editor_url, created, opened_via, open_url, remote_session, worker_reload }`.
- `POST /_usim/design/api/undo` (`force`) → LIFO revert.

## Frontend Engine
- `packages/idei/usim/resources/assets/js/design-studio.js` exposes pure AST helper `window.UsimDesignAst` (`createNodeFromPalette`, `insertNode`, `moveNode`, `reorderNodeByOffset`, `duplicateNode`, `removeNode`, `updateNodeProp`, `updateNodeGrid`, `renameNode`, `addSlot`, `removeSlot`) tested by `tests/js/design-studio.test.mjs`, and mountable controller `window.UsimDesignStudio.mount(boot)` (auto-booted on `/_usim/design` unless `window.USIM_DESIGN_BOOT.manual` is set). Supports `AbortController` teardown, sequenced `/preview` requests (`previewSeq` + `cancelPendingPreview()` aborting stale out-of-order responses), `commitActiveInspectorInput()` before Diff modal / `Ctrl+S` / `performSave()`, post-save `await refreshPreviewNow()`, delegated capture-phase canvas interaction (blocking live actions), double-click/context-menu/Inspector code jumps (with `Launching <scheme>://…` interactive toast on `url` fallback and `usim:open-editor-url` `postMessage` forwarding inside iframes), `i18n: auto` Inspector fallback (`auto` badge, `+ Bind translation key`, inline `F2` draft editing), resizable side panels (`--usim-ds-left-w`/`--usim-ds-right-w`, `localStorage` persistence, double-click reset), clearing `undoStack`/`redoStack` on save, `confirm()` before disk rollback, and overlay mode (`mode: 'overlay'`, `isolateIds: true`).
- `packages/idei/usim/resources/assets/js/design-overlay.js` + `design-overlay.css` (injected by `app.blade.php` strictly when `DesignOverlayConfig::enabled()`) add the floating `⚡ Design` button (`Alt+Shift+D`), detect live `[data-usim-screen]` roots (prioritizing visible modals), swap child nodes into a saved `DocumentFragment` during editing, clearly label disk rollback as `⟲ Rollback`, and dock the designer drawer on the right.

## Quick Examples for AI Assistants
- **Scaffold a new declarative screen and open it in Studio**:
  ```bash
  php artisan usim:design Orders/OrderSummary --new --type=workspace --visibility=authenticated --request --i18n --no-open --no-serve
  ```
- **Recommended local `.env` overrides for devcontainers / Remote-SSH**:
  ```env
  USIM_DESIGN_OVERLAY=true
  USIM_EDITOR=vscode
  USIM_EDITOR_OPEN_MODE=auto
  ```
- **i18n Guardrail**: NEVER call `t()` or `UsimTranslator::get()` to inspect translation keys inside design tools (it triggers `registerMissingKey` DB inserts); always read/write `lang/` PHP arrays via `DesignTranslationCatalog` and `DesignLangPatcher`.
- **Architecture Map companion**: for the full-app 2D graph at `/design` (`usim-map.yaml`, UML packages, vendor visibility modes, and extensible `usim:extend`), see `USIM_ARCHITECTURE_MAP_AI_REFERENCE.md`.
