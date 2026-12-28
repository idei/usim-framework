# USIM Layout Studio & In-App Design Overlay — Guía de Uso (`v4.6.0`–`v4.8.0+`)

**USIM Layout Studio** es el diseñador visual local integrado en `idei/usim` para editar de forma interactiva cualquier pantalla declarativa basada en `.layout.yaml` (pantallas simples, modales, formularios, CRUDs Master-Detail y extensiones `usim:extend`), utilizando el **mismo motor CSS/JS real de USIM** (`ui-renderer.js`, `ui-theme-tokens.css` y componentes modulares) para garantizar una vista previa WYSIWYG fiel sin requerir builds de Vite/NPM.

---

## 0. Modo Diseño In-App (recomendado)

En `APP_ENV=local` no hace falta ejecutar ningún comando ni abrir otra pestaña: cualquier pantalla declarativa de la app real (incluidos modales abiertos) puede editarse **en vivo sobre la propia aplicación**:

- **Activación**: haz clic en el botón flotante **`⚡ Design`** (esquina inferior izquierda) o presiona **`Alt+Shift+D`**.
- **CRUD visual completo**: el panel lateral derecho acopla *Palette*, *Outline*, *Inspector*, barra de selección (`↑`, `↓`, `−span`, `+span`, `⧉`, `🗑`), *Undo/Redo* (`Ctrl+Z`/`Ctrl+Y`), *Diff & Save* (`Ctrl+S`) y rollback en disco, manteniendo alrededor el shell real de tu app (menú, tema, idioma).
- **Saltos directos al código en el editor**:
  - **Doble clic** en cualquier componente: botón con `action` → crea el stub `onXxx()` si falta y salta al método en la Screen PHP; contenedor → salta a su línea en `.layout.yaml`; resto → salta a la propiedad `$nombre` en PHP.
  - **Clic derecho** (menú contextual) o sección **`Code`** del Inspector: elige ir a `onXxx()`, `$propiedad`, regla en `UIRequest` o línea en `.layout.yaml`.
- **Recarga automática en Octane**: cuando un guardado o stub `onXxx()` modifica un archivo `.php` bajo RoadRunner/Octane, el controlador programa `octane:reload` al finalizar la petición.
- **Variables de entorno opcionales**:
  - `USIM_DESIGN_OVERLAY`: `true`/`false` para forzar activación/desactivación (por defecto automático en `APP_ENV=local`; nunca activo en producción/staging).
  - `USIM_EDITOR`: preset del protocolo URI del editor (`vscode`, `vscode-insiders`, `cursor`, `windsurf`, `antigravity`, `phpstorm`, `idea`, `sublime`).
  - `USIM_EDITOR_URL_TEMPLATE`: plantilla custom con placeholders `{file}`, `{file_encoded}`, `{line}` y `{column}`.
  - `USIM_EDITOR_PATH_MAP`: mapeo de rutas para devcontainers/Docker, p. ej. `"/workspaces/app=/home/user/app"`.
  - `USIM_EDITOR_OPEN_MODE`: `auto` (por defecto), `url` o `cli`. En modo `auto`, dentro de devcontainers / Remote-SSH / WSL detecta automáticamente el binario `remote-cli/code` de VS Code y un socket IPC vivo en `/tmp/vscode-ipc-*.sock` para abrir el archivo en la ventana conectada sin configuración. Fuera de una sesión remota, busca en `PATH`/`PATHEXT` el binario CLI local correspondiente a `USIM_EDITOR` (`code`, `code-insiders`, `cursor`, `windsurf`, `antigravity`, `phpstorm`, `idea`, `subl`) y lo ejecuta sin shell (`Process` con `argv`, seguro en Windows y rutas con espacios); en `runShellCli()`, los placeholders compuestos `{path}:{line}:{column}` y `{path}:{line}` se escapan como un solo argumento. Solo si el CLI no existe o falla cae a un deep link (`vscode://...`) y muestra un toast informativo interactivo (`Launching <scheme>://…`) con enlace clickeable `Open in IDE`, botón `Copy path` y cierre manual (reenviando `usim:open-editor-url` vía `postMessage` cuando Studio corre dentro de `#dm-designer-frame`). Si la sesión remota falla, copia `ruta:línea` al portapapeles.
  - `USIM_EDITOR_CLI`: comando usado en modo `cli` (por defecto `code --goto {path}:{line}:{column}`).
  - `USIM_EDITOR_REMOTE_CLI`: ruta explícita opcional al binario `remote-cli/code` si la autodetección no aplica en tu entorno.

> El modo standalone **`php artisan usim:design`** (`/_usim/design`) sigue disponible tal cual para inspeccionar screens aisladas o ejecutar `--list` / `--undo`. Para el **mapa arquitectónico completo 2D** de la app (Screens, DTOs, Services, Repositories, ServiceProviders y Data Stores), visita **`/design`** — consulta [USIM_ARCHITECTURE_MAP_GUIDE.md](USIM_ARCHITECTURE_MAP_GUIDE.md).

---

## 1. Uso desde consola (CLI — modo standalone)

No necesitas tener el servidor levantado previamente: `php artisan usim:design` detecta si el puerto objetivo (`--port=`, `--url=` o `APP_URL`) ya está escuchando. Si está activo (por ejemplo `./usim.sh` / Octane), lo reutiliza y finaliza al abrir el navegador; si no hay servidor escuchando en un host local, levanta automáticamente un `php artisan serve` temporal hasta que presiones `Ctrl+C`. Usa `--no-serve` si quieres desactivar el arranque automático.

```bash
# Listar todas las screens declarativas (.layout.yaml) del proyecto
php artisan usim:design --list

# Incluir también las screens built-in del paquete (en modo solo lectura)
php artisan usim:design --list --vendor

# Abrir el Studio en el selector de pantallas
php artisan usim:design

# Abrir directamente una screen por nombre corto, ruta relativa, slug o FQCN
php artisan usim:design Auth/Login
php artisan usim:design login --no-open
php artisan usim:design login --no-open --no-serve
php artisan usim:design Catalog/ProductManager --port=8000

# Crear una screen declarativa nueva vía usim:screen y abrirla inmediatamente
php artisan usim:design Orders/OrderSummary --new
php artisan usim:design Orders/OrderSummary --new --type=workspace --visibility=authenticated --request --i18n
php artisan usim:design Orders/OrderSummary --new --dry-run

# Revertir el último guardado realizado desde el Studio (pila LIFO)
php artisan usim:design --undo
php artisan usim:design --undo --dry-run
php artisan usim:design --undo --force
```

---

## 2. Modelo de seguridad (solo desarrollo local)

Como USIM Layout Studio escribe archivos `.layout.yaml` y sincroniza clases PHP en disco, aplica un **triple candado de seguridad**:

1. **Entorno estricto**: `UsimServiceProvider` **solo registra** las rutas `/_usim/design*` cuando `app()->environment(['local', 'testing'])`. En `production` o `staging` las rutas no existen (`404`).
2. **Restricción de origen local**: el middleware `EnsureLocalDesignSession` rechaza peticiones externas fuera de loopback/red local (`403`).
3. **Token efímero CLI**: cada invocación de `php artisan usim:design` genera un token aleatorio de 4 horas almacenado con hash SHA-256 en `storage/framework/usim-design-session.json` (`chmod 0600`), propagado en cookie `HttpOnly; SameSite=Strict` y cabecera `X-USIM-Design-Token`.

> Las screens nativas del paquete (`vendor/*`) se abren siempre en **modo solo lectura** como referencia visual; únicamente las screens de `app/UI/Screens` pueden guardarse en disco. Desde **`v4.8.0`**, al inspeccionar una screen `vendor/*` sin override puedes pulsar **`✨ Extend in App`** en la barra superior (`POST /_usim/design/api/extend-screen` / `php artisan usim:extend screen:<RelativePath>`) para crear su subclase heredada y `.layout.yaml` local en `app/UI/Screens/`.

---

## 3. Anatomía del IDE de 3 paneles

### Barra superior (`Topbar`) y barra de Slots
- **Selector de Screen**: cambia de pantalla sin volver a la terminal (con checkbox `Vendor` para inspeccionar screens del paquete).
- **Barra de Slots**: permite alternar entre `main`, `top_bar`, `left_panel`, `right_panel`, `bottom_panel` y `status_bar`, además de agregar (`+ Add slot…`) o eliminar slots auxiliares.
- **Switcher de Viewport**: prueba instantáneamente en **Desktop (`100%`)**, **Tablet (`768px`)** y **Móvil (`375px`)**.
- **Mostrar ocultos (`Hidden`)**: revela componentes declarados con `visible: false` (con borde punteado) para poder seleccionarlos y editarlos.
- **Tema Claro / Oscuro**: alterna entre el modo oscuro y el modo claro Muted Daylight Slate.
- **Deshacer / Rehacer**: pila en memoria (`Ctrl+Z` / `Ctrl+Y`) que se reinicia automáticamente tras cada guardado exitoso para no revertir cambios ya persistidos + botón **`⟲ Rollback`** con confirmación explícita (`confirm()`) antes de restaurar los archivos escritos en el último guardado en disco.
- **Paneles laterales redimensionables**: los bordes interiores de los paneles izquierdo (`Palette`/`Outline`) y derecho (`Inspector`) incluyen separadores arrastrables (`180px`–`540px`), doble clic para restablecer el ancho por defecto y persistencia automática en `localStorage` (`usim_ds_left_w`, `usim_ds_right_w`).

### Panel izquierdo (`Palette` | `Outline`)
- **Palette**: componentes USIM agrupados por categoría (*Layout & Containers*, *Form Inputs*, *Actions*, *Display*, *Collections*). Puedes **arrastrarlos al canvas** o hacer clic en **`+`** para insertarlos dentro del contenedor seleccionado.
- **Outline**: árbol jerárquico completo del slot activo. Permite seleccionar, reordenar y anidar componentes mediante drag-and-drop incluso en estructuras profundas.

### Canvas central (WYSIWYG real)
- Renderiza el borrador en vivo mediante `DesignPreviewCompiler` + `LayoutOrchestrator` + `UIRenderer` real, hidratando traducciones (`.key`) y datos de muestra seguros para colecciones (`ItemList`).
- **Drag & Drop estructurado (sin coordenadas absolutas)**:
  - Al arrastrar sobre un componente verás indicadores precisos de inserción **Antes** (línea superior), **Después** (línea inferior) o **Dentro** (borde verde punteado sobre contenedores).
- **Barra flotante de selección**: al seleccionar un elemento ofrece acciones de un clic para mover arriba/abajo (`↑` / `↓`), ajustar `span` (`−span` / `+span`), duplicar (`⧉`) o eliminar (`🗑`).

### Panel derecho (`Inspector`)
- **Identity**: `name` (validado como identificador PHP único) y `visible`.
- **Grid & Placement**: `span`, `width`, `align`, `justify`.
- **Container Grid** (en contenedores): presets rápidos de columnas (`[1fr]`, `[1fr, 1fr]`, `[1fr, 1fr, 1fr]`, `[1fr, auto]`, `[2fr, 1fr]`, `[auto, auto]`), editor libre de `cols`, `gap`, `default_span`, `align`, `justify`.
- **Widget Properties**: propiedades contextuales propias de cada componente (`label`, `placeholder`, `type`, `required`, `readonly`, `style`, `variant`, `size`, `icon`, `action`, `text`, `searchable`, `selection_mode`, `max_height`, etc.). Para componentes `Image`, `Image Src / URL` es un combobox editable con miniaturas que lista automáticamente las imágenes de `public/images/` (y del `Storage Directory` configurado en `usim.upload_disk`), permitiendo también escribir URLs externas.

---

## 4. Diff YAML y sincronización con Screen PHP y `UIRequest`

Al pulsar **Diff YAML** o **Save** (`Ctrl+S`), el Studio abre un modal de confirmación antes de escribir en disco que muestra:

1. **Diff línea por línea** entre el `.layout.yaml` actual en disco y el nuevo YAML canónico.
2. **Resumen de sincronización de código PHP** (con checkboxes activables/desactivables):
   - **Screen PHP properties**: inyecta imports `use Idei\Usim\Components\...;` y propiedades tipadas `protected <Tipo> $<nombre>;` para los componentes nuevos (usando `nikic/php-parser`, sin alterar lógica existente).
   - **Limpieza segura de propiedades huérfanas**: detecta propiedades `UIElement` eliminadas/renombradas en el layout. Si no están referenciadas en métodos PHP, ofrece eliminarlas junto con su `use` si queda sin uso (`sync_remove_orphaned_properties`); si siguen referenciadas en algún método, las conserva y muestra una advertencia con los métodos afectados para actualizarlos o hacer la propiedad nullable.
   - **Button `onXxx()` stubs**: genera automáticamente `public function on<Accion>(array $params = []): void` para botones nuevos cuyo `action` aún no tenga handler en la Screen.
   - **Linked `UIRequest` rules**: si la Screen tiene un `UIRequest` asociado (detectado vía `FieldTargetContextResolver`), agrega automáticamente las entradas de `$map`, `rules()` (infiriendo `required`/`nullable` y `email`/`numeric`/`date`/`url`/`boolean`/`string`) y `attributes()` para nuevos campos de entrada editables.
3. **Rollback LIFO garantizado**: cada guardado registra un snapshot completo en `.usim-design-history.json`, reversible en un clic desde **⟲ Rollback** o con `php artisan usim:design --undo`.

---

## 5. Textos e i18n (edición directa de archivos `lang/`)

Cuando una propiedad traducible (`label`, `text`, `placeholder`, `help_text`, `title`, `alt`, `caption`, `tooltip`, etc.) usa una clave relativa (`.email.label`) o explícita (`t:common.save`):

- **Editor por idioma en el Inspector**: muestra la clave resuelta (copiable con `⧉`), un campo por cada idioma activo (`en`, `es`…), indicador `⚠ missing` si falta en alguno y advertencia `used in N places` con botón **Make local copy** si la clave se comparte entre pantallas.
- **Edición inline en el canvas**: presiona **`F2`** sobre el componente seleccionado (o **✎ Edit text** en el menú contextual) para editar directamente su texto en el idioma activo del preview. El **doble clic** sigue reservado para saltar al código.
- **Selector de idioma del preview**: alterna entre idiomas activos desde la barra superior (standalone) o la barra de herramientas del drawer (overlay) para comprobar desbordes y traducciones en contexto.
- **Convertir literal en clave**: si escribes texto plano en una propiedad traducible, el Inspector ofrece **Convert to translation** (genera una clave relativa `.campo.prop`, copia el texto como borrador a todos los idiomas y marca los demás como `copied`).
- **Validación y guardado atómico**: los borradores se ven al instante en el preview sin tocar disco. El modal **Diff & Save** lista cada cambio en `lang/{locale}/...` y advierte si difieren placeholders (`:name`) o segmentos plurales (`|`). Al confirmar, los archivos `lang/` se actualizan junto con el YAML y PHP dentro de la misma pila de rollback LIFO (`--undo`). Desde **`v4.8.4`**, al abrir **Diff & Save** o pulsar `Ctrl+S` se confirma automáticamente el campo enfocado del Inspector, el backend invalida stat cache, OPcache y la caché en memoria del traductor de Laravel al guardar o hacer rollback, y el frontend cancela previews obsoletos y resincroniza el canvas inmediatamente tras guardar para evitar desfasajes entre el Inspector y la vista previa.

> **Soporte para `i18n: auto` (`v4.8.3+`)**: las pantallas generadas con `i18n: auto` cuyas propiedades traducibles (`text`, `label`, `placeholder`, etc.) no están escritas explícitamente en el `.layout.yaml` también se resuelven automáticamente (reutilizando `TranslationAutoHydrator`) y muestran el editor por idioma completo con un badge **`auto`**. Los borradores se previsualizan en vivo sin mutar el AST ni la BD, la edición inline (`F2` / *Edit text*) actualiza `translationDrafts` en vez de sobrescribir el YAML con un literal, y los campos vacíos sin clave asociada ofrecen **`+ Bind translation key`**.

---

## 6. Cuándo usar `usim:design` vs `usim:field`

- Usa **`php artisan usim:design`** para reorganizar layouts, agrupar campos en filas/contenedores, cambiar `cols`/`span`/`appearance`/`padding`, editar slots (`top_bar`, `left_panel`, `right_panel`), probar responsive y añadir botones/labels/inputs rápidos sincronizados con Screen PHP y `UIRequest`.
- Usa **`php artisan usim:field add|remove`** cuando quieras agregar o eliminar un campo persistido completo a lo largo de **todo el stack de dominio** (DTO + Repository + Eloquent Model `$fillable`/`casts` + migración `->after(...)` + diccionarios i18n EN/ES).
