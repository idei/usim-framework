# USIM Architecture Map (`/design`) — Guía de Uso (`v4.7.0`–`v5.5.0+`)

El **USIM Architecture Map** es un mapa interactivo 2D de toda tu aplicación accesible en **`http://localhost:8000/design`** (únicamente en entornos `local` / `testing` y peticiones locales/loopback; inexistente en producción/staging).

---

## 1. Qué descubre automáticamente

Escanea `app/` y `vendor/idei/usim/src/` (`packages/idei/usim/src/`) con `nikic/php-parser` y la configuración de Laravel/USIM para construir nodos y relaciones reales (incluyendo herencia `extends` y bindings activos de `config/usim.php` hacia repositorios concretos):

- **Screens** (`app/UI/Screens`, `vendor/idei/usim/src/Screens`): clasifica **exclusivamente** clases concretas que heredan (directa o indirectamente) de `Idei\Usim\Screen` (excluyendo helpers y `TableModels` / `AbstractTableModel`); detecta `.layout.yaml`, rutas/slugs, `UIRequest` asociado y navegación (`showInto`, `openModal`, `closeModalAndNavigate`).
- **UIRequests** (`app/UI/Requests`, `app/Http/Requests`): extrae las claves de `rules()`.
- **DTOs** (`app/DTOs`): propiedades/campos y dónde se instancian (los DTOs internos del paquete en `vendor/idei/usim/src/DTOs` se excluyen del mapa).
- **Enums** (`app/Enums`, `v5.4.3+`): analiza declaraciones PHP `enum` (`BackedEnum` / `unit`), extrae tipo base (`string`/`int`), casos y métodos (`label()`, `options()`), y detecta relaciones `uses_enum` desde propiedades tipadas, atributos (`#[CrudField(type: 'enum', ...)]`), `Rule::enum(...)`, llamadas estáticas y referencias a casos (`ArticleStatus::DRAFT`). Los enums internos del paquete (`vendor/idei/usim/src/Enums`) se excluyen del mapa.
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

## 2. Perspectivas en capas, paquetes UML, vendor y persistencia en `usim-map.yaml`

- **Selector de 6 Perspectivas (`View`)** *(persistido en `localStorage`)*:
  - **`Layered`** *(por defecto)*: matriz arquitectónica de **5 capas estrictas** (`1. Presentation → 2. Boundary → 3. Application → 4. Persistence → 5. Data Stores`) × **Swimlanes horizontales por Feature/Dominio** (colapsables con `▾`/`▸` y acceso directo `🔬 Slice`). Los **DTOs**, **Enums** y **Providers** salen del flujo principal y se muestran como badges compactos en las tarjetas (`📦 N DTOs`, `🏷 N Enums`, `🔌 N DI`), etiquetas `[DTO]` en aristas compartidas y secciones del Inspector.
  - **`User Flow`**: muestra únicamente `Screens` y sus relaciones `navigates` (azul sólido) / `modal` (púrpura punteado) ordenadas por profundidad BFS desde pantallas raíz, con una banda inferior de *Standalone Screens*.
  - **`Slice` (Vertical Slice)**: aísla de punta a punta la cadena transitiva de una `Screen` o dominio (prioriza **`Core`** por defecto si está disponible y revalida automáticamente el destino al cambiar `Vendor` o `Testing`). El banner superior muestra contadores legibles (`classes · DTOs · providers · links`), un tooltip **`L → R`** del flujo de ejecución y un toggle **`📦 Show DTO links`**. Debajo de las columnas separa paneles condicionales (solo visibles si tienen contenido): **`📦 Data Contracts (DTOs)`** (campos principales + pie `Used by:` ordenado por capa), **`🏷 Domain Enums`** (casos `CASE = 'value'` + pie `Used by:`, incluyendo enums referenciados transitivamente por los DTOs del slice) y **`🔌 Dependency Wiring (Providers)`** (bindings legibles `Interface → Implementation` filtrados a los nodos visibles). La altura de las tarjetas DTO/Enum/Provider se calcula dinámicamente según el número de líneas visibles (`min-height: 128px`, `flex-shrink: 0`) para evitar recortes o solapamientos. Los cables punteados hacia DTOs/Enums/Providers permanecen ocultos por defecto para evitar ruido y se revelan al hacer hover o clic sobre una tarjeta auxiliar o sobre los badges `📦 N DTO` / `🏷 N Enum` / `🔌 N DI` de las tarjetas superiores.
  - **`Classes` (Diagrama de Clases UML)**: muestra todas las clases de la aplicación agrupadas por dominio/paquete —incluyendo **Modelos Eloquent (`«model»`)**, `Screens`, `UIRequests`, `DTOs`, `Enums`, `Services`, `Repositories` y `Providers`— en cajas UML con 3 compartimentos (*estereotipo + nombre + herencia*, *atributos/casos con visibilidad `+`/`#`/`-`*, y *métodos con firma*), conectadas por herencia (`extends`), asociaciones (`N..1`, `N..M`, `calls`, `maps`) y dependencias (`uses_dto`, `uses_enum`).
  - **`Data Model` (Modelo de Datos / ERD)**: diagrama Entidad-Relación que combina introspección real de la base de datos (`Schema::getColumns`, `getIndexes`, `getForeignKeys`) con análisis AST de Modelos Eloquent (`$fillable`, `casts()`, `belongsTo`, `hasOne`, `belongsToMany`, incluso para modelos aún sin migrar marcados como `unmigrated` y tablas `pivot`). Muestra tarjetas de tabla con badges `PK`/`FK`/`UQ`/`IX`, tipos SQL y relaciones con cardinalidad (`N:1`, `1:1`, `N:M`), más el toggle **`⚙ System Tables`** para mostrar u ocultar tablas internas de Laravel (`migrations`, `cache`, `jobs`, `sessions`) e inspector completo con enlace directo al Modelo.
  - **`Free`**: lienzo manual 2D original utilizando las coordenadas persistidas en `usim-map.yaml`, con **snap-to-grid de `24px`** sincronizado con el patrón de puntos del fondo (toggle **`🧲 Snap`** en la barra superior, activo por defecto y bypass manteniendo `Alt`), **8 puertos de conexión por nodo** (`top-1/2`, `right-1/2`, `bottom-1/2`, `left-1/2`) con asignación automática sin solapamientos y selectores de `Source Port` / `Target Port` en el Inspector, y **auto-guardado con debounce (700 ms)** que preserva el `viewport` de `Free` al cambiar entre perspectivas.
- **Enrutamiento ortogonal, Spotlight transitivo y detección de *layer skips***:
  - En las vistas estructuradas (`Layered`, `User Flow`, `Slice`) las aristas usan rutas ortogonales con esquinas redondeadas; las aristas *forward* que saltan columnas intermedias (ej. `1. Presentation → 3. Application` sobre `2. Boundary`) se desvían por un corredor superior para no cruzar encima de las tarjetas; las conexiones *cross-lane* y de misma columna se atenúan en reposo (`ambient`).
  - Al seleccionar o pasar el cursor sobre un nodo (*hover spotlight*), se ilumina toda la cadena transitiva **upstream (verde esmeralda)** y **downstream (azul)**.
  - La barra inferior muestra la leyenda y un botón clicable **`⚠ N layer skip(s)`** que resalta en ámbar las aristas `Screen → Repository/DataStore` que saltan la capa `Service`.
- **Selector de `Vendor` (3 modos)**:
  - **`Hidden`** *(por defecto)*: muestra solo clases de `app/` y Data Stores locales. Los callers de `vendor` no contaminan el dominio inferido (evita swimlanes fantasma como `Auth` sobre datastores compartidos), los nodos sintéticos sin vínculos `app/` (`Database`, `USIM Persistence Config`) se ocultan, y los providers/DTOs `vendor` quedan excluidos de los badges de contrato y del rail de `Slice` (si ya existe un `usim-map.yaml` guardado se conserva su preferencia).
  - **`Referenced`**: muestra `app/` más los nodos `«vendor»` realmente referenciados, heredados (`extends`), overrideados o bindeados por `config/usim.php` (los `Data Stores` no arrastran repositorios `vendor` sin usar, y los DTOs internos `vendor` siempre quedan excluidos).
  - **`All`**: catálogo completo `app/` + `idei/usim` (sin DTOs internos `vendor`).
  - Los elementos `«vendor»` se distinguen con borde punteado, fondo desaturado, badge `«vendor»`, flechas más finas y modo solo lectura; en Screens `«vendor»` sin override el Inspector ofrece el botón **`✨ Extend in App`** (`usim:extend screen:<RelativePath>`).
- **Agrupación por carpetas estilo UML Package (`📁 Folders`)**:
  - Cada capa + subcarpeta se agrupa en un contenedor UML (1 nivel visual con pestaña superior `📁 Folder`).
  - Por defecto, las carpetas múltiples arrancan colapsadas, redirigiendo y fusionando (*edge bundling*) las relaciones externas hacia el borde del paquete.
  - Arrastrar la pestaña de un paquete expandido mueve todos sus hijos en bloque (en modo `Free`); doble clic en la cabecera colapsa/expande; clic simple abre el Inspector del paquete o de la arista agrupada.
  - Botones `⊟` (colapsar todo) y `⊞` (expandir todo).
- **Filtro `🧪 Testing`**: oculto por defecto para mantener el diagrama limpio.
- **Modo Spotlight (`🔦 Focus`)**: al seleccionar o hacer hover sobre un nodo se atenúan los elementos no conectados (transitivo completo en vistas estructuradas; 1 salto en `Free`).
- **Zoom semántico (LOD)**: al alejar el zoom por debajo de ~58% se ocultan subtítulos y etiquetas de aristas; por debajo de ~35% quedan solo títulos principales para facilitar la lectura panorámica.
- **Pan & Zoom sin perder la selección**: arrastra el lienzo desde cualquier punto vacío (o incluso encima de tarjetas en vistas estructuradas, o con el botón central del mouse) para desplazarte manteniendo el flujo resaltado; un clic simple en el fondo vacío o la tecla **`Esc`** limpia la selección. Usa la rueda del ratón para hacer zoom hacia el cursor o los botones `−`, `+`, `Fit` y `Auto`.
- **Filtros y búsqueda**: filtra por capa en la barra superior o busca por nombre de clase, carpeta, origen (`app`/`vendor`), archivo, ruta o tabla.
- **Paneles laterales redimensionables**: los paneles izquierdo y derecho cuentan con separadores arrastrables (`180px`–`540px`), doble clic para restablecer el ancho por defecto y persistencia en `localStorage` (`usim_dm_left_w`, `usim_dm_right_w`).
- **Persistencia en `usim-map.yaml`** (en la raíz del proyecto, versionable en git): la barra superior compacta en 2 filas mantiene el estado (`Saving…` / `✓ Saved`) y el botón **`💾 Save`** fijados a la derecha. Además del auto-guardado con debounce (700 ms), el mapa protege cambios pendientes con `beforeunload` y antes de recargar (`↻`), volver del Screen Designer o ejecutar scaffolding. Guarda coordenadas `(x, y)` de cada nodo (incluyendo `manual_stores`), preferencias `view` (`vendor_mode`, `group_by_folder`, `show_testing`, `spotlight`), catálogo transversal `folders` (dominios reutilizables declarados sin crear carpetas vacías en `app/`), estado `groups` (`collapsed`, `x`, `y` por paquete), etiquetas personalizadas de relaciones, puertos fijados (`edge_ports`), aristas manuales, Data Stores externos/legacy agregados manualmente y el `viewport` de `Free`. Los nuevos elementos que aparezcan en el código conservan su posición automática sin alterar el resto del mapa.

---

## 3. Folders / Dominios, paleta de creación y relaciones manuales

- **Gestión de `Folders / Domains` (`v5.4.3+`)**: el panel izquierdo incluye una sección dedicada con todos los folders/dominios detectados en `app/` más los declarados manualmente en `usim-map.yaml` mediante **`+ New`**.
  - Los folders se normalizan a `StudlyCase` y advierten sobre duplicados o nombres muy similares (p. ej. `Order` vs `Orders`) para evitar fragmentar los *swimlanes* y paquetes UML por errores de tipeo.
  - Hacer clic en un chip de folder lo activa como **folder por defecto** para los nuevos artefactos (también se preselecciona automáticamente si tenés seleccionado un nodo o paquete en el canvas). Los folders declarados con `0` artefactos se pueden quitar con `×` y las carpetas físicas en `app/` recién se materializan cuando se crea un artefacto dentro.
  - Todos los modales de creación (`Screen`, `CRUD`, `DTO`, `Enum`, `UIRequest`, `Service`, `Repository`) separan el selector **`Folder / Domain`** (con opción inline `+ New folder…`) del **`Name`** y muestran un **preview en vivo de la ruta y namespace** antes de confirmar.
- **Paleta de creación**: desde el panel izquierdo puedes crear directamente: **Screen**, **Master-Detail CRUD**, **Extend Feature (`usim:extend`)** (lista extensible vía `UsimExtendScaffoldCommand::supportedTargets()` y `config('usim.extend.targets')`, con soporte de `Custom target…`), **DTO**, **Enum (`usim:enum`, `v5.4.3+`)**, **UIRequest**, **Service**, **Repository** (`eloquent`, `file`, `session`, `memory` + conexión legacy opcional) y **External Store** (visual/manual en `usim-map.yaml`).
  - El modal **🏷 Enum** incluye un constructor interactivo de filas *(Case / Value / Label)* con autocompletado (`UPPER_SNAKE` y `value`) y genera un `BackedEnum` (`string` o `int`) con `label(): string` y `static options(): array` listo para `Select::options()` y `usim:crud`.
  - El modal **🗂 Master-Detail CRUD** incluye un **editor visual de campos por filas** con selector de tipos agrupado, reordenamiento (`▲`/`▼`), sugerencia inteligente de tipo/nombre y opciones contextuales por tipo: presets de aspecto para `image` (`Free`, `1:1`, `16:9`, `4:3`, `3:2`, `9:16`, personalizado), `min`/`max` + presets de `pattern` regex + `unique`/`index` para `string`, selector de **`BackedEnum` disponibles**, selector de **Modelos Eloquent / Services** para relaciones `1:N` / `M:N` (auto-generando `*LookupService` si el modelo no tiene Service) y vista previa en vivo del DSL CLI (`Raw DSL` opcional). En el modal **DTO** siguen disponibles los chips rápidos (`🏷 ArticleStatus`) para insertar `:enum(...)`.
- Activa **🔗 Connect Edge** para trazar relaciones manuales entre nodos y edita cualquier etiqueta (automática o manual) desde el Inspector.

---

## 4. Drill-down al Diseñador y al código

- **1 clic** sobre un nodo o arista → muestra sus detalles en el **Inspector** (métodos, propiedades, casos y snippet de uso en Enums, bindings, tablas/archivos y relaciones).
- **Doble clic** en una **Screen declarativa** → abre el **Screen Designer** integrado (con botón `← Back to Architecture Map`).
- **Doble clic** en un **Service / Repository / DTO / Enum / UIRequest / Provider** o en cualquiera de sus **métodos, casos o propiedades** en el Inspector → salta directo al archivo y línea exacta en el editor (detectando primero la CLI remota de VS Code en devcontainers / Remote-SSH / WSL y luego el CLI local de `USIM_EDITOR` en `PATH`/`PATHEXT`; si solo queda fallback por protocolo URL, muestra un toast interactivo `Launching <scheme>://…` con enlace `Open in IDE` y botón `Copy path`). Los enlaces enviados desde el **Screen Designer** embebido se reenvían automáticamente a la ventana padre vía `postMessage`.

---

## 5. Ejemplos prácticos (Quickstart)

### A) Recorrido rápido desde cero
1. Levanta tu entorno local (`./usim.sh`) y abre **`http://localhost:8000/design`**.
2. El mapa arranca con **`Vendor: Hidden`**, **`📁 Folders`** activo (carpetas con `> 1` nodo colapsadas), **`🧪 Testing`** oculto y **`🔦 Focus`** (Spotlight) activo.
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
  vendor_mode: hidden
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
