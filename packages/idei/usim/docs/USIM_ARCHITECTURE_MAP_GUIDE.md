# USIM Architecture Map (`/design`) — Guía de Uso (`v4.7.0+`)

El **USIM Architecture Map** es un mapa interactivo 2D de toda tu aplicación accesible en **`http://localhost:8000/design`** (únicamente en entornos `local` / `testing` y peticiones locales/loopback; inexistente en producción/staging).

---

## 1. Qué descubre automáticamente

Escanea `app/` y `vendor/idei/usim/src/` (`packages/idei/usim/src/`) con `nikic/php-parser` y la configuración de Laravel/USIM para construir nodos y relaciones reales (incluyendo herencia `extends` y bindings activos de `config/usim.php` hacia repositorios concretos):

- **Screens** (`app/UI/Screens`): detecta `.layout.yaml`, rutas/slugs, `UIRequest` asociado y navegación (`showInto`, `openModal`, `closeModalAndNavigate`).
- **UIRequests** (`app/UI/Requests`, `app/Http/Requests`): extrae las claves de `rules()`.
- **DTOs** (`app/DTOs`): propiedades/campos y dónde se instancian.
- **Services** (`app/Services`): métodos, dependencias del constructor y llamadas a repositorios/DTOs.
- **ServiceProviders** (`app/Providers`): bindings `bind`/`singleton`/`scoped`/`alias` **más** el nodo virtual **USIM Persistence Config** (`config/usim.php`) con los drivers configurados para cada repositorio del framework.
- **Repositories** (`app/Repositories`): driver inferido (`eloquent`, `file`, `session`, `memory`) y conexiones de BD/storage detectadas.
- **Data Stores**:
  - **Database (default)**: tablas de modelos Eloquent + introspección opcional de esquema.
  - **Database: `<conexión>` (legacy / secundaria)**: un nodo separado por cada `$connection` o `DB::connection('...')`; si la conexión no está configurada localmente se marca como `offline`.
  - **File Storage (JSON/PHP)**: discos `Storage::disk(...)`, drivers `file` o lectura/escritura JSON/PHP.
  - **Session Store**: driver activo de sesión (`redis`, `file`, `database`).
  - **In-Memory Store**: marcado con borde punteado como `ephemeral`.

---

## 2. Navegación, paquetes UML, vendor y persistencia en `usim-map.yaml`

- **Selector de `Vendor` (3 modos)**:
  - **`Hidden`**: muestra solo clases de `app/` y Data Stores.
  - **`Referenced`** *(por defecto)*: muestra `app/` más los nodos `«vendor»` realmente referenciados, heredados (`extends`), overrideados o bindeados por `config/usim.php` (los `Data Stores` no arrastran repositorios `vendor` sin usar).
  - **`All`**: catálogo completo `app/` + `idei/usim`.
  - Los elementos `«vendor»` se distinguen con borde punteado, fondo desaturado, badge `«vendor»`, flechas más finas y modo solo lectura (doble clic siempre abre el código fuente).
- **Agrupación por carpetas estilo UML Package (`📁 Folders`)**:
  - Cada capa + subcarpeta se agrupa en un contenedor UML (1 nivel visual con pestaña superior `📁 Folder`).
  - Por defecto, toda carpeta con **más de 1 nodo** (`> 1`) arranca **colapsada**, redirigiendo y fusionando (*edge bundling*) las relaciones externas hacia el borde del paquete.
  - Arrastrar la pestaña de un paquete expandido mueve todos sus hijos en bloque; doble clic en la cabecera colapsa/expande; clic simple abre el Inspector del paquete o de la arista agrupada.
  - Botones `⊟` (colapsar todo) y `⊞` (expandir todo).
- **Filtro `🧪 Testing`**: oculto por defecto para mantener el diagrama limpio.
- **Modo Spotlight (`🔦 Focus`)**: al seleccionar un nodo o paquete se atenúan los elementos no conectados (1 salto).
- **Zoom semántico (LOD)**: al alejar el zoom por debajo de ~58% se ocultan subtítulos y etiquetas de aristas; por debajo de ~35% quedan solo títulos principales para facilitar la lectura panorámica.
- **Pan & Zoom**: arrastra el lienzo para desplazarte, usa la rueda del ratón para hacer zoom hacia el cursor o los botones `−`, `+`, `Fit` y `Auto`.
- **Filtros y búsqueda**: filtra por capa en la barra superior o busca por nombre de clase, carpeta, origen (`app`/`vendor`), archivo, ruta o tabla.
- **Persistencia en `usim-map.yaml`** (en la raíz del proyecto, versionable en git): guarda coordenadas `(x, y)` de cada nodo, preferencias `view` (`vendor_mode`, `group_by_folder`, `show_testing`, `spotlight`), estado `groups` (`collapsed`, `x`, `y` por paquete), etiquetas personalizadas de relaciones, aristas manuales, Data Stores externos/legacy agregados manualmente y el estado del viewport. Los nuevos elementos que aparezcan en el código conservan su posición automática sin alterar el resto del mapa.

---

## 3. Paleta de creación y relaciones manuales

- Desde el panel izquierdo puedes crear directamente: **Screen**, **Master-Detail CRUD**, **Extend Feature (`usim:extend`)** (lista extensible vía `UsimExtendScaffoldCommand::supportedTargets()` y `config('usim.extend.targets')`, con soporte de `Custom target…` para futuras features on-demand como notifications, quests o activities), **DTO**, **UIRequest**, **Service**, **Repository** (`eloquent`, `file`, `session`, `memory` + conexión legacy opcional) y **External Store** (visual/manual en `usim-map.yaml`).
- Activa **🔗 Connect Edge** para trazar relaciones manuales entre nodos y edita cualquier etiqueta (automática o manual) desde el Inspector.

---

## 4. Drill-down al Diseñador y al código

- **1 clic** sobre un nodo o arista → muestra sus detalles en el **Inspector** (métodos, propiedades, bindings, tablas/archivos y relaciones).
- **Doble clic** en una **Screen declarativa** → abre el **Screen Designer** integrado (con botón `← Back to Architecture Map`).
- **Doble clic** en un **Service / Repository / DTO / UIRequest / Provider** o en cualquiera de sus **métodos o propiedades** en el Inspector → salta directo al archivo y línea exacta en VS Code (con autodetección de la CLI remota en devcontainers / Remote-SSH / WSL).

---

## 5. Ejemplos prácticos (Quickstart)

### A) Recorrido rápido desde cero
1. Levanta tu entorno local (`./usim.sh`) y abre **`http://localhost:8000/design`**.
2. El mapa arranca con **`Vendor: Referenced`**, **`📁 Folders`** activo (carpetas con `> 1` nodo colapsadas), **`🧪 Testing`** oculto y **`🔦 Focus`** (Spotlight) activo.
3. Haz **1 clic** en el paquete `📁 Auth` o en `LoginService` para atenuar el resto del grafo y ver solo sus dependencias directas.
4. Haz **doble clic** en un método del Inspector para saltar directo al código fuente en VS Code, o **doble clic** en una `Screen` declarativa de `app/` para abrir el **Screen Designer** integrado.
5. Arrastra paquetes o nodos, traza alguna relación manual con **🔗 Connect Edge** y pulsa **Save `usim-map.yaml`** (`Ctrl+S`).

### B) Ejemplo de `usim-map.yaml` generado en la raíz
```yaml
version: 1
viewport:
  x: 40
  y: 40
  zoom: 0.85
view:
  vendor_mode: referenced
  group_by_folder: true
  show_testing: false
  spotlight: true
groups:
  'group:app:screen:Auth':
    collapsed: true
    x: 60
    y: 80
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

### C) Registrar futuras features on-demand en `🧬 Extend Feature`
Además de `user` (`php artisan usim:extend user`), puedes registrar targets propios (`notifications`, `quests`, `activities`, etc.) en `config/usim.php` para que aparezcan automáticamente en el modal **🧬 Extend Feature** de `/design`:

```php
// config/usim.php
'extend' => [
    'targets' => [
        'notifications' => [
            'label' => 'User Notifications',
            'description' => 'Bandeja de notificaciones por usuario con DTO, repo, service y screen.',
            'default_fields' => 'title:string,body:text,read_at:datetime?',
            'supports_admin_crud' => true,
            'supports_onboarding' => false,
            'available' => true,
        ],
        'quests' => [
            'label' => 'Quests Manager',
            'description' => 'Misiones y progreso registrado por usuario.',
            'default_fields' => 'code:string,title:string,points:int,completed_at:datetime?',
            'supports_admin_crud' => true,
            'supports_onboarding' => false,
            'available' => true,
        ],
    ],
],
```

> **Referencia técnica para asistentes IA:** consulta [USIM_ARCHITECTURE_MAP_AI_REFERENCE.md](USIM_ARCHITECTURE_MAP_AI_REFERENCE.md).
