# Guidelines: Scaffolding Layout-First (`usim:screen` y `usim:crud`)

Esta guía práctica describe el flujo recomendado en **USIM v3.5.0+** para generar pantallas declarativas con `php artisan usim:screen` y módulos Master-Detail con `php artisan usim:crud`, aprovechando el sistema unificado de layouts, el enfoque **vendor-first**, la ayuda interactiva (`--help` / `--show-command`) y la reversión segura (`--undo`).

---

## 1. Enfoque Layout-First por defecto (`usim:screen`)

Desde **USIM v3.5.0**, cualquier invocación estándar de `php artisan usim:screen` genera una pantalla completamente integrada con el sistema unificado de layouts:

- **Clase PHP estricta (`declare(strict_types=1);`):** lista para PHPStan nivel 9, sin boilerplate `startingUI()`.
- **Layout de página explícito:** declara `public static ?string $layout = 'default' | 'workbench' | 'main' | null | CustomLayout::class`, resolviendo `Idei\Usim\Layout\WorkbenchLayout` / `MainLayout` en modo **vendor-first** sin copiar layouts a `app/`.
- **Layout de contenedor hermano:** crea `<kebab-name>.layout.yaml`, autodescubierto por `ContainerLayoutLoader`.
- **i18n declarativo (`--i18n`):** activa `i18n: auto` en el `.layout.yaml` y genera diccionarios sincronizados en `lang/{locale}/screens/...`.

```bash
# Pantalla básica layout-first (PHP + sibling .layout.yaml + $layout = 'default')
php artisan usim:screen Orders/OrderSummary

# Espacio de trabajo Workbench con slots proyectados, permisos, i18n, test y discover
php artisan usim:screen Orders/OrderExplorer \
  --layout=workbench \
  --slots=top_bar,left_panel,right_panel,status_bar \
  --visibility=authenticated \
  --i18n --test --discover

# Presets declarativos integrados
php artisan usim:screen Sales/SalesWorkspace --type=workspace --i18n
php artisan usim:screen Orders/EditOrderDialog --type=modal --i18n
php artisan usim:screen Displays/LobbyKiosk --type=kiosk

# Refresco en vivo composable en usim:screen y usim:crud (v3.8.0+)
php artisan usim:screen Sales/Dashboard --refresh --i18n
php artisan usim:screen Sales/LiveBoard --poll=10 --on-focus --topics=crud.order --i18n
php artisan usim:crud --model=Product --poll=15 --topics=inventory,pricing --discover
php artisan usim:crud --model=Product --no-refresh-button

# Monitoreo inline de jobs asíncronos (v3.9.0+: usim:jobs y flag --jobs)
php artisan usim:screen Support/AiChat --jobs --i18n --test --no-interaction
php artisan usim:crud Editorial/BlogManager --model=Blog --list=table --jobs --discover --no-interaction
php artisan usim:jobs Editorial/BlogManager --job=GenerateBlogCoverJob --ai --test --no-interaction

# Opt-out explícito a startingUI() imperativo en PHP
php artisan usim:screen Legacy/CustomWidget --imperative --layout=main
```

---

## 2. Explorar opciones y aprender flags (`--help` y `--show-command`)

Tanto `usim:screen` como `usim:crud` incluyen ejemplos prácticos directamente en `--help` y un modo didáctico/reproducible en el asistente interactivo:

```bash
# Ver todas las opciones y ejemplos listos para copiar
php artisan usim:screen --help
php artisan usim:crud --help

# Modo interactivo: muestra el comando no interactivo equivalente y ejecuta la generación
php artisan usim:screen --show-command
php artisan usim:crud --show-command

# Modo interactivo + previsualización sin escribir archivos en disco
php artisan usim:screen --show-command --dry-run
php artisan usim:crud --show-command --dry-run
```

> **Tip para equipos y CI:** usa `--show-command --dry-run` para diseñar interactivamente una pantalla o CRUD, copiar el comando equivalente con `--no-interaction` y guardarlo en scripts o documentación técnica.

---

## 3. Reversión segura con pila LIFO (`--undo`)

Ambos comandos mantienen pilas de historial independientes en `storage/framework/cache/` (`.usim-screen-history.json` y `.usim-crud-history.json`, git-ignored) con las últimas 10 generaciones — y `usim:jobs` usa `.usim-jobs-history.json`:

```bash
# Previsualizar qué archivos se eliminarían o restaurarían sin tocar disco
php artisan usim:screen --undo --dry-run
php artisan usim:crud --undo --dry-run
php artisan usim:jobs --undo --dry-run

# Revertir la última generación (incluye .layout.yaml, i18n, test, --request y limpia directorios vacíos)
php artisan usim:screen --undo
php artisan usim:crud --undo
php artisan usim:jobs --undo

# Descartar ediciones manuales detectadas por SHA-256 si realmente querés revertir
php artisan usim:screen --undo --force
php artisan usim:crud --undo --force
php artisan usim:jobs --undo --force
```

**Garantías de seguridad integradas (`ScaffoldHistoryManager`):**
- **Protección SHA-256:** si editaste manualmente un archivo generado, `--undo` aborta sin borrar nada a menos que pases `--force`.
- **Restauración de sobrescrituras:** si regeneraste con `--force`, `--undo` restaura exactamente el contenido anterior del archivo respaldado.
- **Limpieza segura:** elimina directorios vacíos creados durante el scaffolding sin tocar raíces estándar (`app/UI/Screens`, `lang/es/screens`, `tests/Feature`, etc.).
- **Re-sincronización automática:** si la generación incluyó `--discover`, `--undo` vuelve a ejecutar `php artisan usim:discover`.

---

## 4. Personalización Vendor-First y extensibilidad Open/Closed

- **Stubs personalizables con fallback archivo por archivo:**
  ```bash
  php artisan vendor:publish --tag=usim-screen-stubs   # publica en stubs/usim/screen/
  php artisan vendor:publish --tag=usim-crud-stubs     # publica en stubs/usim/crud/
  php artisan vendor:publish --tag=usim-jobs-stubs     # publica en stubs/usim/jobs/
  php artisan vendor:publish --tag=usim-stubs          # publica todos los stubs
  ```
  Los archivos publicados en `stubs/usim/` tienen prioridad automática; pasa `--package-stubs` para ignorarlos temporalmente y usar los del paquete.
- **Registros extensibles (OCP):** desde un `AppServiceProvider` podés registrar nuevos slots, presets o widgets sin modificar el paquete:
  - `app(ScreenSlotRegistry::class)->register(new CustomSlotDefinition)`
  - `app(ScreenPresetRegistry::class)->register(new CustomPresetDefinition)`
  - `app(CrudWidgetRegistry::class)->register(new CustomCrudWidget)`
