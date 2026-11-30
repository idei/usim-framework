# Navigation Auto-Discovery & Folder Groups — AI Technical Reference & Guardrails

Technical specification and strict architectural boundaries for LLMs/AI agents working with USIM's permission-aware folder navigation system (v2.26.0+).

---

## 1. Architecture Overview (SOLID, Octane-Safe, PHPStan Level 9)

Navigation discovery decouples configuration parsing, screen enumeration, access/exclusion policy, metadata resolution, hierarchy organization, and `MenuBuilder` emission into small stateless collaborators:

| Layer | Classes | Responsibility |
|---|---|---|
| **Typed Config DTOs** (`Idei\Usim\Support\Config\*`) | `NavigationDiscoveryMode`, `MenuGroupConfig`, `MenuScreenConfig`, `NavigationConfig` | Normalize `config('usim.navigation')` once via `ConfigReader`; exposed on `UsimConfig::$navigation`. Zero `mixed` propagation. |
| **Candidate Source** (`Idei\Usim\Navigation\Discovery\*`) | `ScreenCandidateSourceInterface`, `ManifestScreenCandidateSource` | Enumerate `list<class-string<Screen>>` from `bootstrap/cache/usim_screens.php` with `ScreenDiscoveryScannerInterface` fallback. Bound as singleton in `UsimServiceProvider`; easily faked in unit tests. |
| **Eligibility Policy** | `ScreenEligibilityPolicy` | Enforce deduplication (`alreadyRegistered`), non-`AbstractLayout`, `$layout !== null`, `$screen::shouldShowInMenu()`, config `visible !== false`, folder/screen/suffix exclusions, and `$screen::checkAccess()['allowed'] === true`. |
| **Metadata Resolvers** | `MenuTextResolver`, `MenuIconResolver`, `ScreenMenuMetaResolver`, `MenuGroupResolver` | Resolve runtime i18n labels (without leaking raw keys), SVG or emoji icons, `order`, `modal`, `flatten`, `collapse_single`, and target `groupPath`. |
| **Pure Organizer** | `FolderNavigationOrganizer`, `DiscoveredScreenItem`, `DiscoveredMenuGroup`, `DiscoveredNavigationEntry` | Group items recursively up to `max_depth`, honor `discovery_mode` (`auto` \| `only`), `enabled`, `flatten`, `collapse_single`, `items_order`, and sort root items + groups on a single unified `order` axis (tie-break: `strcasecmp(label)`). |
| **Orchestrator & Builder** (`Idei\Usim\Navigation\*`) | `AutoDiscoveredMenuProvider`, `MenuBuilder`, `MenuItem` | Emit discovered entries into `MenuBuilder` (shared identically by `MenuDropdown` in `MainLayout` and `NavTree` / `SidebarMenu` / `SidebarSubmenuPanel` in `WorkbenchLayout`). |

---

## 2. Exact Resolution Precedence Tables

### 2.1 Group (Folder) Enablement
1. `groups.<Folder>.enabled === false` ➔ **hidden**.
2. `discovery_mode === 'only'` and folder not in `groups` ➔ **hidden**.
3. `0` accessible eligible screens inside the folder (after recursive checks) ➔ **hidden** (empty groups are never rendered).
4. Otherwise **visible** (either promoted when `flatten: true` or `collapse_single: true` with 1 leaf item, or wrapped in a dropdown/left-panel submenu with stable slug `key`).

### 2.2 Group Label (Runtime i18n)
1. `groups.<Folder>.label` — if `t($label)` translates to a different non-empty string, use translated text; otherwise treat as literal label.
2. Convention i18n key `screens.menu.groups.<kebab-folder>` (nested: `screens.menu.groups.<parent>.<child>`).
3. Fallback: `Str::headline(basename($folderPath))`.

### 2.3 Icons (SVG Registry Name or Emoji — Transparent in Client)
`USIM_COMPONENT_HELPERS.createIconElement()` renders SVG registry names (`home`, `shield`, `layout-grid`, `sparkles`), PNG/URL images, and emojis (`🎮`, `🗂️`, `🛍️`) transparently.

- **Screen Icon Precedence:**
  1. `config('usim.navigation.screens.<Screen>.icon')`
  2. `Screen::$menuIcon` (`public static ?string $menuIcon = null;`)
  3. `Screen::getMenuIcon()` (`screens.<slug>.icon`, ignoring empty strings and raw untranslated `screens.*.icon` keys; legacy Home `'🏠'` upgrades to SVG `'home'` when not explicitly overridden)
  4. Keyword heuristic on basename ➔ `default_screen_icon` (`'file'`)
- **Group Icon Precedence:**
  1. `config('usim.navigation.groups.<Folder>.icon')`
  2. Convention i18n key `screens.menu.groups.<kebab-folder>_icon`
  3. Keyword map (`admin => shield`, `demo => sparkles`, `catalog => layout-grid`, `setting => settings`) ➔ `default_group_icon` (`'folder'`)

### 2.4 Ordering Precedence
- **Group items:** `groups.<Folder>.items_order` explicit index (highest priority) ➔ `screens.<Screen>.order` ➔ `Screen::$menuOrder` ➔ `NavigationConfig::DEFAULT_ORDER` (`500`, or `0` for `Home`) ➔ alphabetical `strcasecmp(label)`.
- **Top-level entries (root screens + groups):** unified `order` integer ascending ➔ alphabetical `strcasecmp(label)`.

---

## 3. `MenuBuilder`, `MenuItem` & Workbench `group_key` Contracts

- **`MenuBuilder::autoDiscover(?NavigationConfig $config = null): self`**: composes `AutoDiscoveredMenuProvider`, automatically skipping any Screen already added manually (`registeredScreenClasses()`).
- **`MenuBuilder::extendGroup(string $groupKey, Closure $callback): self`**: appends custom items (e.g. non-Screen actions such as `DemosMenuProvider`'s `show_error_info`) to a submenu matching `$groupKey` (case-insensitive). Works whether registered before or after `autoDiscover()`.
- **`MenuBuilder::screenShow(string $screenClass, bool $modal = false, Closure|bool|null $when = null, ?string $label = null, ?string $icon = null): MenuItem`**: binds `$screenClass` onto `MenuItem` so `MenuItem::isVisible()` enforces `$screenClass::checkAccess()['allowed']` automatically without manual `when:` guards.
- **Automatic Empty Submenu Pruning:** `MenuBuilder::submenu()` marks container items via `MenuItem::asSubmenuContainer()`. Both `MenuItem::toArray()` and `MenuItem::applyTo()` omit container submenus whose visible children evaluate to `[]`.
- **Stable `group_key` Routing (`NavTree` ➔ `SidebarMenu` ➔ `SidebarSubmenuPanel`):**
  - `MenuTargetInterface::item(..., ?string $key = null)` passes optional `'key'` (e.g. `'catalog'`, `'demo'`).
  - `UsimNavTreeComponent` (`js/components/nav-tree/index.js`) emits `group_key: item.key || pathKey` and matches `active_group` against `item.key`, `item.label`, or `pathKey`.
  - `SidebarMenu::onOpenMenuGroup()` and `SidebarSubmenuPanel` match by `group_key` first with backward-compatible fallback to `group_label`, always updating `lbl_panel_title` to the active translated label.

---

## 4. Strict Guardrails for AI Agents

1. **NEVER hardcode lists of folder screens in `MainMenu` or custom `*MenuProvider` classes** (e.g., do NOT manually list `Catalog\*` or `Demo\*` screens). Use `$menu->autoDiscover()` and configure folder metadata in `config/usim.php['navigation']`.
2. **NEVER call `t(...)` inside `config/usim.php`:** store i18n keys (e.g., `'screens.menu.groups.catalog'`) so `php artisan config:cache` remains locale-agnostic and translations resolve at runtime.
3. **PREFER Screen-owned visibility rules over menu-provider conditionals:** use `public static bool $showInMenu = false;` for helper/sub-screens, override `public static function shouldShowInMenu(): bool` for dynamic conditions (e.g. `Auth::check()` in `RightPanelDemo` / `SlotProjectionDemo`), and rely on `$visibility` / `authorize()` / `checkAccess()` for authorization.
4. **NEVER duplicate `when: SomeScreen::checkAccess()['allowed']` in `MenuBuilder::screenShow()`:** `MenuItem::isVisible()` evaluates `checkAccess()` automatically.
5. **USE `MenuBuilder::extendGroup('<slug>', ...)`** only when injecting non-Screen actions/links into an auto-discovered folder group (as refactored in `DemosMenuProvider`).
6. **OCTANE SAFETY:** Never store mutable per-user/per-request menu state on `AutoDiscoveredMenuProvider`, `ScreenCandidateSourceInterface`, or `UsimConfig` singletons.
7. **QUALITY GATES:** Any extension to `Navigation\Discovery\*` or `Support\Config\*` must preserve 0 errors at **PHPStan Level 9** (`composer phpstan`) and keep method **CRAP < 30** (target CCN ≤ 5 with unit tests via fake `ScreenCandidateSourceInterface`).
