# USIM Unified Layouts, Workbench Shell, Split Panes, NavTree & StatusBar — AI Technical Reference

> **Target audience:** AI coding assistants (LLMs) and framework developers.  
> **Scope:** Authoritative contract for USIM's unified layout engine (`AbstractLayout` + `.layout.yaml`), `WorkbenchLayout`, `MainLayout`, `NavTree`, `Split`, `right_panel`, `StatusBar`, `guest_layout`, and standalone/kiosk screens (`$layout = null`).

---

## 1. Unified Layout Architecture

USIM uses **one unified layout mechanism** for both internal Screen containers and full-page application shells:

- Every page layout extends `Idei\Usim\Layout\AbstractLayout` (which extends `Idei\Usim\Screen` and implements `Idei\Usim\Layout\LayoutInterface`).
- **Built-in Package Layouts & Shell Fallbacks (Do NOT recreate from scratch):** USIM ships ready-to-use layouts and Workbench shell fallbacks directly in the package:
  - `Idei\Usim\Layout\WorkbenchLayout` (with sibling `workbench-layout.layout.yaml`) — VS Code-style Workbench shell (`sidebar`, `left_panel`, `top_bar`, `main`, `bottom_panel`, `right_panel`, `status_bar`).
  - `Idei\Usim\Layout\MainLayout` — classic top-bar shell (`top_menu` / `menu`, `main` / `content`).
  - `Idei\Usim\Screens\SidebarMenu`, `Idei\Usim\Screens\SidebarSubmenuPanel`, and `Idei\Usim\Screens\StatusBar` — automatically resolved via `Screen::resolveShellScreenClass()` whenever `App\UI\Screens\SidebarMenu` or `StatusBar` are not present in a consuming app. They render crisp SVG icons (`bolt`, `home`, `user`, `settings`, `sun`, `moon`, `info`, `logout`) and populate navigation from `App\UI\Navigation\Menus\MainMenu` when present or `Idei\Usim\Navigation\AutoDiscoveredMenuProvider` (permission-aware screen auto-discovery; screens may opt out with `public static bool $showInMenu = false;`).
  - `php artisan usim:install` keeps the Workbench shell **Vendor-First (Zero-Copy)** (since `v3.2.0`), scaffolding only app entry points (`App\UI\Navigation\Menus\MainMenu`, `Home`, `Menu`, `Registered`, and `Auth/*`) while serving `WorkbenchLayout`, `MainLayout`, `SidebarMenu`, and `StatusBar` directly from `vendor/idei/usim` so shell upgrades roll out automatically via `composer update` (apps can still create optional overrides in `app/UI/Layouts/` or `app/UI/Screens/`).
- A page layout can be defined:
  1. **Declaratively via a sibling `.layout.yaml` file** (recommended; auto-discovered by `<kebab-class-name>.layout.yaml` walking concrete parent classes so subclasses of `Idei\Usim\Layout\WorkbenchLayout` automatically inherit the package YAML unless overridden, or via `protected static ?string $layoutFile = '...'`, processed by `ContainerLayoutLoader`), OR
  2. **Imperatively via `buildBaseUI(Container $container)` / `startingUI(): Container`** (fully backward compatible, e.g., `MainLayout`).
- `AbstractLayout::callBuildBaseUI()` automatically scans the built tree via `registerSlotsFromTree()` and registers every `Container` carrying `layoutSlot(...)` metadata (including aliases, default `screen`, and `persist_on_navigate`).
- On subsequent requests restored from cache snapshots, `AbstractLayout::postLoadUI()` restores **all** registered slots generically from `$state_slot_map` (`slotName => containerName`).

---

## 2. Layout Resolution Precedence (`Screen::getLayoutClass()` / `Screen::resolveLayoutClass()`)

Resolution follows a **strict 3-tier precedence**:

| Priority | Declaration on `Screen` | Resolved Layout | Typical Usage |
|---|---|---|---|
| **1 (Highest)** | `public static ?string $layout = null;` (or `'none'`) | `null` (no layout, no chrome, no status bar, no reset button) | `KioskScreen`, `DevicePairingScreen`, embedded shell screens (`Menu`, `SidebarMenu`, `StatusBar`), standalone modals |
| **2** | `public static ?string $layout = 'workbench' \| 'main' \| SomeLayout::class;` | Concrete layout class (`'workbench'` / `'main'` resolve `<layoutsNamespace>\*` first, falling back automatically to `Idei\Usim\Layout\WorkbenchLayout` / `MainLayout`) | Screens forcing a specific layout regardless of auth state |
| **3** | `public static ?string $layout = 'default';` *(inherited default)* | If `!Auth::guard('web')->check() && !Auth::guard('device')->check()` and `config('usim.guest_layout')` is non-null → **`guest_layout`**; otherwise → **`default_layout`** (both support aliases and package fallbacks) | Landing pages (`Home`), auth screens, operational screens (`UsersManager`, `TranslateManager`, `Registered`) |

### Interaction with Role-Based `home_screen`
In `config/usim.php`, each role defines `home_screen` and `priority` (e.g., `root`/`admin` → `UsersManager`, `translator` → `TranslateManager`, `member` → `Home`, `registered` → `Registered`, `smart_tv` → `KioskScreen`).
- A **guest** on `/` (`Home`, `$layout = 'default'`) receives `guest_layout` (e.g., `MainLayout`).
- An authenticated **`member`** whose `home_screen` is `Home::class` automatically receives `default_layout` (`WorkbenchLayout`).
- A paired **`smart_tv`** device landing on `KioskScreen` (`$layout = null`) receives **no layout** regardless of `default_layout`.
- Setting `'guest_layout' => null` in `config/usim.php` makes all `'default'` screens use `default_layout` for both guests and authenticated users.

### `Screen::getLayout()` Guardrail
When the active client screen declares `$layout = null` (or `UIStateManager::hasClientActiveLayout()` is `true` with `getClientActiveLayout() === null`), `Screen::getLayout()` returns `null` and **never** instantiates a phantom `default_layout`.

---

## 3. Configuration Keys (`config/usim.php` & `UsimConfig`)

```php
'default_layout' => 'App\\UI\\Layouts\\WorkbenchLayout', // Authenticated / default shell
'guest_layout' => 'App\\UI\\Layouts\\MainLayout',        // Optional guest shell (null = always use default_layout)
'default_menu_screen' => 'App\\UI\\Screens\\Menu',       // Topbar menu slot default ('top_menu' / 'menu')
'default_sidebar_menu_screen' => 'App\\UI\\Screens\\SidebarMenu', // Workbench 'sidebar' slot default
'default_status_bar_screen' => 'App\\UI\\Screens\\StatusBar',     // Workbench 'status_bar' slot default
```

All keys are exposed via `Idei\Usim\Support\UsimConfig`:
- `$usimConfig->defaultLayout` (`string`)
- `$usimConfig->guestLayout` (`?string`)
- `$usimConfig->defaultMenuScreen` (`string`)
- `$usimConfig->defaultSidebarMenuScreen` (`?string`)
- `$usimConfig->defaultStatusBarScreen` (`?string`)

---

## 4. Declarative `.layout.yaml` Schema for Page Layouts & Nested `Split`

`ContainerLayoutLoader` supports two extensions specifically for unified layouts:

### 4.1 Declarative `Split` Panes (`component: split`)
Supported properties on a `Split` node:
- `orientation`: `'horizontal'` | `'vertical'`
- `split_size`: initial first pane size (e.g., `'260px'`, `'72%'`)
- `splitter_size`: divider thickness (e.g., `'6px'`)
- `min_first_size`, `min_second_size`: minimum pane sizes
- `draggable`: `bool`
- `collapsible`: `bool`
- `collapse_target`: `'first'` | `'second'`
- `collapse_size`: size when collapsed (e.g., `'52px'` for VS Code Activity Bar, `'0px'` for hidden right panel)
- `collapsed_panel`: `'first'` | `'second'` | `null` (initial collapsed state)
- `hide_divider_when_collapsed`: `bool` (hides divider completely when collapsed by the server for unused slots while keeping it visible for local user collapse/restore)
- `first` / `second`: pane definitions (each may be a `Container` slot, a nested `grid:`, or a nested `component: split`). Each child is automatically tagged with `data-split-pane="first"` or `"second"` for deterministic DOM routing in `split/index.js`.
- **Divider UX (`split/index.js` & `split/index.css`):** Dividers render as subtle `1px` inset hairline channels with centered three-dot handles (`.ui-split-dot`) instead of solid bars and arrow buttons. Handles start hidden, fade in (`0.2s`) on global `window` mouse movement, and fade out (`0.35s`) after 2 seconds of inactivity (remaining visible on hover, drag, or `:focus-visible`). `UsimSplitComponent::destroy()` cleans up the shared listener, timer, and observers.

### 4.2 Declarative Layout Slots
Any `Container` (top-level grid child or `Split` pane) can declare:
- `layout_slot`: `string|true` — canonical slot name registered on `AbstractLayout` (also sets `data-layout-slot="<name>"` in DOM).
- `slot_aliases`: `list<string>` — alternative slot names (e.g., `[content]` for `main`, `[menu]` for `sidebar`, `[right, inspector]` for `right_panel`).
- `screen`: `class-string<Screen>|string` — optional default Screen to auto-embed into this slot.
- `persist_on_navigate`: `bool` (default `true`) — when `false`, navigating the `main` slot automatically calls `clearSlot($slot, collapse: true)`.

### 4.3 Canonical Example (`app/UI/Layouts/workbench-layout.layout.yaml`)
```yaml
name: workbench_layout
appearance: plain
custom_class: usim-workbench-root
width: 100%
height: 100vh
padding: none

grid:
  cols: [52px, 1fr]
  rows: [1fr, auto]
  gap: none
  padding: none

  children:
    - sidebar_container:
        at: [1, 1]
        layout_slot: sidebar
        slot_aliases: [activity_bar, menu]
        appearance: plain
        width: 52px
        height: 100%

    - split_shell:
        at: [1, 2]
        component: split
        orientation: horizontal
        split_size: 250px
        splitter_size: 6px
        min_first_size: 180px
        min_second_size: 320px
        draggable: true
        collapsible: true
        collapse_target: first
        collapse_size: 0px
        collapsed_panel: first
        hide_divider_when_collapsed: true
        appearance: plain
        width: 100%
        height: 100%
        first:
          name: left_panel_container
          layout_slot: left_panel
          slot_aliases: [left, explorer]
          persist_on_navigate: false
          appearance: subtle
        second:
          name: split_workspace
          component: split
          orientation: horizontal
          split_size: 72%
          splitter_size: 6px
          min_first_size: 320px
          min_second_size: 260px
          draggable: true
          collapsible: true
          collapse_target: second
          collapse_size: 0px
          collapsed_panel: second
          hide_divider_when_collapsed: true
          appearance: plain
          width: 100%
          height: 100%
          first:
            name: center_column_container
            custom_class: usim-workbench-center
            appearance: plain
            width: 100%
            height: 100%
            grid:
              cols: [1fr]
              rows: [auto, 1fr]
              gap: none
              padding: none
              children:
                - top_bar_container:
                    at: [1, 1]
                    layout_slot: top_bar
                    slot_aliases: [header, toolbar]
                    persist_on_navigate: false
                    appearance: plain
                    width: 100%
                    visible: false
                - split_center:
                    at: [2, 1]
                    component: split
                    orientation: vertical
                    split_size: 240px
                    split_size_target: second
                    splitter_size: 6px
                    min_first_size: 200px
                    min_second_size: 120px
                    draggable: true
                    collapsible: true
                    collapse_target: second
                    collapse_size: 0px
                    collapsed_panel: second
                    hide_divider_when_collapsed: true
                    appearance: plain
                    width: 100%
                    height: 100%
                    first:
                      name: content_container
                      layout_slot: main
                      slot_aliases: [content]
                      appearance: plain
                    second:
                      name: bottom_panel_container
                      layout_slot: bottom_panel
                      slot_aliases: [bottom, panel, console, terminal]
                      persist_on_navigate: false
                      appearance: subtle
          second:
            name: right_panel_container
            layout_slot: right_panel
            slot_aliases: [right, inspector]
            persist_on_navigate: false
            appearance: subtle

    - status_bar_container:
        at: [2, 1]
        span: full
        layout_slot: status_bar
        appearance: plain
        width: 100%
```

And the corresponding PHP class is minimal:
```php
namespace App\UI\Layouts;

use Idei\Usim\Layout\AbstractLayout;

class WorkbenchLayout extends AbstractLayout {}
```

---

## 5. Slot Navigation, Automatic Layout Switching & Right Panel API

### 5.1 Main Navigation & Layout Switching (`HandlesNavigation::showInto`)
`UIStateManager` tracks the layout physically mounted in the browser's `#main` via:
- `UIStateManager::setClientActiveLayout(?string $layoutClass)`
- `UIStateManager::getClientActiveLayout(): ?string`
- `UIStateManager::hasClientActiveLayout(): bool`

When `$this->showInto($targetScreen, slot: 'main', ...)` executes:
- **Same layout (`A → A`):** clears only the target slot (`clear_container: <slot_id>`), embeds `$targetScreen`, emits `navigate`, and auto-clears/collapses any auxiliary slot with `persist_on_navigate: false`.
- **Different layout (`A → B`, `A → null`, or `null → A`):** emits `clear_container: 'main'`, resets the layout singleton, renders `$targetScreen` directly into `parent: 'main'` (which mounts the new layout or standalone screen atomically), updates `setClientActiveLayout()`, and emits `navigate` (`slot: 'main'`, `slot_container_id: 'main'`).

### 5.2 Opening & Closing Auxiliary Panels (`top_bar`, `left_panel`, `right_panel`, `bottom_panel`)
Any Screen can mount a secondary Screen (explorer, navigation tree, inspector, console/terminal, AI prompt bar, contextual header) in `top_bar`, `left_panel`, `right_panel`, or `bottom_panel` without blocking the page with a modal:

```php
// Open & auto-expand any auxiliary slot (expands Split from 0px or toggles visibility for non-Split top_bar)
$this->showInto(ProjectExplorer::class, slot: 'left_panel');
$this->showInto(UserInspector::class, slot: 'right_panel', params: ['user_id' => $id]);
$this->showInto(TerminalConsole::class, slot: 'bottom_panel');

// Close & auto-collapse back to 0px / hidden (from host screen OR from inside the panel screen)
$this->closeSlot('left_panel');
$this->closeSlot('right_panel');
$this->closeSlot('bottom_panel');
$this->closeSlot('top_bar');
```

- **Navigation persistence override (`Screen::$persistOnNavigate`):** `top_bar`, `left_panel`, `right_panel`, and `bottom_panel` all declare `persist_on_navigate: false` so contextual panels mounted by a Screen automatically clear and collapse to `0px` (or `visible: false` for `top_bar`) when navigating away in `main`. Persistent shell navigation panels (such as `SidebarSubmenuPanel`) opt in via `public static bool $persistOnNavigate = true;` so browsing submenu items keeps `left_panel` open while still yielding cleanly whenever a Screen mounts its own contextual panel into `left_panel`.

On `AbstractLayout` (`LayoutInterface`):
- `expandSlot(string $slot): bool` — finds owning `Split` and expands it (`[splitId => ['collapsed_panel' => null]]`), OR for non-Split collapsible local slots like `top_bar` sets `visible: true` via `patchComponent()`.
- `collapseSlot(string $slot): bool` — collapses owning `Split` pane, OR for non-Split collapsible local slots like `top_bar` sets `visible: false` via `patchComponent()` (never hides reserved shell slots `main`, `sidebar`, `menu`, `status_bar`).
- `isSlotExpanded(string $slot): bool` — checks Split collapse state or local container visibility.
- `clearSlot(string $slot, bool $collapse = true): bool` — clears slot container, emits `clear_container`, removes active screen, restores default Split size, and optionally collapses owning `Split` or hides `top_bar`.

### 5.3 Declarative Screen Slot Projections (`slots:` in `.layout.yaml`)
A `Screen` can declaratively project its own containers/components (inline, `include:`, or declarative `screen:` Sub-Screens) into slots of the active `AbstractLayout` (`top_bar` [aliases `header`, `toolbar`], `left_panel`, `right_panel`, `bottom_panel` [aliases `bottom`, `panel`, `console`, `terminal`], `status_bar`/`status_bar_center`, `status_bar_left`, `status_bar_right`, or custom layout slots) via a root `slots:` section:

- **Main slot symmetry:** Screens may use root `grid:` OR `slots.main` / `slots.center` (declaring both throws `InvalidArgumentException`).
- **Logical tree vs. DOM portal (`portal_slot` + `portal_target_id`):** Projected portal containers stay inside the host `Screen`'s logical container tree & snapshot cache (preserving `protected` property binding, `i18n: auto`, client hydration, diffs, and direct `UIEventController` routing to the host Screen), while `ui-renderer.js` mounts them into `[data-layout-slot="<slot>"]` / `portal_target_id`.
- **Slot controls:** `open` (default `true`), `size` (temporary Split override supporting both `first` and `second` panes via `Split::splitSizeTarget('first'|'second')`, automatically restored on navigation), `fallback` (`ignore` default → `portal_unmounted: true`, or `inline` / `inline_top` / `inline_bottom`), and `persist_on_navigate` (default `false`).
- **Runtime PHP helpers on `Screen`:** `openSlot(string $slot, ?string $size = null)`, `closeSlot(string $slot, bool $collapse = true, ?bool $clear = null)` (preserves own-portal state on collapse unless `clear: true`), `toggleSlot(string $slot)`, `isSlotOpen(string $slot)`, and `slotContainer(string $slot)`.
- **Non-destructive Activity Bar navigation:** Because `SidebarMenu` opens top-level submenu groups in its own client-side **Flyout Drawer** (`.usim-nav-flyout`, anchored to the right of the Activity Bar), `left_panel` stays 100% dedicated to the active Screen (e.g., Master-Detail lists or explorers) and is never overwritten when browsing global navigation. Legacy apps that opt into `->flyout(false)->onGroupClick('open_menu_group')` retain backwards-compatible `SidebarSubmenuPanel` coexistence in `left_panel`.
- **Multi-slot clearing & atomic diffs:** `UIChangesCollector::add()` accumulates multiple `clear_container` targets in `clear_containers` (handled by `ui-renderer.js`) while preserving `clear_container`, and `UIChangesCollector::patchComponent()` merges incremental Split/StatusBar patches without clobbering initial full-render payloads.

---

## 6. Decoupled Navigation: `MenuBuilder`, Auto-Discovery, `MenuTargetInterface` & `NavTree`

Menu providers (`MainMenu`, `DemosMenuProvider`, `AdminMenuProvider`) implement `MenuProviderInterface` and remain **presentation-agnostic**. From v2.26.0+, `MainMenu` (and its `usim:install` stub) composes `$menu->autoDiscover()` backed by `Idei\Usim\Navigation\AutoDiscoveredMenuProvider` and `config('usim.navigation')` (`UsimConfig::$navigation`), automatically creating permission-aware folder dropdowns/groups (`Catalog`, `Admin`, `Demo`, etc.) whenever the active user can access at least one Screen in the folder. Custom non-Screen actions inside discovered groups attach declaratively via `$menu->extendGroup('<slug>', ...)` (as in `DemosMenuProvider`), `screenShow()` enforces `checkAccess()` automatically, and empty submenus are pruned automatically. See [NAVIGATION_AUTO_DISCOVERY_AI_REFERENCE.md](./NAVIGATION_AUTO_DISCOVERY_AI_REFERENCE.md).

`MenuBuilder` supports two render targets via `Idei\Usim\Navigation\Contracts\MenuTargetInterface`:

| Target Component | Builder Methods | Presentation |
|---|---|---|
| `MenuDropdown` (`type: 'menudropdown'`) | `populate(MenuDropdown)`, `render(?string $id): MenuDropdown` | Dropdown button / floating popover. Supports `->floating(true)` and positions `'bottom-left'`, `'bottom-right'`, `'top-left'`, `'top-right'`, `'right-top'`, `'right-bottom'`. Floating popovers portal to `document.body` with `position: fixed` so they never clip inside `Split` panes (`contain: paint`). |
| `NavTree` (`type: 'navtree'`) | `populateNavTree(NavTree)`, `renderNavTree(?string $id): NavTree` | Vertical sidebar navigation without dropdowns. Submenus render recursively to arbitrary depth as **inline collapsible accordions** (`->accordion(true)`), with active route/screen highlight (`->activeScreen(...)`), `getItems()` / `setItems()`, stable `key` support (`group_key`), and **Activity Bar** mode (`->compact(true)`, `->flyout(true)`) that opens top-level submenu groups in a `0ms` client-side **Flyout Drawer** (`.usim-nav-flyout`) without touching `left_panel`. Auto-upgrades legacy `<= v3.1.1` `on_group_click: 'open_menu_group'` configs unless `->flyout(false)` is set explicitly. |

---

## 7. Workbench Shell Screens

### 7.1 `SidebarMenu` (`Idei\Usim\Screens\SidebarMenu`) & Activity Bar Flyout Drawer
- Declares `public static ?string $layout = null;` and uses `Idei\Usim\Screens\Concerns\HandlesPackageShellActions` (served vendor-first from `vendor/idei/usim`, overridable via `App\UI\Screens\SidebarMenu`).
- **`SidebarMenu` (Fixed `52px` Activity Bar, `.usim-sidebar-shell.usim-activity-bar`):**
  1. Brand header (`.usim-sidebar-brand`) — centered `bolt` SVG icon with app-name tooltip.
  2. Scrollable `NavTree` (`main_menu`) populated from `MainMenu` with `compact(true)`, `flyout(true)`, and `accordion(true)`. Its scroll container (`.usim-sidebar-body`) uses a slim hover-only fade scrollbar (`@property --usim-sidebar-scrollbar-color`).
  3. VS Code-style footer (`.usim-sidebar-footer`):
     - `user_menu` (`MenuDropdown`, `position('right-top')->floating(true)`): centered avatar/icon trigger with tooltip, Profile + Logout (auth) or Login + Register (guest).
     - `settings_menu` (`MenuDropdown`, `position('right-top')->floating(true)`): centered `settings` SVG trigger with theme toggle + Language submenu (`changeLang`) + About.
  - Clicking a top-level submenu group opens a native client-side **Flyout Drawer** (`.usim-nav-flyout`, anchored at `left: 52px` between top and `status_bar`, `z-index: 990`) rendering the group's nested submenu tree recursively with zero server round-trips and without touching `left_panel`. Closes automatically on item click, outside click, `Escape` (restoring trigger focus), or `×`.
- **`SidebarSubmenuPanel` (Legacy / Optional Server-Driven Side Bar):**
  - Retained in `Idei\Usim\Screens\SidebarSubmenuPanel` for backwards compatibility if a custom screen explicitly opts into `->flyout(false)->onGroupClick('open_menu_group')`.

### 7.2 `StatusBar` (`Idei\Usim\Screens\StatusBar`) & Top-Bar `Menu` (`App\UI\Screens\Menu`)
- `StatusBar` declares `public static ?string $layout = null;` and uses `HandlesPackageShellActions` (served vendor-first from `vendor/idei/usim`, overridable via `App\UI\Screens\StatusBar`).
- Structure (`.usim-statusbar-shell`, height `28px`):
  - **Left:** `unit_menu` (`position('top-left')->floating(true)`, styled as blue accent badge `.usim-statusbar-unit`), followed by contextual projection slot **`status_bar_left`** (`status_bar_left_slot`, `persist_on_navigate: false`). Hidden for guests and users without operational units. Switching units updates `UIStateManager::setActiveUnit()`, Spatie team ID, dispatches `UsimEvent('unit_changed')` (which refreshes `SidebarMenu`'s `NavTree`), and navigates to the role's `home_screen`.
  - **Center:** `lbl_status_message` (updated from any Screen via `UsimEvent('status_bar_message', ['text' => ...])`) and contextual projection slot **`status_bar_center`** (`status_bar_center_slot`, aliases `status_bar` / `status_bar_items`, `persist_on_navigate: false`). While a Screen projects components into `status_bar` / `status_bar_center`, `lbl_status_message` is automatically hidden (`visible: false`) and restored when cleared or upon navigation.
  - **Right:** contextual projection slot **`status_bar_right`** (`status_bar_right_slot`, `persist_on_navigate: false`), followed by **`btn_reset`** (`action: 'reset_app'`), which is **controlled by `UsimConfig::shouldShowResetButton()`** (`config('usim.reset_button')`: `enabled` master toggle + `environments` allowlist defaulting to `['local', 'development', 'staging', 'testing']`, env vars `USIM_RESET_BUTTON_ENABLED` and `USIM_RESET_BUTTON_ENVIRONMENTS`) and always remains anchored on the far right.
- **Top-Bar `Menu` (`App\UI\Screens\Menu` / `stubs/screens/MenuStub.php.stub`, used by `MainLayout` / guest screens):**
  - Also renders **`btn_reset`** (`action: 'reset_app'`, handler `onResetApp()`) at the far right of `menu_right_section` under the exact same `UsimConfig::shouldShowResetButton()` configuration and environment gate.

---

## 8. Strict Guardrails for AI Agents

1. **NEVER recreate `WorkbenchLayout` or `MainLayout` from scratch in a consuming app:** both layouts ship built into `idei/usim` (`Idei\Usim\Layout\WorkbenchLayout` + `workbench-layout.layout.yaml` and `Idei\Usim\Layout\MainLayout`), and `Screen::resolveLayoutClass()` resolves `'workbench'` and `'main'` automatically (preferring `App\UI\Layouts\*` when published and falling back to the package classes).
2. **PREFER `php artisan usim:screen` before hand-coding new Screens (layout-first by default since v3.5.0):** run `php artisan usim:screen <Name> --layout=workbench --slots=... --visibility=authenticated --i18n --test --no-interaction` (or `--type=workspace|modal|kiosk`, `--dry-run`, `--undo`, `--help`, or `--show-command` in interactive mode) so the PHP class (`declare(strict_types=1);` + explicit `$layout`), sibling `.layout.yaml`, `i18n: auto` lang files, and Pest test follow vendor-first USIM conventions from the start (stubs publishable via `--tag=usim-screen-stubs`).
3. **NEVER hardcode container IDs** (such as legacy `104921240`) in JS or tests. Always use `UIIdGenerator::generateFromName($layoutClass, $containerName)` in PHP tests and `data-layout-slot` / `slot_container_id` in JS.
4. **NEVER add `#reset-btn` back to `app.blade.php`:** the shell reset control belongs in `StatusBar` (Workbench) and top-bar `Menu` (guest/`MainLayout`), always gated by `UsimConfig::shouldShowResetButton()` (`config('usim.reset_button')`), keeping standalone/kiosk screens and disallowed environments (such as `production`) clean.
5. **NEVER leave non-persistent auxiliary slots expanded without an owner:** `LayoutRenderCoordinator::renderWrappedLayout()` automatically calls `AbstractLayout::clearNonPersistentAuxiliarySlots(emitClearContainer: false)` before embedding `main` and `AbstractLayout::collapseEmptyNonPersistentSlots()` after mounting slots, ensuring direct URL navigation never renders an empty `left_panel` / `right_panel` / `bottom_panel`.
6. **NEVER target descendant `.ui-split-pane .ui-container` with `!important` resets in CSS:** only target direct children `.ui-split-pane > .ui-container`, otherwise embedded Screens lose their card borders, padding, gap, and `max-width`.
7. **ALWAYS use `->floating(true)`** (or `right-*` / `top-*` positions) on `MenuDropdown` instances placed inside a `Split` pane or `StatusBar` so the popup portals to `document.body` and escapes `contain: paint`.
8. **NEVER instantiate a layout for `$layout = null` screens** and never force shell screen event notifications in `UsimEventDispatcher` when a standalone screen (`$layout = null`) is active.
9. **NEVER clear `status_bar_container` directly from a Screen:** always project into `status_bar` (`status_bar_center`), `status_bar_left`, or `status_bar_right` so `StatusBar`'s permanent `unit_menu` and configurable `btn_reset` remain intact and `lbl_status_message` hides/restores automatically.
10. **ALWAYS use `UIChangesCollector::patchComponent()`** when emitting incremental property deltas on components that may already have a full payload in the same request (e.g. `Split` collapse/size diffs or `lbl_status_message` visibility during initial render).
11. **ALWAYS gate Workbench-panel-dependent screens on the `Screen` itself** (e.g. `RightPanelDemo::shouldShowInMenu()` / `SlotProjectionDemo::shouldShowInMenu()` returning `Auth::check()` when `guest_layout` uses `MainLayout`), and NEVER hardcode lists of folder screens in `MainMenu` or `DemosMenuProvider` — use `$menu->autoDiscover()`, `config/usim.php['navigation']`, and `$menu->extendGroup(...)` (see `NAVIGATION_AUTO_DISCOVERY_AI_REFERENCE.md`).
12. **ALWAYS sync published assets** after modifying files under `packages/idei/usim/resources/assets/`:
   ```bash
   php artisan vendor:publish --tag=usim-assets --force
   ```
13. **ALWAYS verify** changes with both:
   ```bash
   composer phpstan
   php artisan test
   ```
