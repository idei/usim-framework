# USIM Layout Studio (`php artisan usim:design`) — Guía de Uso (`v4.6.0+`)

**USIM Layout Studio** es el diseñador visual local integrado en `idei/usim` para editar de forma interactiva cualquier pantalla declarativa basada en `.layout.yaml` (pantallas simples, modales, formularios, CRUDs Master-Detail y extensiones `usim:extend`), utilizando el **mismo motor CSS/JS real de USIM** (`ui-renderer.js`, `ui-theme-tokens.css` y componentes modulares) para garantizar una vista previa WYSIWYG fiel sin requerir builds de Vite/NPM.

---

## 1. Uso desde consola (CLI)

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

> Las screens nativas del paquete (`vendor/*`) se abren siempre en **modo solo lectura** como referencia visual; únicamente las screens de `app/UI/Screens` pueden guardarse en disco.

---

## 3. Anatomía del IDE de 3 paneles

### Barra superior (`Topbar`) y barra de Slots
- **Selector de Screen**: cambia de pantalla sin volver a la terminal (con checkbox `Vendor` para inspeccionar screens del paquete).
- **Barra de Slots**: permite alternar entre `main`, `top_bar`, `left_panel`, `right_panel`, `bottom_panel` y `status_bar`, además de agregar (`+ Add slot…`) o eliminar slots auxiliares.
- **Switcher de Viewport**: prueba instantáneamente en **Desktop (`100%`)**, **Tablet (`768px`)** y **Móvil (`375px`)**.
- **Mostrar ocultos (`Hidden`)**: revela componentes declarados con `visible: false` (con borde punteado) para poder seleccionarlos y editarlos.
- **Tema Claro / Oscuro**: alterna entre el modo oscuro y el modo claro Muted Daylight Slate.
- **Deshacer / Rehacer**: pila en memoria (`Ctrl+Z` / `Ctrl+Y`) + botón **Rollback** para revertir el último guardado en disco.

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

## 5. Cuándo usar `usim:design` vs `usim:field`

- Usa **`php artisan usim:design`** para reorganizar layouts, agrupar campos en filas/contenedores, cambiar `cols`/`span`/`appearance`/`padding`, editar slots (`top_bar`, `left_panel`, `right_panel`), probar responsive y añadir botones/labels/inputs rápidos sincronizados con Screen PHP y `UIRequest`.
- Usa **`php artisan usim:field add|remove`** cuando quieras agregar o eliminar un campo persistido completo a lo largo de **todo el stack de dominio** (DTO + Repository + Eloquent Model `$fillable`/`casts` + migración `->after(...)` + diccionarios i18n EN/ES).
