# USIM Layout Studio (`usim:design`) — AI Technical Reference (`v4.6.0+`)

## Overview
`php artisan usim:design` launches a **local-only visual IDE** (`/_usim/design`) for declarative `.layout.yaml` USIM screens. It uses USIM's authentic server-side `LayoutOrchestrator` + frontend `UIRenderer` for true WYSIWYG rendering without any Vite/NPM build requirement.

## CLI Signatures
```bash
php artisan usim:design [screen] [--list] [--vendor] [--url=] [--port=] [--no-open] [--no-serve] [--undo] [--dry-run] [--force]
```
- Automatically probes local HTTP `host:port` targets and reuses any active server (e.g. Octane / `./usim.sh`); if nothing is listening and `--no-serve` is not set (outside `testing`), spawns a temporary `php artisan serve` process until `Ctrl+C`.
- `--list` (`--vendor`): lists app `.layout.yaml` screens (and optionally read-only built-in package screens) with linked `UIRequest`.
- `--undo` (`--dry-run`, `--force`): LIFO rollback backed by `DesignHistoryManager` (`.usim-design-history.json`) + `ScaffoldUndoRunner`.

## Security Model (Triple Guard)
1. `UsimServiceProvider::boot()` loads `packages/idei/usim/routes/design.php` **strictly** when `$this->app->environment(['local', 'testing'])`. Routes do not exist in `production`/`staging`.
2. `EnsureLocalDesignSession` middleware enforces: `local|testing` env + loopback/private local IP (`DesignSessionManager::isLoopbackRequest()`) + valid ephemeral 4h SHA-256 token (`storage/framework/usim-design-session.json`, `0600`) via `?token=`, `X-USIM-Design-Token`, or `HttpOnly; SameSite=Strict` cookie `usim_design_token`.
3. Built-in `Idei\Usim\Screens\*` screens are read-only (`editable: false`); `DesignSaveOrchestrator::save()` rejects writes to non-editable screens.

## Backend Architecture (`Idei\Usim\Design\*`)
- `DesignSessionManager`: ephemeral token generation, SHA-256 verification, cookie/header extraction, loopback check.
- `DesignScreenCatalog`: discovers `app/UI/Screens/**/*.layout.yaml` (and optional vendor screens), extracts PHP properties/methods via `nikic/php-parser`, resolves linked `UIRequest` via `FieldTargetContextResolver`.
- `DesignAssetCatalog`: discovers local image assets in `public/images/**` and (when configured) a node's `storage` directory on `usim.upload_disk` for the Inspector `image_src` combobox.
- `DesignComponentPalette`: authoritative catalog of 14 draggable widgets (`container`, `grid_row`, `input`, `textarea`, `select`, `checkbox`, `rich_text`, `uploader`, `button`, `new_label`, `image`, `item_list`, `table`, `card_grid`) with prefixes, defaults, and Property Inspector schemas.
- `LayoutAstNormalizer`: bidirectional `.layout.yaml` ↔ normalized AST (`root` + `slots` + preserved `i18n`/`refresh`/`timers`), clean canonical YAML serializer, and `flattenNodes()`.
- `DesignPreviewCompiler`: mounts AST children on a preview `Container`, runs `LayoutOrchestrator::createDefault()`, strips live side-effects (`service`, `timers`, `refresh`), seeds sample `ItemList` items, and stamps `data_attributes` (`design-uid`, `design-type`, `design-name`, `design-container`, `design-root`, `design-hidden`).
- `DesignPhpSynchronizer`: AST-inspects Screen PHP (`nikic/php-parser`) to inject missing `use` imports, `protected <Component> $<name>;` properties, and `public function on<Action>(array $params = []): void` stubs for new buttons, safely detect orphaned `UIElement` properties (removing unused ones + orphaned `use` imports when enabled, and warning about method-referenced ones), and patch linked `UIRequest` (`$map`, `rules()`, `attributes()`) for new editable inputs.
- `DesignDiffGenerator`: LCS line-level unified diff between disk YAML and draft YAML.
- `DesignHistoryManager` & `DesignSaveOrchestrator`: validates unique PHP identifier names, captures file snapshots, writes atomically, flushes UI cache, and supports LIFO `undoLast()`.

## HTTP API (`/_usim/design`)
- `GET /_usim/design` → `usim::design` Blade shell (`window.USIM_DISABLE_AUTO_BOOT = true` prevents `ui-renderer.js` auto-fetching `/api/ui/*`).
- `GET /_usim/design/api/screens?include_vendor=0|1`
- `GET /_usim/design/api/document?screen=<id>&slot=main&show_hidden=1`
- `GET /_usim/design/api/assets/images?storage=<optional-dir>` → `{ images: [{ value, preview_url, label, source }] }`.
- `POST /_usim/design/api/preview` (`screen`, `ast`, `slot`, `show_hidden`) → `preview_ui`, `yaml`, `diff`, `validation_errors`, `sync_plan`.
- `POST /_usim/design/api/save` (`screen`, `ast`, `sync_php_properties`, `sync_php_handlers`, `sync_remove_orphaned_properties`, `sync_ui_request`) → `saved`, `history_id`, `updated_files`, `yaml`.
- `POST /_usim/design/api/undo` (`force`) → LIFO revert.

## Frontend Engine
- `packages/idei/usim/resources/assets/js/design-studio.js` exposes pure AST helper `window.UsimDesignAst` (`createNodeFromPalette`, `insertNode`, `moveNode`, `reorderNodeByOffset`, `duplicateNode`, `removeNode`, `updateNodeProp`, `updateNodeGrid`, `renameNode`, `addSlot`, `removeSlot`) tested by `tests/js/design-studio.test.mjs`, plus the 3-pane IDE controller (Palette/Outline, WYSIWYG Canvas with structured `before`/`after`/`inside` drag-drop, Viewport switcher, Contextual Inspector, YAML Diff & Sync modal).
