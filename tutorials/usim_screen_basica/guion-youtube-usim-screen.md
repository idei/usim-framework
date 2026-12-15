# Guión de YouTube: Tu primera Screen en USIM — Layout declarativo, prefijos, i18n, eventos y UIRequest

## Ficha de producción rápida
* **Framework:** USIM (enfoque Layout-First & Vendor-First por defecto)
* **Duración estimada:** ~8 min 15 s
* **Ejemplo coherente:** `Sales/QuickQuote` (Cotizador Rápido con descuento VIP y validación encapsulada en `UIRequest`)
* **Tono:** Español neutro, claro y pausado (optimizado para Gemini TTS voz `Charon` a velocidad `1.0x`)
* **Archivos de apoyo en esta carpeta:**
  * `prompt-slides.md` (prompt para generar las 7 slides)
  * `lang/es/screens/sales/quick_quote.php`
  * `lang/en/screens/sales/quick_quote.php`
  * `lang/es/requests/sales/quick_quote_request.php`
  * `lang/en/requests/sales/quick_quote_request.php`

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
  > En los próximos minutos vas a aprender a construirla paso a paso aprovechando el enfoque declarativo de USIM: arquitectura Layout-First, prefijos de componentes, internacionalización automática, eventos y validación con `UIRequest`. Empecemos.
  > `[PAUSA 1s]`

---

## ESCENA 2 — Mantener USIM actualizado y opciones de `usim:screen` (0:25 – 1:30)
* **Visual en OBS:**
  1. Primero entra la slide con los 4 comandos de actualización recomendados (también puedes dejarlos en la descripción del video).
  2. Luego pasas a una terminal limpia en la raíz del proyecto, ejecutas `php artisan usim:screen --help` y haces un scroll suave mostrando las opciones y los ejemplos al final.
* **Locución:**
  > Antes de comenzar, ten en cuenta que USIM es un framework en constante evolución. Para aprovechar todas las funciones que veremos hoy, te recomiendo actualizar tu proyecto a la última versión.
  > `[PAUSA 1s]`

> **Mostrar Aquí Slide 1**

* **Locución (sobre la slide y luego pasando a la terminal):**
  > Solo ejecuta `composer update idei/usim` y republica los assets, los íconos y la documentación con `vendor:publish`. Te dejo los cuatro comandos en la descripción del video.
  > `[PAUSA 1s]`
  > Ahora sí: el comando `usim:screen` de USIM es declarativo y *Layout-First* por defecto.
  > `[PAUSA 1s]`
  > Si ejecutamos `php artisan usim:screen --help`, verás que incluye ejemplos listos para copiar y pegar.
  > `[PAUSA 1s]`
  > Para no memorizar todas las banderas de golpe, pensemos en sus opciones divididas en tres grupos.
  > `[PAUSA 1s]`

> **Mostrar Aquí Slide 2**

* **Locución (sobre la slide):**
  > Primero, la estructura: puedes elegir un preset como `basic`, `workspace`, `modal` o `kiosk`, el layout de página y los slots del Workbench.
  > `[PAUSA 1s]`
  > Segundo, extras de productividad: internacionalización con `--i18n`, validación con `--request`, visibilidad, pruebas en Pest y autodescubrimiento.
  > `[PAUSA 1s]`
  > Y tercero, las opciones de seguridad y experiencia de desarrollo: `--dry-run` para previsualizar antes de escribir, `--show-command` en modo interactivo, y `--undo` para deshacer una generación de forma segura sin perder cambios manuales.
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

> **Mostrar Aquí Slide 3**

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
  4. Vuelve al navegador y haz clic en el botón **"R" (Reset)** en la *status bar* (barra de estado inferior) para limpiar la caché del diffing y mostrar la tarjeta actualizada con el input, el switch y los dos botones lado a lado.
* **Locución:**
  > Transformemos esta pantalla básica en nuestro cotizador rápido. Necesitamos un campo para el monto base, un interruptor para aplicar un quince por ciento de descuento a clientes VIP, y dos botones lado a lado: Calcular y Limpiar.
  > `[PAUSA 1s]`
  > Al declarar componentes en USIM, usamos una convención de prefijos muy importante.
  > `[PAUSA 1s]`

> **Mostrar Aquí Slide 4**

* **Locución (volviendo a VS Code y luego al navegador):**
  > Estos prefijos no son solo una cuestión de orden: como verás en un momento, son el puente que permite traducir toda la pantalla automáticamente.
  > `[PAUSA 1s]`
  > Declaramos en PHP `$input_amount`, `$chk_vip`, `$btn_calculate` y `$btn_reset`.
  > `[PAUSA 1s]`
  > En el YAML cambiamos el grid a dos columnas iguales con `cols: [1fr, 1fr]` y `default_span: 2` para que los campos ocupen todo el ancho.
  > `[PAUSA 1s]`
  > Solo a los dos botones les ponemos `span: 1` para que queden uno al lado del otro.
  > `[PAUSA 1s]`
  > Ahora un detalle muy importante al desarrollar en USIM: para ver los cambios en el navegador, no basta con presionar F5.
  > `[PAUSA 1s]`
  > Como el motor de diffing mantiene en caché el estado anterior de la pantalla para calcular los deltas, debes pulsar el botón "R" de reset en la barra de estado inferior.
  > `[PAUSA 1s]`
  > Al presionarlo, USIM reconstruye la pantalla desde cero y el nuevo diseño ya aparece limpio, equilibrado y responsivo.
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
  3. Pulsa el botón **"R" (Reset)** en la *status bar* del navegador para tomar los cambios del YAML/idiomas, y luego cambia entre Español e Inglés.
* **Locución:**
  > Ahora viene una de las funciones más cómodas de USIM: la internacionalización automática.
  > `[PAUSA 1s]`
  > Si creaste la pantalla con la opción `--i18n`, USIM genera los diccionarios en `lang/es/screens/` y `lang/en/screens/` y agrega `i18n: auto` al archivo YAML.
  > `[PAUSA 1s]`
  > Con `i18n: auto` activo, podemos borrar todos los textos, etiquetas y placeholders del YAML. Mira qué limpio queda.
  > `[PAUSA 1s]`

> **Mostrar Aquí Slide 5**

* **Locución (sobre la slide y luego mostrando el cambio de idioma en navegador):**
  > USIM toma el nombre del componente, quita el prefijo estándar y busca automáticamente sus atributos en el archivo de idioma de la pantalla.
  > `[PAUSA 1s]`
  > Así, `input_amount` hidrata su etiqueta y su placeholder desde `inputs.amount`, y `btn_calculate` toma su texto desde `actions.calculate`.
  > `[PAUSA 1s]`
  > Pulsamos el botón "R" en la barra de estado para refrescar la caché, cambiamos de Español a Inglés y toda la interfaz se traduce sin escribir ni una llamada manual en el YAML.
  > `[PAUSA 1s]`

---

## ESCENA 8 — Fundamentos de eventos y validación encapsulada con `UIRequest` (6:10 – 7:50)
* **Visual en OBS:**
  1. Entra la slide del flujo de eventos.
  2. Luego en la terminal creas el `UIRequest` con:
     ```bash
     php artisan usim:request Sales/QuickQuoteRequest --i18n
     ```
     *(También puedes mencionar que `usim:screen Sales/QuickQuote --request --i18n` lo crea junto con la pantalla en un solo paso).*
  3. Entra la slide explicando la anatomía mínima de `UIRequest`.
  4. Editas `app/UI/Requests/Sales/QuickQuoteRequest.php` dejándolo súper limpio:
     ```php
     <?php

     declare(strict_types=1);

     namespace App\UI\Requests\Sales;

     use Idei\Usim\Http\Requests\UIRequest;

     class QuickQuoteRequest extends UIRequest
     {
         public protected(set) float $amount = 0.0;

         public protected(set) bool $vip = false;

         /** @var array<string, string> */
         protected array $map = [
             'amount' => 'input_amount',
             'vip' => 'chk_vip',
         ];

         /** @return array<string, string> */
         public function rules(): array
         {
             return [
                 'amount' => 'required|numeric|gt:0',
                 'vip' => 'boolean',
             ];
         }

         /** @return array<string, string> */
         public function messages(): array
         {
             return [
                 'amount.required' => t('.validation.amount_required'),
                 'amount.numeric' => t('.validation.amount_numeric'),
                 'amount.gt' => t('.validation.amount_gt'),
             ];
         }

         public function errorToastMessage(): ?string
         {
             return t('.toast.fix_errors');
         }
     }
     ```
     *(Copias `lang/es/requests/sales/quick_quote_request.php` y `lang/en/requests/sales/quick_quote_request.php` desde esta carpeta hacia el `lang/` del proyecto).*
  5. Vuelves a `QuickQuote.php`, importas `App\UI\Requests\Sales\QuickQuoteRequest` y reemplazas `onPrimaryAction()` por `onCalculateQuote(QuickQuoteRequest $request)` y `onResetQuote()`:
     ```php
     public function onCalculateQuote(QuickQuoteRequest $request): void
     {
         $this->input_amount->error(null);

         $total = $request->vip ? $request->amount * 0.85 : $request->amount;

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
  6. Vas al navegador, pulsas **"R" (Reset)** en la *status bar* y pruebas tres casos rápidos:
     * Clic en **Calcular** con campo vacío → `UIRequest` marca el error automáticamente en `input_amount` y lanza el toast rojo sin entrar a `onCalculateQuote`.
     * Escribes `250`, activas **Cliente VIP**, clic en **Calcular** → limpia el error, muestra `Total estimado: $212.50` en verde + toast verde.
     * Clic en **Limpiar** → resetea todo al estado inicial.
* **Locución:**
  > Nos falta darle vida a los botones. Para eso, entendamos en veinte segundos cómo funcionan los eventos en USIM.
  > `[PAUSA 1s]`

> **Mostrar Aquí Slide 6**

* **Locución (sobre la slide y luego creando el `UIRequest`):**
  > Cuando el usuario hace clic en un botón, el cliente no llama a una ruta REST personalizada. Envía un evento JSON al endpoint unificado `POST /api/ui-event`, y USIM transforma la acción `calculate_quote` al método `onCalculateQuote`.
  > `[PAUSA 1s]`
  > En lugar de ensuciar la pantalla con validaciones manuales sobre `$params`, en USIM encapsulamos toda la validación en un `UIRequest`.
  > `[PAUSA 1s]`
  > Podemos generarlo con `php artisan usim:request Sales/QuickQuoteRequest --i18n`, o desde el inicio pasando `--request` a `usim:screen`.
  > `[PAUSA 1s]`

> **Mostrar Aquí Slide 7**

* **Locución (sobre la slide, luego editando `QuickQuoteRequest.php` y `QuickQuote.php`, y probando en navegador):**
  > En `QuickQuoteRequest` declaramos solo tres cosas: las propiedades tipadas `$amount` y `$vip`, el mapa `$map` que las vincula con `input_amount` y `chk_vip`, y las reglas estándar de Laravel en `rules()` con mensajes traducidos usando `t('.validation...')`.
  > `[PAUSA 1s]`
  > Ahora mira qué limpio queda `onCalculateQuote` en nuestra pantalla: solo inyectamos `QuickQuoteRequest $request`.
  > `[PAUSA 1s]`
  > Si el monto viene vacío o es menor o igual a cero, USIM frena la ejecución, marca el error automáticamente en `input_amount` y muestra el toast de error, sin escribir ni un `if` en la Screen.
  > `[PAUSA 1s]`
  > Si los datos son válidos, `$request->amount` ya llega como `float` y `$request->vip` como `bool`. Calculamos el quince por ciento de descuento, actualizamos `$lbl_summary` y mostramos el toast de éxito.
  > `[PAUSA 1s]`
  > En `onResetQuote`, simplemente devolvemos cada componente a su estado inicial. USIM compara el árbol antes y después y envía al navegador solo los cambios mínimos.
  > `[PAUSA 1s]`
  > Probamos en el navegador: con el campo vacío el `UIRequest` muestra el error en el input y el toast rojo; con doscientos cincuenta y VIP activo calcula doscientos doce con cincuenta; y con Limpiar vuelve todo a cero.
  > `[PAUSA 1s]`

---

## ESCENA 9 — Cierre y tip final (7:50 – 8:15)
* **Visual en OBS:** Muestra brevemente en la terminal `php artisan usim:screen --undo --dry-run` (solo vista previa, sin borrar) y luego la pantalla final.
* **Locución:**
  > Y un último detalle muy práctico: si alguna vez generas una pantalla de prueba con `--request` y quieres limpiarla, `php artisan usim:screen --undo --dry-run` te muestra exactamente qué archivos revertirá —incluyendo el `UIRequest` y sus traducciones—, protegiendo cualquier edición manual con verificación SHA-256.
  > `[PAUSA 1s]`
  > Ya sabes crear pantallas declarativas, configurar grids en YAML, aprovechar los prefijos con `i18n: auto`, manejar eventos reactivos y encapsular validaciones con `UIRequest`.
  > `[PAUSA 1s]`
  > Si quieres que en el próximo video veamos cómo proyectar paneles en el Workbench con `slots:` o comunicar pantallas con `UsimEvent`, déjalo en los comentarios. ¡Nos vemos en el próximo tutorial!
