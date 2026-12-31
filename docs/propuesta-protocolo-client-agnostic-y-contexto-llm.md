# Propuesta Arquitectónica: Evolución del Protocolo USIM hacia Layout Client-Agnostic (Contexto y Prompt para LLM)

| Campo | Valor |
| :--- | :--- |
| **Workspace** | `/workspaces/usim-framework` |
| **Paquete core** | `packages/idei/usim` |
| **Versión actual** | **USIM `v5.4.0`** (`PHP ~8.5.0`, `Laravel ^13.0` / `illuminate/*: ^13.0`) |
| **Licencia / Gobernanza** | `AGPL-3.0-or-later` + Dual Commercial Licensing ([LICENSE.md](../packages/idei/usim/LICENSE.md), [COMMERCIAL_LICENSE.md](../packages/idei/usim/COMMERCIAL_LICENSE.md), [TRADEMARK.md](../packages/idei/usim/TRADEMARK.md), [CLA.md](../packages/idei/usim/CLA.md)) — titularidad institucional **IDEI — FCEFyN — UNSJ** |
| **Creador oficial / Arquitectura** | `composer create-project idei/usim-project Project` y arquitectura *vendor-first* (`php artisan usim:extend`) |
| **Rama** | `main` *(Fase 1 mergeada en `v5.2.0`; base actual en `v5.4.0` con `ItemList::selectedFirst`, notificaciones RBAC en vivo, rol `developer` con `debug` y fix de colapso local en `Split`)* |
| **Estado** | **Fase 1 (`v5.2.0`) completada y evolucionada hasta `v5.4.0` en `main`** (PHPStan nivel 9 con 0 errores + suites Pest y JS en verde), incluyendo Simulador/Inspector de `ClientContext` con marco visual en `StatusBar` (`debug`) — **lista para iniciar Fase 2 (`2A → 2E`)** |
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

#### Especificación Cerrada de *Wire Format* Portable v1 (Sin Ambigüedades)
Para evitar divergencias entre serializers PHP, PHPStan Level 9, `ComponentDiffer`, Layout Studio y renderizadores clientes, se fijan las siguientes convenciones de serialización JSON:

1. **Dimensiones (`Size::toProtocolValue(): int|float|string`):**
   - **Número (`int|float`)** = unidades lógicas **`dp`** por defecto (ej. `"max_width": 460`, `"min_height": 120`, `"width": 52`). Evita parsear sufijos `"dp"` en cada cliente.
   - **String semántico** reservado únicamente para: `"auto"`, `"fill"`, porcentajes relativos al contenedor padre (`"50%"`, `"100%"`) y pesos proporcionales (`"1fr"`, `"2fr"`).
   - `Size::fill()` reemplaza `100vh`/`100dvh` (`Size::screen()` pasa a `@deprecated`) y patrones web como `min(460px, 92vw)` (que se expresan como `width: "fill"` + `max_width: 460`). `Size::__toString()` se mantiene para retrocompatibilidad PHP, pero `HasSizing` serializa mediante `toProtocolValue()`.
2. **Espaciado y Extremos Lógicos (`Spacing::toProtocolValue(): int|float|string|array`):**
   - **Token canónico (`string`):** `"none" | "xs" | "sm" | "md" | "lg" | "xl" | "2xl" | "3xl"` (normalizando alias de entrada `'0'→'none'`, `'s'→'sm'`, `'m'→'md'`, `'l'→'lg'`, `'xxl'→'2xl'`, `'xxxl'→'3xl'`), o `"auto"`.
   - **Número (`int|float`):** medida explícita en `dp` (ej. `Spacing::dp(12)` / `Spacing::px(12)` → `12`).
   - **Objeto direccional lógico (`array`):** `{ "top"?: token|dp, "bottom"?: token|dp, "start"?: token|dp, "end"?: token|dp }` producido por `Spacing::each()` / `Spacing::symmetric()`, eliminando shorthands CSS `"10px 20px"`.
   - `HasPadding` y `HasMargin` incorporan `paddingStart()`/`paddingEnd()`/`paddingInline()` y `marginStart()`/`marginEnd()`/`marginInline()`, traducidos en Web a **CSS Logical Properties** (`padding-inline-start/end`, `margin-inline-start/end`).
3. **Grid estructurado (`grid_cols`, `grid_rows`, `cell`):**
   - Contenedor grid: `grid_cols` y `grid_rows` como listas ordenadas de tracks portables (ej. `[52, "1fr"]` o `["1fr", "1fr", "1fr"]`; un entero `cols: 3` en YAML se normaliza a `["1fr", "1fr", "1fr"]`).
   - Hijo ubicado en celda: `cell: { "col"?: int, "row"?: int, "col_span"?: int|"full", "row_span"?: int }` (omitiendo claves con default `1` cuando no aplican). El adaptador web compila `grid_cols`/`grid_rows`/`cell` a CSS Grid, manteniendo lectura retrocompatible de `grid_template_columns`/`grid_column` para código legado.
4. **DSL determinista y acotado de overrides responsivos (`responsive`):**
   - Se evita un mini-CSS de combinaciones arbitrarias. Un nodo o slot puede declarar un mapa `responsive` con claves semánticas fijas evaluadas **siempre en este orden determinista**:
     1. `compact` (`width_class === 'compact'`)
     2. `medium` (`width_class === 'medium'`)
     3. `expanded` (`width_class === 'expanded'`)
     4. `portrait` (`orientation === 'portrait'`)
     5. `landscape` (`orientation === 'landscape'`)
     6. `compact_height` (`height_class === 'compact'` — **evaluado al final** para que un teléfono en `landscape`, donde `width_class` es `expanded` pero `height_class` es `compact`, aplique ajustes de altura reducida sin ser pisado por `expanded`).
   - Solo se permite sobreescribir una **allowlist de propiedades de layout**: `layout`, `grid_cols` (`cols`), `grid_rows` (`rows`), `cell` (`span`/`at`), `gap`, `row_gap`, `column_gap`, `padding`, `width`, `height`, `min_width`, `max_width`, `min_height`, `max_height`, `visible`, `align_items`, `justify_content`, y en `Split`/slots: `open`, `collapsed_panel`, `split_size`, `split_orientation`.
   - En el cliente JS, cada componente conserva `_baseConfig` inmutable (actualizado al recibir deltas de `update()`) y recalcula `effectiveConfig` ante `usim:client-context-changed` sin perder valores originales al rotar de ida y vuelta.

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

## 5. Diagnóstico Auditado del Código (Base `v5.1.1` → Estado Actual en `v5.4.0`)

Auditoría verificada contra el código real de `packages/idei/usim` hasta **`v5.4.0`**, distinguiendo lo ya resuelto en `v5.2.0–v5.4.0` de la deuda activa para las Fases 2–5:

| Área / Archivos clave | Estado verificado en `v5.4.0` | Acción pendiente (Fases 2–5) |
| :--- | :--- | :--- |
| **Runtime, Snapshots, IDs y Diffing** ([UIStateRepository.php](../packages/idei/usim/src/Support/UIStateRepository.php), [ScreenSnapshotManager.php](../packages/idei/usim/src/Support/Lifecycle/ScreenSnapshotManager.php), [ComponentIdGenerator.php](../packages/idei/usim/src/Support/ComponentIdGenerator.php), [ComponentDiffer.php](../packages/idei/usim/src/Support/ComponentDiffer.php)) | ✅ **Resuelto en `v5.2.0`:** `_client_context` lazy snapshot invalidation (extendiendo `_locale`), preservación de `state_*`, modales, `_dirty_values` y modo `editing`/`creating` de `MasterDetail`, `ComponentIdGenerator::resetContext()`, `_replace: true` al cambiar `type` y `agent_context` con `AbstractLayout`. ⏳ **Pendiente:** detección explícita de reordenamiento de hijos en `ComponentDiffer`. | Reforzar `ComponentDiffer` para cambios de orden de hijos en contenedores (Fase 3). |
| **Middleware, Octane, Storage y RBAC Live** ([PrepareUIContext.php](../packages/idei/usim/src/Http/Middleware/PrepareUIContext.php), [UsimServiceProvider.php](../packages/idei/usim/src/UsimServiceProvider.php), [HandlesScreenProperties.php](../packages/idei/usim/src/Concerns/HandlesScreenProperties.php), [UIChangesCollector.php](../packages/idei/usim/src/UIChangesCollector.php), [StatusBar.php](../packages/idei/usim/src/Screens/StatusBar.php)) | ✅ **Resuelto en `v5.2.0–v5.4.0`:** `ClientContext` (`scoped`), `local_*` + `store_*`, cierre de fugas Octane con listener `static` `RequestReceived` (`$event->sandbox->forgetInstance(ClientContext::class)` sin `setLocale`), `abort` unificado (`code` + `status_code`), rol `developer` (`debug`) y `tmr_permissions_sync` en `StatusBar` que limpia `debug_client_context` si se revoca `debug`. ⏳ **Pendiente:** `UIChangesCollector` aún sobrescribe `toast` simple en vez de acumular cola multi-toast, y `UIDataController` vs `UIEventController` difieren en HTTP status ante `abort`. | Soportar múltiples `toast` por request sin sobrescritura y documentar/alinear semántica HTTP de `abort` (Fase 3). |
| **ValueObjects, Concerns y Enums** ([Size.php](../packages/idei/usim/src/ValueObjects/Size.php), [Spacing.php](../packages/idei/usim/src/ValueObjects/Spacing.php), [ImagePlaceholder.php](../packages/idei/usim/src/ValueObjects/ImagePlaceholder.php), `Concerns/Has*.php`, `Enums/*.php`) | ⏳ **Pendiente:** `Size` aún serializa vía `(string)` con `vh`/`dvh`/`vw`/`rem`/`em`/`fit-content`. `Spacing` resuelve tokens a `"16px"` y `Spacing::each()` concatena shorthands CSS `"t r b l"`. `SvgImagePlaceholderGenerator` emite SVG base64. `AlignItems`/`JustifyContent`/`LayoutType` serializan `'flex-start'`/`'flex-end'`/`'space-between'`/`'flex'`. `Align`/`TextAlign` solo tienen `left`/`center`/`right` (sin `start`/`end`). `AspectRatio` (`'16:9'`) choca con `ItemCard`/`CardGrid` (`'16/9'`). `DialogType` usa emojis crudos y `HasIcon` carece de contrato estructurado. | Implementar `toProtocolValue()` en `Size` y `Spacing`, extremos lógicos `start`/`end`, enums agnósticos y metadatos estructurados para placeholders e íconos (Fase 2A). |
| **Componentes Web-Heavy y Colisiones** ([Container.php](../packages/idei/usim/src/Components/Container.php), [UIComponent.php](../packages/idei/usim/src/Components/UIComponent.php), [Split.php](../packages/idei/usim/src/Components/Split.php), [Form.php](../packages/idei/usim/src/Components/Form.php), [Table.php](../packages/idei/usim/src/Components/Table.php), [RichText.php](../packages/idei/usim/src/Components/RichText.php), [NewLabel.php](../packages/idei/usim/src/Components/NewLabel.php), [Calendar.php](../packages/idei/usim/src/Components/Calendar.php), [Uploader.php](../packages/idei/usim/src/Components/Uploader.php), [MenuDropdown.php](../packages/idei/usim/src/Components/MenuDropdown.php), [Select.php](../packages/idei/usim/src/Components/Select.php), [NavTree.php](../packages/idei/usim/src/Components/NavTree.php), [Button.php](../packages/idei/usim/src/Components/Button.php), [Timer.php](../packages/idei/usim/src/Components/Timer.php)) | ✅ `v5.3.0` añadió `ItemList::selectedFirst()` declarativo. ⏳ **Pendiente:** `Table::fitContainer()` estima filas/píxeles en PHP (verificado: solo se usa en `app/UI/Screens/Demo/TableDemo.php` y `tests/Unit/TableFitContainerTest.php`). `RichText` expone SunEditor `buttonList` + HTML. `Form` incluye callbacks JS inline. `Calendar` usa `number_style` CSS y español hardcoded. `MenuDropdown`/`Select` sobrescriben `UIComponent::position()`. `Button` serializa `fullWidth` (camelCase). `CardGrid`/`ItemList`/`NavTree`/`Table` filtran FQCN PHP (`service`/`data_model`/`active_screen`) y `_storage_path`. `Timer` hereda traits visuales. | Introducir `Table::fillHeight()` (`fitContainer()` `@deprecated`), purgar FQCN/`_storage_path`, resolver colisiones (`position`, `full_width`, `error_message`) y sanear `Calendar`, `Uploader`, `RichText`, `Form` y `Timer` (Fase 2E). |
| **Layouts, Pantallas Vendor-First y Scaffolding** ([MainLayout.php](../packages/idei/usim/src/Layout/MainLayout.php), [workbench-layout.layout.yaml](../packages/idei/usim/src/Layout/workbench-layout.layout.yaml), [GridTrackNormalizer.php](../packages/idei/usim/src/Support/LayoutLoader/GridTrackNormalizer.php), [ElementPropertyApplier.php](../packages/idei/usim/src/Support/LayoutLoader/ElementPropertyApplier.php), `Screens/*`, `Presets/*`) | ⏳ **Pendiente:** `workbench-layout.layout.yaml` sigue en `height: 100vh`, tracks en `px` (`52px`, `250px`) y `bottom_panel` sin modo compacto en `height_class: compact`. 11 YAMLs Auth/Units/Registered + `LogViewerDialog` usan `min(Xpx, 92vw/94vw)`. `LegalTerms` (`800px`), `TranslateManager` (`860px`), `BasicPreset` (`400`), `KioskPreset` (`100vh`), `UsersManager` y 11 listas con `max_height: 560` rompen móvil. `GridTrackNormalizer` emite strings CSS (`repeat(...)`, `span N`) y `LayoutLoader` aún no emite `responsive:`. | Emitir `grid_cols`/`grid_rows`/`cell` y `responsive:` (Fase 2B); migrar layouts raíz, YAMLs core, `Presets/*` y stubs CLI (Fase 2D). |
| **Debug Log Viewer `v5.1.0`** ([LogViewerDialog.php](../packages/idei/usim/src/Screens/Debug/LogViewerDialog.php), [ApplicationLogService.php](../packages/idei/usim/src/Services/Debug/ApplicationLogService.php), [StatusBar.php](../packages/idei/usim/src/Screens/StatusBar.php), [ui-components.css](../packages/idei/usim/resources/assets/css/ui-components.css)) | `ApplicationLogService` y el gating RBAC `debug` (extendido al rol `developer` y a `tmr_permissions_sync` en `v5.4.0`) son sólidos, pero `LogViewerDialog` sigue con `width: min(1120px, 94vw)`, 12 `custom_class`, `min-height: 300px; max-height: 58vh`, colores hex duplicados, dos `NewLabel::html()` (`renderLevelSummaryHtml()` y `renderColoredHtml()`) y `tmr_auto_refresh` reenviando hasta 1000 líneas por cambiar `date('H:i:s')`. | Migrar `LogViewerDialog` a `width: fill` + `max_width: 1120`, `height: fill`, chips nativos con tokens en `ui-theme-tokens.css`, diff por `mtime`/`size` en `tmr_auto_refresh` y allowlist explícita si conserva `renderColoredHtml()` (Fase 2D). |
| **USIM Layout Studio** ([LayoutAstNormalizer.php](../packages/idei/usim/src/Design/LayoutAstNormalizer.php), [DesignPreviewCompiler.php](../packages/idei/usim/src/Design/DesignPreviewCompiler.php), [DesignComponentPalette.php](../packages/idei/usim/src/Design/DesignComponentPalette.php), [design.blade.php](../packages/idei/usim/resources/views/design.blade.php), [design-studio.js](../packages/idei/usim/resources/assets/js/design-studio.js)) | ✅ **Resuelto en `v5.2.0`:** toggle Portrait ↔ Landscape y simulación de `ClientContext` en `DesignPreviewCompiler`. ⏳ **Pendiente:** `design.blade.php` **no carga `components/shared/client-context.js`**; `LayoutAstNormalizer` no recorre `Split` (`first`/`second`) ni preserva bloques `responsive:`; `DesignComponentPalette` sugiere `min(..., 92vw)`/`64px`; e Inspector usa `cols.join(', ')` y `Number(span)`. | Cargar `client-context.js` y `layout-style-adapter.js` en `design.blade.php` (Fase 2A) y actualizar `LayoutAstNormalizer`, `DesignPreviewCompiler`, `DesignComponentPalette` e Inspector **antes** de migrar los YAMLs core (Fase 2C). |
| **Renderer Web, Blade Shells, Split y CSS** ([app.blade.php](../packages/idei/usim/resources/views/app.blade.php), [ui-renderer.js](../packages/idei/usim/resources/assets/js/ui-renderer.js), [split/index.js](../packages/idei/usim/resources/assets/js/components/split/index.js), [ui-components.css](../packages/idei/usim/resources/assets/css/ui-components.css), [ui-theme-tokens.css](../packages/idei/usim/resources/assets/css/ui-theme-tokens.css)) | ✅ **Resuelto en `v5.2.0–v5.4.0`:** anti-FOUC, tema `'system'`, `maskImage`, `z-index` toasts/modales, `Carousel.destroy()`, `ImageCropEditor` cleanup, `Uploader` Escape, `popstate`, `O(1)` `Map`, `Split` leyendo `getEffectiveViewportSize()` y **fix `v5.4.0` de handle visible al colapsar localmente**. ⏳ **Pendiente (hallazgos verificados en código):** `app.blade.php` y `design.blade.php` cargan JS por `<script>` clásico (`window.*`, sin bundler ESM); `applyCommonAttributes()` en `ui-renderer.js` **ignora por completo `padding_top`/`padding_right`/`padding_bottom`/`padding_left`** (pese a que `HasPadding` los emite) y normaliza números solo en `min_width`/`max_width` pero no en `width`/`height`/`min_height`/`max_height`; persisten hacks por nombre (`top-menu-bar`, `cnt_detail_form`), splits verticales sin modo compacto, strings hardcoded JS (`'« Previous'`/`'Next »'`) y `components/storage/index.js` duplicado. | Crear `components/shared/layout-style-adapter.js` desde Fase 2A (cargado en `app.blade.php` y `design.blade.php`), corrigiendo `padding_*` y `Size`/`Spacing`; limpiar hacks DOM/CSS, splits verticales, strings hardcoded y `storage` en Fase 4. |
| **Contratos, Plantillas y Tests** ([usim_json_contract.md](../packages/idei/usim/docs/usim_json_contract.md), [usim_contract_v1_proposal.md](../packages/idei/usim/docs/usim_contract_v1_proposal.md), [client_templates/](../packages/idei/usim/docs/client_templates/), `tests/*`) | ✅ **Resuelto en `v5.2.0`:** `UiScenario`, `UiMemoryRenderer`, `ScreenTestHarness` y suites de `ClientContext`/Simulador. ⏳ **Pendiente:** matcher `toBeClientAgnosticPayload()`, tests round-trip de todos los `.layout.yaml` con `Split` y `responsive:`, consolidación de contratos v1 y actualización de plantillas Kotlin/Flutter/Swift. | Completar guardrails automáticos, unificación documental y plantillas nativas en Fase 5. |

---

## 6. Plan de Acción Incremental Reescrito (5 Fases — Base `USIM v5.4.0`)

El plan se reestructura para eliminar retrabajo entre fases, cerrar de antemano el *wire format* JSON, proteger el round-trip de **USIM Layout Studio** *antes* de migrar los `.layout.yaml` del paquete y partir el saneamiento masivo de componentes en entregas atómicas verificables.

### Principios Rectores de la Reestructuración

1. **Adelantar `layout-style-adapter.js` al inicio de la Fase 2A (no esperar a Fase 4):** aplicar *consumer-tolerant primero, producer canónico después* exige traducir en el cliente los nuevos formatos (`Size` con `fill`/números `dp`, `Spacing` con tokens y `{ top, bottom, start, end }`, CSS Logical Properties RTL, `grid_cols`/`cell` y `responsive:`). Crear `resources/assets/js/components/shared/layout-style-adapter.js` desde 2A —registrado como `<script>` clásico antes de `ui-renderer.js` tanto en `app.blade.php` como en `design.blade.php`— evita engordar `ui-renderer.js` para volver a extraerlo en Fase 4 y garantiza paridad inmediata entre la app y el canvas de Layout Studio.
2. **Sincronizar Layout Studio (`2C`) *antes* de migrar los `.layout.yaml` core (`2D`):** si se migran los YAMLs del paquete a `width: fill`, `grid` estructurado y `responsive:` antes de actualizar `LayoutAstNormalizer` y el Inspector de `design-studio.js`, abrir o guardar cualquier pantalla en `php artisan usim:design` corrompería o descartaría claves. Por eso Studio pasa a **2C** y la migración de layouts/pantallas pasa a **2D**.
3. **Separar la migración de layouts/UX móvil (`2D`) del refactor de contratos de componentes pesados (`2E`):** desacopla los arreglos visuales de alto impacto (`100vh`, `min(..., 92vw)`, `WorkbenchLayout`, `LogViewerDialog`) de los cambios de API interna en `Table`, `Calendar`, `Uploader`, `RichText`, `Form` y `Timer`.

### Tabla de Estado del Roadmap (`v5.4.0`)

| Fase | Estado | Resumen Ejecutivo |
| :--- | :--- | :--- |
| **Fase 1** | ✅ **Completada (`v5.2.0`–`v5.4.0`)** | `ClientContext` 2 ejes, `local_*`, tema `system` sin FOUC, rotación segura, higiene Octane/RoadRunner, Layout Studio Portrait/Landscape, Simulador Debug con marco visual, más `ItemList::selectedFirst`, rol `developer` (`debug`), `tmr_permissions_sync` y fix de colapso local en `Split`. |
| **Fase 2** | ⏳ **Siguiente paso (`2A → 2E`)** | **2A:** `layout-style-adapter.js` + `Size`/`Spacing`/Enums/RTL. **2B:** Grid estructurado + `responsive:` client-side a 60 fps. **2C:** Sincronización bidireccional Layout Studio. **2D:** Migración de `MainLayout`/`WorkbenchLayout`, YAMLs core, `LogViewerDialog` y presets. **2E:** Saneamiento de componentes (`Table::fillHeight`, `Calendar`, `Uploader`, `RichText`, `Form`, `Timer`, colisiones y purga FQCN). |
| **Fase 3** | 🟡 **Parcialmente adelantada** | Ya hechos `_replace: true`, `popstate` y toggle `dir` en Simulador; faltan `overlay_scope` + anchors de 9 puntos unificados (flotantes, toasts, popovers), `toast` multi-mensaje, `modal` adaptable (`presentation`, focus trap, `update_modal`), `dir` en registro de idiomas, re-hidratación nativa en `onChangeLang` y orden de hijos en `ComponentDiffer`. |
| **Fase 4** | 🟡 **Parcialmente adelantada** | Con `layout-style-adapter.js` ya creado en 2A y `O(1)` `Map` + `Split` viewport en `v5.2.0`–`v5.4.0`, Fase 4 se enfoca en purgar hacks CSS/JS por nombre (`top-menu-bar`, `cnt_detail_form`), completar splits verticales compactos, retirar strings hardcoded JS y unificar `components/storage/index.js`. |
| **Fase 5** | 🟡 **Parcialmente adelantada** | Ya hechos helpers `UiScenario`/`UiMemoryRenderer`/`ScreenTestHarness`; faltan matcher Pest `toBeClientAgnosticPayload()` en toda la suite *vendor-first*, round-trip AST sobre todos los YAMLs, consolidación de contratos v1 y plantillas Kotlin/Flutter/Swift. |

---

### Fase 1 — ✅ COMPLETADA (`v5.2.0`, con extensiones en `v5.3.0` y `v5.4.0`)

- **Base `v5.2.0` (Fase 1 completa):**
  - [x] Header `X-USIM-Client-Context` + tracker JS anti-teclado virtual (`shared/client-context.js`) + `AbortController` en `POST /api/ui-event`.
  - [x] DTO `readonly` `ClientContext` (`width_class`, `height_class`, `orientation`, `input_mode`, `locale`, `timezone`, `capabilities.hardware`) + `ClientContextHolder` Octane-safe (`static` listener `RequestReceived` con `$event->sandbox->forgetInstance(ClientContext::class)` sin `setLocale()`) + helpers en `Screen`.
  - [x] Persistencia `local_*` (`localStorage` + sync cross-tab) + `store_*` (`sessionStorage`), tema `'system'` (default `'dark'`) sin FOUC, fix `maskImage` SVG, `z-index` toasts (`>= 20000`) / `#modal-root`, `Carousel.destroy()`, cleanup de `ImageCropEditor`, fix `Escape` en `Uploader` y `popstate` SPA.
  - [x] Invalidación perezosa opt-in `_client_context` preservando `state_*`, modales activos, `_dirty_values` y modo `editing`/`creating` de `MasterDetail`, `ComponentIdGenerator::resetContext()`, `_replace: true` en `ComponentDiffer`, `agent_context` con `AbstractLayout` y `abort` unificado.
  - [x] Toggle Portrait ↔ Landscape en Layout Studio + `ClientSimulatorDialog` en `StatusBar` (`debug`) con marco visual emulado y conexión con `UsimSplitComponent`.
- **Evoluciones `v5.3.0`–`v5.4.0` en `main` que las Fases 2–5 deben preservar:**
  - [x] `ItemList::selectedFirst()` (`selected_first: true` en `.layout.yaml` e Inspector de Layout Studio).
  - [x] Rol reservado `developer` (`['home.access', 'debug']`), aislamiento de `root` y timer pasivo `tmr_permissions_sync` en `StatusBar` (revoca en vivo `btn_debug_logs` / `btn_debug_client_sim` y limpia `debug_client_context`).
  - [x] Fix de colapso local en `UsimSplitComponent` (`hide_divider_when_collapsed: true` oculta el divisor solo cuando el servidor colapsó un slot no usado; cuando colapsa el usuario mantiene el botón visible/clicable, evita anchos `0px` y restaura al arrastrar).

---

### Fase 2 — ⏳ PENDIENTE (Siguiente paso): *Portable Core*, Grid/Overrides Responsivos, Layout Studio, Layouts Móviles y Componentes (`2A → 2E`)

**Regla de ejecución:** cada sub-fase (`2A`, `2B`, `2C`, `2D`, `2E`) se diseña, implementa y verifica como un corte independiente con **0 errores en PHPStan Level 9** (sin `@phpstan-ignore`), `php artisan vendor:publish --tag=usim-assets --force` (si toca JS/CSS/vistas), `node --test tests/js/*.test.mjs` y `php artisan test`.

#### Sub-fase 2A — Adaptador Web (`layout-style-adapter.js`) + Unidades, `Spacing`, Enums Agnósticos y RTL (`start`/`end`)
**Objetivo:** habilitar soporte dual (*consumer-tolerant*: contrato nuevo + legado CSS) en el cliente web y Layout Studio, y migrar los ValueObjects/Concerns/Enums base de PHP sin romper pantallas existentes.

- [ ] **Crear `resources/assets/js/components/shared/layout-style-adapter.js` (`window.USIM_LAYOUT_ADAPTER`):**
  - Registrar `<script>` antes de `ui-renderer.js` en **`resources/views/app.blade.php`** y en **`resources/views/design.blade.php`** (añadiendo también `components/shared/client-context.js` en `design.blade.php` para paridad de preview).
  - Delegar desde `UIComponent.applyCommonAttributes()` la traducción de:
    - `Size`: números → `${n}px`, `"fill"` → llenado flexible (`width: 100%` / `flex: 1 1 auto; min-height: 0` o `100dvh` en root real / `100%` dentro del marco emulado de `ClientSimulatorDialog`), `"auto"`, `"N%"`, `"Nfr"` y passthrough retrocompatible de strings CSS legados (`px`, `rem`, `vh`, `min(...)`). Corregir la inconsistencia actual donde `width`/`height`/`min_height`/`max_height` no normalizaban valores numéricos.
    - `Spacing`: tokens (`none`, `xs`..`3xl` mapeados a variables CSS `--usim-space-*` con fallback en px), números (`dp` → `px`), `"auto"` y objetos `{ top, bottom, start, end }`. Corregir la omisión actual de `applyCommonAttributes()` donde `padding_top`/`padding_right`/`padding_bottom`/`padding_left` eran ignorados, y soportar `padding_start`/`padding_end` y `margin_start`/`margin_end` vía **CSS Logical Properties** (`padding-inline-start/end`, `margin-inline-start/end`).
    - Alineación y layout: `layout: 'vertical' | 'horizontal' | 'grid'` (aceptando `'flex'` como alias legado), `align_items` y `justify_content` con `'start' | 'end' | 'center' | 'stretch' | 'baseline' | 'space_between' | 'space_around' | 'space_evenly'` (aceptando `'flex-start'`/`'flex-end'`/`'space-between'`), y `text_align: 'start' | 'end' | 'center'` (con fallback `'left'`/`'right'`).
- [ ] **Evolucionar ValueObjects, Concerns y Enums en PHP (`packages/idei/usim/src/`):**
  - `Size`: añadir `Size::dp(int|float)`, `Size::fill()`, `Size::fr(int|float)` y `toProtocolValue(): int|float|string`; marcar `vw()`, `vh()`, `em()`, `rem()`, `screen()`, `fitContent()`, `minContent()`, `maxContent()` como `@deprecated` (o escape hatches web). Actualizar `HasSizing` para almacenar `toProtocolValue()`.
  - `Spacing`: emitir tokens canónicos (`'none'`, `'xs'`, `'sm'`, `'md'`, `'lg'`, `'xl'`, `'2xl'`, `'3xl'`), `Spacing::dp(int|float)`, `Spacing::symmetric(...)` y objeto lógico `{ top?, bottom?, start?, end? }` en `Spacing::each()` vía `toProtocolValue(): int|float|string|array` (manteniendo `__toString()` retrocompatible). Añadir `paddingStart()`, `paddingEnd()`, `paddingInline()` en `HasPadding` y `marginStart()`, `marginEnd()`, `marginInline()` en `HasMargin`; actualizar `HasGap`.
  - Enums: actualizar `AlignItems` (`START = 'start'`, `END = 'end'`), `JustifyContent` (`START = 'start'`, `END = 'end'`, `SPACE_BETWEEN = 'space_between'`, `SPACE_AROUND = 'space_around'`, `SPACE_EVENLY = 'space_evenly'`) con parser tolerante `fromLegacyOrCanonical()` para `.layout.yaml`; añadir `START`/`END` a `Align` y `TextAlign`; deprecar `LayoutType::FLEX`; unificar `AspectRatio` (`'16:9'`) en `Image`, `ItemCard` y `CardGrid`; desacoplar `ImagePlaceholder` (metadatos declarativos en lugar de SVG base64 acoplado) y formalizar contrato estructurado en `HasIcon` / `DialogType` (sin depender de emojis crudos).
- [ ] **Tests de corte 2A:** unit tests PHP (`Size`, `Spacing`, `Enums`, `HasPadding`/`HasMargin`/`HasSizing`) + tests JS dedicados (`tests/js/layout-style-adapter.test.mjs`) cubriendo formatos nuevos, legados y RTL (`LTR`/`RTL`).

#### Sub-fase 2B — Grid Estructurado (`grid_cols`/`grid_rows`/`cell`) y Overrides Responsivos (`responsive:`) Client-Side a 60 fps
**Objetivo:** eliminar strings CSS Grid del protocolo y habilitar micro-layout responsivo instantáneo en el cliente sin round-trip al servidor ni contaminación de caché en Octane.

- [ ] **Grid estructurado en PHP + Adaptador Web:**
  - Extender `GridTrackNormalizer` y `ElementPropertyApplier` para emitir `grid_cols` (lista de tracks portables), `grid_rows` y `cell: { col?, row?, col_span?, row_span? }` en hijos.
  - Compilar `grid_cols`, `grid_rows` y `cell` a `grid-template-columns`, `grid-template-rows`, `grid-column` y `grid-row` dentro de `layout-style-adapter.js` (conservando soporte de lectura para `grid_template_columns`/`grid_column` legados).
- [ ] **Bloque declarativo `responsive:` en `.layout.yaml` y runtime JS:**
  - Permitir `responsive:` en contenedores, componentes y definición de `slots` dentro de `.layout.yaml`, validando las 6 claves cerradas (`compact`, `medium`, `expanded`, `portrait`, `landscape`, `compact_height`) y la allowlist de propiedades de layout (aplicando traducción i18n/normalización de tracks dentro de cada rama sin evaluar el `ClientContext` del request actual).
  - **Invariante Octane:** `LayoutFileLoader::$parsedCache` sigue cacheando exclusivamente el array YAML crudo parseado de disco.
  - En `UIComponent` / `layout-style-adapter.js` (y `UsimSplitComponent`): guardar `this._baseConfig`, fusionar cualquier delta de `update(newConfig)` sobre `this._baseConfig`, y re-evaluar `effectiveConfig` automáticamente al dispararse `usim:client-context-changed` (orden fijo: `base → compact|medium|expanded → portrait|landscape → compact_height`), restaurando limpiamente estilos previos al salir de una regla.
- [ ] **Tests de corte 2B:** tests unitarios de `GridTrackNormalizer` y `ContainerLayoutLoader` (incluyendo test de aislamiento Octane entre dos `ClientContext` distintos leyendo el mismo archivo cacheado) + tests JS de rotación `portrait ↔ landscape ↔ compact_height` sin pérdida de `_baseConfig`.

#### Sub-fase 2C — Sincronización Bidireccional con USIM Layout Studio (`usim:design`)
**Objetivo:** garantizar round-trip sin pérdida (`YAML → AST → Preview → YAML`) para `Split`, `grid` estructurado, tokens/unidades portables y bloques `responsive:` *antes* de migrar los `.layout.yaml` del framework.

- [ ] **`LayoutAstNormalizer`:**
  - Añadir recorrido y serialización completa de nodos `component: split` (`first` y `second` anidados, como en `workbench-layout.layout.yaml`).
  - Soportar y preservar sin pérdida `responsive:`, `Size`/`Spacing` estructurados y `grid`/`cell` tanto en contenedores como en hijos y `slots`.
- [ ] **`DesignPreviewCompiler`, `DesignComponentPalette` e Inspector (`design-studio.js`):**
  - Pasar el `ClientContext` simulado del toolbar (`Desktop` / `Tablet` / `Mobile` × `Portrait` / `Landscape`) al adaptador en el canvas de preview para que `responsive:` se previsualice en vivo a 60 fps.
  - Actualizar `DesignComponentPalette` reemplazando defaults legados (`min(..., 92vw)`, `64px`, `custom_class`) por primitivas *Portable Core* (`width: fill`, `max_width`, tokens de `Spacing`).
  - Blindar el Inspector de `design-studio.js` para editar `cols` estructurados y `span`/`cell` sin fallos `cols.join` / `[object Object]` / `NaN`, y preservar intacto `responsive:` cuando se editan propiedades base desde la UI visual.
- [ ] **Tests de corte 2C:** ampliar `tests/Unit/Design/LayoutAstNormalizerTest.php` verificando round-trip idempotente sobre `workbench-layout.layout.yaml`, `Split` anidados y YAMLs con `responsive:`, más tests JS de Inspector si aplica.

#### Sub-fase 2D — Migración de Layouts Raíz, Pantallas/YAMLs Core, `LogViewerDialog` y Presets (UX Móvil + Landscape)
**Objetivo:** corregir todos los desbordes y recortes móviles/landscape en las pantallas *vendor-first* del paquete y en los generadores CLI, validables en vivo con `ClientSimulatorDialog` y `usim:design`.

- [ ] **Modales y formularios YAML core (11 archivos en `Auth/*`, `Units/*`, `Registered`):**
  - Reemplazar `width: "min(Xpx, 92vw)"` / `94vw` por `width: fill` + `max_width: X` y tokens de `Spacing`.
- [ ] **Layouts raíz (`MainLayout`, `WorkbenchLayout` / `workbench-layout.layout.yaml`):**
  - Reemplazar `height: 100vh` por `height: fill` asegurando `min-height: 0` en toda la cadena de contenedores para no recortar `status_bar` en navegadores móviles ni colapsar dentro del marco de `ClientSimulatorDialog`.
  - Migrar medidas en `px` a unidades lógicas y añadir degradación declarativa de `bottom_panel` / paneles laterales en `compact` y `compact_height` (teléfono landscape), **preservando intactos** el fix de handle de colapso local de `UsimSplitComponent` y `tmr_permissions_sync` de `StatusBar` introducidos en `v5.4.0`.
- [ ] **`LogViewerDialog` (`src/Screens/Debug/LogViewerDialog.php` + CSS tokens):**
  - Migrar `min(1120px, 94vw)` → `width: fill` + `max_width: 1120` y `min-height: 300px; max-height: 58vh` → `height: fill`, evitando el doble scroll en `compact_height` (colapsando/agrupando controles secundarios del toolbar en móvil).
  - Reemplazar `renderLevelSummaryHtml()` (`NewLabel::html()`) por badges/chips nativos USIM, mover colores hex duplicados light/dark a variables semánticas en `ui-theme-tokens.css` + propiedades lógicas RTL (`border-inline-start`, `padding-inline-start`), y evitar reenviar 1.000 líneas en cada tick de `tmr_auto_refresh` comparando huella `(size, mtime, filter, lines)` antes de regenerar contenido. (Documentar `renderColoredHtml()` en allowlist temporal o componente estructurado sin romper `DebugLogViewerModalTest`).
- [ ] **Pantallas vendor-first restantes y Scaffolding (`Presets/*`, `stubs/*`, `usim:screen`, `usim:crud`):**
  - Migrar `LegalTerms` (`width: 800px` → `fill` + `max_width: 800`), `TranslateManager` (`860px` → flexible con wrap), `UsersManager` / `RolesManager` (grillas responsivas y listas con `max_height: 560` → `height: fill` o override en `compact_height`), `BasicPreset`, `KioskPreset`, `ModalPreset`, `WorkspacePreset` y stubs de comandos Artisan para que todo código nuevo generado nazca 100% *Portable Core*.
- [ ] **Tests de corte 2D:** actualizar snapshots/assertions de pantallas core afectadas y añadir pruebas Pest de layout móvil/landscape (`Phone Portrait` y `Phone Landscape` vía `UiScenario::withClientContext()`).

#### Sub-fase 2E — Saneamiento de Componentes Web-Heavy, Colisiones de Protocolo y Fugas Internas
**Objetivo:** limpiar la superficie JSON de los componentes del *Portable Core* manteniendo las firmas fluent PHP retrocompatibles.

- [ ] **Desacoplar `Table::fitContainer()` (decisión cerrada):**
  - Verificado que `fitContainer()` solo se invoca en `app/UI/Screens/Demo/TableDemo.php` y `tests/Unit/TableFitContainerTest.php`.
  - Introducir `Table::fillHeight(bool $fill = true)` (emite `height: "fill"` con scroll interno del body en cliente y usa el `pagination($perPage)` declarativo configurado por la `Screen`, sin estimar alturas en píxeles desde PHP). Marcar `fitContainer()` como `@deprecated` conservando su implementación para no romper `TableFitContainerTest` ni consumidores externos, y migrar `TableDemo.php` a `fillHeight()`.
- [ ] **Purgar fugas de clases PHP/rutas internas y resolver colisiones de nombres:**
  - Retirar del payload JSON serializado al cliente los FQCN PHP internos (`service`, `data_model`, `active_screen`) y `_storage_path` en `Table`, `ItemList`, `CardGrid`, `NavTree` y `Uploader` (manteniéndolos como propiedades internas del objeto PHP en el snapshot de servidor si se requieren al deserializar, filtrados como claves internas).
  - Normalizar `Button` (`full_width` en JSON; el JS acepta `full_width` y `fullWidth` legado), unificar `error_message` (aceptando `error` como alias) y resolver la colisión donde `MenuDropdown::position()` y `Select::position()` pisan `UIComponent::position()` (introduciendo `dropdownPlacement()` / `popoverAnchor()` en el protocolo mientras `position()` mantiene compatibilidad fluent cuando recibe valores de placement).
- [ ] **Sanear `Calendar`, `Uploader`, `RichText`, `Form` y `Timer`:**
  - `Calendar`: exponer `locale`, `timezone` (hidratado por defecto desde `ClientContext::timezone`), `first_day_of_week` y `view_mode` (`month | agenda`); deprecar `number_style` CSS crudo.
  - `Uploader`: normalizar `sources: ['files', 'camera', 'gallery']` y configuración declarativa de crop sin acoplar rutas web hardcodeadas.
  - `RichText`: añadir `format: 'html' | 'markdown'` y `toolbar_preset: 'basic' | 'standard' | 'full'`, clasificando `toolbar` raw de SunEditor como escape hatch web-only.
  - `Form`: retirar callbacks JS inline crudos del contrato portable; documentar `Card` y `Label` como `@deprecated` excluidos de v1.
  - `Timer`: extraer/limpiar herencia innecesaria de traits puramente visuales para dejar preparada la base común de componentes no-visuales.
- [ ] **Tests de corte 2E:** tests unitarios de serialización por componente verificando ausencia de FQCN/`_storage_path`, compatibilidad de `Table::fillHeight()` + `TableFitContainerTest`, `Calendar`, `Uploader`, `RichText`, `Button` y `MenuDropdown`/`Select`.

---

### Fase 3 — 🟡 PARCIALMENTE ADELANTADA / PENDIENTE: Anchors Agnósticos de 9 Puntos, Overlays, Toasts, Modales e i18n/RTL Nativo
**Objetivo:** unificar el posicionamiento superpuesto y desacoplar idioma, toasts y modales de supuestos exclusivos del navegador.

- **Ya completado en `v5.2.0`:**
  - [x] `ComponentDiffer` emite `_replace: true` cuando cambia `type` en un mismo ID.
  - [x] Soporte `popstate` en navegación SPA (`ui-renderer.js`).
  - [x] Selector de prueba en vivo `dir="ltr" | "rtl"` en `ClientSimulatorDialog`.
- **Pendiente para Fase 3:**
  - [ ] **Sistema unificado de 9 anclajes:** reemplazar `position_mode` CSS por `overlay_scope: 'parent' | 'viewport'`, `anchor` (`TOP_START`, `TOP_CENTER`, `TOP_END`, `MIDDLE_START`, `CENTER`, `MIDDLE_END`, `BOTTOM_START`, `BOTTOM_CENTER`, `BOTTOM_END`, aceptando `*_LEFT`/`*_RIGHT` como alias físicos), `offset: { x, y }` en `dp` y `respect_safe_area: bool`. Aplicarlo de forma uniforme a componentes flotantes, **toasts** y **popovers** (`MenuDropdown`/`Select`/`NavTree` degradando a sheet/drawer en `compact`/`touch`).
  - [ ] **Normalización de `toast` y `modal`:**
    - `toast`: cola multi-toast en `UIChangesCollector` (sin sobrescribir cuando un handler emite más de uno), `message` siempre escapado como texto plano (eliminar `innerHTML`), `role="alert"` / `aria-live` y respeto de `env(safe-area-inset-*)`.
    - `modal`: añadir `presentation: 'dialog' | 'sheet' | 'fullscreen_on_compact'`, `role="dialog"`, `aria-modal="true"`, focus trap accesible y soporte de `update_modal` para todos los controles USIM (no solo `<input>`).
  - [ ] **i18n `dir` (`ltr` | `rtl`) y re-hidratación sin `Referer`:**
    - Incorporar `dir: 'ltr' | 'rtl'` en `config/usim.php` / `LanguageRecord`, en la directiva `change_language` y en `setDocumentLanguage()` (`<html dir>`).
    - Ofrecer en `onChangeLang` re-hidratación directa por protocolo para clientes headless/nativos sin depender de `redirect($this->buildCurrentRedirectUrl())` basado en `Referer` (preservando `state_*` y modales como en `v5.1.1`).
  - [ ] **Orden estructural en `ComponentDiffer`:** garantizar actualización determinista en el DOM cuando cambia el orden (`_order`) de hijos existentes dentro de un contenedor.

---

### Fase 4 — 🟡 PARCIALMENTE ADELANTADA / PENDIENTE: Purga de Hacks Web, Splits Verticales e i18n de Componentes JS
**Objetivo:** dejar el cliente web como **implementación de referencia limpia** del contrato *Portable Core* (con `layout-style-adapter.js` ya operativo desde Fase 2A).

- **Ya completado en `v5.2.0`–`v5.4.0`:**
  - [x] Lookups `O(1)` con `Map` en `handleUIUpdate()` (`ui-renderer.js`).
  - [x] `UsimSplitComponent` conectado a `usim:client-context-changed` / `getEffectiveViewportSize()` y fix `v5.4.0` de visibilidad/drag del handle en colapso local.
- **Pendiente para Fase 4:**
  - [ ] Adelgazar `UIComponent.applyCommonAttributes()` en `ui-renderer.js` para que quede reducido a delegación limpia hacia `layout-style-adapter.js`, concentrando toda compatibilidad CSS legada en un único bloque claramente delimitado dentro del adaptador.
  - [ ] Retirar hacks acoplados a IDs/nombres concretos (`element.id === 'top-menu-bar'` en `ui-renderer.js`, selectores `[data-name="cnt_detail_form"]` y `[data-name="cnt_form_actions"]` en `ui-components.css`), reemplazándolos por tokens de tema y reglas `responsive:` declarativas en las pantallas correspondientes.
  - [ ] Completar en `UsimSplitComponent` la degradación compacta para **splits verticales** (`orientation: vertical`, ej. `split_center` / `bottom_panel` en `compact_height`) y alinear sus umbrales restantes (`768px`/`680px`) con las clases de `ClientContext`, **sin alterar** la distinción server-collapsed vs user-collapsed introducida en `v5.4.0`.
  - [ ] Eliminar strings hardcoded en español/inglés dentro de componentes JS (`table/index.js` bug `'« Previous'`/`'Next »'`, `calendar`, `card-grid`, `item-list`, `uploader`, `image-crop-editor`, `ui-renderer`), alimentándolos desde labels i18n del payload/config.
  - [ ] Unificar `components/storage/index.js` con el gestor central de `storage` (`local_*` / `store_*`) de `ui-renderer.js`.

---

### Fase 5 — 🟡 PARCIALMENTE ADELANTADA / PENDIENTE: Guardrails Automáticos (`toBeClientAgnosticPayload`), Contratos Unificados y Plantillas Nativas
**Objetivo:** blindar permanentemente el repositorio contra regresiones CSS/Octane/rotación y consolidar la especificación pública v1 para clientes multiplataforma.

- **Ya completado en `v5.2.0`:**
  - [x] `UiScenario` (`withClientContext`, `switchClientContext`), `UiMemoryRenderer` y `ScreenTestHarness` (`withClientContext`, `rotate`), junto con `ClientContextTest`, `ClientContextAndOrientationTest`, `DebugClientSimulatorModalTest` y `client-context-and-local-storage.test.mjs`.
- **Pendiente para Fase 5:**
  - [ ] Implementar expectativa Pest **`expect($payload)->toBeClientAgnosticPayload(allowEscapeHatches: [...])`** y ejecutarla sobre toda la suite core y *vendor-first* (`MainLayout`, `WorkbenchLayout`, `MasterDetailScreen`, `KioskScreen`, `LogViewerDialog`, `ClientSimulatorDialog`, `StatusBar`, `SidebarMenu`, `Auth\*`, `Admin\*`, `Units\*`, `Registered`, `PersonalDevicesDialog`, `MenuStub`), verificando cero fugas de `vh`/`dvh`/`vw`/`rem`/`em`, `min(..., vw)`, shorthands CSS en `Spacing`, `flex-start`/`flex-end`, `grid_template_columns` sin forma estructurada, FQCN PHP, `_storage_path` o `custom_class`/`NewLabel::html()` fuera de allowlist justificada.
  - [ ] Suite completa de round-trip en `LayoutAstNormalizerTest.php` recorriendo **todos** los archivos `.layout.yaml` del paquete y de `Presets/*`.
  - [ ] Consolidar `packages/idei/usim/docs/usim_json_contract.md`, `packages/idei/usim/docs/usim_contract_v1_proposal.md` y `docs/framework/PROTOCOLO_UI.md` en una especificación única y sincronizada (envelope v1, wire format portable de `Size`/`Spacing`/`Grid`/`responsive:`, 9 anchors, `local_*`, `ClientContext` de 2 ejes, RTL y todos los meta-keys).
  - [ ] Actualizar las plantillas de [client_templates/](../packages/idei/usim/docs/client_templates/) (`android_kotlin_template.md`, `flutter_template.md`, `ios_swift_template.md`) con `X-UI-Client-Id`, `X-USIM-Client-Context`, `X-USIM-Storage` (`b64:` + `local_*`/`store_*`), primitivas *Portable Core* y resolución de `responsive:`.

---

### Restricciones Operativas Obligatorias (USIM v5.4.0)
- **Plataforma:** PHP `~8.5.0` y Laravel `^13.0` (`illuminate/*: ^13.0`).
- **Octane / RoadRunner:** todo estado estático o *request-scoped* debe limpiarse en `PrepareUIContext` y en el listener `static` `RequestReceived` de `UsimServiceProvider` (usando `$event->sandbox`). **Nunca** invocar `$this->app->setLocale()` dentro de `RequestReceived` (corre antes de `FlushLocaleState` de Octane y dispara `Target class [config] does not exist` sobre el sandbox anterior). `LayoutFileLoader::$parsedCache` solo cachea YAML crudo.
- **Arquitectura de scripts frontend:** `app.blade.php` y `design.blade.php` cargan JS mediante etiquetas `<script>` clásicas (sin bundler ESM). Todo módulo compartido nuevo (como `components/shared/layout-style-adapter.js`) debe exponer su API en `window.*` (compatible con Node `globalThis` para `node --test tests/js/*.test.mjs`), registrarse en **ambas** vistas Blade en el orden correcto y publicarse con `php artisan vendor:publish --tag=usim-assets --force`.
- **Invariantes `v5.3.0`–`v5.4.0`:** preservar `ItemList::selectedFirst()`, `StatusBar` `tmr_permissions_sync` / `onPermissionsUpdated` (y revocación en vivo de `debug`), aislamiento de `root` / rol `developer`, y el comportamiento de `UsimSplitComponent` donde el colapso local mantiene el handle visible mientras los slots colapsados por servidor lo ocultan.
- **No romper herramientas de diseño/instalación:** preservar `php artisan usim:design` (Layout Studio + In-App Design Overlay + `/design`) y `php artisan usim:install --web`.
- **Frontera paquete vs. app:** los cambios de protocolo, middleware, `Screen`, ValueObjects, `Design\*` y assets del renderer van en `packages/idei/usim`, nunca mezclados en `app/` (salvo demos/adaptaciones explícitas de la app showcase como `TableDemo.php`).
- **Verificación por corte (`2A`..`2E`, `3`, `4`, `5`):** `vendor/bin/phpstan analyse --memory-limit=1G` (Level 9, 0 errores, sin `@phpstan-ignore`), `node --test tests/js/*.test.mjs` y `php artisan test`.

---

## 7. Prompt Listo para Copiar y Pegar en Otro LLM

Copia y pega el siguiente bloque en una nueva sesión para iniciar la implementación incremental desde **USIM v5.4.0** siguiendo la arquitectura reescrita (`2A → 2E`):

```markdown
Asume el rol de ingeniero y arquitecto principal especializado en frameworks Server-Driven UI, experiencia de desarrollo (DX) y experiencia de usuario (UX) multiplataforma.

Estamos trabajando en el monorepo Laravel **USIM Framework v5.4.0**:
- Workspace: `/workspaces/usim-framework`
- Paquete core del framework: `packages/idei/usim`
- Plataforma: PHP `~8.5.0` · Laravel `^13.0` (`illuminate/*: ^13.0`) · licencia `AGPL-3.0-or-later` (+ dual commercial, titularidad IDEI — FCEFyN — UNSJ)
- Rama actual: `main` (`v5.4.0`)

### Estado actual en `main` (YA COMPLETADO — NO reimplementar ni romper)
1. **Fase 1 completa (`v5.2.0`):**
   - `ClientContext` readonly DTO (`src/DTOs/ClientContext.php`), `ClientContextHolder`, enums `ViewportSizeClass`, `Orientation`, `InputMode` y helpers en `Screen`.
   - `local_*` / `local_*_crypt` (`localStorage` + sync cross-tab) + `store_*` (`sessionStorage`), tema `'system'` (default `'dark'`) y bootstrap inline anti-FOUC en `app.blade.php`.
   - Tracker de orientación anti-teclado virtual (`resources/assets/js/components/shared/client-context.js`), rebuild lazy opt-in `_client_context` preservando `state_*`, modales, `_dirty_values` y `MasterDetail` `editing`, `ComponentIdGenerator::resetContext()` y `_replace: true` en `ComponentDiffer`.
   - Higiene Octane/RoadRunner (`PrepareUIContext` + listener `static` `RequestReceived` en `UsimServiceProvider` usando `$event->sandbox->forgetInstance(ClientContext::class)`).
   - Toggle Portrait ↔ Landscape en Layout Studio + Simulador `ClientSimulatorDialog` en `StatusBar` (`debug`) con marco visual emulado, `UiScenario`/`UiMemoryRenderer`/`ScreenTestHarness` actualizados.
2. **Novedades `v5.3.0` y `v5.4.0` a preservar:**
   - `ItemList::selectedFirst()` (`selected_first: true` en YAML y Layout Studio).
   - Rol built-in `developer` (`['home.access', 'debug']`), aislamiento de `root`, y `tmr_permissions_sync` / `onPermissionsUpdated` en `StatusBar` y `SidebarMenu` (limpia `debug_client_context` si se revoca `debug`).
   - Fix en `UsimSplitComponent` (`resources/assets/js/components/split/index.js`): `hide_divider_when_collapsed: true` solo oculta el divisor cuando el servidor colapsó un slot vacío; en colapso manual del usuario conserva el botón visible/clicable, evita guardar `0px` y restaura al arrastrar.

### Lectura obligatoria antes de proponer o editar
1. `docs/propuesta-protocolo-client-agnostic-y-contexto-llm.md` — especialmente la **Sección 3.1 (`Especificación Cerrada de Wire Format Portable v1`)** y la **Sección 6 (`Plan de Acción Incremental Reescrito: 2A → 2E`)**.
2. `.agents/rules/usim-framework-rules.md` y `packages/idei/usim/docs/usim_json_contract.md`.
3. Archivos objetivo según la sub-fase activa (`2A` para empezar):
   - `packages/idei/usim/resources/views/app.blade.php` y `packages/idei/usim/resources/views/design.blade.php` (nota: ambos cargan `<script>` clásicos sin bundler ESM, y a `design.blade.php` le falta cargar `components/shared/client-context.js`).
   - `packages/idei/usim/resources/assets/js/ui-renderer.js` (`UIComponent.applyCommonAttributes`, donde hoy se ignoran `padding_top/right/bottom/left` y `normalizeSizeValue` es inconsistente).
   - `packages/idei/usim/src/ValueObjects/{Size,Spacing,ImagePlaceholder}.php`, `src/Concerns/{HasSizing,HasPadding,HasMargin,HasGap,HasIcon}.php` y `src/Enums/{AlignItems,JustifyContent,LayoutType,Align,TextAlign,AspectRatio,DialogType}.php`.

### Decisiones arquitectónicas cerradas (no rediscutir)
1. **NO** calcular geometría/coordenadas en `%` desde el backend ni cambiar JSON por binario/YAML/*dirty rectangles* en HTTP.
2. **Wire Format Portable v1 cerrado:**
   - `Size::toProtocolValue()`: números `int|float` = `dp`; strings solo para `"auto"`, `"fill"`, `"N%"`, `"Nfr"`.
   - `Spacing::toProtocolValue()`: tokens canónicos (`"none"`, `"xs"`, `"sm"`, `"md"`, `"lg"`, `"xl"`, `"2xl"`, `"3xl"`), números en `dp`, `"auto"` u objeto lógico `{ top?, bottom?, start?, end? }`; métodos `paddingStart/End` y `marginStart/End` mapeados a CSS Logical Properties.
   - `Grid`: `grid_cols`, `grid_rows` (listas de tracks) y `cell: { col?, row?, col_span?, row_span? }`.
   - `responsive:`: claves cerradas evaluadas en orden determinista `compact → medium → expanded → portrait → landscape → compact_height` sobre allowlist de propiedades de layout, preservando `_baseConfig` inmutable en cliente y `LayoutFileLoader::$parsedCache` estrictamente sobre YAML crudo.
3. **Orden estricto de Fase 2 (`2A → 2B → 2C → 2D → 2E`):**
   - **2A:** Crear `components/shared/layout-style-adapter.js` (*consumer-tolerant* para nuevo + legado, registrado en `app.blade.php` y `design.blade.php`) + evolucionar `Size`, `Spacing`, `Concerns/Has*` y `Enums` con RTL `start`/`end`.
   - **2B:** Grid estructurado + `responsive:` client-side a 60 fps.
   - **2C:** Sincronización bidireccional de Layout Studio (`LayoutAstNormalizer` con `Split` y `responsive:`, `DesignPreviewCompiler`, `DesignComponentPalette`, `design-studio.js`) **antes** de migrar YAMLs core.
   - **2D:** Migrar `MainLayout`/`WorkbenchLayout`, 11 YAMLs `Auth/Units/Registered`, `LogViewerDialog`, `LegalTerms`, `TranslateManager`, `UsersManager`, `Presets/*` y stubs CLI.
   - **2E:** `Table::fillHeight()` (`fitContainer()` `@deprecated`), purga de FQCN/`_storage_path`, colisiones (`full_width`, `error_message`, `dropdownPlacement`) y limpieza de `Calendar`, `Uploader`, `RichText`, `Form`, `Timer`.
4. **Octane pitfall crítico:** **NUNCA** invocar `$this->app->setLocale()` dentro del listener `RequestReceived` en `UsimServiceProvider`.

### Reglas de trabajo
- Avanza **una sub-fase por vez**, empezando exclusivamente por el diseño técnico detallado de la **Sub-fase 2A** antes de escribir código.
- No hagas commits automáticos.
- Mantén separación estricta entre `packages/idei/usim` y `app/`.
- Al tocar assets en `packages/idei/usim/resources/assets/`, publica siempre con `php artisan vendor:publish --tag=usim-assets --force`.
- Verifica cada corte con `vendor/bin/phpstan analyse --memory-limit=1G` (Level 9, 0 errores, cero `@phpstan-ignore`), `node --test tests/js/*.test.mjs` y `php artisan test`.

Confirma lectura del plan `v5.4.0`, inspecciona los archivos exactos de la **Sub-fase 2A** y preséntame el diseño técnico concreto de **2A** (contratos exactos, lista de archivos a crear/modificar, matriz de retrocompatibilidad y tests) para aprobar antes de editar código.
```
