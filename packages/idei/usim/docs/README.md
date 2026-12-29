# 📚 USIM Package Documentation

Esta carpeta se distribuye junto con `idei/usim` (`vendor/idei/usim/docs/`) y también puedes copiarla directamente a tu proyecto Laravel ejecutando:

```bash
php artisan vendor:publish --tag=usim-docs --force
```

Eso publicará todas estas guías en `docs/usim/` para consulta local del equipo y de asistentes de IA en tu IDE.

---

## Guías principales del Framework

| Documento | Descripción |
|---|---|
| **[GETTING_STARTED.md](GETTING_STARTED.md)** | Guía de inicio rápido en proyectos Laravel nuevos: instalación en 3 pasos (`usim:install`), **5 recetas de perfiles de configuración (`v4.4.0+`)** (single-unit implícita, multi-rol + invitaciones, unidades fijas, colaborativo RBAC e IoT/Kiosk), feature gating `Screen::isFeatureEnabled()` (`404`), evolución limpia de `User` con `InteractsWithUsim`, suite Vendor-First y los 10 puertos hexagonales (`eloquent`, `file`, `memory`) |
| **[IDENTITY_AND_SELF_MANAGED_UNITS_GUIDE.md](IDENTITY_AND_SELF_MANAGED_UNITS_GUIDE.md)** | Guía *Getting Started* (`v4.1.0`–`v4.4.0`) de los 4 modelos de unidades (single-unit implícita `main`, unidades fijas, institucional con lobby y colaborativo autogestionado RBAC `MyUnitsManager`), identidad `@username` ortogonal, política de contraseñas, interruptores modulares (`devices_enabled`, `i18n.management_enabled`, `invitations.enabled`) y selector híbrido (`SidebarMenu` + `StatusBar`) |
| **[DECLARATIVE_LAYOUTS_AND_I18N.md](DECLARATIVE_LAYOUTS_AND_I18N.md)** | Referencia completa de `.layout.yaml`, CSS Grid, slots, proyección declarativa `slots:`, escala `Spacing`, `Size`, `Screen::layoutContainer()`, `startingUI()` opcional e i18n en dos niveles (`t:` / `.clave` + `i18n: auto`) |
| **[MASTER_DETAIL_CRUD_GUIDE.md](MASTER_DETAIL_CRUD_GUIDE.md)** | Guía y tutorial *Getting Started* de `php artisan usim:crud` y `php artisan usim:dto`: arquitectura `Screen ➔ Service ➔ Repository` con `DTOs`, `CrudWidgetRegistry` extensible (`richtext`, `NewLabel`/`badge`, `date`, `url`, `BackedEnum`, `image`, `1:N` `#[BelongsTo]`, `M:N` `#[BelongsToMany]`), exploradores *read-only*, mocks `json`/`session`/`memory` y stubs publicables (`--tag=usim-crud-stubs`) |
| **[LAYOUTS_COMPOSITION_GUIDE.md](LAYOUTS_COMPOSITION_GUIDE.md)** | Catálogo práctico con ejemplos de todas las posibilidades de layouts: grids 12-col y `[1fr, auto]`, `at:`/`span:`, sub-grids *inline*, `include:`/`layout_file:`, proyección de `slots:` hacia paneles/StatusBar, `embedToSlot()` y `AbstractLayout` |
| **[WORKBENCH_AND_UNIFIED_LAYOUTS_AI_REFERENCE.md](WORKBENCH_AND_UNIFIED_LAYOUTS_AI_REFERENCE.md)** | Referencia técnica y contrato completo para IA/desarrolladores: motor unificado de layouts (`AbstractLayout` + `.layout.yaml`), `WorkbenchLayout`, `Split` declarativo (`split_size_target`), `NavTree`, Activity Bar (`52px`), proyección de `slots:`, `StatusBar` contextual, `guest_layout` y transiciones SPA |
| **[ITEM_LIST_SERVICE_WIRING.md](ITEM_LIST_SERVICE_WIRING.md)** | Cableado de `ItemList` mediante contratos de capacidades (`Listable`, `Creatable`, `Updatable`, `Deletable`, `BulkDeletable`), soporte YAML `service:` y despacho en ciclo de vida |
| **[CARD_GRID_GUIDE.md](CARD_GRID_GUIDE.md)** | Guía de usuario de `UI::cardGrid()` e `UI::itemCard()`: tarjetas estandarizadas (standalone o en grilla responsive), contrato `CardListable`, toolbar integrada, paginado (`pages` / `load_more`) y diffing nativo con `ComponentDiffer` |
| **[RICH_TEXT_GUIDE.md](RICH_TEXT_GUIDE.md)** | Guía de usuario del editor WYSIWYG HTML `UI::richText()` (SunEditor v3 vendoreado con carga lazy, presets de toolbar, imágenes editables en Base64/upload, `.layout.yaml` y tema claro/oscuro) |
| **[ICONS_GUIDE.md](ICONS_GUIDE.md)** | Sistema agnóstico de íconos, biblioteca estándar de 83 SVGs (publicada automáticamente por `usim:install` / `--tag=usim-icons`), íconos propios (`public/images/icons/`), `UsimIconRegistry` y adaptación automática a temas y `ContainerAppearance` |
| **[USIM_EVENTS_SYSTEM.md](USIM_EVENTS_SYSTEM.md)** | Arquitectura completa de eventos UI y de dominio, lifecycle handlers `on*()`, diffing e integración |
| **[LIVE_REFRESH_AND_REALTIME_GUIDE.md](LIVE_REFRESH_AND_REALTIME_GUIDE.md)** | Actualización progresiva en 5 niveles: refresco de CRUDs y `Screen` (`hasDataChanged()`), bloque `refresh:` en `.layout.yaml`, `on_focus`, `Timer` con backoff, `BroadcastChannel` entre pestañas y broadcasting vendor-first *Signal-then-Sync* con Laravel Reverb |
| **[ASYNC_JOBS_MONITORING_GUIDE.md](ASYNC_JOBS_MONITORING_GUIDE.md)** | Guía *Getting Started* (`v3.9.0+`) de monitoreo de jobs asíncronos vendor-first (`usim:jobs`, `--jobs`, tabla `usim_jobs`, estado inline Modo B en grillas/CRUDs y Chatbots IA no bloqueantes, polling adaptativo y notificaciones email opt-in) |
| **[USIM_DESIGN_STUDIO_GUIDE.md](USIM_DESIGN_STUDIO_GUIDE.md)** | Guía del diseñador visual WYSIWYG (`v4.6.0`–`v4.8.0+`): modo standalone (`php artisan usim:design`, `--new`), **In-App Design Overlay** (`⚡ Design` / `Alt+Shift+D`), **`✨ Extend in App`** para screens vendor, saltos directos a VS Code, edición inline de `lang/` y rollback LIFO |
| **[USIM_ARCHITECTURE_MAP_GUIDE.md](USIM_ARCHITECTURE_MAP_GUIDE.md)** | Guía del **USIM Architecture Map** (`GET /design`, `v4.7.0`–`v4.8.0+`): 4 perspectivas (`Layered` 5 capas × Swimlanes / `User Flow` / `Slice` / `Free`), rutas ortogonales, foco transitivo, detección de *layer skips*, filtrado estricto de `Screen`, pan sin deselección, selector **Vendor** (`Hidden`/`Referenced`/`All`), paquetes UML, `usim-map.yaml` y paleta extensible (`usim:extend`) |
| **[SCREEN_TESTING_GUIDE.md](SCREEN_TESTING_GUIDE.md)** | Guía práctica para testear Screens con `ScreenTestHarness`, `uiScenario()` y Pest |
| **[package-update-and-consumer-upgrade-guide.md](package-update-and-consumer-upgrade-guide.md)** | Cómo actualizar `idei/usim` en aplicaciones consumidoras de forma segura |

## Guidelines / Casos de Uso Prácticos

| Documento | Descripción |
|---|---|
| **[guidelines/SCREEN_SCAFFOLDING_GUIDELINES.md](guidelines/SCREEN_SCAFFOLDING_GUIDELINES.md)** | Guía práctica del scaffolding layout-first (`usim:screen` y `usim:crud`): presets/slots, `--help` con ejemplos, `--show-command` interactivo, `--dry-run`, `--undo` LIFO seguro, stubs vendor-first y registros extensibles |
| **[guidelines/NAVIGATION_AUTO_DISCOVERY_GUIDELINES.md](guidelines/NAVIGATION_AUTO_DISCOVERY_GUIDELINES.md)** | Guía práctica del autodescubrimiento de menús por carpeta y permisos (`config/usim.php['navigation']`, `MenuBuilder::autoDiscover()`, `extendGroup()`, i18n de grupos, íconos SVG/emoji, orden puntual por screen y refactor de `Demos`) |
| **[guidelines/ITEM_LIST_GUIDELINES.md](guidelines/ITEM_LIST_GUIDELINES.md)** | Casos de uso prácticos para `ItemList`: solo lectura con `Listable`, filtrado por contexto y claves foráneas (`parameters`), refresco dinámico y sincronización reactiva (`onServiceMutated`) |

## Especificación del Protocolo y Clientes Multiplataforma

| Documento | Descripción |
|---|---|
| **[usim_json_contract.md](usim_json_contract.md)** | Contrato JSON completo entre backend USIM y renderers cliente |
| **[usim_json_contract_quickstart.md](usim_json_contract_quickstart.md)** | Guía rápida para implementar renderers cliente |
| **[client_templates/](client_templates/)** | Plantillas base para clientes Android (Kotlin), iOS (Swift) y Flutter |
| **[usim_contract_v1_proposal.md](usim_contract_v1_proposal.md)** | Propuesta evolutiva del contrato tipado v1 |

## Contexto y Prompts para Asistentes IA

| Documento | Descripción |
|---|---|
| **[usim_context_prompt.md](usim_context_prompt.md)** | Prompt base para dar contexto de USIM a un chat/agente IA |
| **[USER_EXTENSION_AI_REFERENCE.md](USER_EXTENSION_AI_REFERENCE.md)** | Contrato técnico y playbook de bajo consumo de tokens para extender campos de usuario (`usim:extend user --fields="cuil:string(13):unique" --on-register --in-users-manager --with-request`, `UserDetailExtensionInterface`, hooks de `Register`/`UsersManager`, i18n parcial y `verifyEmail()`) |
| **[NAVIGATION_AUTO_DISCOVERY_AI_REFERENCE.md](NAVIGATION_AUTO_DISCOVERY_AI_REFERENCE.md)** | Contrato técnico y guardrails para IA sobre autodescubrimiento de menús por carpeta (`config('usim.navigation')`, `UsimConfig::$navigation`, pipeline SOLID `Navigation\Discovery\*`, `MenuBuilder::autoDiscover()`/`extendGroup()` y `group_key`) |
| **[MASTER_DETAIL_CRUD_AI_REFERENCE.md](MASTER_DETAIL_CRUD_AI_REFERENCE.md)** | Contrato técnico y guardrails para IA sobre `php artisan usim:crud` y `php artisan usim:dto`, `CrudWidgetRegistry` extensible, contratos `MasterDetail\*`, atributos `#[CrudField]`/`#[BelongsTo]`/`#[BelongsToMany]`, `InteractsWithMasterDetail` y resolución de stubs en cascada |
| **[WORKBENCH_AND_UNIFIED_LAYOUTS_AI_REFERENCE.md](WORKBENCH_AND_UNIFIED_LAYOUTS_AI_REFERENCE.md)** | Contrato técnico detallado para IA sobre Layouts Unificados, `WorkbenchLayout`, `NavTree`, `Split` y `StatusBar` |
| **[RICH_TEXT_AI_REFERENCE.md](RICH_TEXT_AI_REFERENCE.md)** | Contrato técnico y guardrails para IA sobre `UI::richText()` (`type: 'rich_text'`), SunEditor v3 lazy-load, sanitización HTML y separación estricta con `UI::textarea()` |
| **[CARD_GRID_AI_REFERENCE.md](CARD_GRID_AI_REFERENCE.md)** | Contrato técnico y guardrails para IA sobre `UI::cardGrid()` (`type: 'card_grid'`) e `UI::itemCard()` (`type: 'item_card'`), `CardListable`, árbol de hijos con IDs determinísticos, `POST /api/ui-event` y diffing nativo de `ComponentDiffer` |
| **[LIVE_REFRESH_AND_REALTIME_AI_REFERENCE.md](LIVE_REFRESH_AND_REALTIME_AI_REFERENCE.md)** | Contrato técnico y guardrails para IA sobre refresco declarativo (`refresh:` YAML), `Screen::hasDataChanged()`, protección de formularios en `InteractsWithMasterDetail`, `UsimEvent('topic_changed')`, `BroadcastChannel('usim:topics')` (`broadcast_topics`) y broadcasting vendor-first con `UsimTopicChanged` / `window.Echo` |
| **[IDENTITY_AND_SELF_MANAGED_UNITS_AI_REFERENCE.md](IDENTITY_AND_SELF_MANAGED_UNITS_AI_REFERENCE.md)** | Contrato técnico y guardrails para IA (`v4.1.0`–`v4.4.0`) sobre `IdentityConfig` (`UsernameConfig` + `PasswordPolicyConfig`), `UnitsPolicyConfig` (single-unit implícita `main`, unidades fijas `allow_admin_management`, lobby y `self_managed`), feature gating `Screen::isFeatureEnabled()` (`404`), `devices_enabled`, `i18n.management_enabled`, `invitations.enabled`, perfiles de app, roles por unidad (`usim_unit_id`), `UsersManager` read-only y presets de `usim:install` |
| **[ASYNC_JOBS_MONITORING_AI_REFERENCE.md](ASYNC_JOBS_MONITORING_AI_REFERENCE.md)** | Contrato técnico y guardrails para IA (`v3.9.0+`) sobre `php artisan usim:jobs`, flags `--jobs`, puerto hexagonal `jobs` (`usim_jobs`), `UsimJobTracker`, `TracksUsimJob`, `InteractsWithTrackedJobs`, enriquecimiento inline `job_subject` y emails opt-in |
| **[USIM_DESIGN_STUDIO_AI_REFERENCE.md](USIM_DESIGN_STUDIO_AI_REFERENCE.md)** | Contrato técnico y guardrails para IA (`v4.6.0`–`v4.8.0+`) sobre `usim:design` (`--new`, auto-serve), In-App Overlay (`isolateIds`, `data-usim-screen`), `extend-screen` (`✨ Extend in App`), `DesignPhpSynchronizer` con herencia, `DesignCodeLocator`/`DesignEditorLinker`, `DesignTranslationCatalog` (con fallback vendor) / `DesignLangPatcher` y API `/_usim/design` |
| **[USIM_ARCHITECTURE_MAP_AI_REFERENCE.md](USIM_ARCHITECTURE_MAP_AI_REFERENCE.md)** | Contrato técnico y guardrails para IA (`v4.7.0`–`v4.8.0+`) sobre `/design`, `DesignMapScanner` (`app` + `vendor`, `inheritsFromScreen()`, overrides, `USIM_REPO_MAP`), `DesignMapStore` (`usim-map.yaml`), `DesignMapScaffolder` (`config('usim.extend.targets')`), `window.UsimDesignMapGraph` (`Layered`, `User Flow`, `Slice`, `Free`, foco transitivo, rutas ortogonales, *layer skips*), UML packages y LOD |
| **[component_prompt.md](component_prompt.md)** | Plantilla para crear nuevos componentes USIM end-to-end |
| **[tests_prompt.md](tests_prompt.md)** | Plantilla para generar tests de Screens |
