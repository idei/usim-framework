# Propuesta Arquitectónica: Evolución del Protocolo USIM hacia Layout Client-Agnostic (Contexto y Prompt para LLM)

| Campo | Valor |
| :--- | :--- |
| **Workspace** | `/workspaces/usim-framework` |
| **Paquete core** | `packages/idei/usim` |
| **Versión base** | **USIM `v5.0.0`** (`PHP ~8.5.0`, `Laravel ^13.0` / `illuminate/*: ^13.0`) |
| **Licencia / Gobernanza** | `AGPL-3.0-or-later` + Dual Commercial Licensing ([LICENSE.md](../packages/idei/usim/LICENSE.md), [COMMERCIAL_LICENSE.md](../packages/idei/usim/COMMERCIAL_LICENSE.md), [TRADEMARK.md](../packages/idei/usim/TRADEMARK.md), [CLA.md](../packages/idei/usim/CLA.md)) — titularidad institucional **IDEI — FCEFyN — UNSJ** |
| **Creador oficial / Arquitectura** | `composer create-project idei/usim-project Project` y arquitectura *vendor-first* (`php artisan usim:extend`) |
| **Rama** | `main` |
| **Estado** | Propuesta arquitectónica aprobada en concepto — revisada contra **USIM v5.0.0**, pendiente de implementación incremental |
| **Alcance inmediato** | Backend USIM + Cliente Web actual (+ compatibilidad con USIM Layout Studio) |
| **Fuera de alcance inmediato** | Implementación de `Canvas`/`Scene` 3D, VR y renderizadores nativos (documentados solo como contexto de horizonte futuro) |

---

## 1. Contexto y Problema Original

USIM (*UI Services Implementation Model*) es un framework **Server-Driven UI** sobre Laravel en el que cada `Screen` PHP concentra la definición de la interfaz, su estado y las reglas de interacción. El cliente actúa como un renderizador reactivo que:

1. Carga el árbol inicial de componentes vía `GET /api/ui/{screen}`.
2. Envía interacciones de usuario vía `POST /api/ui-event` (y consultas de solo lectura / medios binarios vía `GET /api/ui-data`).
3. Mantiene identidad de sesión/pestaña mediante `X-UI-Client-Id` (o cookie `ui_client_id`) y estado serializado vía `X-USIM-Storage`.
4. Aplica deltas incrementales sobre su árbol local.

### Contratos y plantillas existentes en el repositorio

Esta propuesta no parte de cero; debe alinearse con la documentación de contrato que ya vive en el paquete y en `docs/`:

- [docs/framework/PROTOCOLO_UI.md](framework/PROTOCOLO_UI.md) — especificación conceptual EBNF y ciclo de vida.
- [packages/idei/usim/docs/usim_json_contract.md](../packages/idei/usim/docs/usim_json_contract.md) — contrato observado en pruebas/helpers, incluyendo `GET /api/ui-data` y el header real `X-UI-Client-Id`.
- [packages/idei/usim/docs/usim_contract_v1_proposal.md](../packages/idei/usim/docs/usim_contract_v1_proposal.md) — propuesta de *envelope* tipado y versionable v1 (`contract_version`, `payload_mode`, `request_id`, `timestamp`, `components`, `meta`, `errors`).
- [packages/idei/usim/docs/client_templates/](../packages/idei/usim/docs/client_templates/) — plantillas iniciales para clientes alternativos ([android_kotlin_template.md](../packages/idei/usim/docs/client_templates/android_kotlin_template.md), [flutter_template.md](../packages/idei/usim/docs/client_templates/flutter_template.md), [ios_swift_template.md](../packages/idei/usim/docs/client_templates/ios_swift_template.md)).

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

#### Patrón Octane-safe obligatorio (alineado con USIM v5.0.0)
A partir de v4.9.0 / v5.0.0, USIM corre bajo requisitos de PHP `~8.5.0` y Laravel `^13.0` con soporte explícito para procesos persistentes (Octane / RoadRunner). Cualquier estado *request-scoped* como `ClientContext` **debe** replicar el patrón de [DeviceDelegatedContext.php](../packages/idei/usim/src/Support/DeviceDelegatedContext.php):

- Representarse como un **DTO `readonly`** (ej. `ClientContext`).
- Mantenerse en un holder estático *request-scoped* (ej. `ClientContextHolder` o similar) con `clear()` invocado **siempre** en dos puntos:
  1. Al inicio de `PrepareUIContext::handle()` (junto a `DeviceDelegatedContext::clear()` y `AbstractLayout::setCurrent(null)`).
  2. En el listener `RequestReceived` registrado en [UsimServiceProvider.php](../packages/idei/usim/src/UsimServiceProvider.php) (junto a `UIIdGenerator::reset()` y `DeviceDelegatedContext::clear()`).

#### Frontera con la responsividad móvil ya existente (v4.5.0+)
En USIM v4.5.0–v5.0.0 **ya existe** comportamiento responsivo local del lado cliente:

- `UsimSplitComponent` ([split/index.js](../packages/idei/usim/resources/assets/js/components/split/index.js)) conmuta automáticamente entre `ui-split--compact-drawer` y `ui-split--compact-stacked` usando umbrales `<= 768px` (viewport) / `<= 680px` (container).
- [ui-components.css](../packages/idei/usim/resources/assets/css/ui-components.css) contiene reglas `@media` (`<= 640px` / `<= 768px`) dirigidas a atributos `data-name` (`cnt_detail_form`, `cnt_form_actions`, `main_menu_container`, etc.).

Para evitar una **doble fuente de verdad**, debe definirse una frontera explícita:

- **Backend (`ClientContext`):** decide **cambios estructurales macro** (qué paneles, rutas, columnas o pantallas se montan o se colapsan inicialmente; visibilidad de acciones de menú).
- **Cliente (Renderer):** resuelve **micro-layout local** a 60/120 fps (flujo de texto, scroll, comportamiento táctil de drawers en `Split`, *insets* y escalado DPI), alineando sus umbrales con las clases de `ClientContext` (`compact` / `medium` / `expanded`).

### 3.3 Convergencia con `usim_contract_v1_proposal.md` y gobernanza AGPLv3

- **No duplicar especificaciones:** cualquier evolución del JSON de layout debe converger con [usim_json_contract.md](../packages/idei/usim/docs/usim_json_contract.md) y [usim_contract_v1_proposal.md](../packages/idei/usim/docs/usim_contract_v1_proposal.md) (eventualmente bajo `props`/`style` o nuevas claves declaradas en el *envelope* v1), manteniendo actualizadas las plantillas de [client_templates/](../packages/idei/usim/docs/client_templates/).
- **Contexto de licencia v5.0.0:** con el cambio a **`AGPL-3.0-or-later` + Dual Commercial Licensing** y [TRADEMARK.md](../packages/idei/usim/TRADEMARK.md), definir y publicar con claridad un protocolo de layout agnóstico y abierto protege tanto el ecosistema *open-source* (renderizadores comunitarios compatibles) como los despliegues comerciales/institucionales licenciatarios de IDEI — FCEFyN — UNSJ.

### 3.4 Nota sobre paridad sub-píxel cross-platform (Yoga / Taffy)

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

### 4.3 Escenas VR y Gaming sobre Devices v2 (v4.9.0 / v5.0.0)
A partir de **Devices v2**, USIM ya soporta dos modelos de identidad para dispositivos no-navegador —lo que encaja directamente con visores VR, consolas, handhelds o clientes nativos:

1. **Dispositivos institucionales (`scope: institutional`):** emparejamiento por código (`provisioning_mode: pairing`, [KioskScreen.php](../packages/idei/usim/src/Screens/Device/KioskScreen.php), `$guard = 'device'`, `$layout = null`) o autenticación *headless* con API key (`provisioning_mode: api_key`, headers `X-API-Key` / `X-USIM-API-Key`, middleware `usim.device`).
2. **Dispositivos personales delegados (`scope: personal`):** vinculados a un usuario humano (`PersonalDevicesDialog.php`, `DeviceDelegatedContext`), ejecutándose con `delegated_scopes` estrictos que bloquean acciones sensibles incluso si el propietario tiene rol `root`.

En un visor VR, el tracking 6DoF ocurre estrictamente local (para evitar *motion sickness*) y la UI de USIM se proyecta como paneles en el espacio 3D (*World-Space UI*) reutilizando el mismo árbol de layout agnóstico.

---

## 5. Diagnóstico del Estado Actual en el Código de USIM v5.0.0

Auditoría actualizada contra los archivos reales de `packages/idei/usim` en `v5.0.0`:

| Archivo / Área | Estado actual / Hallazgo en v5.0.0 | Rol en la evolución |
| :--- | :--- | :--- |
| [UIStateRepository.php](../packages/idei/usim/src/Support/UIStateRepository.php) | Define `CLIENT_ID_HEADER = 'X-UI-Client-Id'` y `CLIENT_ID_COOKIE = 'ui_client_id'` (corrección respecto al borrador previo que mencionaba `X-USIM-Client-ID`). | Clave actual de aislamiento por pestaña/sesión y caché de snapshots. |
| [PrepareUIContext.php](../packages/idei/usim/src/Http/Middleware/PrepareUIContext.php) | Procesa `X-USIM-Storage`, `X-UI-Client-Id`, `X-API-Key`/`X-USIM-API-Key` y limpia `DeviceDelegatedContext` + `AbstractLayout` en cada request. | Punto natural para parsear, validar e inyectar `X-USIM-Client-Context` con limpieza *request-scoped*. |
| [DeviceDelegatedContext.php](../packages/idei/usim/src/Support/DeviceDelegatedContext.php) y [UsimServiceProvider.php](../packages/idei/usim/src/UsimServiceProvider.php) | Establecen el patrón Octane-safe del framework: holder estático limpiado en middleware y en el listener `RequestReceived`. | Patrón de referencia obligatorio para `ClientContext`. |
| [Size.php](../packages/idei/usim/src/ValueObjects/Size.php) | Incluye unidades web-only: `em`, `rem`, `vw`, `vh`, `100dvh` (`screen()`), `fit-content`, `min-content`, `max-content`. | Delimitar el subconjunto portable (`px`/`dp`, `%`, `auto`, `full` y `fr`/`weight`) y evitar unidades web-only en layouts core. |
| [Spacing.php](../packages/idei/usim/src/ValueObjects/Spacing.php) | Ya define `SCALE` (`none`, `xs`, `s`/`sm`, `m`/`md`, `l`/`lg`, `xl`, `2xl`/`xxl`, `3xl`/`xxxl`), pero los serializa inmediatamente a strings `"16px"` y `each()` arma shorthands CSS multi-valor (`"10px 20px 15px 25px"`). | Evolucionar para emitir tokens (`"md"`) u objetos estructurados (`{ top, right, bottom, left }`). |
| [Container.php](../packages/idei/usim/src/Components/Container.php) y [UIComponent.php](../packages/idei/usim/src/Components/UIComponent.php) | Configuran y serializan propiedades CSS crudas (`grid_template_columns`, `grid_template_rows`, `grid_template_areas`, `grid_auto_*`, `grid_column`, `grid_row`, `grid_area`, `custom_class`, `position_mode`). | Separar representación estructurada agnóstica de su compilación a CSS en el cliente. |
| [GridTrackNormalizer.php](../packages/idei/usim/src/Support/LayoutLoader/GridTrackNormalizer.php) y [ElementPropertyApplier.php](../packages/idei/usim/src/Support/LayoutLoader/ElementPropertyApplier.php) | Aplanan definiciones YAML estructuradas (`cols`, `at`, `span`) a strings CSS Grid (`"1 / span 2"`, `"repeat(2, 1fr)"`) y aplican `custom_class`. | Emitir estructura agnóstica (`grid_cols`, `grid_rows`, `cell: { row, col, row_span, col_span }`) y relegar `custom_class` a *escape hatch* web-only. |
| [workbench-layout.layout.yaml](../packages/idei/usim/src/Layout/workbench-layout.layout.yaml) | Sintaxis declarativa limpia (`cols: [52px, 1fr]`, `at: [1, 1]`, `span: full`), pero incluye `height: 100vh` y `custom_class: usim-workbench-root` / `usim-workbench-center`. | Caso de prueba principal para validar pureza del protocolo en layouts complejos. |
| **USIM Layout Studio** ([LayoutAstNormalizer.php](../packages/idei/usim/src/Design/LayoutAstNormalizer.php), [DesignPreviewCompiler.php](../packages/idei/usim/src/Design/DesignPreviewCompiler.php), [DesignComponentPalette.php](../packages/idei/usim/src/Design/DesignComponentPalette.php), [DesignSaveOrchestrator.php](../packages/idei/usim/src/Design/DesignSaveOrchestrator.php)) | Introducido en v4.6–v4.8 (`php artisan usim:design`, In-App Design Overlay, `/design`). Realiza round-trip bidireccional `.layout.yaml` ↔ AST, compila previews WYSIWYG e incluye un switcher Desktop/Tablet/Mobile. | **Restricción clave:** toda evolución de propiedades YAML/JSON debe preservar el round-trip AST y el preview WYSIWYG. El switcher de viewport del Studio es ideal para previsualizar `ClientContext`. |
| **Pantallas vendor-first v4.8–v5.0** (`Idei\Usim\Screens\Auth\*`, [Registered.php](../packages/idei/usim/src/Screens/Registered.php), [PersonalDevicesDialog.php](../packages/idei/usim/src/Screens/Auth/PersonalDevicesDialog.php), [MenuStub.php.stub](../packages/idei/usim/stubs/screens/MenuStub.php.stub)) | Pantallas core viven ahora en el paquete (extensibles vía `usim:extend`). En v5.0.0 `MenuStub` coloca `btn_login`/`btn_register` en `menu_right_section` con `JustifyContent::END`. | Deben incluirse completas en la auditoría de fugas CSS y en los guardrails Pest. |
| [split/index.js](../packages/idei/usim/resources/assets/js/components/split/index.js) y [ui-components.css](../packages/idei/usim/resources/assets/css/ui-components.css) | Ya implementan modo compacto (`ui-split--compact-drawer` / `ui-split--compact-stacked` a `<= 768px`/`<= 680px`) y `@media` (`<= 640px`/`<= 768px`) por `data-name` (`cnt_detail_form`, `cnt_form_actions`, `main_menu_container`). | Alinear sus umbrales con `ClientContext` y clarificar la frontera macro (backend) vs micro (cliente). |
| [ui-renderer.js](../packages/idei/usim/resources/assets/js/ui-renderer.js) | `applyCommonAttributes()` (desde L797) concentra traducción CSS, reglas específicas de DOM (`top-menu-bar` en L919) y **ya implementa 9 anclajes** (`TOP_LEFT`…`BOTTOM_RIGHT`, L1096+) acoplados a `position_mode` CSS (L1061). | Agregar envío de `X-USIM-Client-Context`, soportar retrocompatibilidad durante la transición y extraer `layout-style-adapter.js`. |
| [usim_json_contract.md](../packages/idei/usim/docs/usim_json_contract.md), [usim_contract_v1_proposal.md](../packages/idei/usim/docs/usim_contract_v1_proposal.md), [client_templates/](../packages/idei/usim/docs/client_templates/) | Documentan el contrato actual, la propuesta de envelope v1 y plantillas Kotlin/Flutter/Swift. | Destino natural de la documentación formal para evitar fuentes de verdad divergentes. |

---

## 6. Plan de Acción Incremental para el Cliente Web Actual (5 Fases)

Estrategia incremental diseñada para obtener valor inmediato en el cliente web actual sin reescrituras traumáticas ni ruptura de apps consumidoras ni de Layout Studio.

### Fase 1 — `ClientContext` Octane-safe (Web → Backend) + Preview en Layout Studio
**Objetivo:** permitir que `Screen` y `.layout.yaml` reaccionen a `viewport_class`, `orientation` e `input_mode` desde PHP sin media queries CSS artesanales, respetando el ciclo de vida Octane/RoadRunner de v5.0.0.

- **Cliente web (`ui-renderer.js`):**
  - Construir y enviar `X-USIM-Client-Context` en `GET /api/ui/*` y `POST /api/ui-event`.
  - Observar cambios discretos con `window.matchMedia` (umbrales alineados con `split/index.js` y `ui-components.css`: ej. `compact < 600px`, `medium 600–840px`, `expanded > 840px`, o consensuar si `medium` adopta `768px` para paridad exacta con `Split`).
  - Enviar notificación al backend **solo cuando cruce un umbral**, nunca píxel a píxel.
- **Backend (`PrepareUIContext` + `UsimServiceProvider` + `Screen`):**
  - Crear DTO `readonly` `ClientContext` (aprovechando PHP `~8.5.0`) + holder Octane-safe siguiendo el patrón de `DeviceDelegatedContext`.
  - Limpiar el holder en `PrepareUIContext::handle()` **y** en el listener `RequestReceived` de `UsimServiceProvider`.
  - Parsear y validar `X-USIM-Client-Context` con defaults seguros cuando falte (retrocompatibilidad con tests/clientes legacy).
  - Exponer helpers en `Screen`: `$this->clientContext()`, `$this->isPortrait()`, `$this->isLandscape()`, `$this->isCompact()`, `$this->isMedium()`, `$this->isExpanded()`.
  - Evaluar explícitamente el impacto en el caché de snapshots de `UIStateManager` (actualmente indexado por `X-UI-Client-Id`): si el mismo cliente cambia de clase de viewport/orientación, decidir cómo invalidar/recomputar el árbol afectado.
- **Integración con Layout Studio (opcional en la fase):**
  - Evaluar conectar el switcher Desktop/Tablet/Mobile de `DesignPreviewCompiler` / Layout Studio para inyectar un `ClientContext` simulado y previsualizar cambios macro en vivo.

### Fase 2 — Auditoría y Normalización del Contrato JSON + Compatibilidad Layout Studio
**Objetivo:** reducir sistemáticamente las fugas CSS en el JSON emitido por el backend sin romper `php artisan usim:design` ni el contrato v1.

1. **Auditoría inicial:** inspeccionar el JSON real emitido por `/api/ui/*` para **toda** la suite core y *vendor-first* (`MainLayout`, `WorkbenchLayout`, `MasterDetailScreen`, `KioskScreen`, `Auth\*`, `Registered`, `PersonalDevicesDialog` y `MenuStub`) y catalogar cada clave CSS o unidad no portable.
2. **Tokens de espaciado:** permitir que `Spacing` emita tokens (`"md"`) o estructura `{ top, right, bottom, left }` en unidades lógicas, en lugar de strings CSS `"16px"` o `"10px 20px 15px 25px"`.
3. **Unidades portables:** delimitar en `Size` el subconjunto portable (`dp`/px lógico, `%`, `fr`/`weight`, `auto`, `full`) y reemplazar usos core de `100vh`/`100dvh`/`vw`/`rem`/`em`/`fit-content`.
4. **Grid estructurado:** emitir desde `GridTrackNormalizer` una representación estructurada (`grid_cols`, `grid_rows`, `cell: { row, col, row_span, col_span }`) y compilarla a CSS recién en el cliente web.
5. **Tokens semánticos visuales:** reemplazar en layouts/componentes core strings crudos (`border: "1px solid #d7dee8"`, `box_shadow`, `custom_class`) por tokens semánticos (`appearance`, `elevation`, `radius`, `border_width`/`border_color`). Documentar `custom_class` como escape hatch explícitamente *web-only*.
6. **Sincronización con Layout Studio y contrato v1:** actualizar `LayoutAstNormalizer`, `DesignPreviewCompiler`, `DesignComponentPalette` y `DesignSaveOrchestrator` para preservar el round-trip bidireccional YAML↔AST, y documentar los campos nuevos convergiendo con [usim_json_contract.md](../packages/idei/usim/docs/usim_json_contract.md) y [usim_contract_v1_proposal.md](../packages/idei/usim/docs/usim_contract_v1_proposal.md).

### Fase 3 — Consolidar el Contrato Agnóstico de Anchors
**Objetivo:** aprovechar los 9 anclajes ya existentes en `ui-renderer.js` eliminando el acoplamiento a `position_mode` CSS.

- Reemplazar en el protocolo el concepto CSS por:
  - `overlay_scope`: `'parent' | 'viewport'`
  - `anchor`: `TOP_LEFT` … `BOTTOM_RIGHT`
  - `offset`: `{ x, y }` (unidades lógicas)
  - `respect_safe_area` (opcional)
- En el cliente web, mapear internamente `parent → absolute` y `viewport → fixed`.
- Mantener sincronizado el Inspector y la normalización AST de `LayoutAstNormalizer`.

### Fase 4 — Extraer `layout-style-adapter.js` en el Cliente Web
**Objetivo:** convertir al cliente web en la **implementación de referencia** limpia del contrato agnóstico.

- Extraer de `ui-renderer.js` la lógica de traducción contrato JSON → estilos CSS/DOM (la mayor parte de `applyCommonAttributes()`).
- Centralizar ahí el soporte temporal de retrocompatibilidad para propiedades legadas CSS.
- Retirar reglas/hacks acoplados a IDs específicos (como `top-menu-bar` en L919) del núcleo genérico del adaptador.
- Ordenar y documentar la frontera entre el adaptador genérico, el micro-layout local de `UsimSplitComponent` y las reglas `@media` por `data-name` en `ui-components.css`.

### Fase 5 — Guardrails Automáticos (Tests Pest + Plantillas de Clientes)
**Objetivo:** evitar regresiones que vuelvan a filtrar CSS en el núcleo de USIM y mantener listas las guías multiplataforma.

- Agregar tests Pest que rendericen toda la suite core y *vendor-first* (`MainLayout`, `WorkbenchLayout`, `MasterDetailScreen`, `KioskScreen`, `Auth\*`, `Registered`, `PersonalDevicesDialog`, `MenuStub`) y fallen si el payload contiene propiedades prohibidas o *web-only* (`custom_class`, unidades `vh`/`dvh`/`vw`/`rem`/`em`, `grid_template_columns` sin forma estructurada, strings CSS crudos en `border`/`box_shadow`).
- Extender [LayoutAstNormalizerTest.php](../tests/Unit/Design/LayoutAstNormalizerTest.php) para validar que las nuevas propiedades estructuradas sobreviven intactas el round-trip YAML↔AST.
- Sincronizar [client_templates/](../packages/idei/usim/docs/client_templates/) (`android_kotlin_template.md`, `flutter_template.md`, `ios_swift_template.md`) con `X-UI-Client-Id`, `X-USIM-Client-Context` y el vocabulario portable de layout.

### Restricciones operativas obligatorias (USIM v5.0.0)
- **Plataforma:** PHP `~8.5.0` y Laravel `^13.0` (`illuminate/*: ^13.0`).
- **Octane / RoadRunner:** todo estado estático *request-scoped* debe limpiarse tanto en `PrepareUIContext` como en `RequestReceived` dentro de `UsimServiceProvider`.
- **No romper herramientas de diseño/instalación:** preservar compatibilidad con `php artisan usim:design` (Layout Studio + In-App Design Overlay + `/design`) y `php artisan usim:install --web`.
- **Reglas del repo:** respetar [.agents/rules/usim-framework-rules.md](../.agents/rules/usim-framework-rules.md) y [usim_context_prompt.md](../packages/idei/usim/docs/usim_context_prompt.md).
- **Retrocompatibilidad:** mantener compatibilidad hacia atrás con apps consumidoras existentes y meta-keys reservadas del protocolo durante la migración.
- **Frontera paquete vs. app:** los cambios de protocolo, middleware, `Screen`, ValueObjects, `Design\*` y assets del renderer van en `packages/idei/usim`, no mezclados en `app/`.
- **Assets frontend:** cada vez que se edite JS/CSS dentro de `packages/idei/usim/resources/assets/`, ejecutar `php artisan vendor:publish --tag=usim-assets --force`.
- **Verificación:** correr las suites Pest y tests JS (`tests/js/`) correspondientes a cada fase.

---

## 7. Prompt Listo para Copiar y Pegar en Otro LLM

Copia y pega el siguiente bloque en una nueva sesión con otro LLM para retomar el trabajo con todo el contexto alineado a **USIM v5.0.0**:

```markdown
Asume el rol de ingeniero y arquitecto de software con experiencia en diseño de frameworks Server-Driven UI, experiencia de desarrollo (DX) y experiencia de usuario (UX).

Estamos trabajando en el repositorio monorepo Laravel **USIM Framework v5.0.0**:
- Workspace: `/workspaces/usim-framework`
- Paquete core del framework: `packages/idei/usim`
- Plataforma: PHP `~8.5.0` · Laravel `^13.0` (`illuminate/*: ^13.0`) · licencia `AGPL-3.0-or-later` (+ dual commercial)
- Rama actual: `main`

### Lectura obligatoria antes de proponer o editar
1. `docs/propuesta-protocolo-client-agnostic-y-contexto-llm.md` (propuesta completa revisada para v5.0.0, fundamentos DX/UX, diagnóstico y plan en 5 fases).
2. Reglas y contratos existentes:
   - `.agents/rules/usim-framework-rules.md`
   - `packages/idei/usim/docs/usim_json_contract.md` (nota: el header real de sesión/pestaña es `X-UI-Client-Id`, no `X-USIM-Client-ID`)
   - `packages/idei/usim/docs/usim_contract_v1_proposal.md`
   - `docs/framework/PROTOCOLO_UI.md`
3. Archivos clave del paquete `packages/idei/usim` según la fase:
   - `src/Http/Middleware/PrepareUIContext.php`
   - `src/Support/DeviceDelegatedContext.php` (patrón Octane-safe de referencia)
   - `src/UsimServiceProvider.php` (listener `RequestReceived`)
   - `src/Support/UIStateRepository.php` (`CLIENT_ID_HEADER = 'X-UI-Client-Id'`)
   - `src/ValueObjects/Size.php` y `src/ValueObjects/Spacing.php`
   - `src/Components/Container.php` y `src/Components/UIComponent.php`
   - `src/Support/LayoutLoader/GridTrackNormalizer.php` y `ElementPropertyApplier.php`
   - `src/Design/LayoutAstNormalizer.php` y `src/Design/DesignPreviewCompiler.php` (compatibilidad con Layout Studio `php artisan usim:design`)
   - `src/Layout/workbench-layout.layout.yaml`
   - `resources/assets/js/ui-renderer.js` (`applyCommonAttributes()`, desde L797; `top-menu-bar` en L919; `position_mode` en L1061; anclajes en L1096+)
   - `resources/assets/js/components/split/index.js` y `resources/assets/css/ui-components.css` (responsividad móvil existente `<= 768px` / `<= 640px`)

### Decisiones arquitectónicas ya cerradas (no rediscutir salvo objeción crítica con evidencia en código)
1. **NO** calcular posiciones/geometrías en `%` desde el backend a partir de píxeles exactos del cliente (rompe text shaping/i18n, genera efecto diapositiva, degrada diffing/latencia/caché y choca con Android, Desktop y motores de juego).
2. **SÍ** evolucionar USIM hacia un modelo en dos capas:
   - **Capa 1:** Protocolo de layout declarativo y agnóstico (libre de CSS: `stack`, `grid` estructurado, `split`, `scroll`, `overlay`/anchors agnósticos, unidades lógicas `dp`/`weight`/`auto`/`fill` y tokens de espaciado), convergiendo con `usim_contract_v1_proposal.md`.
   - **Capa 2:** `ClientContext` semántico discreto enviado por el cliente (`platform`, `viewport_class`: `compact|medium|expanded`, `orientation`: `portrait|landscape`, `input_mode`: `pointer|touch|gamepad|xr_controller`, `capabilities`), reportado solo al cruzar umbrales, usando DTO `readonly` (PHP 8.5) + holder **Octane-safe** (patrón `DeviceDelegatedContext` + `RequestReceived`).
3. **Horizonte futuro solo como contexto (NO implementar ahora):** clientes nativos (Android/Desktop), motores de gaming (Godot, Unity, Unreal), futuro componente `Scene`/`Canvas` 3D autoritativo en backend y escenas VR sobre Devices v2 (`institutional` con `KioskScreen` / `api_key` o `personal` delegado).
4. **Enfoque actual:** trabajar exclusivamente sobre el backend y el cliente web existente, en fases incrementales, manteniendo retrocompatibilidad y compatibilidad bidireccional con Layout Studio (`php artisan usim:design`).

### Reglas estrictas de trabajo
- **No implementes código todavía.** Primero presenta el diseño técnico concreto y consensuamos.
- **No hagas commits automáticos.**
- Respeta estrictamente la separación entre el framework (`packages/idei/usim`) y la app consumidora (`app/`).
- Preserva retrocompatibilidad del protocolo JSON, meta-keys reservadas, `php artisan usim:design` y `php artisan usim:install --web`.
- Garantiza limpieza Octane/RoadRunner (`PrepareUIContext` + `RequestReceived` en `UsimServiceProvider`) para cualquier contexto *request-scoped*.
- Recuerda que cualquier cambio futuro a assets de `packages/idei/usim/resources/assets/` requerirá `php artisan vendor:publish --tag=usim-assets --force`.

### Objetivo de esta sesión
Ayúdame a dar el primer paso concreto del plan incremental eligiendo o combinando:
1. **Diseño técnico detallado de la Fase 1 (`ClientContext` Octane-safe entre cliente web y `PrepareUIContext` / `UsimServiceProvider` / `Screen`)**: contrato exacto del header `X-USIM-Client-Context`, alineación de umbrales `matchMedia` con `split/index.js` y `ui-components.css`, mecanismo de notificación al cruzar breakpoint/orientación, impacto en caché de snapshots de `UIStateManager` (clave `X-UI-Client-Id`), integración opcional con el switcher Desktop/Tablet/Mobile de Layout Studio, API pública en `Screen`, tests Pest/JS, riesgos y archivos exactos a tocar.
2. **Auditoría real de fugas CSS en el JSON actual** emitido por `/api/ui/*` para la suite core y *vendor-first* (`MainLayout`, `WorkbenchLayout`, `MasterDetailScreen`, `KioskScreen`, `Auth\*`, `Registered`, `PersonalDevicesDialog`, `MenuStub`), clasificadas por severidad, impacto en `LayoutAstNormalizer` y dificultad de migración (insumo para la Fase 2).

Confirma que leíste el documento de propuesta actualizado a USIM v5.0.0, verifica el estado real de los archivos mencionados en el repo y propón el diseño/auditoría antes de escribir una sola línea de código.
```
