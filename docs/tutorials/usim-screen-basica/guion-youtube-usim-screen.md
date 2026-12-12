# Guión de YouTube: Tu primera Screen en USIM 3.5 — Layout declarativo, prefijos, i18n y eventos

## Ficha de producción rápida
* **Versión objetivo:** USIM v3.5.0+ (Layout-First & Vendor-First por defecto)
* **Duración estimada:** ~7 min 30 s
* **Ejemplo coherente:** `Sales/QuickQuote` (Cotizador Rápido con descuento VIP)
* **Tono:** Español neutro, claro y pausado (optimizado para Gemini TTS voz `Charon` a velocidad `1.0x`)
* **Archivos de apoyo en esta carpeta:**
  * `lang/es/screens/sales/quick_quote.php`
  * `lang/en/screens/sales/quick_quote.php`

### Reglas de grabación para OBS + `silencedetect` + TTS
1. Respeta cada marca `[PAUSA 1s]` dejando ~1 segundo de silencio real para que `silencedetect` (`min_silence=0.6`) corte segmentos limpios.
2. Activa un filtro *Noise Gate* (Puerta de ruido) en OBS para que el teclado no supere `-35dB` durante las pausas.
3. Habla tranquilo y sin apuro al grabar para que `fit_segment_timing` no tenga que acelerar el audio TTS.
4. En el paso de revisión manual (`_guion.txt`), si algún término técnico necesita ajuste fonético para `Charon`, usa:
   * `USIM` → `U-SIM`
   * `YAML` → `yámel`
   * `i18n` → `i dieciocho ene` (o `internacionalización`)
   * `--dry-run` → `guion guion dry run`
   * `--undo` → `guion guion undo`

---

## ESCENA 1 — Hook inicial (0:00 – 0:25)
* **Visual en OBS:** Muestra el navegador con la pantalla `QuickQuote` **ya terminada**. Escribe `250`, activa el switch "Cliente VIP", pulsa "Calcular", aparece el total con descuento y el *toast* verde. Luego cambia el idioma de Español a Inglés desde el menú y toda la interfaz cambia al instante.
* **Locución:**
  > Mira esta pantalla: un cotizador rápido con validación, cálculo reactivo en el servidor y cambio de idioma en vivo.
  > `[PAUSA 1s]`
  > Lo mejor es que no escribimos ni una línea de JavaScript, ni una vista Blade, ni un controlador REST.
  > `[PAUSA 1s]`
  > En los próximos minutos vas a aprender a construirla paso a paso con las novedades de USIM tres punto cinco: arquitectura Layout-First, prefijos de componentes, internacionalización automática y el sistema de eventos. Empecemos.
  > `[PAUSA 1s]`

---

## ESCENA 2 — Novedades de USIM 3.5 y opciones de `usim:screen` (0:25 – 1:15)
* **Visual en OBS:** Terminal limpia en la raíz del proyecto. Ejecuta `php artisan usim:screen --help` y haz un scroll suave mostrando la sección de opciones y los ejemplos al final.
* **Locución:**
  > En USIM tres punto cinco, el comando `usim:screen` dio un salto importante: ahora es declarativo y *Layout-First* por defecto.
  > `[PAUSA 1s]`
  > Si ejecutamos `php artisan usim:screen --help`, ahora incluye ejemplos listos para copiar y pegar.
  > `[PAUSA 1s]`
  > Para no memorizar todas las banderas de golpe, pensemos en sus opciones divididas en tres grupos.
  > `[PAUSA 1s]`

> **Aquí va un slide que debe mostrar lo siguiente:**
> * **Título:** `php artisan usim:screen` en USIM 3.5 — Opciones en 3 bloques
> * **Diseño:** 3 columnas limpias con íconos:
>   1. **Estructura:** `--type` (`basic`, `workspace`, `modal`, `kiosk`), `--layout` (`default`, `workbench`, `main`, `none`), `--slots` (`top_bar`, `left_panel`, `right_panel`, `status_bar`).
>   2. **Extras productivos:** `--i18n` (archivos de idioma + `i18n: auto`), `--visibility` (`public`, `authenticated`, `guest`), `--test` (test en Pest), `--discover` (registra ruta/menú).
>   3. **Seguridad y DX (Nuevo en v3.5):** `--dry-run` (previsualiza sin escribir), `--show-command` (muestra el comando equivalente del asistente interactivo), `--undo` (reversión segura con historial LIFO y protección SHA-256), y `--imperative` (si necesitas volver al clásico `startingUI()` en PHP).

* **Locución (sobre la slide):**
  > Primero, la estructura: puedes elegir un preset como `basic`, `workspace`, `modal` o `kiosk`, el layout de página y los slots del Workbench.
  > `[PAUSA 1s]`
  > Segundo, extras de productividad: internacionalización con `--i18n`, visibilidad, pruebas en Pest y autodescubrimiento.
  > `[PAUSA 1s]`
  > Y tercero, las mejoras de experiencia de desarrollo de la versión tres punto cinco: `--dry-run` para previsualizar antes de escribir, `--show-command` en modo interactivo, y `--undo` para deshacer una generación de forma segura sin perder cambios manuales.
  > `[PAUSA 1s]`

---

## ESCENA 3 — Crear la Screen básica y probarla en vivo (1:15 – 2:00)
* **Visual en OBS:** Vuelve a la terminal. Ejecuta primero con `--dry-run`, muestra las 2 rutas planeadas, y luego ejecuta el comando real con `--discover`:
  ```bash
  php artisan usim:screen Sales/QuickQuote --dry-run
  php artisan usim:screen Sales/QuickQuote --discover
  ```
  Abre el navegador en `/sales/quick-quote` y haz clic en el botón **"Run Action"**. Se actualiza el texto de resumen y aparece el toast verde.
* **Locución:**
  > Vamos a crear nuestra pantalla `Sales/QuickQuote`. Primero usamos `--dry-run` para verificar qué archivos va a generar.
  > `[PAUSA 1s]`
  > Solo dos archivos: la clase PHP y su archivo hermano `.layout.yaml`, además de la ruta `/sales/quick-quote`.
  > `[PAUSA 1s]`
  > Ahora lo ejecutamos de verdad con `--discover` para que USIM registre la pantalla automáticamente.
  > `[PAUSA 1s]`
  > Abrimos el navegador en `/sales/quick-quote` y la pantalla ya está viva. Si pulsamos el botón "Run Action", el texto se actualiza y aparece una notificación de confirmación. Todo funcionando en menos de diez segundos.
  > `[PAUSA 1s]`

---

## ESCENA 4 — Anatomía del código generado (2:00 – 2:55)
* **Visual en OBS:** En VS Code, abre en pantalla dividida:
  * Izquierda: `app/UI/Screens/Sales/QuickQuote.php`
  * Derecha: `app/UI/Screens/Sales/quick-quote.layout.yaml`
  Señala con el cursor cada bloque mientras hablas.

```php
<?php

declare(strict_types=1);

namespace App\UI\Screens\Sales;

use Idei\Usim\Components\NewLabel;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screen;

class QuickQuote extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public static ?string $layout = 'default';

    protected NewLabel $lbl_title;

    protected NewLabel $lbl_summary;

    public function onPrimaryAction(): void
    {
        $this->lbl_summary->text('Action executed successfully.');
        $this->toast('Action executed successfully.', 'success');
    }
}
```

* **Locución:**
  > Veamos qué generó exactamente USIM. A la izquierda tenemos `QuickQuote.php`.
  > `[PAUSA 1s]`
  > Nota que arranca con tipos estrictos y sin método `startingUI()`.
  > `[PAUSA 1s]`
  > Primero define `$visibility` para controlar el acceso, y luego `$layout = 'default'`, que indica qué marco de página envuelve a esta pantalla.
  > `[PAUSA 1s]`
  > Debajo, las propiedades protegidas `$lbl_title` y `$lbl_summary` se auto-instancian y se enlazan solas con el archivo YAML hermano, simplemente por coincidir en el nombre.
  > `[PAUSA 1s]`
  > Y al final tenemos el método `onPrimaryAction()`, que reacciona al clic del botón, cambia el texto de `$lbl_summary` y dispara un toast.
  > `[PAUSA 1s]`

---

## ESCENA 5 — Configuración del Layout: Página vs. Contenido (2:55 – 3:55)
* **Visual en OBS:** Enfoca el archivo `quick-quote.layout.yaml` en VS Code:

```yaml
name: quick_quote_main
appearance: card
width: 400
center_horizontal: true

grid:
  cols: [1fr]
  gap: m
  padding: l

  children:
    - lbl_title: { size: xl, font_weight: bold, text: 'Quick Quote' }
    - lbl_summary: { style: secondary, width: full, text: 'Quick Quote workspace ready.' }
    - btn_primary_action: { style: primary, action: primary_action, label: 'Run Action' }
```

* **Locución:**
  > Antes de modificar el diseño, hay una distinción clave en USIM que te va a ahorrar muchas dudas.
  > `[PAUSA 1s]`

> **Aquí va un slide que debe mostrar lo siguiente:**
> * **Título:** Dos niveles de Layout en USIM 3.5
> * **Diagrama visual (cajas anidadas):**
>   * **Caja externa (azul):** `public static ?string $layout = 'default'` en PHP → Define el **marco de página** (*Workbench*, *Main* o `null`), con barra superior, menú lateral y barra de estado. Resuelto en modo *vendor-first*.
>   * **Caja interna (verde, dentro del área `main`):** `quick-quote.layout.yaml` → Define la **estructura interna de tu Screen** (tarjeta, ancho, columnas CSS Grid, espaciados y componentes hijos).
> * **Nota al pie:** *El YAML se procesa 100% en el backend PHP; el navegador solo recibe JSON.*

* **Locución (sobre la slide y luego volviendo al YAML):**
  > En PHP, la propiedad `$layout` elige el marco general de la página, como el Workbench o un layout limpio.
  > `[PAUSA 1s]`
  > En cambio, el archivo `.layout.yaml` controla la distribución interna de tu pantalla usando CSS Grid.
  > `[PAUSA 1s]`
  > En la raíz del YAML configuramos la caja: `appearance: card`, el ancho `width` o `max_width`, y `center_horizontal: true`.
  > `[PAUSA 1s]`
  > Dentro de `grid`, definimos las columnas con `cols`, el espacio entre elementos con `gap` y el relleno con `padding`, usando la escala semántica de USIM: `xs`, `s`, `m`, `l` y `xl`.
  > `[PAUSA 1s]`

---

## ESCENA 6 — Agregar componentes con sentido y convención de prefijos (3:55 – 5:00)
* **Visual en OBS:**
  1. Entra la slide de prefijos.
  2. Edita `QuickQuote.php` agregando los `use` (`Button`, `Checkbox`, `Input`) y las propiedades:
     ```php
     protected Input $input_amount;

     protected Checkbox $chk_vip;

     protected Button $btn_calculate;

     protected Button $btn_reset;
     ```
  3. Actualiza `quick-quote.layout.yaml` a un grid de 2 columnas (`cols: [1fr, 1fr]`, `default_span: 2`) con `max_width: 480`:
     ```yaml
     name: quick_quote_main
     appearance: card
     max_width: 480
     center_horizontal: true

     grid:
       cols: [1fr, 1fr]
       gap: m
       padding: l
       default_span: 2

       children:
         - lbl_title: { size: xl, font_weight: bold, text: 'Quick Quote' }
         - input_amount: { type: number, required: true, width: full, label: 'Base amount', placeholder: 'e.g. 250' }
         - chk_vip: { variant: switch, label: 'VIP Client (15% off)' }
         - btn_calculate: { span: 1, style: primary, action: calculate_quote, width: full, label: 'Calculate' }
         - btn_reset: { span: 1, style: secondary, action: reset_quote, width: full, label: 'Reset' }
         - lbl_summary: { style: secondary, width: full, text: 'Enter an amount to calculate.' }
     ```
  4. Refresca el navegador para mostrar la tarjeta con el input, el switch y los dos botones lado a lado.
* **Locución:**
  > Transformemos esta pantalla básica en nuestro cotizador rápido. Necesitamos un campo para el monto base, un interruptor para aplicar un quince por ciento de descuento a clientes VIP, y dos botones lado a lado: Calcular y Limpiar.
  > `[PAUSA 1s]`
  > Al declarar componentes en USIM, usamos una convención de prefijos muy importante.
  > `[PAUSA 1s]`

> **Aquí va un slide que debe mostrar lo siguiente:**
> * **Título:** Convención de prefijos en USIM
> * **Tabla limpia de 2 columnas (Prefijo → Componente / Ejemplo):**
>   * `lbl_` → `NewLabel` (`$lbl_title`, `$lbl_summary`)
>   * `input_` → `Input` / `Textarea` (`$input_amount`)
>   * `chk_` → `Checkbox` (`$chk_vip`)
>   * `sel_` → `Select` (`$sel_currency`)
>   * `btn_` → `Button` (`$btn_calculate`, `$btn_reset`)
>   * `cnt_` / `tbl_` / `lst_` / `grd_` → `Container`, `Table`, `ItemList`, `CardGrid`
> * **Destacado abajo:** *¿Por qué importan? Legibilidad + autocompletado + son la clave para `i18n: auto`.*

* **Locución (volviendo a VS Code y luego al navegador):**
  > Estos prefijos no son solo una cuestión de orden: como verás en un momento, son el puente que permite traducir toda la pantalla automáticamente.
  > `[PAUSA 1s]`
  > Declaramos en PHP `$input_amount`, `$chk_vip`, `$btn_calculate` y `$btn_reset`.
  > `[PAUSA 1s]`
  > En el YAML cambiamos el grid a dos columnas iguales con `cols: [1fr, 1fr]` y `default_span: 2` para que los campos ocupen todo el ancho.
  > `[PAUSA 1s]`
  > Solo a los dos botones les ponemos `span: 1` para que queden uno al lado del otro. Recargamos el navegador y el diseño ya se ve limpio, equilibrado y responsivo.
  > `[PAUSA 1s]`

---

## ESCENA 7 — Internacionalización automática (`i18n: auto`) (5:00 – 6:10)
* **Visual en OBS:**
  1. Agrega `i18n: auto` en la raíz de `quick-quote.layout.yaml` y borra todos los textos hardcodeados (`text:`, `label:`, `placeholder:`):
     ```yaml
     name: quick_quote_main
     appearance: card
     max_width: 480
     center_horizontal: true
     i18n: auto

     grid:
       cols: [1fr, 1fr]
       gap: m
       padding: l
       default_span: 2

       children:
         - lbl_title: { size: xl, font_weight: bold }
         - input_amount: { type: number, required: true, width: full }
         - chk_vip: { variant: switch }
         - btn_calculate: { span: 1, style: primary, action: calculate_quote, width: full }
         - btn_reset: { span: 1, style: secondary, action: reset_quote, width: full }
         - lbl_summary: { style: secondary, width: full }
     ```
  2. Copia los archivos `lang/es/screens/sales/quick_quote.php` y `lang/en/screens/sales/quick_quote.php` (disponibles en esta misma carpeta) hacia el `lang/` del proyecto y muéstralos brevemente en pantalla.
  3. Recarga el navegador y cambia entre Español e Inglés.
* **Locución:**
  > Ahora viene una de las funciones más cómodas de USIM: la internacionalización automática.
  > `[PAUSA 1s]`
  > Si creaste la pantalla con la opción `--i18n`, USIM genera los diccionarios en `lang/es/screens/` y `lang/en/screens/` y agrega `i18n: auto` al archivo YAML.
  > `[PAUSA 1s]`
  > Con `i18n: auto` activo, podemos borrar todos los textos, etiquetas y placeholders del YAML. Mira qué limpio queda.
  > `[PAUSA 1s]`

> **Aquí va un slide que debe mostrar lo siguiente:**
> * **Título:** Cómo conecta `i18n: auto` los prefijos con tu diccionario
> * **Diagrama de flechas:**
>   * `lbl_title` → recorta `lbl_` → busca `labels.title` → llena `text`
>   * `input_amount` → recorta `input_` → busca `inputs.amount.label` y `inputs.amount.placeholder`
>   * `chk_vip` → recorta `chk_` → busca `checkboxes.vip.label`
>   * `btn_calculate` → recorta `btn_` → busca `actions.calculate` → llena `label`
> * **Regla de prioridad abajo:** `PHP runtime > YAML explícito > i18n: auto > Default`

* **Locución (sobre la slide y luego mostrando el cambio de idioma en navegador):**
  > USIM toma el nombre del componente, quita el prefijo estándar y busca automáticamente sus atributos en el archivo de idioma de la pantalla.
  > `[PAUSA 1s]`
  > Así, `input_amount` hidrata su etiqueta y su placeholder desde `inputs.amount`, y `btn_calculate` toma su texto desde `actions.calculate`.
  > `[PAUSA 1s]`
  > Recargamos el navegador, cambiamos de Español a Inglés y toda la interfaz se traduce sin escribir ni una llamada manual en el YAML.
  > `[PAUSA 1s]`

---

## ESCENA 8 — Fundamentos de eventos e interacción real (6:10 – 7:25)
* **Visual en OBS:**
  1. Entra la slide del flujo de eventos.
  2. Vuelve a `QuickQuote.php` y reemplaza `onPrimaryAction()` por `onCalculateQuote(array $params)` y `onResetQuote()`:
     ```php
     /**
      * @param  array<string, mixed>  $params
      */
     public function onCalculateQuote(array $params): void
     {
         $amount = is_numeric($params['input_amount'] ?? null)
             ? (float) $params['input_amount']
             : 0.0;

         if ($amount <= 0) {
             $error = t('.messages.invalid_amount');
             $this->input_amount->error($error);
             $this->toast($error, 'error');

             return;
         }

         $this->input_amount->error(null);
         $isVip = (bool) ($params['chk_vip'] ?? false);
         $total = $isVip ? $amount * 0.85 : $amount;

         $this->lbl_summary
             ->text(t('.messages.quote_ready', ['total' => number_format($total, 2)]))
             ->style('success');

         $this->toast(t('.messages.calculated_toast'), 'success');
     }

     public function onResetQuote(): void
     {
         $this->input_amount->value('')->error(null);
         $this->chk_vip->checked(false);
         $this->lbl_summary
             ->text(t('.labels.summary'))
             ->style('secondary');
     }
     ```
  3. Ve al navegador y prueba tres casos rápidos:
     * Clic en **Calcular** con campo vacío → muestra error en el input y toast rojo.
     * Escribe `250`, activa **Cliente VIP**, clic en **Calcular** → muestra `Total estimado: $212.50` en verde + toast verde.
     * Clic en **Limpiar** → resetea todo al estado inicial.
* **Locución:**
  > Nos falta darle vida a los botones. Para eso, entendamos en veinte segundos cómo funcionan los eventos en USIM.
  > `[PAUSA 1s]`

> **Aquí va un slide que debe mostrar lo siguiente:**
> * **Título:** Fundamentos del Sistema de Eventos (Server-Driven UI)
> * **Flujo horizontal en 4 pasos con flechas:**
>   1. **Cliente (Browser):** El usuario hace `click` en `btn_calculate` → envía `POST /api/ui-event` con `component_id`, `action: "calculate_quote"` y los valores actuales de los inputs en `parameters`.
>   2. **Enrutamiento automático:** USIM convierte `snake_case` a `onPascalCase()` → `calculate_quote` ➔ `onCalculateQuote(array $params)`.
>   3. **Lógica PHP:** Tu Screen valida, calcula y muta propiedades de sus componentes (`$this->lbl_summary->text(...)`).
>   4. **UIDiffer (Deltas):** USIM calcula solo lo que cambió y devuelve un JSON mínimo al cliente.
> * **Nota breve:** *Si una acción no tiene método `on...()`, USIM responde HTTP 404. Para comunicación entre pantallas existe `UsimEvent`.*

* **Locución (sobre la slide y luego codificando en VS Code):**
  > Cuando el usuario hace clic en un botón, el cliente no llama a una ruta REST personalizada. Envía un evento JSON al endpoint unificado `POST /api/ui-event`.
  > `[PAUSA 1s]`
  > En ese envío viajan los valores de los campos del contenedor dentro de `$params`, y USIM transforma la acción `calculate_quote` automáticamente al método `onCalculateQuote`.
  > `[PAUSA 1s]`
  > Adentro validamos el monto. Si no es válido, marcamos el error directamente en `$this->input_amount` usando `t('.messages.invalid_amount')`, donde el punto inicial apunta al diccionario de esta propia pantalla.
  > `[PAUSA 1s]`
  > Si es válido, aplicamos el quince por ciento de descuento cuando `chk_vip` está activo, actualizamos `$lbl_summary` y mostramos un toast.
  > `[PAUSA 1s]`
  > En `onResetQuote`, simplemente devolvemos cada componente a su valor inicial. USIM compara el árbol antes y después, y envía al navegador únicamente los cambios mínimos.
  > `[PAUSA 1s]`
  > Probamos en el navegador: con el campo vacío muestra la validación; con doscientos cincuenta y VIP activo calcula doscientos doce con cincuenta; y con Limpiar vuelve todo a cero.
  > `[PAUSA 1s]`

---

## ESCENA 9 — Cierre y tip final de USIM 3.5 (7:25 – 7:50)
* **Visual en OBS:** Muestra brevemente en la terminal `php artisan usim:screen --undo --dry-run` (solo vista previa, sin borrar) y luego la pantalla final.
* **Locución:**
  > Y un último detalle de USIM tres punto cinco: si alguna vez generas una pantalla de prueba y quieres limpiarla, `php artisan usim:screen --undo --dry-run` te muestra exactamente qué archivos revertirá, protegiendo cualquier edición manual con verificación SHA-256.
  > `[PAUSA 1s]`
  > Ya sabes crear pantallas declarativas, configurar grids en YAML, aprovechar los prefijos con `i18n: auto` y manejar eventos reactivos desde PHP.
  > `[PAUSA 1s]`
  > Si quieres que en el próximo video veamos cómo proyectar paneles en el Workbench con `slots:` o comunicar pantallas con `UsimEvent`, déjalo en los comentarios. ¡Nos vemos en el próximo tutorial!
