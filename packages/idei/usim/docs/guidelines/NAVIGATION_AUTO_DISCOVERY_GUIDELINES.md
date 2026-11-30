# Guidelines: Autodescubrimiento de Menús por Carpeta y Permisos (`config/usim.php`)

Esta guía describe cómo funciona el sistema de **navegación automática por carpetas orientada a permisos** introducido en **USIM v2.26.0**, pensado para minimizar el trabajo manual del programador al agregar nuevas pantallas (por ejemplo con `usim:crud` o `usim:screen`).

---

## 1. Cómo funciona por defecto (Zero-Config)

Cuando `MainMenu` invoca `$menu->autoDiscover()` (configuración por defecto en nuevas instalaciones vía `usim:install` y en el fallback `Idei\Usim\Navigation\AutoDiscoveredMenuProvider`), USIM:

1. Descubre todas las `Screen` del proyecto (usando el caché `bootstrap/cache/usim_screens.php` o escaneo del filesystem como fallback).
2. Filtra automáticamente las pantallas que **no deben** figurar en el menú:
   - Layouts (`AbstractLayout`), modales/kioskos/paneles sin layout (`$layout = null`), pantallas con `shouldShowInMenu() === false`, carpetas técnicas excluidas (`Auth`, `Device`, `Testing`, `Concerns`, `Modals`), nombres técnicos (`Menu`, `SidebarMenu`, `StatusBar`, `ConfirmDialog`, etc.) y sufijos (`Dialog`, `Modal`, `Inspector`, `Stub`).
   - Pantallas para las que el usuario activo **no tiene permiso** (`$screen::checkAccess()['allowed'] !== true`).
   - Pantallas ya agregadas manualmente al `MenuBuilder` (deduplicación automática).
3. Agrupa las pantallas de cada subcarpeta (por ejemplo `App\UI\Screens\Catalog\*`) en un **menú dropdown** (en `MainLayout`) o **grupo de Activity Bar que despliega el `left_panel`** (en `WorkbenchLayout`):
   - **Si el usuario tiene permiso al menos a 1 screen de la carpeta**, el grupo aparece.
   - **Si el usuario no tiene permiso a ninguna screen de la carpeta**, el grupo se omite completamente.

```mermaid
flowchart LR
    S["App\\UI\\Screens\\Catalog\\*"] --> P["ScreenEligibilityPolicy<br/>checkAccess() + exclusiones"]
    P --> M["Resolvers<br/>i18n (runtime) + íconos SVG/emoji + orden"]
    M --> O["FolderNavigationOrganizer<br/>agrupa por carpeta y ordena"]
    O --> MB["MenuBuilder::autoDiscover()"]
    MB --> WL["WorkbenchLayout<br/>Activity Bar ➔ left_panel"]
    MB --> ML["MainLayout<br/>MenuDropdown"]
```

---

## 2. Configuración declarativa en `config/usim.php`

Todas las reglas se pueden ajustar sin escribir código PHP en la clave `'navigation'` de `config/usim.php`:

```php
'navigation' => [
    // 'auto' = descubre todas las carpetas salvo exclude_folders
    // 'only' = whitelist: solo las carpetas declaradas en 'groups'
    'discovery_mode' => 'auto',

    // false = una carpeta con 1 sola screen accesible conserva su dropdown
    // true  = si solo 1 screen es accesible, se promueve al nivel raíz
    'collapse_single_item' => false,

    // 1 = solo 1er nivel de carpeta; >1 = genera sub-submenús recursivos
    'max_depth' => 1,

    'default_screen_icon' => 'file',
    'default_group_icon' => 'folder',

    'exclude_folders' => ['Auth', 'Device', 'Testing', 'Concerns', 'Modals'],
    'exclude_screens' => ['Menu', 'MenuStub', 'HomeStub', 'SidebarMenu', 'SidebarSubmenuPanel', 'StatusBar', 'ConfirmDialog'],
    'exclude_suffixes' => ['Dialog', 'Modal', 'Inspector', 'Stub'],

    // Control por carpeta (dropdown / left_panel)
    'groups' => [
        'Catalog' => [
            'label' => 'screens.menu.groups.catalog', // clave i18n (resuelta en runtime) o texto literal
            'icon' => 'layout-grid',                  // nombre de SVG del registry o emoji ('🗂️')
            'order' => 20,                            // orden en el menú principal (default: 500)
            'enabled' => true,                        // false oculta toda la carpeta
            'flatten' => false,                       // true promueve sus screens al nivel raíz
            'collapse_single' => null,                // null hereda collapse_single_item
            'items_order' => [                        // opcional: orden explícito de screens
                \App\UI\Screens\Catalog\ProductManager::class,
                'Catalog/CategoryManager',
            ],
        ],
        'Admin' => [
            'label' => 'screens.menu.groups.admin',
            'icon' => 'shield',
            'order' => 80,
        ],
        'Demo' => [
            'label' => 'screens.menu.items.demos',
            'icon' => '🎮',
            'order' => 90,
        ],
    ],

    // Control puntual por Screen (clave = FQCN::class o ruta relativa 'Carpeta/Screen')
    'screens' => [
        \App\UI\Screens\Home::class => [
            'order' => 0,            // siempre primero
            'icon' => 'home',        // SVG o emoji
        ],
        \App\UI\Screens\About::class => [
            'order' => 999,          // siempre al final
            'icon' => 'info',
            'modal' => true,         // se abre como modal
        ],
        'Demo/ButtonDemo' => [
            'order' => 1,            // fuerza orden puntual dentro del grupo Demo
            'icon' => '🖲️',
        ],
        \App\UI\Screens\Demo\HelloWorld::class => [
            'visible' => false,      // oculta del menú sin editar la clase
        ],
    ],
],
```

> [!IMPORTANT]
> **Nunca llames `t(...)` dentro de `config/usim.php`:** rompería `php artisan config:cache` al congelar un único idioma. Colocá siempre la **clave de traducción** (ej. `'screens.menu.groups.catalog'`); USIM la traduce automáticamente en tiempo de ejecución según el idioma activo del usuario.

---

## 3. Casos de Uso Frecuentes

### 3.1 Traducir nombres de carpetas (i18n por convención)
Sin tocar `config/usim.php`, crea o edita `lang/{en,es}/screens/menu/groups.php`:

```php
// lang/es/screens/menu/groups.php
return [
    'admin' => 'Administración',
    'catalog' => 'Catálogo',
    'demo' => 'Demos',
];
```

USIM busca automáticamente `screens.menu.groups.<kebab-folder>` (por ejemplo `Catalog` ➔ `screens.menu.groups.catalog`; para subcarpetas con `max_depth > 1`, `Catalog/Pricing` ➔ `screens.menu.groups.catalog.pricing`). Si no existe traducción, hace fallback limpio a `Str::headline($folder)`.

### 3.2 Íconos SVG y Emojis (en carpetas y en screens)
Tanto grupos como screens aceptan indistintamente **nombres de íconos SVG** del registro (`'home'`, `'shield'`, `'layout-grid'`, `'package'`, `'sparkles'`) o **emojis** (`'🎮'`, `'🗂️'`, `'🛍️'`).

Orden de precedencia para el ícono de una **Screen**:
1. `config/usim.php` ➔ `navigation.screens.<Screen>.icon`
2. Propiedad estática opcional `public static ?string $menuIcon = 'package';` (o `'🛍️'`) en la `Screen`
3. Traducción `screens.<slug>.icon` (ignorando claves vacías o sin traducir)
4. Heurística por nombre de clase ➔ `default_screen_icon` (`'file'`)

### 3.3 Forzar el orden de pantallas y grupos
Tenés tres mecanismos compatibles entre sí:
- **Eje unificado por `order` (`int`, default `500`):** Tanto screens raíz como grupos se ordenan por `order` ascendente (desempate alfabético por `label`). `Home` usa `0` por defecto.
- **Orden en la propia `Screen`:** declara `public static ?int $menuOrder = 10;` en la clase PHP.
- **Orden explícito por lista dentro de un grupo:** declara `'items_order' => [ProductManager::class, CategoryManager::class]` en `navigation.groups.<Folder>`. Las pantallas no listadas quedan detrás ordenadas por `order` / alfabético.

### 3.4 Ocultar o condicionar visibilidad de una Screen
- **Estático en la Screen:** `public static bool $showInMenu = false;`
- **Desde configuración (sin tocar la Screen):** `'visible' => false` en `navigation.screens.<Screen>`
- **Dinámico en runtime (ej. requiere sesión/layout Workbench):** sobrescribir `shouldShowInMenu()` en la propia `Screen`:
  ```php
  public static function shouldShowInMenu(): bool
  {
      return Auth::check();
  }
  ```

### 3.5 Reubicar una Screen virtualmente sin mover archivos
Podés mover una screen a otro grupo o promoverla al nivel raíz (`group => null`) desde `config/usim.php` sin cambiar su namespace ni su URL:

```php
'screens' => [
    \App\UI\Screens\Reports\SalesSummary::class => [
        'group' => 'Catalog',
        'order' => 5,
    ],
],
```

### 3.6 Agregar acciones custom a un grupo autodescubierto (`extendGroup`)
Si un grupo autodescubierto necesita un ítem que no es una `Screen` (por ejemplo una acción de evento), usá `MenuBuilder::extendGroup()` por la clave slug de la carpeta (`'demo'`, `'catalog'`, etc.):

```php
class DemosMenuProvider implements MenuProviderInterface
{
    public function build(MenuBuilder $menu): void
    {
        $menu->extendGroup('demo', static function (MenuBuilder $submenu): void {
            $submenu->action(t('screens.menu.demos.abort_error'), 'show_error_info', [], '❌');
        });
    }
}
```

Y en `MainMenu`:

```php
class MainMenu implements MenuProviderInterface
{
    public function build(MenuBuilder $menu): void
    {
        $menu->autoDiscover();
        $menu->provider(DemosMenuProvider::class);
    }
}
```

`extendGroup()` funciona indistintamente si se llama antes o después de `autoDiscover()`.

### 3.7 Menús manuales + `autoDiscover()` (sin duplicados y con poda automática)
- Si agregás una `Screen` manualmente con `$menu->screenShow(Home::class)` antes de `$menu->autoDiscover()`, no se duplica.
- `$menu->screenShow(...)` evalúa automáticamente `$screenClass::checkAccess()['allowed']` (ya no necesitás escribir `when: Foo::checkAccess()['allowed'] == true`).
- Cualquier `$menu->submenu(...)` cuyos hijos visibles queden en `0` para el usuario actual se oculta automáticamente.
