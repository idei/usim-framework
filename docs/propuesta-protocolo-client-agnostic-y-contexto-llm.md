# Propuesta Arquitectónica: Evolución del Protocolo USIM hacia Layout Client-Agnostic (Contexto y Prompt para LLM)

| Campo | Valor |
| :--- | :--- |
| **Workspace** | `/workspaces/usim-framework` |
| **Paquete core** | `packages/idei/usim` |
| **Versión actual** | **USIM `v5.2.0`** (`PHP ~8.5.0`, `Laravel ^13.0` / `illuminate/*: ^13.0`) |
| **Licencia / Gobernanza** | `AGPL-3.0-or-later` + Dual Commercial Licensing ([LICENSE.md](../packages/idei/usim/LICENSE.md), [COMMERCIAL_LICENSE.md](../packages/idei/usim/COMMERCIAL_LICENSE.md), [TRADEMARK.md](../packages/idei/usim/TRADEMARK.md), [CLA.md](../packages/idei/usim/CLA.md)) — titularidad institucional **IDEI — FCEFyN — UNSJ** |
| **Creador oficial / Arquitectura** | `composer create-project idei/usim-project Project` y arquitectura *vendor-first* (`php artisan usim:extend`) |
| **Rama** | `main` *(Fase 1 / `v5.2.0` ya mergeada desde `protocol-refactoring` y verificada en `main`)* |
| **Estado** | **Fase 1 (`v5.2.0`) completada, mergeada en `main` y verificada** (1.101 tests Pest · 10.002 assertions + 107 tests JS + PHPStan nivel 9 con 0 errores), incluyendo Simulador/Inspector de `ClientContext` con marco visual en `StatusBar` (`debug`) — **lista para iniciar Fase 2** |
| **Alcance inmediato** | Backend USIM + Cliente Web actual (+ compatibilidad con USIM Layout Studio) |
| **Fuera de alcance inmediato** | Implementación de `Canvas`/`Scene` 3D, VR y renderizadores nativos (documentados solo como contexto de horizonte futuro) |

---

## 1. Contexto y Problema Original

USIM (*UI Services Implementation Model*) es un framework **Server-Driven UI** sobre Laravel en el que cada `Screen` PHP concentra la definición de la interfaz, su estado y las reglas de interacción. El cliente actúa como un renderizador reactivo que:

1. Carga el árbol inicial de componentes vía `GET /api/ui/{screen}`.
2. Envía interacciones de usuario vía `POST /api/ui-event` (y consultas de solo lectura / medios binarios vía `GET /api/ui-data`).
3. Mantiene identidad de sesión/pestaña mediante `X-UI-Client-Id` (o cookie `ui_client_id`) y estado serializado vía `X-USIM-Storage` (codificado como `b64:<base64>` por el renderer web).
4. Aplica deltas incrementales sobre su árbol local.

### Contratos y plantillas existentes en el repositorio

Esta propuesta no parte de cero; debe alinearse y consolidar la documentación de contrato que ya vive en el paquete y en `docs/`:

- [docs/framework/PROTOCOLO_UI.md](framework/PROTOCOLO_UI.md) — especificación conceptual EBNF y ciclo de vida.
- [packages/idei/usim/docs/usim_json_contract.md](../packages/idei/usim/docs/usim_json_contract.md) — contrato observado en pruebas/helpers, incluyendo `GET /api/ui-data` y el header real `X-UI-Client-Id`.
- [packages/idei/usim/docs/usim_contract_v1_proposal.md](../packages/idei/usim/docs/usim_contract_v1_proposal.md) — propuesta de *envelope* tipado y versionable v1 (`contract_version`, `payload_mode`, `request_id`, `timestamp`, `components`, `meta`, `errors`).
- [packages/idei/usim/docs/client_templates/](../packages/idei/usim/docs/client_templates/) — plantillas iniciales para clientes alternativos ([android_kotlin_template.md](../packages/idei/usim/docs/client_templates/android_kotlin_template.md), [flutter_template.md](../packages/idei/usim/docs/client_templates/flutter_template.md), [ios_swift_template.md](../packages/idei/usim/docs/client_templates/ios_swift_template.md)).

### Necesidad planteada

Reforzar la filosofía *client-agnostic* de USIM para facilitar en el futuro la creación de renderizadores fuera de la web —Desktop, Android/iOS y plataformas de gaming (Godot, Unity, Unreal)— eliminando la dependencia de CSS para definir medidas, posiciones, estados visuales y comportamiento responsivo, y soportando dispositivos con **alternancia dinámica de orientación** (`portrait` ↔ `landscape`, celulares, tablets y plegables) sin pérdida de estado ni degradación UX.

### Hipótesis evaluada inicialmente

Se evaluó mover el **motor de layout al backend** (*Server-Side Layout Engine*):

- Que el cliente envíe sus dimensiones en píxeles y orientación (`portrait` | `landscape`).
- Que el servidor calcule la geometría (`x`, `y`, `width`, `height`) y devuelva posiciones en **porcentaje (`%`)** mediante el diffing.
- Que el cliente web no necesite CSS de medidas ni posiciones, buscando que una `Screen` se vea exactamente igual sin importar la resolución del monitor.

**Decisión arquitectónica:** esta hipótesis fue **descartada como estrategia general** (salvo para nichos muy específicos de relación de aspecto fija como kioscos/cartelería digital) en favor de un **modelo en dos capas** (protocolo de layout abstracto *Portable Core* + `ClientContext` semántico en dos ejes) complementado con **cuatro planos explícitos de estado** (`state_*`, `store_*`, `local_*`, `ClientContext`).

---

## 2. Fundamentos Arquitectónicos: Por qué se descarta el Layout en `%` desde el Servidor

### 2.1 Ceguera al tamaño intrínseco del contenido (*Text Shaping*)

Para calcular que un bloque comienza en `y: 34.2%`, el backend necesita saber cuánto midió el bloque anterior. El servidor **no conoce el tamaño real de renderizado del contenido**:

- Depende de la fuente del sistema operativo (Roboto en Android, Segoe UI en Windows, San Francisco en macOS).
- Depende del idioma activo y la longitud de las traducciones (USIM soporta i18n dinámico, con variaciones de ±25–35% entre idiomas).
- Depende del *kerning*, saltos de línea y escala tipográfica de accesibilidad configurada por el usuario.
- Tampoco conoce la altura real de tablas, tarjetas o formularios multilínea (nota: el propio método `Table::fitContainer()` en USIM v5.1.1 viola actualmente este principio calculando filas por página con alturas fijas en píxeles desde PHP y debe desacoplarse).

Sin un motor local de medición de fuentes (`measureText`), el servidor solo puede **estimar** cajas: en cuanto el contenido supera el porcentaje asignado, se recorta o se solapa con el componente siguiente.

### 2.2 Efecto diapositiva, DPI y relaciones de aspecto extremas

Escalar toda una UI proporcionalmente mediante porcentajes produce el **"efecto diapositiva/PDF"**:

- Un `width: 20%` equivale a ~688 px en un ultrawide 3440×1440 (sidebar desproporcionado) y a ~78 px en un teléfono portrait de 390 dp (inusable).
- Los **píxeles físicos engañan**: un teléfono moderno de 1080×2400 px físicos tiene un ancho similar en píxeles a un monitor Full HD, pero mide ~6 cm (~390–412 dp).
- La distinción `portrait` vs `landscape` por sí sola no basta — **y un único eje de ancho tampoco basta**: un teléfono en `landscape` (~844×390 dp, con ~190 dp útiles al abrirse el teclado virtual) tiene un ancho clasificable como `expanded`, pero es estructuralmente opuesto a un monitor de escritorio en `landscape` (1920×1080).
- En gaming coexisten relaciones de aspecto muy dispares: **16:10** (Steam Deck), **16:9** (TV/consolas con *overscan*), **21:9** y **32:9** (PC ultrawide 5120×1440), y **20:9** (móviles con *notch* / *safe areas*).

Una buena UX **no escala componentes proporcionalmente**, sino que **refluye y reorganiza** el espacio manteniendo tamaños ergonómicos legibles (ej. controles táctiles ~44–48 dp, tipografía constante).

### 2.3 Impacto en diffing incremental, latencia y caché

Una fortaleza central de USIM es emitir deltas mínimos. Si la geometría en `%` se calcula en el backend:

- Cada resize de ventana, rotación del dispositivo, aparición del teclado virtual o arrastre de un `Split` (`draggable: true` en [workbench-layout.layout.yaml](../packages/idei/usim/src/Layout/workbench-layout.layout.yaml)) exigiría un round-trip HTTP/WS y un diff masivo recalculando casi todo el árbol.
- Introduce *lag* visual y saltos, rompiendo la fluidez esperada de 60/120 fps.
- Fragmenta el caché de snapshots en el backend por cada resolución exacta de ventana/dispositivo.

### 2.4 Fricción con clientes nativos y motores de gaming

Los frameworks modernos de Android, Desktop y gaming están diseñados alrededor de contenedores declarativos, no de coordenadas porcentuales absolutas:

- **Android (Jetpack Compose) / Flutter / SwiftUI / Qt / Avalonia:** optimizados para `Row`/`Column`/`Box`/`weight`, scroll virtualizado (`LazyColumn`/`RecyclerView`), manejo automático de *insets* (notch, barra de estado, teclado) y accesibilidad.
- **Godot 4 / Unity / Unreal:** resuelven multi-resolución mediante un **espacio de coordenadas virtuales** (`stretch_mode = canvas_items`, `CanvasScaler`, `DPI Scaling Curve`) + contenedores flexibles + anclajes con *offsets* lógicos y *safe areas*.
- Posicionar todo por `%` absolutos rompe el scroll nativo, el cálculo automático de navegación por foco (teclado / D-Pad / gamepad) y obliga a reimplementar primitivas que la plataforma ya resuelve gratis.

### 2.5 Excepción documentada

Las coordenadas porcentuales dentro de un área fija **sí tienen sentido** en un nicho concreto: **cartelería digital, kioscos o dashboards de sala de control** con relación de aspecto bloqueada (16:9 o 9:16). Si se requiere en el futuro, debe modelarse como un **tipo de contenedor opcional** (ej. `FixedAspectCanvas`), nunca como el motor de layout general de USIM.

### 2.6 Otras alternativas evaluadas y descartadas para el núcleo HTTP

- **Superficie gráfica en backend con *Dirty Rectangles* (estilo VNC / Remote Framebuffer):** aunque permitiría un cliente universal que solo pinta imágenes, dispara el consumo de RAM/CPU/GPU en servidor (12–24 MB por pestaña HiDPI), invalida el 80–100% del viewport en scroll/modales/tema/rotación, introduce *input lag* en texto y scroll, y destruye controles nativos móviles (teclado contextual, autofill, accesibilidad) y el modo *headless*/IA (`agent_context`). Si en el futuro se requiere streaming de píxeles (CAD/3D/simulación pesada), debe modelarse como un **componente aislado opcional** (ej. `RemoteViewport`), nunca como reemplazo del árbol lógico semántico.
- **YAML o formato binario en HTTP estándar (`GET /api/ui/*`, `POST /api/ui-event`):** YAML es solo formato de autoría en disco (`.layout.yaml`), nunca *wire format* (no tiene parser nativo en navegadores y es mucho más lento que `JSON.parse()`). Frente a codecs binarios (MessagePack/Protobuf/opcodes), en HTTP con Brotli/gzip un delta de 1–5 KB cabe en un solo paquete TCP y `json_encode`/`JSON.parse` consumen < 0.05 ms (< 0.1% del RTT total). Además, la actualización en `O(1)` por mutación depende de usar un `Map<id, Component>` indexado por el ID numérico plano —no de usar bytes. Se mantiene **JSON** como formato canónico en HTTP y el modelo lógico queda desacoplado del transporte para permitir negociación de codecs binarios solo si a futuro existe un canal WebSocket de alta frecuencia (30–60 Hz para gaming/VR).

---

## 3. Arquitectura Objetivo (Modelo en Dos Capas + Planos de Estado)

La solución acordada mantiene el backend como fuente de verdad estructural, separando claramente **qué estructura se renderiza** (protocolo *Portable Core* + overrides responsivos client-side), **en qué clase de entorno se muestra** (`ClientContext` en dos ejes) y **dónde persiste cada tipo de estado** (`state_*` / `store_*` / `local_*`).

### 3.1 Capa 1 — Protocolo de Layout Abstracto (*Portable Core* sin CSS + Preparación RTL)

El objetivo no es sacar el layout del cliente, sino **sacar CSS del protocolo**:

#### Primitivas de contenedor
- `stack` (`vertical` | `horizontal`, eliminando `'flex'` de `LayoutType`)
- `grid` estructurado (columnas/filas y ubicación de celda en datos estructurados, no strings CSS)
- `split` (paneles divididos redimensionables con degradación declarativa en `compact` tanto para orientación horizontal como vertical)
- `scroll` (región desplazable)
- `overlay` / `anchor_layer` (capas superpuestas, popovers/sheets y HUDs)

#### Unidades lógicas portables
- `dp` (unidad lógica independiente de densidad: CSS `px` en Web, `dp` en Android, `pt` en Apple, unidad virtual en motores de juego)
- `weight` / `fr` (reparto proporcional del espacio disponible)
- `%` (solo cuando se expresa de forma relativa al contenedor padre, nunca como coordenada global absoluta calculada en backend)
- `auto` (ajustar al contenido) y `fill` (ocupar el espacio disponible del padre; reemplaza patrones web-only como `width: "min(460px, 92vw)"` por `width: fill` + `max_width: 460`, y `100vh` por `height: fill`)
- **Tokens de espaciado:** `none`, `xs`, `sm`, `md`, `lg`, `xl`, `2xl`, `3xl` (serializados como tokens o estructura lógica `{ top, bottom, start, end }`, nunca como strings CSS `"16px"` ni shorthands `"10px 20px 15px 25px"`)

#### Alineación y direccionalidad agnóstica (preparación RTL desde Fase 2)
- Eje principal/cruzado libre de Flexbox: `start`, `center`, `end`, `space_between`, `space_around`, `space_evenly`, `stretch`, `baseline` (reemplazando `'flex-start'`, `'flex-end'`, `'space-between'` en `AlignItems` y `JustifyContent` con retrocompatibilidad en el adaptador web).
- Márgenes, paddings, alineación de texto e íconos con extremos lógicos **`start` / `end`** (manteniendo compatibilidad con `left`/`right`), de modo que los idiomas RTL (`dir: "rtl"`) se espejen sin un *breaking change* futuro.

#### Anclajes agnósticos (sin `position_mode` CSS)
- `overlay_scope`: `'parent' | 'viewport'`
- `anchor`: 9 puntos (`TOP_START`/`TOP_LEFT`, `TOP_CENTER`, `TOP_END`/`TOP_RIGHT`, `MIDDLE_START`/`MIDDLE_LEFT`, `CENTER`, `MIDDLE_END`/`MIDDLE_RIGHT`, `BOTTOM_START`/`BOTTOM_LEFT`, `BOTTOM_CENTER`, `BOTTOM_END`/`BOTTOM_RIGHT`)
- `offset`: `{ x, y }` en unidades lógicas
- `respect_safe_area`: booleano opcional para evitar *notches*, barras dinámicas del sistema, *overscan* y teclado virtual
- **Reutilización unificada:** los mismos 9 anclajes aplican a componentes flotantes, **toasts** y **popovers** (resolviendo además la colisión donde `MenuDropdown::position()` y `Select::position()` hoy sobrescriben `UIComponent::position()`).

#### Política *Portable Core* vs. *Web-only Escape Hatches* (Decisión cerrada)
Para evitar ambigüedades entre compatibilidad multiplataforma y pragmatismo en apps web existentes, el protocolo v1 distingue explícitamente:
- **Portable Core (verificado por guardrails Pest en pantallas core y *vendor-first*):** componentes con semántica portable (`Container`, `Split`, `Form` desacoplado de JS inline/HTML attrs, `Table*`, `CardGrid`, `ItemCard`, `ItemList`, `Carousel`, `Calendar`, `Uploader`, `MenuDropdown`, `NavTree`, `Input`, `Textarea`, `Select`, `Checkbox`, `Button`, `NewLabel` sin HTML, `Image`, `Timer`).
- **Excluidos del contrato v1 portable (`@deprecated`):** `Card` (HTML crudo) y `Label` (HTML/Blade/`tag`/`font_size`).
- **Escape hatches explícitamente *web-only*:** `custom_class`, `custom_style`, `data_attributes`, `NewLabel::html()`, `RichText` con `toolbar` raw de SunEditor v3 / HTML crudo (en *Portable Core*, `RichText` debe evolucionar hacia `format: "markdown" | "html"` y presets semánticos `basic | standard | full`). Los tests de pureza fallarán si cualquier pantalla core o *vendor-first* usa escape hatches sin justificación en una allowlist explícita.

#### Mapeo 1:1 entre plataformas objetivo

| Concepto USIM agnóstico | Web (CSS) | Android (Compose) | Godot 4 (`Control`) | Unity (UI Toolkit / uGUI) | Unreal (UMG / Slate) |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Stack Vertical / Horizontal** | Flexbox (`column`/`row`) | `Column` / `Row` | `VBoxContainer` / `HBoxContainer` | `FlexDirection` (Yoga) / `*-LayoutGroup` | `VerticalBox` / `HorizontalBox` |
| **Peso / Fracción (`weight`/`fr`)** | `flex-grow` / `fr` | `Modifier.weight()` | `size_flags_stretch_ratio` | `flex-grow` / `LayoutElement.flexible*` | Slot `Fill` (con peso) |
| **Ajustar al contenido (`auto`)** | `auto` / `fit-content` | `wrapContentSize` | Tamaño mínimo automático | `auto` / `ContentSizeFitter` | Slot `Auto` |
| **Grid estructurado** | CSS Grid | `LazyVerticalGrid` | `GridContainer` | `FlexWrap` / `GridLayoutGroup` | `GridPanel` / `UniformGridPanel` |
| **Split redimensionable** | `Split` (drawer/sheet en compact) | Panel dual / Sheet | `HSplitContainer` / `VSplitContainer` | `TwoPaneSplitView` | `SSplitter` |
| **Capas / Overlay / HUD** | `position: absolute/fixed` | `Box` + `Alignment` | `Control` (Anchors) | `VisualElement` absolute / `RectTransform` | `CanvasPanel` / `Overlay` |

---

### 3.2 Capa 2 — `ClientContext` Semántico en Dos Ejes y Alternancia Dinámica de Orientación

El cliente informa su entorno al servidor de forma **discreta y semántica** (siguiendo **Material 3 Window Size Classes en dos ejes**) mediante el header dedicado `X-USIM-Client-Context`:

```json
{
  "platform": "web",
  "width_class": "expanded",
  "height_class": "compact",
  "orientation": "landscape",
  "input_mode": "touch",
  "locale": "es-AR",
  "timezone": "America/Argentina/San_Juan",
  "capabilities": {
    "color_scheme": "dark",
    "reduced_motion": false,
    "high_contrast": false,
    "safe_area": true,
    "hover": false,
    "dynamic_orientation": true,
    "hardware": {
      "camera": true,
      "microphone": true,
      "code_scanner": true,
      "geolocation": true,
      "motion": false,
      "pedometer": false,
      "passkeys": true,
      "nfc": false,
      "push_notifications": true,
      "wake_lock": true,
      "share": true,
      "clipboard": true,
      "haptics": false
    }
  }
}
```

- **`width_class`** *(alias `viewport_class` si se requiere compatibilidad)*:
  - `compact` (`< 600 dp`)
  - `medium` (`600–840 dp`)
  - `expanded` (`> 840 dp`)
- **`height_class`** *(decisión cerrada — imprescindible para celulares en landscape)*:
  - `compact` (`< 480 dp`) — identifica teléfonos en `landscape` (`844×390 dp`), evitando confundirlos con monitores desktop (`1920×1080`) aunque `width_class` sea `expanded`
  - `medium` (`480–900 dp`)
  - `expanded` (`> 900 dp`)
- **`orientation`:** `portrait` | `landscape`
- **`input_mode`:** `pointer` | `touch` | `gamepad` | `xr_controller`
- **`locale` (opcional):** locale del sistema operativo/navegador como fallback inicial cuando no exista `local_lang` guardado
- **`timezone` (opcional):** identificador IANA (ej. `Intl.DateTimeFormat().resolvedOptions().timeZone`) para que componentes como `Calendar` y `LogViewerDialog` muestren fechas/horas en la zona horaria real del usuario
- **`capabilities` (extensible):** `color_scheme` (`light` | `dark`), `reduced_motion`, `high_contrast`, `font_scale` (opcional), `safe_area`, `hover`, `dynamic_orientation`, y mapa pasivo `hardware` (detección de soporte de API sin disparar prompts de permisos ni *fingerprinting* de dispositivos concretos)

#### Estrategia híbrida ante rotación dinámica (`portrait` ↔ `landscape`, plegables y teclado virtual)

Un dispositivo móvil puede rotar en mitad de un formulario, una edición `MasterDetail`, un modal abierto o un recorte de imagen. Para garantizar 60/120 fps y **cero pérdida de estado**:

1. **Micro-layout client-side por defecto (sin round-trip):**
   - El ~90% de las adaptaciones de rotación (columnas de grid, horizontal→vertical en cards/forms, `Split` drawer vs side-by-side, colapso/sheet de `bottom_panel` en `height_class: compact`, `MenuDropdown`/`Select` como bottom sheet en `touch`/`compact`, `Calendar` agenda/puntos) se declaran mediante **overrides responsivos en `.layout.yaml` / JSON** y los ejecuta el cliente localmente sin pedir nada al servidor.
2. **Reacción macro en backend como *opt-in* por `Screen`/`Layout`:**
   - Solo las `Screen` o `AbstractLayout` que declaren explícitamente dependencia de contexto (ej. `protected bool $reactsToClientContext = true;` o dimensiones declaradas) reconstruyen su árbol PHP al cruzar un umbral de `width_class` / `height_class` / `orientation`. El resto responde no-op (actualizando la huella sin rebuild ni tráfico extra).
3. **Detección robusta anti-teclado virtual (Web):**
   - En navegadores móviles, enfocar un `<input>`/`<textarea>`/`RichText` encoge `window.innerHeight` y hace que `window.innerWidth > window.innerHeight` (e incluso `matchMedia('(orientation: landscape)')` en Android/WebViews) dispare un **falso `landscape`**, lo que provocaría un bucle infinito de re-render → blur → cierre de teclado → retorno a `portrait`.
   - El cliente web debe usar **`screen.orientation?.type`** como fuente primaria de orientación, bloquear cambios de orientación basados únicamente en caída de altura mientras un control editable esté enfocado o `visualViewport.height` colapse sin cambiar `innerWidth`, aplicar **debounce/histéresis (150–250 ms)** y usar **`AbortController`** en `POST /api/ui-event` para cancelar respuestas tardías de la orientación anterior.
4. **Preservación estricta de estado, IDs y diffs en rebuilds macro del backend (extendiendo el patrón `v5.1.1`):**
   - **Reutilizar el patrón de invalidación perezosa introducido en `v5.1.1` (`_locale`):** en `v5.1.1`, `ScreenSnapshotManager::resolveCachedSnapshot()` ya estampa metadatos internos en el nodo raíz del snapshot (`_locale` vía `Container::$snapshotLocale`, filtrado en `stripSnapshotMetadata()`, `Container::deserialize()` y `ComponentDiffer::INTERNAL_KEYS`, y conservado en `AbstractLayout::persistLayoutState()` vía `cacheScreenSnapshot()`), reconstruyendo el árbol visual **sin borrar `ui_screen_state:*` (`state_*`) ni cerrar modales activos**. Para `ClientContext` se debe extender exactamente ese mismo mecanismo añadiendo `_client_context` (vía `Container::$snapshotClientContext`) para pantallas/layouts opt-in, **sin llamar nunca a `clearCachedScreenSnapshot()`**.
   - **Preservar valores en edición:** `v5.1.1` ya preserva `state_*` y el stack modal, pero aún no transfiere los valores sucios de un formulario en curso al reconstruir `buildBaseUI()`. Al extender el mecanismo para rotación (`_client_context`), se deben migrar los valores de componentes editables del árbol anterior al nuevo por `name` (junto con valores sucios del cliente), y omitir `InteractsWithMasterDetail::hydrateDetailFields()` cuando `$state_detail_mode` sea `editing`/`creating`.
   - **Evitar corrupción de IDs y diffs:**
     - Asegurar que `ComponentIdGenerator` esté limpio para el contexto reconstruido antes de re-ejecutar `buildBaseUI()` en requests `POST /api/ui-event` (corrigiendo el riesgo donde `reserveContextId()` marca `$usedLocalIdsPerContext` sin poblar `$namedLocalIdsPerContext`, desplazando todos los componentes nombrados a `oldId + 1` por *linear probing*).
     - Exigir nombres estables en componentes dentro de ramas condicionales de `ClientContext` (evitando desplazamiento de IDs anónimos).
     - Reforzar `ComponentDiffer` para detectar cambios de `type` (forzar reemplazo de nodo) y cambios de orden estructural en contenedores.
   - **Ciclo de vida de timers nativos:** en clientes móviles (Android/iOS), la rotación no debe disparar de forma espuria `Timer` con `immediate: true` ni `on_focus`.

#### Patrón Octane-safe obligatorio y saneamiento preexistente (USIM v5.1.1)

A partir de v4.9.0–v5.1.1, USIM corre bajo PHP `~8.5.0` y Laravel `^13.0` con soporte explícito para procesos persistentes (Octane / RoadRunner).

- `ClientContext` se implementará como **DTO `readonly`** (PHP 8.5) registrado con `$this->app->scoped(...)` y limpiado en `PrepareUIContext::handle()` y en el listener `RequestReceived` de [UsimServiceProvider.php](../packages/idei/usim/src/UsimServiceProvider.php) (siguiendo el patrón de [DeviceDelegatedContext.php](../packages/idei/usim/src/Support/DeviceDelegatedContext.php)).
- **Saneamiento Octane obligatorio en Fase 1** (fugas preexistentes detectadas en la auditoría):
  1. Limpiar `Screen::$currentIncomingStorage` y `Screen::$currentQueryParams` entre requests (hoy nunca se limpian al terminar un request).
  2. Limpiar `AbstractLayout::$currentLayout` y `AbstractLayout::$activeHostScreen` en `RequestReceived`.
  3. Limpiar las colas/hashes de `UsimEventDispatcher` en `RequestReceived` (hoy solo se resetean en el `finally` de `UIEventController`).
  4. Limpiar `TranslationResolver::$contextClass` y resetear explícitamente `app()->setLocale(config('usim.i18n.default_locale'))` al inicio de `PrepareUIContext` antes de aplicar `local_lang`/`store_lang` (evitando fugas de idioma entre requests en el mismo worker).
  5. Mantener `LayoutFileLoader::$parsedCache` estrictamente sobre el YAML crudo de disco — jamás cachear definiciones ya evaluadas contra un `ClientContext`.

---

### 3.3 Modelo de Cuatro Planos de Estado (`state_*`, `store_*`, `local_*`, `ClientContext`), Tema `"system"` e i18n/RTL

Para evitar conflictos entre aislamiento por pestaña, persistencia de preferencias de usuario y telemetría efímera del dispositivo, el protocolo formaliza **4 planos ortogonales**:

| Plano / Prefijo PHP | Autoridad y alcance | Web | Android / iOS / Gaming | Ejemplos |
| :--- | :--- | :--- | :--- | :--- |
| **`state_*`** | Estado interno de flujo de `Screen` (solo servidor, caché `ui_screen_state`) | No viaja al cliente | No viaja al cliente | `$state_detail_mode`, `$state_selected_id`, `$state_active_screens` |
| **`store_*`** (`_crypt`) | Estado de **sesión / pestaña** sincronizado con el cliente | `sessionStorage` | Memoria de sesión / ventana | `$store_token_crypt`, contexto temporal de sesión |
| **`local_*`** (`_crypt`) *(nuevo)* | Preferencias **persistentes del dispositivo** sincronizadas con el cliente | `localStorage` | `DataStore` / `SharedPreferences` / `UserDefaults` / `user://` | `$local_theme`, `$local_lang`, densidad o preferencias de UI |
| **`ClientContext`** | Telemetría efímera del entorno físico (**solo cliente → servidor**) | Header `X-USIM-Client-Context` | Header `X-USIM-Client-Context` | `width_class`, `height_class`, `orientation`, `input_mode`, `capabilities` |

#### Reglas de diseño de `local_*`, Tema `"system"` e i18n/RTL
- **Transporte unificado sin nuevo header:** `store_*` y `local_*` se envían juntos en el mismo header `X-USIM-Storage` (`b64:<base64>`) y regresan en el meta-key `storage`. El cliente enruta por prefijo al persistir (`local_*` → `localStorage`/almacén durable nativo; `store_*` → `sessionStorage`/memoria de sesión).
- **Seguridad y retrocompatibilidad:** `store_token` / `store_token_crypt` permanecen estrictamente en `store_*` para preservar aislamiento por pestaña en Web. `PrepareUIContext` y `ui-renderer.js` leerán `local_lang` / `local_theme` con fallback automático a `store_lang` / `store_theme` para no romper pantallas existentes. En Web, un listener `window.addEventListener('storage', ...)` sincronizará cambios de `local_theme` entre pestañas abiertas.
- **Tema `"system"` real y saneamiento visual:**
  - `SUPPORTED_USIM_THEMES` soportará `'light' | 'dark' | 'system'`. Con `'system'`, el cliente resuelve light/dark según el SO (`prefers-color-scheme`) e informa el modo efectivo en `ClientContext.capabilities.color_scheme`.
  - Corregir FOUC inicial (`:root` light en CSS vs `DEFAULT_USIM_THEME = 'dark'` al final de `<body>`), actualizar `maskImage` en `<span class="ui-icon-svg">` ante `usim:theme-changed`, dar soporte dark a `image-crop-editor` y `tableheadercell`, y definir/alinear las variables CSS faltantes en `textarea` y `rich-text`.
- **i18n y RTL (`dir: "ltr" | "rtl"`):**
  - *Resuelto en `v5.1.1`:* el cambio de idioma ya **no** despacha `UsimEvent('reset_screen')` ni agrega `?reset=true` (`buildCurrentRedirectUrl()`), preservando `state_*` y el stack de modales activos gracias a la invalidación perezosa por `_locale` en `ScreenSnapshotManager`, y `<html lang>` ya se sincroniza dinámicamente en `app.blade.php` y `ui-renderer.js` (`applyPersistedLanguageFromStorage()` / `handleLanguageChange()`).
  - *Pendiente en esta evolución:* incorporar `dir` (`ltr` | `rtl`) en la metadata de idiomas (`config/usim.php`, `LanguageRecord`), en `change_language` y en `setDocumentLanguage()` (`<html dir>`); ofrecer una alternativa de re-hidratación de protocolo al `redirect($this->buildCurrentRedirectUrl())` basado en `Referer` para clientes nativos/headless; y eliminar gradualmente strings hardcoded en español/inglés dentro de los componentes JS (`calendar`, `card-grid`, `item-list`, `uploader`, `image-crop-editor`, `table` pagination bug `'« Previous'`/`'Next »'`, `ui-renderer`).

---

### 3.4 Overlays, Toasts, Modales y Saneamiento de Meta-Keys

- **Toasts (`toast`):**
  - Adoptar los 9 anclajes semánticos, tratar `message` como texto plano (eliminar `innerHTML` sin escapar), permitir múltiples toasts por request sin sobrescritura en `UIChangesCollector`, alinear defaults PHP/JS, respetar `env(safe-area-inset-*)` y añadir `role="alert"` / `aria-live`.
  - Corregir el bug de `z-index` en `raiseToastContainerAboveModals()` (`2400 !important` deja los toasts detrás de uploader `9000`, dropdowns `9999`, crop `10000` y carousel fullscreen `10000`).
- **Modales (`parent: "modal"`, `action`, `update_modal`):**
  - Añadir presentación adaptable por contexto (`presentation: "dialog" | "sheet" | "fullscreen_on_compact"`), preservando modales abiertos durante rotaciones o cambios de idioma.
  - Corregir el stacking context de `#modal-root` (`z-index: 1200`), añadir `role="dialog"` / `aria-modal` / focus trap / cierre con `Escape` (corrigiendo la detección de `.crop-editor-overlay` en `Uploader`) y corregir `update_modal` para soportar todos los tipos de campo (no solo `<input>`).
- **Saneamiento de meta-keys del protocolo:**
  - Unificar el esquema de `abort` (hoy mezcla `status_code` en `HandlesNavigation` y `code` en controllers) y la semántica HTTP entre `UIController`/`UIEventController` (`200`) y `UIDataController` (`403`).
  - Corregir `ScreenLifecycleOrchestrator::render()` para emitir `agent_context` también en pantallas envueltas en `AbstractLayout`, y registrar `agent_context` en `SPECIAL_UI_KEYS` y `UiMemoryRenderer::RESERVED_KEYS`.
  - Añadir listener `popstate` en `ui-renderer.js` para `navigate` y unificar la lista canónica y orden de ejecución de meta-keys en `usim_json_contract.md`, `usim_contract_v1_proposal.md` y `PROTOCOLO_UI.md`.

---

### 3.5 Convergencia con `usim_contract_v1_proposal.md`, Gobernanza AGPLv3 y Yoga/Taffy

- **No duplicar especificaciones:** toda evolución del JSON de layout, `ClientContext`, `local_*`, tema `"system"`, RTL y meta-keys debe converger en una única fuente de verdad alineada con [usim_json_contract.md](../packages/idei/usim/docs/usim_json_contract.md) y [usim_contract_v1_proposal.md](../packages/idei/usim/docs/usim_contract_v1_proposal.md), manteniendo sincronizadas las plantillas de [client_templates/](../packages/idei/usim/docs/client_templates/).
- **Contexto de licencia v5.0.0:** con el cambio a **`AGPL-3.0-or-later` + Dual Commercial Licensing** y [TRADEMARK.md](../packages/idei/usim/TRADEMARK.md), publicar un protocolo de layout agnóstico y abierto protege tanto al ecosistema *open-source* (renderizadores comunitarios compatibles) como a los despliegues comerciales/institucionales licenciatarios de IDEI — FCEFyN — UNSJ.
- **Paridad sub-píxel cross-platform (opcional futuro):** si más adelante se requiriera paridad geométrica exacta entre plataformas, el patrón estándar es embeber el mismo motor de layout en cada cliente (**Yoga** o **Taffy** vía WASM/JNI/FFI) consultando `measureText` localmente, manteniendo intacto este mismo árbol declarativo desde el backend.

---

## 4. Horizonte de Mediano/Largo Plazo (Solo Contexto — Fuera de Alcance Inmediato)

> [!IMPORTANT]
> **Esta sección NO forma parte de las tareas actuales.** Se documenta únicamente para que las decisiones presentes en el protocolo no cierren puertas a futuras líneas de evolución.

### 4.1 Clientes de Gaming (Godot, Unity, Unreal)
- Caso de uso ideal para USIM: *LiveOps* (tiendas, pase de batalla, lobbies, inventarios, pantallas de configuración, herramientas de admin/telemetría y simuladores/gemelos digitales).
- Consideraciones futuras en el protocolo:
  - Navegación sin cursor (`input_mode: gamepad`) mediante atributos declarativos `focusable`, `autofocus` y acción de `cancel`.
  - Frontera híbrida para HUDs a 60/120 fps: USIM define la estructura y el cliente actualiza valores de alta frecuencia mediante *local bindings* (ej. `bind: "player.hp"`).
  - *Safe areas* y *DPI Scaling* nativo de cada motor.

### 4.2 Futuro componente `Scene` / `Canvas` 3D autoritativo en backend
- En lugar de dibujo 2D imperativo, concebirlo como un **grafo de escena declarativo** (entidades con IDs determinísticos reutilizando el motor de diffing de USIM).
- Referenciar assets mediante formatos estándar abiertos (**glTF / GLB**) o identificadores lógicos, nunca rutas propietarias de un motor.
- Autoridad lógica en Laravel + Reverb mediante *intents* (`entity_interact`), manteniendo en el motor cliente la cámara/tracking local a 90/120 fps e interpolación (`lerp`/`slerp`).

### 4.3 Escenas VR y Gaming sobre Devices v2 (v4.9.0–v5.1.1)
A partir de **Devices v2**, USIM ya soporta dos modelos de identidad para dispositivos no-navegador —lo que encaja directamente con visores VR, consolas, handhelds o clientes nativos:

1. **Dispositivos institucionales (`scope: institutional`):** emparejamiento por código (`provisioning_mode: pairing`, [KioskScreen.php](../packages/idei/usim/src/Screens/Device/KioskScreen.php), `$guard = 'device'`, `$layout = null`) o autenticación *headless* con API key (`provisioning_mode: api_key`, headers `X-API-Key` / `X-USIM-API-Key`, middleware `usim.device`).
2. **Dispositivos personales delegados (`scope: personal`):** vinculados a un usuario humano (`PersonalDevicesDialog.php`, `DeviceDelegatedContext`), ejecutándose con `delegated_scopes` estrictos que bloquean acciones sensibles (incluyendo `debug` desde `v5.1.0` en `DevicesPolicyConfig::DEFAULT_FORBIDDEN_PERSONAL_SCOPES`) incluso si el propietario tiene rol `root`.

En un visor VR, el tracking 6DoF ocurre estrictamente local (para evitar *motion sickness*) y la UI de USIM se proyecta como paneles en el espacio 3D (*World-Space UI*) reutilizando el mismo árbol de layout agnóstico.

### 4.4 Capacidades de Dispositivo, Sensores, Captura Multimedia, QR/Barras y Biometría/Passkeys (Web + Móvil)

Para soportar a futuro interacción con hardware y servicios del dispositivo tanto en navegadores modernos como en clientes nativos (Flutter/Android/iOS), sin sobrecargar `POST /api/ui-event` ni introducir fugas de privacidad, el protocolo reserva **tres abstracciones coherentes**:

1. **Detección pasiva en `ClientContext.capabilities.hardware` (reservada desde Fase 1):**
   - Informa disponibilidad de APIs (`camera`, `microphone`, `code_scanner`, `geolocation`, `motion`, `pedometer`, `passkeys`, `nfc`, `push_notifications`, `wake_lock`, `share`, `clipboard`, `haptics`, más mapa extensible para `bluetooth`/periféricos) sin enumerar IDs de dispositivos ni pedir permisos al arrancar. Permite que cada `Screen` muestre controles acordes o degrade limpiamente (ej. sin cámara → `Input` manual o `Uploader` de archivo).
2. **Solicitudes puntuales bajo demanda (meta-key futura `device_request`):**
   - Un handler PHP emite `{ id, capability, params, on_success, on_error }`. El cliente gestiona el permiso del SO (`prompt | granted | denied | unavailable`) bajo interacción explícita del usuario y devuelve el resultado (o el motivo de rechazo) mediante un `POST /api/ui-event` estándar.
   - Cubre: **escaneo puntual QR/barras** (`scan_code` → `{ value, format }` decodificado 100% localmente en cliente: `qr`, `ean_13`, `code_128`, `pdf417` — ideal incluso para emparejamiento de *Devices v2*), **ubicación puntual** (`get_location`), **Passkeys / WebAuthn (FIDO2)** (`webauthn_register` / `webauthn_authenticate` con *challenge* criptográfico — nunca enviando datos biométricos ni flags booleanos al backend, y respetando `DevicesPolicyConfig::DEFAULT_FORBIDDEN_PERSONAL_SCOPES`), **lectura NFC puntual**, **portapapeles** (`clipboard`), **compartir nativo** (`share`), **impresión/exportación/enlaces externos** (`print`, `file_export`, `open_external`, `add_to_calendar`), **registro de token Push** (`push_notifications`, complemento a Reverb cuando la app está cerrada), **`wake_lock`** (clave para `KioskScreen`) y **`haptics`**.
3. **Componentes especializados con UI local o ciclo de vida continuo:**
   - **Captura multimedia:** `Uploader` con `sources: ['files', 'camera', 'gallery']` (ya en Fase 2), y a futuro `CameraCapture`, `CodeScanner` (escaneo continuo de lotes con `cooldown_ms` y `torch`) y `AudioRecorder` (preview/grabación 100% local a 30–60 fps y subida de archivo vía `/api/upload/temporary` → `temp_id`).
   - **Sensores no-visuales (hermanos de `Timer` sobre una base no-visual común):** `GeolocationSensor` (`watch` con `min_interval_ms`/`min_distance_m`), `MotionSensor` (eventos `shake` o muestras agregadas por ventana — nunca 100 Hz crudos por HTTP) y `PedometerSensor` (consultas por rango o muestreo con `pause_when_hidden`). En cliente, el estado de conectividad (`online | offline | metered`) permite pausar `Timer`s/autoplay automáticamente sin conexión.

---

## 5. Diagnóstico Exhaustivo del Estado Actual en USIM v5.1.1

Auditoría verificada contra el código real de `packages/idei/usim` en `v5.1.1`:

| Área / Archivos clave | Hallazgos verificados en v5.1.1 | Rol / Acción en la evolución |
| :--- | :--- | :--- |
| **Runtime, Snapshots, IDs y Diffing** ([UIStateRepository.php](../packages/idei/usim/src/Support/UIStateRepository.php), [ScreenSnapshotManager.php](../packages/idei/usim/src/Support/Lifecycle/ScreenSnapshotManager.php), [ComponentIdGenerator.php](../packages/idei/usim/src/Support/ComponentIdGenerator.php), [ComponentDiffer.php](../packages/idei/usim/src/Support/ComponentDiffer.php)) | `v5.1.1` ya implementó el patrón canónico de metadatos internos de snapshot (`_locale` en `ScreenSnapshotManager::resolveCachedSnapshot()` + `Container::$snapshotLocale` + `AbstractLayout::persistLayoutState()` + `ComponentDiffer::INTERNAL_KEYS`), invalidando perezosamente el árbol sin destruir `state_*` ni modales. Aún falta extender ese mismo patrón a `_client_context` (hoy `ui_state:{basename}:{clientId}` no detecta cambios de viewport/orientación), migrar valores de formularios en curso al reconstruir, resetear `ComponentIdGenerator` en rebuilds mid-request (`reserveContextId()` no llena `$namedLocalIdsPerContext`), reforzar `ComponentDiffer` (`type` y `_order`) y emitir `agent_context` cuando hay `AbstractLayout`. | Extender el patrón `_locale` de `v5.1.1` a `_client_context` (opt-in); preservar valores editables al rotar; reset limpio de IDs; reforzar `ComponentDiffer`; emitir `agent_context` con layouts. |
| **Middleware, Octane y Storage** ([PrepareUIContext.php](../packages/idei/usim/src/Http/Middleware/PrepareUIContext.php), [UsimServiceProvider.php](../packages/idei/usim/src/UsimServiceProvider.php), [HandlesScreenProperties.php](../packages/idei/usim/src/Concerns/HandlesScreenProperties.php), [UIChangesCollector.php](../packages/idei/usim/src/UIChangesCollector.php)) | `PrepareUIContext` no resetea locale cuando falta `store_lang` ni lee fallback body `storage`. Fugas Octane en `Screen::$currentIncomingStorage`/`$currentQueryParams`, `AbstractLayout::$currentLayout`/`$activeHostScreen`, `UsimEventDispatcher` y `TranslationResolver::$contextClass`. `front_store_key` tiene 4 defaults distintos. `UIChangesCollector` sobrescribe `toast` y `abort` mezcla `code`/`status_code`. | Parsear `X-USIM-Client-Context` (`scoped`); añadir prefijo `local_*`; cerrar todas las fugas Octane; unificar `abort` y lista de `toast`. |
| **ValueObjects, Concerns y Enums** ([Size.php](../packages/idei/usim/src/ValueObjects/Size.php), [Spacing.php](../packages/idei/usim/src/ValueObjects/Spacing.php), [ImagePlaceholder.php](../packages/idei/usim/src/ValueObjects/ImagePlaceholder.php), `Concerns/Has*.php`, `Enums/*.php`) | `Size` emite `vh`/`dvh`/`vw`/`rem`/`em`/`fit-content` y `min(..., 92vw)`. `Spacing` resuelve tokens a `"16px"` y shorthands CSS. `SvgImagePlaceholderGenerator` emite `data:image/svg+xml;base64`. `AlignItems`/`JustifyContent`/`LayoutType` serializan `'flex-start'`/`'flex-end'`/`'space-between'`/`'flex'`. `AspectRatio` (`'16:9'`) choca con `ItemCard`/`CardGrid` (`'16/9'`). `DialogType` usa emojis crudos. Sin `start`/`end` RTL ni contrato estructurado en `HasIcon`. | Emitir tokens y unidades portables (`dp`, `fr`, `fill`, `auto`); estructura `{ top, bottom, start, end }`; valores agnósticos en enums; metadatos declarativos para placeholders e íconos. |
| **Componentes Web-Heavy y Colisiones** ([Container.php](../packages/idei/usim/src/Components/Container.php), [UIComponent.php](../packages/idei/usim/src/Components/UIComponent.php), [Split.php](../packages/idei/usim/src/Components/Split.php), [Form.php](../packages/idei/usim/src/Components/Form.php), [Table.php](../packages/idei/usim/src/Components/Table.php), [RichText.php](../packages/idei/usim/src/Components/RichText.php), [NewLabel.php](../packages/idei/usim/src/Components/NewLabel.php), [Calendar.php](../packages/idei/usim/src/Components/Calendar.php), [Uploader.php](../packages/idei/usim/src/Components/Uploader.php), [MenuDropdown.php](../packages/idei/usim/src/Components/MenuDropdown.php), [Select.php](../packages/idei/usim/src/Components/Select.php), [NavTree.php](../packages/idei/usim/src/Components/NavTree.php), [Button.php](../packages/idei/usim/src/Components/Button.php), [Timer.php](../packages/idei/usim/src/Components/Timer.php)) | `Container` concentra `custom_style`, `custom_class`, `grid_template_*`, `box_shadow`, 16 colores de tabs y `hide_on` legacy. `Table::fitContainer()` calcula filas/alturas en px en backend. `RichText` expone HTML + SunEditor `buttonList` + base64 inline. `NewLabel` aún tiene `html()`/Blade/`for`/`inline`. `Form` incluye callbacks JS crudos y attrs HTML. `Calendar` usa `number_style` CSS raw y español hardcoded. `MenuDropdown`/`Select` sobrescriben `UIComponent::position()`. `Button` usa `fullWidth` (camelCase). `CardGrid`/`ItemList`/`NavTree` filtran FQCN PHP (`service`/`active_screen`) y `_storage_path`. `Timer` hereda traits visuales. | Definir *Portable Core* + escape hatches web-only; desacoplar `Table::fitContainer()`, `Calendar`, `Uploader`, `RichText`; resolver colisiones (`position()`, `full_width`, `error`, `AspectRatio`); retirar FQCN y `_storage_path` del payload. |
| **Layouts, Pantallas Vendor-First y Scaffolding** ([MainLayout.php](../packages/idei/usim/src/Layout/MainLayout.php), [workbench-layout.layout.yaml](../packages/idei/usim/src/Layout/workbench-layout.layout.yaml), [GridTrackNormalizer.php](../packages/idei/usim/src/Support/LayoutLoader/GridTrackNormalizer.php), [ElementPropertyApplier.php](../packages/idei/usim/src/Support/LayoutLoader/ElementPropertyApplier.php), `Screens/*`, `Presets/*`) | `100vh !important` recorta `status_bar` en móvil; `bottom_panel` carece de modo compacto y desborda en móvil landscape (`398px > 375px`). 11 YAMLs Auth/Units + `LogViewerDialog` usan `min(Xpx, 92vw/94vw)`. `LegalTerms` (`width: 800px`), `TranslateManager` (`860px` sin wrap), `BasicPreset` (`width: 400`), `KioskPreset` (`100vh`), `UsersManager` (`1fr 1fr 1fr auto`) y 11 listas con `max_height: 560` rompen móvil. `LayoutLoader` es single-pass y no entiende overrides responsivos. | Migrar `min(..., 92vw)` a `width: fill` + `max_width: X`; eliminar `100vh` y anchos fijos; añadir soporte de overrides responsivos en `.layout.yaml` / `LayoutLoader` sin contaminar `LayoutFileLoader::$parsedCache`. |
| **Debug Log Viewer `v5.1.0`** ([LogViewerDialog.php](../packages/idei/usim/src/Screens/Debug/LogViewerDialog.php), [ApplicationLogService.php](../packages/idei/usim/src/Services/Debug/ApplicationLogService.php), [StatusBar.php](../packages/idei/usim/src/Screens/StatusBar.php), [ui-components.css](../packages/idei/usim/resources/assets/css/ui-components.css)) | `ApplicationLogService` (Octane-safe, 2 MB EOF tail, `flock`+`ftruncate`) y permiso `debug` (bloqueado en `UnitGovernancePolicy` y `DevicesPolicyConfig`) son sólidos, pero `LogViewerDialog` es imperativo (sin `.layout.yaml`), usa `width: min(1120px, 94vw)`, **12 `custom_class`** + **375 líneas CSS** (`flex-wrap !important`, `min-height: 300px; max-height: 58vh`, colores hex duplicados light/dark en vez de tokens, `border-left`/`padding-left` físicos), **dos `NewLabel::html()`** (`renderLevelSummaryHtml()` y `renderColoredHtml()`) pese a que `readLog()` ya devuelve JSON estructurado, `btn_close_modal->label('✕')` Unicode, y `tmr_auto_refresh` reenvía hasta 1000 líneas HTML en cada tick por cambiar `date('H:i:s')`. En móvil landscape (`height_class: compact`, ~390 dp alto), `min-height: 300px` + toolbar de 7 controles produce doble scroll. En `StatusBar`, `btn_debug_logs` (`size('xs')`) queda bajo umbral táctil y en la franja recortada por `100vh`. | Migrar `min(1120px, 94vw)` → `width: fill` + `max_width: 1120`, `58vh`/`300px` → `height: fill`, presentación `fullscreen_on_compact` + colapso de toolbar en `height_class: compact`; reemplazar `renderLevelSummaryHtml()` por chips nativos y mover colores de severidad a tokens de `ui-theme-tokens.css`; evaluar `LogStream`/lista estructurada (o allowlist temporal explícita para `renderColoredHtml()`); optimizar `tmr_auto_refresh` por `mtime`/`size`; incluir en guardrails Pest de Fase 5. |
| **USIM Layout Studio** ([LayoutAstNormalizer.php](../packages/idei/usim/src/Design/LayoutAstNormalizer.php), [DesignPreviewCompiler.php](../packages/idei/usim/src/Design/DesignPreviewCompiler.php), [DesignComponentPalette.php](../packages/idei/usim/src/Design/DesignComponentPalette.php), [design-studio.js](../packages/idei/usim/resources/assets/js/design-studio.js)) | El switcher Desktop/Tablet/Mobile solo aplica `max-width` CSS en un `div` (sin `iframe`, sin altura ni toggle Portrait ↔ Landscape → no dispara `@media` ni `Split` compacto). `LayoutAstNormalizer` no recorre `Split` (`first`/`second`). Inspector hace `cols.join(', ')` y `Number(span)` → se rompe con `[object Object]`/`NaN` ante formatos estructurados/responsivos. | Integrar preview con `ClientContext` + toggle **Portrait ↔ Landscape** + altura real (`iframe`); actualizar `LayoutAstNormalizer`, Inspector y paleta para propiedades estructuradas y `Split`. |
| **Renderer Web, Tema, i18n, Toasts, Modales y CSS** ([ui-renderer.js](../packages/idei/usim/resources/assets/js/ui-renderer.js), [split/index.js](../packages/idei/usim/resources/assets/js/components/split/index.js), [ui-components.css](../packages/idei/usim/resources/assets/css/ui-components.css), [ui-theme-tokens.css](../packages/idei/usim/resources/assets/css/ui-theme-tokens.css), `components/*/index.js`) | `v5.1.1` ya sincroniza dinámicamente `<html lang>` (`app.blade.php` + `setDocumentLanguage()` / `applyPersistedLanguageFromStorage()`). Siguen pendientes: detección de orientación / `visualViewport` / `AbortController` en `POST /api/ui-event`; FOUC en tema (`:root` light vs JS `dark`) y bug de `maskImage` en íconos SVG temáticos; `image-crop-editor` sin dark theme y fuga de listeners `window`; `Carousel` sin `destroy()`; soporte RTL (`<html dir>`); strings hardcoded en JS y bug `'« Previous'`/`'Next »'` en `Table`; bug `z-index` en toasts (`2400 !important` < `9000–10000`) y `#modal-root` (`1200`); `navigate` sin `popstate`; y `@media` sobre `data-name="cnt_detail_form"` en `ui-components.css`. | Extraer `layout-style-adapter.js`; añadir guardia anti-teclado virtual + `local_*` + tema `"system"` + RTL `dir`; corregir bugs de `z-index`, `Carousel`, `ImageCropEditor`, `Uploader` Escape y `popstate`. |
| **Contratos, Plantillas y Tests** ([usim_json_contract.md](../packages/idei/usim/docs/usim_json_contract.md), [usim_contract_v1_proposal.md](../packages/idei/usim/docs/usim_contract_v1_proposal.md), [client_templates/](../packages/idei/usim/docs/client_templates/), [UiMemoryRenderer.php.stub](../packages/idei/usim/stubs/tests/Support/UiMemoryRenderer.php.stub), [UiScenario.php.stub](../packages/idei/usim/stubs/tests/Support/UiScenario.php.stub), [ScreenTestHarness.php](../packages/idei/usim/src/Testing/ScreenTestHarness.php)) | Contratos desactualizados respecto a los 17 `SPECIAL_UI_KEYS` y `b64:`. Plantillas Kotlin/Flutter/Swift omiten `X-UI-Client-Id`, `X-USIM-Client-Context`, `local_*` y primitivas de layout. `UiMemoryRenderer` solo tiene 11 `RESERVED_KEYS` y no borra descendientes en cascada cuando `parent === null`. `UiScenario` no soporta headers/contexto ni rotación y envía `storage` en body en eventos `input`. | Consolidar documentación de contrato; actualizar `UiScenario`, `UiMemoryRenderer`, `ScreenTestHarness`, `tests/js/`, `LayoutAstNormalizerTest` y plantillas móviles. |

---

## 6. Plan de Acción Incremental Revisado (5 Fases)

Estrategia incremental diseñada para obtener valor inmediato en el cliente web actual sin reescrituras traumáticas ni ruptura de apps consumidoras ni de Layout Studio.

### Tabla de Estado del Roadmap (`v5.2.0`)

| Fase | Estado | Resumen |
| :--- | :--- | :--- |
| **Fase 1** | ✅ **Completada (`v5.2.0`)** | `ClientContext` 2 ejes, `local_*`, tema `system` sin FOUC, rotación segura, higiene Octane/RoadRunner, Layout Studio Portrait/Landscape y Simulador Debug con marco visual. |
| **Fase 2** | ⏳ **Pendiente (Siguiente paso)** | *Portable Core* sin fugas CSS, grid estructurado, overrides responsivos en `.layout.yaml`, saneamiento de componentes y sincronización Layout Studio. Conviene dividir en **2A** (tokens/units/RTL + grid), **2B** (overrides responsivos YAML), **2C** (componentes/layouts + Layout Studio). |
| **Fase 3** | 🟡 **Parcialmente adelantada / Pendiente** | Ya hechos `_replace: true` (cambio de `type`), `popstate` y toggle `dir` en simulador; faltan anchors de 9 puntos/`overlay_scope`, toast/modal normalizados, `dir` en registro de idiomas y re-hidratación nativa en `onChangeLang`. |
| **Fase 4** | 🟡 **Parcialmente adelantada / Pendiente** | Ya hechos `O(1)` `Map` en `handleUIUpdate()` y `UsimSplitComponent` leyendo `getEffectiveViewportSize()`; faltan `layout-style-adapter.js`, retirar hacks CSS/JS por nombre, splits verticales, strings hardcoded y unificar `storage`. |
| **Fase 5** | 🟡 **Parcialmente adelantada / Pendiente** | Ya hechos helpers de testing (`UiScenario`, `UiMemoryRenderer`, `ScreenTestHarness`) y tests de Fase 1 + Simulador; faltan guardrails `toBeClientAgnosticPayload()` en toda la suite *vendor-first*, tests de AST estructurado, consolidación final de contratos y plantillas nativas. |

### Fase 1 — ✅ COMPLETADA (USIM v5.2.0): `ClientContext` en Dos Ejes + `local_*` + Rotación Segura + Higiene Octane + Preview en Layout Studio + Simulador Debug
**Objetivo:** establecer la base Octane-safe de contexto en dos ejes, persistencia `local_*` con tema `"system"`, rotación móvil segura sin pérdida de estado, saneamiento de bugs críticos de capas/Octane y herramienta de simulación visual en vivo.

- **Cliente web (`ui-renderer.js` + `shared/client-context.js` + `shared/ui-event.js`):**
  - [x] Construir y enviar `X-USIM-Client-Context` (`platform`, `width_class`, `height_class`, `orientation`, `input_mode`, `locale`, `timezone`, `capabilities` incluyendo `hardware` pasivo) en `GET /api/ui/*`, `POST /api/ui-event` y `GET /api/ui-data`.
  - [x] Detección robusta de cambio de clase/orientación: `screen.orientation.type` + `matchMedia` + **guardia anti-teclado virtual** (`visualViewport` / `activeElement`) + debounce (200 ms) + `AbortController` en `POST /api/ui-event`.
  - [x] Enrutamiento por prefijo en storage (`local_*` ↔ `localStorage` con sync cross-tab `window.addEventListener('storage', ...)` + `store_*` ↔ `sessionStorage`), con fallback `local_theme`→`store_theme` y `local_lang`→`store_lang`.
  - [x] Tema `'system'` en `SUPPORTED_USIM_THEMES` (preservando `'dark'` por defecto), bootstrap inline anti-FOUC en `<head>` (`app.blade.php`), `maskImage` en íconos SVG temáticos (`content-render.js`), `z-index` de toasts (`>= 20000`) y remoción del trapping `z-index: 1200` en `#modal-root`, `CarouselComponent.destroy()`, cleanup de `window` listeners en `ImageCropEditor`, y fix de `Escape` en `Uploader`.
- **Backend (`PrepareUIContext`, `UsimServiceProvider`, `HandlesScreenProperties`, `Screen`, `ScreenLifecycleOrchestrator`):**
  - [x] DTO `readonly` `ClientContext` (`width_class` + `height_class` + `ViewportSizeClass`, `Orientation`, `InputMode`) + `ClientContextHolder` registrado con `$this->app->scoped(...)` y limpiado en `PrepareUIContext::handle()` y `RequestReceived`.
  - [x] **Higiene Octane/RoadRunner:** limpiar en `RequestReceived` `Screen::$currentIncomingStorage`/`$currentQueryParams`, `AbstractLayout::$currentLayout`/`$activeHostScreen`, `UsimEventDispatcher`, `TranslationResolver::$contextClass` y `ClientContextHolder`. **Nota crítica (`v5.2.0`):** `UsimServiceProvider` usa un listener `static` que ejecuta `$event->sandbox->forgetInstance(ClientContext::class)` **sin** invocar `$this->app->setLocale()` (delegando el aislamiento de locale a `CreateConfigurationSandbox` + `FlushLocaleState` de Octane para evitar el error `Target class [config] does not exist` en el Request #2 de RoadRunner).
  - [x] `HandlesScreenProperties` soporta `local_*` (y `local_*_crypt`) junto a `store_*`, manteniendo `store_token*` en `store_*`.
  - [x] Helpers en `Screen`: `$this->clientContext()`, `$this->isPortrait()`, `$this->isLandscape()`, `$this->isCompactWidth()`, `$this->isMediumWidth()`, `$this->isExpandedWidth()`, `$this->isCompactHeight()`, `$this->isTouch()`, `$this->clientTimezone()`, `$this->hasHardware()`.
  - [x] **Reacción macro opt-in** al cambiar `ClientContext` extendiendo `_locale` (`v5.1.1`): `_client_context` en `ScreenSnapshotManager::cacheSnapshot()` (vía `Container::$snapshotClientContext`, protegido en `stripSnapshotMetadata()`, `Container::deserialize()` y `ComponentDiffer::INTERNAL_KEYS`), reconstruyendo `ui_state:*` perezosamente **sin borrar `ui_screen_state:*` (`state_*`) ni cerrar modales**, reseteando solo el contexto reconstruido vía `ComponentIdGenerator::resetContext()`, migrando valores de inputs por `name` y protegiendo `editing`/`creating` en `InteractsWithMasterDetail`.
  - [x] `agent_context` emitido también con `AbstractLayout` (y registrado en `SPECIAL_UI_KEYS`), y esquema `abort` unificado (`code` + `status_code` + `message`).
- **Layout Studio (`design.blade.php`, `design-studio.{js,css}`, `DesignStudioController`, `DesignPreviewCompiler`):**
  - [x] Toggle **Portrait ↔ Landscape** (`390×844` ↔ `844×390` Mobile, `768×1024` ↔ `1024×768` Tablet) y simulación de `client_context` en `DesignPreviewCompiler::compileSlot()`.
- **Simulador/Inspector Debug (`StatusBar`, `ClientSimulatorDialog`) + Landing/About (`v5.2.0`):**
  - [x] Botón `btn_debug_client_sim` en `StatusBar` protegido por `requirePermission('debug')` (pill ámbar `.is-simulating` con resumen del perfil activo) y modal vendor-first `ClientSimulatorDialog` registrado en `ComponentIdGenerator::BUILTIN_CONTEXTS`.
  - [x] Presets en 1 clic (`Real Device`, `Phone Portrait`, `Phone Landscape`, `Tablet`, `Desktop`, `Kiosk / TV`), overrides de `platform`/`width_class`/`height_class`/`orientation`/`input_mode`/`timezone`, `theme`/`language`/`dir` (`LTR`/`RTL`), `reduced_motion`/`high_contrast`, 10 toggles de `capabilities.hardware` e inspector JSON de solo lectura (`X-USIM-Client-Context` + storage `local_*` vs `store_*` censurado con `•••redacted•••`).
  - [x] Directiva `debug_client_context` (`set`/`clear`), override aislado en `sessionStorage` (`usim_debug_client_context_override`), limpieza automática en logout (`clear_auth`) o render sin permiso `debug`, **marco visual emulado centrado** (`390×844`, `580×380`, `768×1024`, `820×460`, `844×390`) con espejo CSS `compact` e integración en `UsimSplitComponent`.
  - [x] Landing bilingüe (`lang/{es,en}/landing.php`, `resources/views/landing.blade.php`) y `App\UI\Screens\About` (`VERSION = '5.2.0'`, vista responsive `about.about` con crédito al Instituto de Informática IDEI — FCEFyN — UNSJ) actualizados a `v5.2.0`.

### Fase 2 — ⏳ PENDIENTE (Siguiente paso): Normalización del Contrato *Portable Core*, Overrides Responsivos en YAML, RTL y Compatibilidad Layout Studio
**Objetivo:** eliminar fugas CSS en el JSON del núcleo, habilitar micro-layout responsivo declarativo client-side a 60 fps y preparar el protocolo para RTL sin romper `php artisan usim:design`.

1. **2A — Tokens de espaciado, unidades portables y RTL:**
   - [ ] Evolucionar `Spacing` a tokens (`"md"`) u objeto lógico `{ top, bottom, start, end }`; agregar soporte `start`/`end` en `HasMargin`, `HasPadding`, `Align` y `TextAlign`.
   - [ ] Delimitar en `Size` el subconjunto portable (`dp`, `%`, `fr`/`weight`, `auto`, `fill`) y reemplazar usos core de `100vh`/`100dvh`/`vw`/`rem`/`em`/`fit-content` y `min(Xpx, 92vw)` (11 YAMLs Auth/Units/Registered + `LogViewerDialog` → `width: fill` + `max_width: X`).
   - [ ] Migrar `AlignItems`, `JustifyContent` y `LayoutType` a valores agnósticos (`start`, `end`, `space_between`, sin `'flex'`), y unificar `AspectRatio` (`'16:9'`) y metadatos de `ImagePlaceholder` / `HasIcon`.
2. **2B — Grid estructurado y overrides responsivos declarativos client-side:**
   - [ ] Emitir desde `GridTrackNormalizer` representación estructurada (`grid_cols`, `grid_rows`, `cell: { row, col, row_span, col_span }`) y compilarla a CSS recién en el cliente web.
   - [ ] Soportar overrides responsivos declarativos en `.layout.yaml` (ej. `cols`, `layout`, `visible`, `slots.*.open` por `width_class`/`height_class`/`orientation`) compilados al JSON para resolverse en cliente sin round-trip, manteniendo `LayoutFileLoader::$parsedCache` estrictamente sobre YAML crudo.
3. **2C — Saneamiento de componentes web-heavy, layouts y pantallas core:**
   - [ ] Desacoplar `Table::fitContainer()` (cálculo de altura en cliente), limpiar `Calendar` (`locale`, `timezone`, `first_day_of_week`, `view_mode`, sin `number_style` CSS), `Uploader` (endpoint, `sources: ['files', 'camera', 'gallery']` y crop declarativo), separar base no-visual para `Timer` (y futuros sensores), limpiar `RichText` (`format` + presets de `toolbar`) y `Form` (retirar callbacks JS crudos del núcleo).
   - [ ] Resolver colisiones de protocolo (`MenuDropdown`/`Select` `position()`, `Button::fullWidth` → `full_width`, `error`/`error_message`, eliminar FQCN PHP `service`/`data_model`/`active_screen` y `_storage_path` del payload).
   - [ ] Corregir layouts/pantallas que rompen en móvil y landscape: `MainLayout`/`WorkbenchLayout` (`100vh` → `fill`/`100dvh` + `safe-area`, degradación de `bottom_panel` en `height_class: compact`, `sidebar` y `status_bar`), `LogViewerDialog` (`width: fill` + `max_width: 1120`, eliminar `min-height: 300px`/`58vh` por `height: fill`, migrar `renderLevelSummaryHtml()` a chips portables y colores de severidad a `ui-theme-tokens.css`, optimizar `tmr_auto_refresh` por `mtime`/`size`), `LegalTerms`, `TranslateManager`, `BasicPreset`, `KioskPreset`, `ModalPreset`, `UsersManager` y listas con `max_height: 560`.
   - [ ] Documentar `Card`/`Label` como excluidos de v1 y `custom_class`/`NewLabel::html()`/`RichText` raw como *escape hatches* web-only.
4. **2D — Sincronización con Layout Studio y contrato v1:**
   - [ ] Actualizar `LayoutAstNormalizer` (incluyendo traversal de `Split` `first`/`second` y claves responsivas), `DesignPreviewCompiler`, `DesignComponentPalette` (retirar `custom_class`/`min(..., 92vw)`/`64px`) y el Inspector de `design-studio.js` (sin `cols.join` ni `Number(span)` frágiles).

#### Desafíos Críticos de la Fase 2 y Sugerencias de Abordaje

1. **Retrocompatibilidad con ~1.100 tests existentes y apps consumidoras:**
   - *Desafío:* cambiar enums (`AlignItems`, `JustifyContent`, `LayoutType`), `Spacing`, `Size` o nombres de propiedades (`fullWidth` → `full_width`, `error` → `error_message`) de golpe romperá decenas de assertions Pest/JS y YAMLs existentes en apps consumidoras.
   - *Sugerencia:* aplicar el patrón ***consumer-tolerant primero, producer canónico después***. Primero enseñar al cliente web (`ui-renderer.js` / `container` / `split`) a aceptar **ambos** formatos (el nuevo *Portable Core* y el legado CSS); recién después migrar los serializers PHP, `GridTrackNormalizer` y los YAMLs core. Mantener los métodos PHP fluent existentes como alias retrocompatibles cuando sea trivial.

2. **Preservar round-trip sin pérdida en Layout Studio (`php artisan usim:design`):**
   - *Desafío:* `LayoutAstNormalizer`, `DesignPreviewCompiler`, `DesignComponentPalette` y el Inspector de `design-studio.js` hoy asumen tracks CSS como strings y no recorren completamente `Split` (`first`/`second`) ni bloques responsivos; un refactor descuidado puede borrar claves al guardar un `.layout.yaml` visualmente.
   - *Sugerencia:* definir primero el **esquema JSON/YAML canónico** de `grid_cols`/`grid_rows`/`cell` y `responsive:`. Actualizar `LayoutAstNormalizer` para recorrer `Split` y preservar claves desconocidas antes de tocar los YAMLs core, y protegerlo con tests de round-trip (`YAML → AST → YAML`) en `LayoutAstNormalizerTest.php`.

3. **Overrides responsivos client-side a 60 fps sin contaminar `LayoutFileLoader::$parsedCache`:**
   - *Desafío:* si se evalúan reglas responsivas en el servidor antes de cachear en `LayoutFileLoader::$parsedCache`, un request móvil contamina a uno desktop (y viceversa) bajo Octane/RoadRunner. Además, en el cliente, mutar `this.config` en sitio al cambiar de `compact` → `expanded` pierde los valores base originales.
   - *Sugerencia:* mantener `$parsedCache` estrictamente sobre **YAML crudo** y emitir el bloque `responsive:` declarativo en el payload JSON. En el cliente JS, separar `baseConfig` (inmutable respecto del viewport) de `effectiveConfig`, recalculando en cada evento `usim:client-context-changed` con una **precedencia explícita y determinista** (ej.: `base` → `orientation` → `width_class` → `height_class` → combinaciones compuestas).

4. **Reemplazar `100vh` / `min(Xpx, 92vw)` / `custom_class` sin colapsar alturas ni romper el marco del Simulador:**
   - *Desafío:* en `MainLayout`, `WorkbenchLayout` y `LogViewerDialog`, reemplazar `100vh`/`58vh`/`min-height: 300px` por `height: fill` puede colapsar contenedores a `0px` si algún ancestro intermedio pierde `height: 100%` / `min-height: 0`. Además, el marco visual de `ClientSimulatorDialog` (`v5.2.0`) ya depende de sobreescribir `100vh` → `100%` dentro de `#main`.
   - *Sugerencia:* empezar migrando modales y formularios simples (`Auth/*`, `Units/*`, `Registered`, `LogViewerDialog` → `width: fill` + `max_width`), validando visualmente con el botón `Sim` de `StatusBar` en `Phone Portrait`, `Phone Landscape` y `Tablet`. Dejar `WorkbenchLayout` / `MainLayout` como paso dedicado asegurando `min-height: 0` en toda la cadena flex/grid y usando `100dvh` solo en el adaptador web del root real (y `100%` bajo el marco emulado).

5. **Sanear componentes web-heavy y colisiones sin romper generadores Artisan (`usim:crud`, `usim:field`, `usim:screen`):**
   - *Desafío:* eliminar FQCN PHP (`service`, `data_model`, `active_screen`), `_storage_path`, callbacks JS en `Form` o cambiar `Table::fitContainer()` / `Uploader` / `Calendar` puede afectar scaffolding, `MasterDetail` y `LogViewerDialog`.
   - *Sugerencia:* preservar las firmas fluent PHP (`Button::fullWidth()`, `Table::fitContainer()`) cambiando únicamente la clave serializada del protocolo (ej. `full_width`, `fill_available_height`). Auditar y actualizar en paralelo `packages/idei/usim/src/Console/Commands/` y `packages/idei/usim/stubs/` para que el código generado nuevo ya nazca limpio. En `LogViewerDialog::renderLevelSummaryHtml()`, migrar a chips portables verificando que `DebugLogViewerModalTest` siga pasando.

6. **Soporte RTL (`start`/`end`) sin regresiones en LTR:**
   - *Desafío:* reemplazar `left`/`right` en `Spacing`, `HasMargin`, `HasPadding`, `Align` y `TextAlign` puede alterar paddings/márgenes existentes o alineación de tablas/menús en `es`/`en`.
   - *Sugerencia:* mapear `start`/`end` en el cliente web exclusivamente a **CSS Logical Properties** (`margin-inline-start/end`, `padding-inline-start/end`, `text-align: start/end`, `inset-inline-start/end`), manteniendo equivalencia exacta con `left`/`right` en LTR y probando el resultado inmediatamente con el selector `LTR / RTL` ya integrado en `ClientSimulatorDialog`.

7. **Control de alcance — ejecutar Fase 2 en 4 iteraciones independientes (2A → 2B → 2C → 2D):**
   - *Desafío:* intentar toda la Fase 2 en una sola rama/commit masivo multiplica los conflictos y dificulta diagnosticar regresiones.
   - *Sugerencia:* cerrar y verificar cada sub-fase por separado antes de pasar a la siguiente (**2A** → **2B** → **2C** → **2D**). En cada corte: publicar assets si hubo cambios JS/CSS (`php artisan vendor:publish --tag=usim-assets --force`), pasar **PHPStan Level 9** (`0` errores, sin `@phpstan-ignore`), **`node --test tests/js/*.test.mjs`** y **`php artisan test`**.

### Fase 3 — 🟡 PARCIALMENTE ADELANTADA / PENDIENTE: Consolidar Anchors Agnósticos, Overlays, Toasts, Modales e i18n/RTL
**Objetivo:** unificar el modelo de posicionamiento superpuesto y desacoplar flujos de idioma/modales/navegación de supuestos web.

- **Ya adelantado en `v5.2.0`:**
  - [x] `ComponentDiffer` emite `_replace: true` cuando cambia `type` en un mismo ID.
  - [x] Soporte `popstate` en SPA `navigate` (`ui-renderer.js`).
  - [x] Toggle temporal `dir="ltr" | "rtl"` en `ClientSimulatorDialog` para probar layouts en vivo.
- **Pendiente:**
  - [ ] Reemplazar `position_mode` por `overlay_scope` (`'parent' | 'viewport'`), `anchor` (9 puntos lógicos), `offset: { x, y }` y `respect_safe_area`, aplicándolo consistentemente a componentes flotantes, **toasts** y **popovers** (`MenuDropdown`/`Select`/`NavTree` degradando a sheet/drawer en `compact`/`touch`).
  - [ ] Normalizar `toast` (texto plano sin `innerHTML`, soporte multi-toast, `role="alert"`, `safe_area`) y `modal` (`presentation: dialog | sheet | fullscreen_on_compact`, `Escape`, focus trap, `role="dialog"`, `update_modal` completo).
  - [ ] Incorporar `dir: "ltr" | "rtl"` en registro de idiomas, `change_language` y `setDocumentLanguage()` (`<html dir>`), y ofrecer re-hidratación de protocolo en `onChangeLang` para clientes nativos/headless sin depender del `redirect($this->buildCurrentRedirectUrl())` basado en `Referer` (manteniendo la preservación de `state_*` y modales lograda en `v5.1.1`).
  - [ ] Reforzar `ComponentDiffer` para cambios en el orden de hijos.

### Fase 4 — 🟡 PARCIALMENTE ADELANTADA / PENDIENTE: Extraer `layout-style-adapter.js` y Limpiar el Cliente Web de Referencia
**Objetivo:** convertir al cliente web en la **implementación de referencia** limpia del contrato *Portable Core*.

- **Ya adelantado en `v5.2.0`:**
  - [x] Lookups `O(1)` con `Map` en `handleUIUpdate()` (`ui-renderer.js`).
  - [x] `UsimSplitComponent` escucha `usim:client-context-changed` y lee `USIM_CLIENT_CONTEXT.getEffectiveViewportSize()`.
- **Pendiente:**
  - [ ] Extraer de `ui-renderer.js` la traducción contrato JSON → estilos CSS/DOM (`applyCommonAttributes()`) hacia `layout-style-adapter.js`, centralizando ahí la retrocompatibilidad temporal para propiedades legadas CSS.
  - [ ] Retirar hacks acoplados a IDs/nombres específicos (`top-menu-bar` en `ui-renderer.js`, `[data-name="cnt_detail_form"]` / `[data-name="cnt_form_actions"]` en `ui-components.css`).
  - [ ] Unificar los umbrales restantes de `UsimSplitComponent` (`<= 768px`/`<= 680px`, añadiendo soporte compacto para splits verticales) y las reglas `@media` restantes con `width_class` / `height_class` de `ClientContext`.
  - [ ] Retirar strings hardcoded en español/inglés de los componentes JS (incluyendo `'« Previous'`/`'Next »'` de `table/index.js`) y unificar `components/storage/index.js` con el manejo central de `storage`.

### Fase 5 — 🟡 PARCIALMENTE ADELANTADA / PENDIENTE: Guardrails Automáticos (Tests Pest/JS), Consolidación de Contratos y Plantillas Nativas
**Objetivo:** blindar contra regresiones CSS/Octane/rotación y dejar listas las guías multiplataforma.

- **Ya adelantado en `v5.2.0`:**
  - [x] Extendidos `UiScenario` (`withClientContext`, `switchClientContext`, `withHeader`, `meta`), `UiMemoryRenderer` (`RESERVED_KEYS`, `agent_context`, `debug_client_context`, cascada `parent: null` / `_replace: true`) y `ScreenTestHarness` (`withClientContext`, `rotate`).
  - [x] Creadas suites `tests/Unit/ClientContextTest.php`, `tests/Feature/ClientContextAndOrientationTest.php` (incluyendo regresión de sandboxes consecutivos Octane `RequestReceived`), `tests/Feature/DebugClientSimulatorModalTest.php` y `tests/js/client-context-and-local-storage.test.mjs`.
  - [x] Actualización inicial de `packages/idei/usim/docs/usim_json_contract.md` y `docs/framework/THEMING_GUIDE.md` para `v5.2.0`.
- **Pendiente:**
  - [ ] Agregar `toBeClientAgnosticPayload()` y tests Pest sobre toda la suite core y *vendor-first* (`MainLayout`, `WorkbenchLayout`, `MasterDetailScreen`, `KioskScreen`, `LogViewerDialog`, `StatusBar`, `Auth\*`, `Admin\*`, `Units\*`, `Registered`, `PersonalDevicesDialog`, `MenuStub`) validando ausencia de fugas CSS prohibidas en *Portable Core* (`custom_class`, `vh`/`dvh`/`vw`/`rem`/`em`, `min(..., vw)`, `grid_template_columns` sin forma estructurada, `border`/`box_shadow` crudos, FQCN PHP, `_storage_path`).
  - [ ] Extender `tests/js/` (cobertura de `layout-style-adapter.js` y overrides responsivos) y [LayoutAstNormalizerTest.php](../tests/Unit/Design/LayoutAstNormalizerTest.php) (incluyendo `workbench-layout.layout.yaml`, `Split` y propiedades estructuradas/responsivas).
  - [ ] Consolidar `usim_json_contract.md`, `usim_contract_v1_proposal.md` y `PROTOCOLO_UI.md` en una especificación coherente (envelope v1, `b64:`, todos los meta-keys, `local_*`, `ClientContext` de 2 ejes y RTL).
  - [ ] Sincronizar [client_templates/](../packages/idei/usim/docs/client_templates/) (`android_kotlin_template.md`, `flutter_template.md`, `ios_swift_template.md`).

### Restricciones operativas obligatorias (USIM v5.2.0)
- **Plataforma:** PHP `~8.5.0` y Laravel `^13.0` (`illuminate/*: ^13.0`).
- **Octane / RoadRunner:** todo estado estático o *request-scoped* debe limpiarse tanto en `PrepareUIContext` como en el listener `static` `RequestReceived` dentro de `UsimServiceProvider` (usando `$event->sandbox`). **Nunca** invocar `$this->app->setLocale()` dentro de `RequestReceived`, ya que corre antes de `FlushLocaleState` de Octane y dispara `Target class [config] does not exist` sobre el sandbox anterior. `LayoutFileLoader::$parsedCache` solo cachea YAML crudo.
- **No romper herramientas de diseño/instalación:** preservar compatibilidad con `php artisan usim:design` (Layout Studio + In-App Design Overlay + `/design`) y `php artisan usim:install --web`.
- **Reglas del repo:** respetar [.agents/rules/usim-framework-rules.md](../.agents/rules/usim-framework-rules.md) y [usim_context_prompt.md](../packages/idei/usim/docs/usim_context_prompt.md).
- **Retrocompatibilidad:** mantener compatibilidad hacia atrás con apps consumidoras existentes (`store_theme`/`store_lang`, propiedades CSS legadas y meta-keys reservadas) durante la migración.
- **Frontera paquete vs. app:** los cambios de protocolo, middleware, `Screen`, ValueObjects, `Design\*` y assets del renderer van en `packages/idei/usim`, no mezclados en `app/`.
- **Assets frontend:** cada vez que se edite JS/CSS dentro de `packages/idei/usim/resources/assets/`, ejecutar `php artisan vendor:publish --tag=usim-assets --force`.
- **Verificación:** correr PHPStan Level 9 (`vendor/bin/phpstan analyse --memory-limit=1G`), las suites Pest y los tests JS (`node --test tests/js/*.test.mjs`) correspondientes a cada fase.

---

## 7. Prompt Listo para Copiar y Pegar en Otro LLM

Copia y pega el siguiente bloque en una nueva sesión con otro LLM / cliente de VS Code para retomar el trabajo desde **USIM v5.2.0** (con la Fase 1 ya completada):

```markdown
Asume el rol de ingeniero y arquitecto de software con experiencia en diseño de frameworks Server-Driven UI, experiencia de desarrollo (DX) y experiencia de usuario (UX).

Estamos trabajando en el repositorio monorepo Laravel **USIM Framework v5.2.0**:
- Workspace: `/workspaces/usim-framework`
- Paquete core del framework: `packages/idei/usim`
- Plataforma: PHP `~8.5.0` · Laravel `^13.0` (`illuminate/*: ^13.0`) · licencia `AGPL-3.0-or-later` (+ dual commercial)
- Rama actual: `main` (`v5.2.0` / Fase 1 ya mergeada y verificada)

### Estado actual (ya completado en v5.2.0 — NO reimplementar)
- **Fase 1 COMPLETA** (1.101 tests Pest · 10.002 assertions, 107 tests JS, PHPStan Level 9 en 0 errores):
  - `ClientContext` readonly DTO (`src/DTOs/ClientContext.php`), `ClientContextHolder` (`src/Support/ClientContextHolder.php`), enums `ViewportSizeClass`, `Orientation`, `InputMode`.
  - `local_*` / `local_*_crypt` en `localStorage` + `store_*` en `sessionStorage`, tema `'system'` (default `'dark'`) y bootstrap inline anti-FOUC en `app.blade.php`.
  - Tracker de orientación anti-teclado virtual (`resources/assets/js/components/shared/client-context.js`), reconstrucción lazy opt-in `_client_context` preservando `state_*`, `_dirty_values` y modo `editing` de `MasterDetail`, `ComponentIdGenerator::resetContext()` y `_replace: true` en `ComponentDiffer`.
  - Higiene Octane/RoadRunner (`PrepareUIContext` + listener `static` `RequestReceived` en `UsimServiceProvider` que hace `$event->sandbox->forgetInstance(ClientContext::class)`).
  - Toggle Portrait ↔ Landscape en Layout Studio + Simulador/Inspector de `ClientContext` en `StatusBar` (`src/Screens/Debug/ClientSimulatorDialog.php`, directiva `debug_client_context`, marco visual emulado y `UsimSplitComponent` conectado a `getEffectiveViewportSize()`).
  - `UiScenario`, `UiMemoryRenderer` (+ stub) y `ScreenTestHarness` extendidos, y Landing/`About` actualizados a `v5.2.0`.

### Lectura obligatoria antes de proponer o editar
1. `docs/propuesta-protocolo-client-agnostic-y-contexto-llm.md` (roadmap actualizado con el estado de Fases 1–5 **y la subsección `Desafíos Críticos de la Fase 2 y Sugerencias de Abordaje`**, que define la estrategia incremental `2A → 2B → 2C → 2D`).
2. Reglas y contratos existentes:
   - `.agents/rules/usim-framework-rules.md`
   - `packages/idei/usim/docs/usim_json_contract.md`
   - `packages/idei/usim/docs/usim_contract_v1_proposal.md`
   - `docs/framework/PROTOCOLO_UI.md`
3. Archivos clave para **Fase 2** dentro de `packages/idei/usim`:
   - `src/ValueObjects/Size.php`, `src/ValueObjects/Spacing.php`, `src/ValueObjects/ImagePlaceholder.php` y `src/Enums/*`
   - `src/Components/Container.php`, `src/Components/UIComponent.php` y componentes *Portable Core* / web-heavy (`Table`, `Calendar`, `Uploader`, `Timer`, `RichText`, `Form`, `Button`, `MenuDropdown`, `Select`)
   - `src/Support/LayoutLoader/GridTrackNormalizer.php`, `ElementPropertyApplier.php`, `LayoutFileLoader.php`
   - `src/Design/LayoutAstNormalizer.php`, `DesignPreviewCompiler.php`, `DesignComponentPalette.php` y `resources/assets/js/design-studio.js`
   - `src/Layout/workbench-layout.layout.yaml`, `src/Screens/Debug/LogViewerDialog.php` y YAMLs core de `Auth/`, `Units/`, `Registered`
   - `resources/assets/js/ui-renderer.js`, `resources/assets/js/components/split/index.js`, `resources/assets/css/ui-components.css`, `resources/assets/css/ui-theme-tokens.css`

### Decisiones arquitectónicas ya cerradas (no rediscutir)
1. **NO** calcular posiciones/geometrías en `%` desde el backend ni reemplazar JSON por YAML/binario/*dirty rectangles*.
2. **SÍ** evolucionar hacia **Portable Core sin CSS + RTL** (`stack`, `grid` estructurado, `split`, `scroll`, `overlay`/anchors de 9 puntos, unidades `dp`/`%`/`fr`/`auto`/`fill`, tokens de espaciado, alineación y extremos lógicos `start`/`end` + `dir: "ltr" | "rtl"`). Excluir `@deprecated` (`Card`, `Label`) de v1 y clasificar `custom_class`, `custom_style`, `NewLabel::html()` y `RichText` raw como *escape hatches* web-only.
3. **Octane pitfall crítico:** **NUNCA** invocar `$this->app->setLocale()` dentro del listener `RequestReceived` en `UsimServiceProvider` (se ejecuta antes de `FlushLocaleState` de Octane y dispara `Target class [config] does not exist` sobre el sandbox anterior en RoadRunner).
4. **LayoutFileLoader::$parsedCache** solo cachea YAML crudo (nunca evaluado por `ClientContext`).

### Reglas estrictas de trabajo
- **No implementes código todavía.** Primero presenta el diseño técnico concreto de **Fase 2** (dividida en 2A/2B/2C/2D) y consensuamos.
- **No hagas commits automáticos.**
- Respeta estrictamente la separación entre el framework (`packages/idei/usim`) y la app consumidora (`app/`).
- Preserva retrocompatibilidad del protocolo JSON, meta-keys reservadas, `php artisan usim:design` y `php artisan usim:install --web`.
- Cualquier cambio a assets de `packages/idei/usim/resources/assets/` requiere `php artisan vendor:publish --tag=usim-assets --force`.
- Verifica con `vendor/bin/phpstan analyse --memory-limit=1G` (Level 9, cero `@phpstan-ignore`), `node --test tests/js/*.test.mjs` y `php artisan test`.

### Objetivo de esta sesión
Ayúdame a diseñar técnicamente la **Fase 2** al detalle antes de escribir código:
1. **2A — Tokens, unidades portables y RTL:** `Spacing`, `Size`, `HasMargin`/`HasPadding`/`Align`/`TextAlign`, `AlignItems`/`JustifyContent`/`LayoutType`, `AspectRatio`, `ImagePlaceholder`/`HasIcon`.
2. **2B — Grid estructurado y overrides responsivos en `.layout.yaml`:** salida estructurada de `GridTrackNormalizer` + resolución client-side a 60 fps sin contaminar `LayoutFileLoader::$parsedCache`.
3. **2C — Saneamiento de componentes, colisiones y pantallas core:** `Table`, `Calendar`, `Uploader`, `Timer`, `RichText`, `Form`, `Button::full_width`, FQCN/`_storage_path`, `MainLayout`/`WorkbenchLayout`/`LogViewerDialog` y YAMLs móviles.
4. **2D — Compatibilidad bidireccional con Layout Studio:** `LayoutAstNormalizer`, `DesignPreviewCompiler`, `DesignComponentPalette` y `design-studio.js`.
5. Lista exacta de archivos a tocar, estrategia de retrocompatibilidad, plan de tests Pest/JS y riesgos.

Confirma que leíste el documento actualizado a USIM v5.2.0, verifica el estado real de los archivos mencionados en el repo y propón el diseño técnico de Fase 2 antes de escribir código.
```
