# Prompt para generar todas las slides del tutorial (USIM — Componente `Input` + `UIRequest`)

Copia y pega el prompt completo de abajo en tu herramienta de generación de presentaciones con IA (Gamma, Canva AI, Google Slides / Gemini, ChatGPT, Claude, Slidev, etc.).

Al finalizar, exporta las 6 imágenes PNG (1920x1080) en:
```text
output/slides/input_component/slide_1.png
output/slides/input_component/slide_2.png
output/slides/input_component/slide_3.png
output/slides/input_component/slide_4.png
output/slides/input_component/slide_5.png
output/slides/input_component/slide_6.png
```

---

```text
Actúa como diseñador gráfico senior especializado en presentaciones técnicas para videos de YouTube sobre desarrollo de software.

Necesito que diseñes un deck completo de 6 slides en formato 16:9 (1920x1080) en español neutro para un tutorial sobre el componente `Input` y la validación con `UIRequest` en el framework USIM (Server-Driven UI sobre Laravel).

### Reglas visuales y de estilo (aplicar a todas las slides):
- **Estética:** Tema oscuro moderno estilo IDE / developer (fondo azul marino grafito `#0F172A`), tarjetas elevadas en `#1E293B` con bordes sutiles `#334155`, y acentos en azul eléctrico (`#38BDF8`), verde esmeralda (`#34D399`), ámbar suave (`#FBBF24`) y coral (`#FB7185`) para errores/alertas.
- **Legibilidad para YouTube (incluso en móviles):** Títulos grandes y limpios (sans-serif moderna como Inter o Plus Jakarta Sans), código en fuente monoespaciada (JetBrains Mono o Fira Code), abundante espacio en blanco y textos breves (sin párrafos largos).
- **Consistencia:** Incluye una discreta etiqueta en la esquina superior derecha indicando "Slide X / 6" y el nombre "USIM" en el pie de página.
- **Sin números de versión:** No menciones ninguna versión específica de USIM ni de PHP/Laravel en las slides para mantener la presentación atemporal.

---

### Contenido exacto de cada slide:

#### Slide 1 — Un solo comando, 7 archivos listos
- **Título:** Un solo comando, 7 archivos listos
- **Subtítulo:** Scaffolding completo con autenticación, `UIRequest`, `i18n` y descubrimiento de ruta
- **Visual principal:**
  - Arriba, una ventana de terminal oscura moderna con el comando resaltado por color en cada flag:
    ```bash
    php artisan usim:screen Account/DeveloperProfile \
      --visibility=authenticated \
      --request --i18n --discover
    ```
  - Debajo, un diagrama en 3 tarjetas compactas mostrando los 7 archivos creados:
    1. **Pantalla + Layout (borde azul):** `DeveloperProfile.php` + `developer-profile.layout.yaml`
    2. **Validación (borde verde):** `DeveloperProfileRequest.php`
    3. **Diccionarios i18n (borde ámbar):** `lang/{es,en}/screens/...` + `lang/{es,en}/requests/...`
- **Nota al pie:** Usa `--dry-run` primero para previsualizar rutas sin modificar archivos en disco.

---

#### Slide 2 — Niveles de visibilidad en USIM (`Visibility`)
- **Título:** Niveles de visibilidad en USIM (`Visibility`)
- **Subtítulo:** Control de acceso declarativo directamente en tu `Screen`
- **Visual principal:** 3 tarjetas horizontales con ícono minimalista y badge de código arriba:
  1. **`Visibility::PUBLIC`** (acento azul, ícono globo):
     - Accesible para cualquier usuario, con o sin sesión.
     - Ideal para páginas informativas o demos abiertas.
  2. **`Visibility::AUTHENTICATED`** (acento verde, destacado con borde brillante, ícono candado):
     - Requiere sesión activa para abrir la ruta y mostrarse en el menú.
     - Ideal para perfiles, paneles y operaciones protegidas.
  3. **`Visibility::GUEST`** (acento ámbar, ícono usuario visitante):
     - Solo visible cuando NO hay sesión iniciada.
     - Ideal para login, registro o recuperación de clave.
- **Nota al pie:** `public static Visibility $visibility = Visibility::AUTHENTICATED;` protege ruta y menú sin middlewares manuales.

---

#### Slide 3 — Anatomía de atributos del componente `Input`
- **Título:** Anatomía de atributos del componente `Input`
- **Subtítulo:** Declarables directamente en `.layout.yaml` o en PHP fluido
- **Visual principal:** Cuadrícula 2x2 de tarjetas limpias con pills monoespaciadas:
  1. **Tipos HTML5 (`type`)** (acento azul):
     - `text`, `email`, `url`, `password`, `number`, `date`, `color`, `tel`, `time`, `range`
  2. **Restricciones y UX** (acento verde):
     - `required`, `disabled`, `readonly`, `autofocus`, `autocomplete`
     - `min_length`, `max_length`, `min`, `max`, `step`, `pattern`
  3. **Ayuda y Estado de Error** (acento coral):
     - `help_text` (ícono `?` con tooltip, auto-traducible con `i18n: auto`)
     - `error` (borde rojo + ícono `⚠️` con tooltip gestionado por `UIRequest`)
  4. **Eventos Reactivos** (acento ámbar):
     - `on_input` + `debounce` (ms)
     - `on_change` (al perder foco)
     - `on_enter` (al pulsar Enter)
- **Nota al pie:** En `.layout.yaml`, cualquier clave `snake_case` (como `min_length`) se delega automáticamente al método `camelCase` (`minLength()`).

---

#### Slide 4 — Los 3 eventos reactivos de `Input`
- **Título:** Los 3 eventos reactivos de `Input`
- **Subtítulo:** Interactividad desde el backend PHP sin escribir JavaScript
- **Visual principal:** 3 filas horizontales tipo diagrama de flujo (`Evento YAML` → `Cuándo dispara` → `Caso de uso ideal`):
  1. **`on_input` + `debounce: 350`** (acento azul)
     - Dispara mientras el usuario escribe, esperando una pausa de 350 ms.
     - Caso ideal: vista previa en vivo (`@handle`) o búsqueda filtrada sin saturar el servidor.
  2. **`on_change`** (acento verde)
     - Dispara cuando el valor cambia y el usuario sale del campo (*blur*).
     - Caso ideal: normalizar valores (ej. anteponer `https://` a una URL).
  3. **`on_enter`** (acento ámbar)
     - Dispara al presionar la tecla `Enter` dentro del campo.
     - Caso ideal: verificación rápida o acción inmediata sobre ese campo.
- **Nota al pie:** Los eventos de `Input` envían el valor del campo actual; para enviar todo el formulario usa un `Button` con `UIRequest`.

---

#### Slide 5 — Ciclo de validación con `UIRequest`
- **Título:** Ciclo de validación con `UIRequest`
- **Subtítulo:** Validación, sanitización y errores visuales fuera de la `Screen`
- **Visual principal:** Diagrama de flujo horizontal de 4 pasos + bifurcación clara al final:
  1. **`$map`:** Conecta nombres limpios del backend con cada `input_*` del YAML.
  2. **`prepareForValidation()`:** Sanitiza antes de validar (`trim`, `strtolower`).
  3. **`rules()` + `messages()`:** Reglas estándar de Laravel + traducciones con `t('.validation.*')`.
  4. **Resultado automático (2 ramas):**
     - **Si pasa (verde):** Hidrata propiedades tipadas (`public protected(set)`) y ejecuta `onSaveProfile($request)`.
     - **Si falla (coral):** Pinta `error` + tooltip `⚠️` en cada `Input`, dispara `errorToastMessage()` e invoca `onValidationFailed()`.
- **Nota al pie:** La `Screen` se mantiene limpia: cero `if` manuales de validación en el manejador principal.

---

#### Slide 6 — Checklist de buenas prácticas en USIM
- **Título:** Checklist: Formularios limpios en USIM
- **Subtítulo:** 5 pilares para pantallas mantenibles y escalables
- **Visual principal:** Lista vertical limpia de 5 ítems con checkmarks en verde esmeralda (`#34D399`) y código clave resaltado:
  1. **Layout declarativo:** Define Grid (`cols`, `default_span`, `span`) y atributos de `Input` en `.layout.yaml`.
  2. **i18n automático:** Activa `i18n: auto` y usa prefijos `input_` / `btn_` / `lbl_` para hidratar `label`, `placeholder` y `help_text`.
  3. **Seguridad por defecto:** Declara `Visibility::AUTHENTICATED` en pantallas privadas.
  4. **Reactividad medida:** Combina `on_input` siempre con `debounce`, y usa `on_change` para normalizar datos.
  5. **Validación encapsulada:** Centraliza sanitización, reglas y errores visuales en un `UIRequest`.
- **Nota al pie:** Recuerda usar el botón `R` (Reset) en la barra de estado tras modificar el layout o los diccionarios.
```
