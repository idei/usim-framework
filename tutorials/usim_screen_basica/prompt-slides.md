# Prompt para generar todas las slides del tutorial (USIM — Tu primera Screen)

Copia y pega el prompt completo de abajo en tu herramienta de generación de presentaciones con IA (Gamma, Canva AI, Google Slides / Gemini, ChatGPT, Claude, Slidev, etc.).

---

```text
Actúa como diseñador gráfico senior especializado en presentaciones técnicas para videos de YouTube sobre desarrollo de software.

Necesito que diseñes un deck completo de 7 slides en formato 16:9 (1920x1080) en español neutro para un tutorial sobre el framework USIM (Server-Driven UI sobre Laravel).

### Reglas visuales y de estilo (aplicar a todas las slides):
- **Estética:** Tema oscuro moderno estilo IDE / developer (fondo grafito/azul marino muy oscuro `#0F172A` o `#111827`), con acentos en azul eléctrico (`#38BDF8`), verde esmeralda (`#34D399`) y ámbar suave (`#FBBF24`) para destacar conceptos clave.
- **Legibilidad para YouTube (incluso en móviles):** Títulos grandes y limpios (sans-serif moderna como Inter o Plus Jakarta Sans), código en fuente monoespaciada (JetBrains Mono o Fira Code), mucho aire/espacio en blanco y textos breves (nada de párrafos largos).
- **Consistencia:** Incluye una discreta etiqueta en la esquina superior derecha indicando "Slide X / 7" y el nombre "USIM" en el pie de página.
- **Sin números de versión:** No menciones ninguna versión específica de USIM en las slides para mantener la presentación vigente a lo largo del tiempo.

---

### Contenido exacto de cada slide:

#### Slide 1 — Mantén USIM actualizado antes de empezar
- **Título:** Mantén USIM actualizado antes de empezar
- **Subtítulo:** USIM evoluciona continuamente. Ejecuta estos comandos antes de iniciar:
- **Visual principal:** Una ventana de terminal moderna (con los 3 puntos estilo macOS) centrada y grande, con el siguiente bloque de código perfectamente legible:
  ```bash
  composer update idei/usim
  php artisan vendor:publish --tag=usim-assets --force
  php artisan vendor:publish --tag=usim-icons --force
  php artisan vendor:publish --tag=usim-docs --force
  ```
- **Nota breve al pie:** Actualiza el paquete y sincroniza los assets, íconos SVG y documentación más reciente.

---

#### Slide 2 — `php artisan usim:screen` — Opciones en 3 bloques
- **Título:** `php artisan usim:screen` — Opciones en 3 bloques
- **Visual principal:** 3 tarjetas/columnas iguales con un ícono minimalista arriba de cada una:
  1. **Estructura** (ícono de layout/grilla):
     - `--type` (`basic`, `workspace`, `modal`, `kiosk`)
     - `--layout` (`default`, `workbench`, `main`, `none`)
     - `--slots` (`top_bar`, `left_panel`, `right_panel`, `status_bar`)
  2. **Extras productivos** (ícono de rayo/engranaje):
     - `--i18n` (archivos de idioma + `i18n: auto`)
     - `--request` (genera un `UIRequest` para validación)
     - `--visibility` (`public`, `authenticated`, `guest`)
     - `--test` (test en Pest) y `--discover` (registra ruta/menú)
  3. **Seguridad y DX** (ícono de escudo/flecha deshacer):
     - `--dry-run` (previsualiza sin escribir en disco)
     - `--show-command` (imprime el comando equivalente en modo interactivo)
     - `--undo` (reversión segura LIFO con protección SHA-256)
     - `--imperative` (opt-out al clásico `startingUI()` en PHP)

---

#### Slide 3 — Dos niveles de Layout en USIM
- **Título:** Dos niveles de Layout en USIM
- **Visual principal:** Diagrama de dos cajas anidadas (esquema tipo wireframe limpio):
  - **Caja externa (borde azul):** `public static ?string $layout = 'default'` (en PHP)
    - Etiqueta: **Marco de página** (*Workbench*, *Main* o `null`)
    - Señala: barra superior, menú lateral y barra de estado (resuelto en modo *vendor-first*).
  - **Caja interna (borde verde, dentro del área central `main`):** `quick-quote.layout.yaml`
    - Etiqueta: **Contenido de la Screen**
    - Señala: tarjeta (`appearance: card`), ancho, columnas CSS Grid, espaciados y componentes hijos.
- **Nota destacada al pie:** El archivo YAML se procesa 100% en el backend PHP; el navegador solo recibe JSON.

---

#### Slide 4 — Convención de prefijos en USIM
- **Título:** Convención de prefijos en USIM
- **Visual principal:** Tabla limpia y moderna de 3 columnas (`Prefijo` | `Componente` | `Ejemplo en PHP / YAML`) con el prefijo resaltado como badge monoespaciado:
  - `lbl_` | `NewLabel` | `$lbl_title`, `$lbl_summary`
  - `input_` | `Input` / `Textarea` | `$input_amount`
  - `chk_` | `Checkbox` | `$chk_vip`
  - `sel_` | `Select` | `$sel_currency`
  - `btn_` | `Button` | `$btn_calculate`, `$btn_reset`
  - `cnt_` / `tbl_` / `lst_` / `grd_` | `Container`, `Table`, `ItemList`, `CardGrid` | `$tbl_items`, `$lst_orders`
- **Banner destacado al pie:** ¿Por qué importan? Legibilidad + autocompletado + son la clave para `i18n: auto`.

---

#### Slide 5 — Cómo conecta `i18n: auto` los prefijos con tu diccionario
- **Título:** Cómo conecta `i18n: auto` los prefijos con tu diccionario
- **Visual principal:** Diagrama de flujo horizontal de 4 filas con flechas claras (`Componente` → `Recorta prefijo` → `Clave en lang/` → `Atributo hidratado`):
  1. `lbl_title` → quita `lbl_` → `labels.title` → `text`
  2. `input_amount` → quita `input_` → `inputs.amount.*` → `label`, `placeholder`
  3. `chk_vip` → quita `chk_` → `checkboxes.vip.label` → `label`
  4. `btn_calculate` → quita `btn_` → `actions.calculate` → `label`
- **Barra de prioridad al pie:** `PHP runtime  >  YAML explícito  >  i18n: auto  >  Default`

---

#### Slide 6 — Fundamentos del Sistema de Eventos (Server-Driven UI)
- **Título:** Fundamentos del Sistema de Eventos (Server-Driven UI)
- **Visual principal:** Flujo horizontal en 4 pasos numerados conectados por flechas:
  1. **Cliente (Browser):** El usuario hace `click` en `btn_calculate` → envía `POST /api/ui-event` con `component_id`, `action: "calculate_quote"` y los valores actuales de los inputs en `parameters`.
  2. **Enrutamiento e Inyección:** USIM convierte `snake_case` a `onPascalCase()`: `calculate_quote` → `onCalculateQuote(QuickQuoteRequest $request)`, validando el `UIRequest` automáticamente.
  3. **Lógica PHP:** Tu `Screen` recibe datos validados y tipados, calcula y muta sus componentes (`$this->lbl_summary->text(...)`).
  4. **UIDiffer (Deltas):** USIM compara el árbol antes y después y devuelve un JSON mínimo con los cambios al cliente.
- **Nota breve al pie:** Si una acción no tiene método `on...()`, USIM responde HTTP 404. Para comunicar pantallas entre sí existe `UsimEvent`.

---

#### Slide 7 — Validación limpia con `UIRequest` en 3 piezas
- **Título:** Validación limpia con `UIRequest` en 3 piezas
- **Visual principal:** Diagrama de 3 bloques conectados vertical u horizontalmente hacia una caja de resultado:
  1. **`$map`:** Conecta nombres limpios del backend con componentes visuales (`'amount' => 'input_amount'`, `'vip' => 'chk_vip'`).
  2. **`rules()` y `messages()`:** Reglas estándar de Laravel + traducciones relativas con `t('.validation.*')`.
  3. **Propiedades tipadas (DTO):** `float $amount`, `bool $vip` → USIM las hidrata automáticamente solo si la validación pasa.
- **Banner destacado al pie:** Si la validación falla, `UIRequest` pinta el error directo en el componente mapeado y dispara el toast, sin ejecutar el handler de la Screen.
```
