# Propuesta Arquitectónica: Evolución del Protocolo USIM hacia Layout Client-Agnostic (Contexto y Prompt para LLM)

| Campo | Valor |
| :--- | :--- |
| **Workspace** | `/workspaces/usim-framework` |
| **Paquete core** | `packages/idei/usim` |
| **Rama** | `main` |
| **Estado** | Propuesta arquitectónica aprobada en concepto — pendiente de implementación incremental |
| **Alcance inmediato** | Backend USIM + Cliente Web actual |
| **Fuera de alcance inmediato** | Implementación de `Canvas`/`Scene` 3D, VR y renderizadores nativos (documentados solo como contexto de horizonte futuro) |

---

## 1. Contexto y Problema Original

USIM (*UI Services Implementation Model*) es un framework **Server-Driven UI** sobre Laravel en el que cada `Screen` PHP concentra la definición de la interfaz, su estado y las reglas de interacción. El cliente actúa como un renderizador reactivo que:

1. Carga el árbol inicial de componentes vía `GET /api/ui/{screen}`.
2. Envía interacciones de usuario vía `POST /api/ui-event`.
3. Aplica deltas incrementales sobre su árbol local según la especificación de [docs/framework/PROTOCOLO_UI.md](framework/PROTOCOLO_UI.md).

### Necesidad planteada

Reforzar la filosofía *client-agnostic* de USIM para facilitar en el futuro la creación de renderizadores fuera de la web —Desktop, Android y plataformas de gaming (Godot, Unity, Unreal)— eliminando la dependencia de CSS para definir medidas y posiciones en el protocolo.

### Hipótesis evaluada inicialmente

Se evaluó mover el **motor de layout al backend** (*Server-Side Layout Engine*):

- Que el cliente envíe sus dimensiones en píxeles y orientación (`portrait` | `landscape`).
- Que el servidor calcule la geometría (`x`, `y`, `width`, `height`) y devuelva posiciones en **porcentaje (`%`)** mediante el diffing.
- Que el cliente web no necesite CSS de medidas ni posiciones, buscando que una `Screen` se vea exactamente igual sin importar la resolución del monitor.

**Decisión arquitectónica:** esta hipótesis fue **descartada como estrategia general** (salvo para nichos muy específicos de relación de aspecto fija como kioscos/cartelería digital) en favor de un **modelo en dos capas**: un protocolo de layout abstracto libre de CSS + un `ClientContext` semántico discreto reportado por el cliente.

---

## 2. Fundamentos Arquitectónicos: Por qué se descarta el Layout en `%` desde el Servidor

### 2.1 Ceguera al tamaño intrínseco del contenido (*Text Shaping*)

Para calcular que un bloque comienza en `y: 34.2%`, el backend necesita saber cuánto midió el bloque anterior. El servidor **no conoce el tamaño real de renderizado del contenido**:

- Depende de la fuente del sistema operativo (Roboto en Android, Segoe UI en Windows, San Francisco en macOS).
- Depende del idioma activo y la longitud de las traducciones (USIM soporta i18n dinámico).
- Depende del *kerning*, saltos de línea y escala tipográfica de accesibilidad configurada por el usuario.
- Tampoco conoce la altura real de tablas, tarjetas o formularios multilínea.

Sin un motor local de medición de fuentes (`measureText`), el servidor solo puede **estimar** cajas: en cuanto el contenido supera el porcentaje asignado, se recorta o se solapa con el componente siguiente.

### 2.2 Efecto diapositiva, DPI y relaciones de aspecto extremas

Escalar toda una UI proporcionalmente mediante porcentajes produce el **"efecto diapositiva/PDF"**:

- Un `width: 20%` equivale a ~688 px en un ultrawide 3440×1440 (sidebar desproporcionado) y a ~78 px en un teléfono portrait de 390 dp (inusable).
- Los **píxeles físicos engañan**: un teléfono moderno de 1080×2400 px físicos tiene un ancho similar en píxeles a un monitor Full HD, pero mide ~6 cm (~412 dp).
- La distinción `portrait` vs `landscape` por sí sola no basta: un móvil en `landscape` (~840×390 dp, con la mitad cubierta cuando aparece el teclado virtual) es estructuralmente distinto a un monitor de escritorio en `landscape` (1920×1080).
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

---

## 3. Arquitectura Objetivo (Modelo en Dos Capas)

La solución recomendada mantiene el backend como fuente de verdad estructural, pero separa claramente **qué estructura se renderiza** (protocolo abstracto) de **en qué clase de entorno se muestra** (`ClientContext`).

### 3.1 Capa 1 — Protocolo de Layout Abstracto (IR mínimo sin CSS)

El objetivo no es sacar el layout del cliente, sino **sacar CSS del protocolo**:

#### Primitivas de contenedor
- `stack` (`vertical` | `horizontal`)
- `grid` estructurado (columnas/filas y ubicación de celda en datos estructurados, no strings CSS)
- `split` (paneles divididos redimensionables)
- `scroll` (región desplazable)
- `overlay` / `anchor_layer` (capas superpuestas y HUDs)

#### Unidades lógicas portables
- `dp` (unidad lógica independiente de densidad: CSS `px` en Web, `dp` en Android, `pt` en Apple, unidad virtual en motores de juego)
- `weight` / `fr` (reparto proporcional del espacio disponible)
- `%` (solo cuando se expresa de forma relativa al contenedor padre, no como coordenada global absoluta calculada en backend)
- `auto` (ajustar al contenido) y `fill` (ocupar el espacio disponible del padre)
- **Tokens de espaciado:** `none`, `xs`, `sm`, `md`, `lg`, `xl`, `2xl`, `3xl`

#### Alineación abstracta
- `start`, `center`, `end`, `space_between`, `space_around`, `space_evenly`, `stretch`

#### Anclajes agnósticos (sin `position_mode` CSS)
- `overlay_scope`: `'parent' | 'viewport'`
- `anchor`: 9 puntos (`TOP_LEFT`, `TOP_CENTER`, `TOP_RIGHT`, `MIDDLE_LEFT`, `CENTER`, `MIDDLE_RIGHT`, `BOTTOM_LEFT`, `BOTTOM_CENTER`, `BOTTOM_RIGHT`)
- `offset`: `{ x, y }` en unidades lógicas
- `respect_safe_area`: booleano opcional para evitar *notches*, barras del sistema y *overscan*

#### Mapeo 1:1 entre plataformas objetivo

| Concepto USIM agnóstico | Web (CSS) | Android (Compose) | Godot 4 (`Control`) | Unity (UI Toolkit / uGUI) | Unreal (UMG / Slate) |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Stack Vertical / Horizontal** | Flexbox (`column`/`row`) | `Column` / `Row` | `VBoxContainer` / `HBoxContainer` | `FlexDirection` (Yoga) / `*-LayoutGroup` | `VerticalBox` / `HorizontalBox` |
| **Peso / Fracción (`weight`/`fr`)** | `flex-grow` / `fr` | `Modifier.weight()` | `size_flags_stretch_ratio` | `flex-grow` / `LayoutElement.flexible*` | Slot `Fill` (con peso) |
| **Ajustar al contenido (`auto`)** | `auto` / `fit-content` | `wrapContentSize` | Tamaño mínimo automático | `auto` / `ContentSizeFitter` | Slot `Auto` |
| **Grid** | CSS Grid | `LazyVerticalGrid` | `GridContainer` | `FlexWrap` / `GridLayoutGroup` | `GridPanel` / `UniformGridPanel` |
| **Split redimensionable** | `Split` | Panel dual | `HSplitContainer` / `VSplitContainer` | `TwoPaneSplitView` | `SSplitter` |
| **Capas / Overlay / HUD** | `position: absolute/fixed` | `Box` + `Alignment` | `Control` (Anchors) | `VisualElement` absolute / `RectTransform` | `CanvasPanel` / `Overlay` |

### 3.2 Capa 2 — `ClientContext` Semántico (Cliente → Backend)

El cliente **sí informa su entorno al servidor**, pero de forma **discreta y semántica** (siguiendo el patrón *Window Size Classes* de Material 3), mediante un header dedicado (propuesta: `X-USIM-Client-Context`):

```json
{
  "platform": "web",
  "viewport_class": "compact",
  "orientation": "portrait",
  "input_mode": "touch",
  "capabilities": {}
}
```

- `viewport_class`:
  - `compact` (`< 600 dp`)
  - `medium` (`600–840 dp`)
  - `expanded` (`> 840 dp`)
- `orientation`: `portrait` | `landscape`
- `input_mode`: `pointer` | `touch` | `gamepad` | `xr_controller`
- `capabilities`: objeto extensible opcional para capacidades futuras (no obligatorio en la fase inicial).

#### Regla de disparo
El cliente envía el contexto en `GET /api/ui/*` y `POST /api/ui-event`, y **solo notifica cambios al backend cuando cruza un umbral de breakpoint u orientación** — nunca píxel a píxel durante un resize continuo.

#### División clara de responsabilidades
- **Backend (USIM):** decide **cambios estructurales macro** (ej. en `compact`/`portrait`, `MasterDetailScreen` navega en una sola columna y `WorkbenchLayout` colapsa paneles laterales; en `expanded`/`landscape`, despliega el `Split` lado a lado).
- **Cliente (Renderer):** resuelve **micro-layout local** a 60/120 fps (flujo de texto, scroll, splitters arrastrables, animaciones, *insets* y escalado DPI).

### 3.3 Nota sobre paridad sub-píxel cross-platform (Yoga / Taffy)

Si en el futuro se necesitara paridad geométrica exacta entre Web, Desktop, Android y otros clientes, el patrón estándar de la industria es embeber el **mismo motor de layout en cada cliente** (ej. **Yoga** o **Taffy** compilados a WASM en Web, JNI en Android, FFI en Desktop), donde el motor consulta localmente `measureText` al sistema operativo. El backend continúa enviando el mismo árbol declarativo agnóstico.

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

### 4.3 Escenas VR como extensión del modelo `KioskScreen`
- USIM ya cuenta con [KioskScreen.php](../packages/idei/usim/src/Screens/Device/KioskScreen.php) (`$guard = 'device'`, `$layout = null`, emparejamiento de dispositivo con `isActiveDevicePaired()`).
- Un visor VR gestionado funciona como un kiosco autenticado donde el tracking 6DoF ocurre estrictamente local (para evitar *motion sickness*) y la UI de USIM se proyecta como paneles en el espacio 3D (*World-Space UI*) reutilizando el mismo árbol de layout agnóstico.

---

## 5. Diagnóstico del Estado Actual en el Código de USIM

Auditoría base realizada sobre los archivos reales del paquete `packages/idei/usim`:

| Archivo | Estado actual / Hallazgo | Rol en la evolución |
| :--- | :--- | :--- |
| [PrepareUIContext.php](../packages/idei/usim/src/Http/Middleware/PrepareUIContext.php) | Procesa `X-USIM-Storage` y `X-USIM-Client-ID` (`UIStateManager::CLIENT_ID_HEADER`). | Punto natural para leer, validar e inyectar `X-USIM-Client-Context`. |
| [Size.php](../packages/idei/usim/src/ValueObjects/Size.php) | Incluye unidades web-only: `em`, `rem`, `vw`, `vh`, `100dvh` (`screen()`), `fit-content`, `min-content`, `max-content`. | Delimitar el subconjunto portable (`px`/`dp`, `%`, `auto`, `full` y `fr`/`weight`) y evitar unidades web-only en layouts core. |
| [Spacing.php](../packages/idei/usim/src/ValueObjects/Spacing.php) | Ya define `SCALE` (`none`, `xs`, `s`/`sm`, `m`/`md`, `l`/`lg`, `xl`, `2xl`/`xxl`, `3xl`/`xxxl`), pero los serializa inmediatamente a strings `"16px"` y `each()` arma shorthands CSS multi-valor (`"10px 20px 15px 25px"`). | Evolucionar para emitir tokens (`"md"`) u objetos estructurados (`{ top, right, bottom, left }`). |
| [Container.php](../packages/idei/usim/src/Components/Container.php) | Configura y serializa propiedades CSS crudas: `grid_template_columns`, `grid_template_rows`, `grid_template_areas`, `grid_auto_*`, `grid_column`, `grid_row`, `grid_area`, `custom_class`. | Separar configuración estructurada de su compilación a CSS en el cliente. |
| [UIComponent.php](../packages/idei/usim/src/Components/UIComponent.php) | Expone `custom_class`, `position_mode`, `grid_column` (incl. `span N`). | Alinear con `overlay_scope` / anclajes agnósticos y ubicación estructurada en grid. |
| [GridTrackNormalizer.php](../packages/idei/usim/src/Support/LayoutLoader/GridTrackNormalizer.php) | Convierte definiciones YAML estructuradas (`cols`, `at`, `span`) directamente en strings CSS Grid (`"1 / span 2"`, `"repeat(2, 1fr)"`). | Emitir estructura agnóstica (`grid_cols`, `grid_rows`, `cell: { row, col, col_span, row_span }`) además o en reemplazo gradual del string CSS. |
| [ElementPropertyApplier.php](../packages/idei/usim/src/Support/LayoutLoader/ElementPropertyApplier.php) | Aplica `custom_class` desde YAML al contenedor (`$container->customClass(...)`). | Restringir o marcar `custom_class` como escape hatch *web-only* en layouts de aplicación, no en el core. |
| [workbench-layout.layout.yaml](../packages/idei/usim/src/Layout/workbench-layout.layout.yaml) | Ya usa sintaxis limpia (`cols: [52px, 1fr]`, `at: [1, 1]`, `span: full`), pero incluye `height: 100vh` y `custom_class: usim-workbench-root` / `usim-workbench-center`. | Caso ideal para validar la pureza del protocolo en un layout complejo real. |
| [ui-renderer.js](../packages/idei/usim/resources/assets/js/ui-renderer.js) | Archivo extenso (~4.300 líneas). `applyCommonAttributes()` (L797–L1144) concentra traducción CSS, reglas específicas de DOM (ej. `top-menu-bar` en L918) y **ya implementa 9 anclajes** (`TOP_LEFT`…`BOTTOM_RIGHT` + `position_offset_x/y`, L1056–L1141) acoplados a `position_mode` CSS (`static`, `relative`, `absolute`, `fixed`, `sticky`). | Agregar envío de `X-USIM-Client-Context`, soportar retrocompatibilidad durante la transición y extraer gradualmente `layout-style-adapter.js`. |
| [PROTOCOLO_UI.md](framework/PROTOCOLO_UI.md) | Especificación formal del protocolo JSON y lifecycle. | Versionar y documentar formalmente `ClientContext` y el vocabulario portable de layout. |

---

## 6. Plan de Acción Incremental para el Cliente Web Actual (5 Fases)

Estrategia incremental diseñada para obtener valor inmediato en el cliente web actual sin reescrituras traumáticas ni ruptura de apps existentes.

### Fase 1 — `ClientContext` (Web → Backend)
**Objetivo:** permitir que `Screen` y `.layout.yaml` reaccionen a `viewport_class`, `orientation` e `input_mode` desde PHP sin media queries CSS artesanales.

- **Cliente web (`ui-renderer.js`):**
  - Construir y enviar `X-USIM-Client-Context` en `GET /api/ui/*` y `POST /api/ui-event`.
  - Observar cambios discretos con `window.matchMedia` (umbrales `< 600px`, `600–840px`, `> 840px`, orientación y `pointer: coarse`/`fine`).
  - Enviar notificación al backend **solo cuando cruce un umbral**, nunca píxel a píxel.
- **Backend (`PrepareUIContext` + `Screen`):**
  - Parsear y validar el header en `PrepareUIContext` con defaults seguros cuando no esté presente (retrocompatibilidad con tests/clientes antiguos).
  - Exponer helpers en `Screen`: `$this->clientContext()`, `$this->isPortrait()`, `$this->isLandscape()`, `$this->isCompact()`, `$this->isMedium()`, `$this->isExpanded()`.
  - Definir el mecanismo de reacción cuando el cliente notifica un cambio de `viewport_class`/`orientation` (ej. colapso automático de paneles en `WorkbenchLayout` o vista de una columna en `MasterDetailScreen`).

### Fase 2 — Auditoría y Normalización del Contrato JSON
**Objetivo:** reducir sistemáticamente las fugas CSS en el JSON emitido por el backend.

1. **Auditoría inicial:** inspeccionar el JSON real emitido por `/api/ui/*` para las pantallas/layouts core del paquete (`MainLayout`, `WorkbenchLayout`, `MasterDetailScreen`, `KioskScreen`) y catalogar cada clave CSS o unidad no portable.
2. **Tokens de espaciado:** que `Spacing` pueda emitir tokens (`"md"`) o estructura `{ top, right, bottom, left }` en unidades lógicas, en lugar de strings CSS `"16px"` o `"10px 20px 15px 25px"`.
3. **Unidades portables:** documentar/delimitar en `Size` el subconjunto portable (`dp`/px lógico, `%`, `fr`/`weight`, `auto`, `full`) y reemplazar usos core de `100vh`/`100dvh`/`vw`/`rem`/`em`/`fit-content`.
4. **Grid estructurado:** emitir desde `GridTrackNormalizer` una representación estructurada (`grid_cols`, `grid_rows`, `cell: { row, col, row_span, col_span }`) y compilarla a CSS recién en el cliente web.
5. **Tokens semánticos visuales:** reemplazar en layouts/componentes core strings crudos (`border: "1px solid #d7dee8"`, `box_shadow`, `custom_class`) por tokens semánticos (`appearance`, `elevation`, `radius`, `border_width`/`border_color`). Documentar `custom_class` como escape hatch explícitamente *web-only*.

### Fase 3 — Consolidar el Contrato Agnóstico de Anchors
**Objetivo:** aprovechar los 9 anclajes que ya existen en `ui-renderer.js` (L1056–L1141) eliminando el acoplamiento a `position_mode` CSS.

- Reemplazar en el protocolo el concepto CSS por:
  - `overlay_scope`: `'parent' | 'viewport'`
  - `anchor`: `TOP_LEFT` … `BOTTOM_RIGHT`
  - `offset`: `{ x, y }` (unidades lógicas)
  - `respect_safe_area` (opcional)
- En el cliente web, mapear internamente `parent → absolute` y `viewport → fixed`.

### Fase 4 — Extraer `layout-style-adapter.js` en el Cliente Web
**Objetivo:** convertir al cliente web en la **implementación de referencia** limpia del contrato agnóstico.

- Extraer de `ui-renderer.js` la lógica de traducción contrato JSON → estilos CSS/DOM (la mayor parte de `applyCommonAttributes()`).
- Centralizar ahí el soporte temporal de retrocompatibilidad para propiedades legadas CSS.
- Retirar reglas/hacks acoplados a IDs específicos (como el chequeo de `top-menu-bar`) del núcleo genérico del adaptador.

### Fase 5 — Guardrails Automáticos (Tests Pest de Pureza de Protocolo)
**Objetivo:** evitar regresiones que vuelvan a filtrar CSS en el núcleo de USIM.

- Agregar tests Pest que rendericen los layouts/screens core (`MainLayout`, `WorkbenchLayout`, `MasterDetailScreen`, `KioskScreen`) y fallen si el payload contiene propiedades prohibidas o *web-only* (`custom_class`, unidades `vh`/`dvh`/`vw`/`rem`/`em`, `grid_template_columns` sin forma estructurada, strings CSS crudos en `border`/`box_shadow`).

### Restricciones operativas obligatorias en todas las fases
- **Retrocompatibilidad:** mantener compatibilidad hacia atrás con aplicaciones consumidoras existentes y meta-keys reservadas del protocolo durante la migración.
- **Frontera paquete vs. app:** los cambios de protocolo, middleware, `Screen`, ValueObjects y assets del renderer van en `packages/idei/usim`, no mezclados en `app/`.
- **Assets frontend:** cada vez que se edite JS/CSS dentro de `packages/idei/usim/resources/assets/`, ejecutar `php artisan vendor:publish --tag=usim-assets --force`.
- **Verificación:** correr las suites Pest y tests JS (`tests/js/`) correspondientes a cada fase.

---

## 7. Prompt Listo para Copiar y Pegar en Otro LLM

Copia y pega el siguiente bloque en una nueva sesión con otro LLM para retomar el trabajo con todo el contexto alineado:

```markdown
Asume el rol de ingeniero y arquitecto de software con experiencia en diseño de frameworks Server-Driven UI, experiencia de desarrollo (DX) y experiencia de usuario (UX).

Estamos trabajando en el repositorio monorepo Laravel **USIM Framework**:
- Workspace: `/workspaces/usim-framework`
- Paquete core del framework: `packages/idei/usim`
- Rama actual: `main`

### Lectura obligatoria antes de proponer o editar
1. `docs/propuesta-protocolo-client-agnostic-y-contexto-llm.md` (contiene toda la propuesta, fundamentos DX/UX, diagnóstico y plan en 5 fases).
2. `docs/framework/PROTOCOLO_UI.md` (especificación formal actual del protocolo JSON).
3. Archivos clave para el paso que vayamos a abordar:
   - `packages/idei/usim/src/Http/Middleware/PrepareUIContext.php`
   - `packages/idei/usim/src/ValueObjects/Size.php`
   - `packages/idei/usim/src/ValueObjects/Spacing.php`
   - `packages/idei/usim/src/Components/Container.php`
   - `packages/idei/usim/src/Components/UIComponent.php`
   - `packages/idei/usim/src/Support/LayoutLoader/GridTrackNormalizer.php`
   - `packages/idei/usim/src/Support/LayoutLoader/ElementPropertyApplier.php`
   - `packages/idei/usim/src/Layout/workbench-layout.layout.yaml`
   - `packages/idei/usim/resources/assets/js/ui-renderer.js` (especialmente `applyCommonAttributes()`, aprox. L797–L1144)

### Decisiones arquitectónicas ya cerradas (no rediscutir salvo objeción crítica con evidencia en código)
1. **NO** calcular posiciones/geometrías en `%` desde el backend a partir de píxeles exactos del cliente (rompe text shaping/i18n, genera efecto diapositiva, degrada diffing/latencia/caché y choca con Android, Desktop y motores de juego).
2. **SÍ** evolucionar USIM hacia un modelo en dos capas:
   - **Capa 1:** Protocolo de layout declarativo y agnóstico (libre de CSS: `stack`, `grid` estructurado, `split`, `scroll`, `overlay`/anchors agnósticos, unidades lógicas `dp`/`weight`/`auto`/`fill` y tokens de espaciado).
   - **Capa 2:** `ClientContext` semántico discreto enviado por el cliente (`platform`, `viewport_class`: `compact|medium|expanded`, `orientation`: `portrait|landscape`, `input_mode`: `pointer|touch|gamepad|xr_controller`, `capabilities`), reportado solo al cruzar umbrales.
3. **Horizonte futuro solo como contexto (NO implementar ahora):** clientes nativos (Android/Desktop), motores de gaming (Godot, Unity, Unreal), futuro componente `Scene`/`Canvas` 3D autoritativo en backend y escenas VR basadas en `KioskScreen`.
4. **Enfoque actual:** trabajar exclusivamente sobre el backend y el cliente web existente, en fases incrementales y manteniendo retrocompatibilidad.

### Reglas estrictas de trabajo
- **No implementes código todavía.** Primero presenta el diseño técnico concreto y consensuamos.
- **No hagas commits automáticos.**
- Respeta estrictamente la separación entre el framework (`packages/idei/usim`) y la app consumidora (`app/`).
- Preserva retrocompatibilidad del protocolo JSON y de las meta-keys reservadas durante la transición.
- Recuerda que cualquier cambio futuro a assets de `packages/idei/usim/resources/assets/` requerirá `php artisan vendor:publish --tag=usim-assets --force`.

### Objetivo de esta sesión
Ayúdame a dar el primer paso concreto del plan incremental eligiendo o combinando:
1. **Diseño técnico detallado de la Fase 1 (`ClientContext` entre cliente web y `PrepareUIContext` / `Screen`)**: contrato exacto del header `X-USIM-Client-Context`, umbrales `matchMedia`, mecanismo de notificación al cruzar breakpoint/orientación, impacto en caché de snapshots de `UIStateManager`, API pública en `Screen`, tests Pest/JS, riesgos y archivos exactos a tocar.
2. **Auditoría real de fugas CSS en el JSON actual** emitido por `/api/ui/*` para los layouts y screens core (`MainLayout`, `WorkbenchLayout`, `MasterDetailScreen`, `KioskScreen`), clasificadas por severidad y dificultad de migración (insumo para la Fase 2).

Confirma que leíste el documento de propuesta, verifica el estado real de los archivos mencionados en el repo y propón el diseño/auditoría antes de escribir una sola línea de código.
```
