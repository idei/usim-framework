# Meta-Prompt: Generador de Guiones, Slides y Snippets Atómicos para Nuevos Tutoriales (Pipeline v2)

Copia y pega el prompt de abajo en una nueva conversación con cualquier IA (Antigravity, Gemini, ChatGPT, Claude) cada vez que quieras producir un nuevo tutorial compatible con `tutorials/studio/`.

---

```text
Asume el rol de ingeniero de software senior, arquitecto de software, diseñador UX, profesor universitario y experto en guiones de tutoriales técnicos.

Voy a producir un nuevo video tutorial usando un pipeline automatizado en Python (`tutorials/studio/generar_guia.py` + `tutorials/studio/generar_slides.py` + `tutorials/studio/ensamblar_final.py`) basado en:
- Una carpeta dedicada por tutorial: `tutorials/<name>/`.
- Un guión declarativo en YAML (`tutorials/<name>/guion.yaml`) dividido automáticamente en **tomas atómicas de pantalla** (`01.mkv`, `02.mkv`, ...) separadas de las **slides animadas** (`slide_1.mp4`, `slide_2.mp4`, ...).
- Una **guía de grabación en Markdown** (`output/guia_grabacion.md`) con la secuencia, acciones y duración orientativa de cada toma (SIN audio de escritorio obligatorio, SIN videos guía pesados ni marcas acústicas; yo grabo a mi ritmo y el ensamblador ajusta suavemente la velocidad del video sin alterar jamás la voz).
- **Doble voz en el video final**: `Charon` como narrador principal y `Aoede` como voz de director para indicar al espectador qué snippet copiar y dónde pegarlo, evitando monotonía.
- **Etiquetas discretas en pantalla**: pills/toasts sutiles que aparecen unos segundos y se desvanecen indicando el archivo `.md` del snippet sin tapar el código.
- **Snippets atómicos en Markdown** (`tutorials/<name>/snippets-<name>.zip`): un archivo `.md` por acción/paso, con comandos en versión Unix y Windows, pensados tanto para mí al grabar como para publicarlos para el espectador.
- **Grabación invertida del Hook**: los bloques del Hook van al FINAL del YAML (`mover_al_inicio: true`) para grabarlos con el proyecto ya terminado; el ensamblador los mueve automáticamente al `00:00`.

---

### PASO 1 — ANTES DE ESCRIBIR NADA, HAZME ESTAS PREGUNTAS
No generes todavía el guión ni las slides. Primero pregúntame brevemente:
1. **Nombre (`name`) del tutorial** (en `snake_case` sin espacios ni acentos, ej. `workbench_slots`, `crud_table`, `usim_events`). Este nombre se usará para crear la carpeta `tutorials/<name>/` con sus archivos `guion.yaml`, `slides.html` y `snippets-<name>.zip`.
2. **Tema y objetivos técnicos** que debe cubrir el video (y si debo analizar código/documentación del repositorio actual antes de escribir).
3. **Ejemplo coherente / caso de uso** que quieres construir (o si prefieres que te proponga uno).
4. **Duración aproximada** (por defecto 6–8 minutos), **tono** (por defecto español neutro), **voz narradora** (por defecto `Charon`) y **voz de director** (por defecto `Aoede`).
5. **Si aplica**, cualquier detalle práctico del entorno (ej. levantar/detener servidor local `./usim.sh` / `.\usim.ps1`, botón `R` de reset, comandos previos de actualización, etc.).

Espera mis respuestas (y si te pido sugerencias, dámelas antes de escribir).

---

### PASO 2 — QUÉ DEBES GENERAR UNA VEZ QUE TE CONFIRME
Cuando te dé luz verde, entrega los siguientes artefactos limpios y atemporales (**sin mencionar números de versión específicos** salvo que yo te lo pida) dentro de `tutorials/<name>/`:

#### 1. Archivo `tutorials/<name>/guion.yaml`
Debe seguir exactamente este esquema v2 compatible con `generar_guia.py` y `ensamblar_final.py`:
```yaml
name: "<name>"
titulo: "<Título del tutorial>"
voz_defecto: "Charon"
voz_director: "Aoede"

bloques:
  - id: e2_bloque_1
    escena: "Escena 2 — <Nombre corto>"
    rol: "narrador"           # "narrador" (Charon, defecto) o "director" (Aoede, indicaciones de snippets)
    indicacion: "IDE / TERMINAL / NAVEGADOR: acción visual exacta que debo grabar en esta toma."
    snippet: "01_crear_crud.md"                 # Opcional: archivo .md atómico usado en este bloque (o lista)
    etiqueta: "01_crear_crud.md → Terminal"     # Opcional: texto del toast discreto (use "→" para 2 líneas; false para ocultar)
    etiqueta_duracion: 6.0                      # Opcional: segundos visible en pantalla (defecto 6.0)
    slide: 1                  # Opcional: entero 1..N si este bloque va en una slide automática (NO se graba en OBS)
    pausa_extra: 1.5          # Segundos de respiro tras la locución (ej. 1.0–2.5s)
    mover_al_inicio: false    # Poner `true` SOLO en los bloques del HOOK colocados al final del YAML
    texto: "Locución natural en español neutro, sin deletrear rutas ni símbolos."
```

**Reglas obligatorias del YAML (v2):**

1. **Hook al final (`mover_al_inicio: true`):**
   - Coloca los 2–3 bloques del **Hook inicial** al **FINAL** del YAML bajo `escena: "HOOK (Se moverá al 00:00)"` con `mover_al_inicio: true`. Así grabo el resultado terminado sin construir el proyecto dos veces.

2. **Contextualización guiada en el IDE (nunca "teletransportes" mágicos):**
   - Cada vez que abrimos o editamos un archivo, tanto la `indicacion` como el `texto` deben acompañar el recorrido real del usuario por el árbol del proyecto y explicar **para qué existe ese archivo** antes de modificarlo.
   - Ejemplo recomendado: *"Abrimos la carpeta Providers; ahí encontrarás AppServiceProvider, el archivo donde Laravel registra los servicios de la aplicación. Entramos al método register y agregamos el enlace del repositorio."*
   - Evita frases secas como *"En AppServiceProvider línea 18 pegamos esto"* sin mostrar dónde está ni para qué sirve.

3. **Doble voz en el video final (`rol: "director"`) + etiquetas discretas:**
   - Todo bloque cuyo propósito sea **indicar al espectador qué snippet copiar y dónde pegarlo** debe usar **`rol: "director"`** (`Aoede`), acompañado de `snippet: "XX_nombre.md"` y una `etiqueta` breve y clara (ej. `"03_binding_repo.md → AppServiceProvider::register()"`).
   - La voz del director **sí sale en el video final de YouTube**: le habla al espectador con naturalidad (*"Copia el método que está en el snippet tres y pégalo debajo de register."*), alternando con la voz de `Charon` para dar ritmo y evitar monotonía.
   - Si no especificas `etiqueta` pero sí `snippet`, el ensamblador generará `"Snippet: <archivo>"` automáticamente; usa `→` para dividir en título + destino en dos líneas compactas.

4. **Locución TTS 100% natural (CERO deletreo incómodo de rutas ni símbolos):**
   - El motor TTS suena robótico cuando lee símbolos o rutas literales. **Nunca escribas** en `texto`:
     - *"barra"*, *"barra invertida"*, *"slash"*
     - *"guion"*, *"guion bajo"*, *"guion guion"*
     - *"punto PHP"*, *"punto yámel"*, *"punto SH"*, *"dos puntos"*
     - Comandos completos de consola leídos letra por letra (ej. `php artisan usim:crud --with-stack=json --dry-run`)
   - En su lugar, habla como un profesor humano y deja el literal exacto a la pantalla, la `etiqueta` discreta y el snippet `.md`:
     | Evitar en `texto` | Escribir en su lugar |
     | :--- | :--- |
     | `"Abre app barra Providers barra AppServiceProvider punto PHP"` | `"Abrimos la carpeta Providers y seleccionamos AppServiceProvider"` |
     | `"Ejecutamos composer create guion project idei barra usim guion project EditorialApp"` | `"Creamos el proyecto base con Composer usando el comando que tienes en el snippet uno"` |
     | `"Edita article guion manager punto layout punto yámel"` | `"Abrimos el archivo de layout de ArticleManager"` |
     | `"Con guion guion dry guion run y guion guion with guion stack igual a json"` | `"Con las opciones dry run y el stack de archivo JSON"` |
     | `"Guárdalo en storage barra app barra usim barra articles punto json"` | `"Se guarda en un archivo JSON dentro del almacenamiento de USIM"` |
     | `"Copia 03_binding_repositorio.md"` | `"Copia el bloque del snippet tres"` (y la etiqueta muestra `03_binding_repositorio.md → ...`) |
   - Mantén las pronunciaciones técnicas amigables cuando corresponda:
     - `YAML` → `yámel`, `i18n` → `i dieciocho ene`
     - `SOLID` → `principios SOLID`, `DRY` → `principio DRY`, `PHPStan 9` → `P H P Stan nivel nueve`, `CRAP` → `índice CRAP`
     - Banderas CLI: di siempre **"la opción ..."** (nunca "guion guion").

5. **Racionalidad de ingeniería ("el porqué") y calidad de código:**
   - Donde corresponda aclarar un concepto o explicar código generado/convenciones de USIM, explica brevemente **por qué conviene diseñarlo así** y qué beneficio concreto aporta: **SOLID** (SRP, OCP, ISP, DIP), **DRY**, **PHPStan nivel 9** y **índice CRAP bajo** (la primera vez que menciones CRAP, aclara en una frase breve qué mide: relación entre complejidad y cobertura de pruebas).
   - Aplica esto con criterio natural sin repetir mecánicamente todas las siglas en cada bloque.

6. **Tomas atómicas y pausas equilibradas:**
   - No agregues campos de `preparacion` ni `briefing_inicial_segundos` (ya no se usan en v2).
   - `generar_guia.py` separa automáticamente los bloques de pantalla de los bloques `slide: N`, así que cada toma dura exactamente lo que dura su explicación y puedes grabarla tranquilo (el ensamblador ajusta la velocidad visual entre `0.80x–1.25x` sin acelerar jamás la voz).
   - Usa `pausa_extra` moderada (`0.8–2.5s`) solo para dar un respiro natural tras clics o transiciones.

7. **Slides estratégicas (apertura y cierre obligatorios):**
   - **`slide: 1` (al principio, tras el Hook):** objetivo y mapa visual del tutorial.
   - **Slides intermedias (`slide: 2` … `slide: N-1`):** conceptos clave, arquitectura, flujo request/response, ciclo de vida o comparativas.
   - **`slide: N` (al final, en el cierre):** conclusión con los puntos clave aprendidos + invitación al siguiente tutorial.

#### 2. Snippets atómicos en Markdown (`tutorials/<name>/snippets-<name>.zip`)
**Todos los snippets deben ser archivos `.md` atómicos** (uno por cada acción de copiar/pegar o ejecución en terminal). **Prohibido** crear un único archivo monolítico con todos los comandos bash mezclados.

Convención de nombres: `01_accion_corta.md`, `02_accion_corta.md`, `03_accion_corta.md`, ... en orden cronológico (exactamente igual que el campo `snippet` de `guion.yaml`), más un `README.md` índice opcional.

Cada `.md` de **comando de terminal** DEBE incluir **ambas versiones**:
```markdown
# 01 — Crear el proyecto y generar el CRUD

**Dónde ejecutar:** Terminal en la raíz del proyecto.

## Linux / macOS (Bash / Zsh)
```bash
php artisan usim:crud Editorial/ArticleManager --with-stack=json --visibility=authenticated --discover
```

## Windows (PowerShell)
```powershell
php artisan usim:crud Editorial/ArticleManager --with-stack=json --visibility=authenticated --discover
```
```

Cada `.md` de **código / configuración** DEBE incluir:
- Ruta exacta del archivo destino (ej. `app/Providers/AppServiceProvider.php`).
- Ubicación exacta donde pegar/reemplazar (ej. *dentro del método `register()`, debajo de...*).
- Solo el fragmento atómico correspondiente a ese paso (si el archivo se edita en dos pasos distintos del tutorial, usa dos `.md` distintos).

#### 3. Archivo `tutorials/<name>/slides.html` (Slides animadas HTML/CSS → MP4 con Playwright)
Genera un único archivo autocontenido `tutorials/<name>/slides.html` en resolución `1920x1080` (tema oscuro developer `#0b1120`, alta legibilidad para YouTube/móvil y **sin números de versión**) que cumpla:
- **Diagramas SVG inline y baja carga cognitiva:** prefiere cajas, capas y flechas antes que listas largas. Máximo **3–4 nodos visibles a la vez** (o 5–6 descubiertos progresivamente), textos breves (**≤ 8–10 palabras por nodo/ítem**) y **cero recursos externos/CDN**.
- Cuando aporte valor (arquitectura o conclusión), añade una franja discreta de impacto en calidad (`SRP · DRY · PHPStan L9 · CRAP bajo`).
- **Contrato JS para `generar_slides.py`:**
  - Cada slide es `<section class="slide" data-slide="N">` (`1` hasta `N`, 1 a 1 con los `slide: N` del YAML).
  - **Slide 1 (obligatoria):** portada/mapa visual con el objetivo del tutorial.
  - **Slide N (obligatoria):** conclusión con los puntos más importantes aprendidos.
  - Implementa `window.showSlide(slideNum, initialStep)` y `window.setStep(stepIdx)` con revelación progresiva (`opacity: 0 → 1`) + spotlight (`.focus` / `.dim`) sincronizado con los bloques consecutivos que comparten el mismo `slide: N`.

#### 4. Comandos finales de ejecución
Al terminar, muéstrame los comandos exactos listos para ejecutar:
```bash
python3 tutorials/studio/generar_guia.py --name <name> --voice Charon
# Luego sigue tutorials/<name>/output/guia_grabacion.md y guarda tus capturas en output/tomas/
python3 tutorials/studio/ensamblar_final.py --name <name> --toma 01   # probar una toma puntual
python3 tutorials/studio/ensamblar_final.py --name <name>              # ensamblaje final completo
```
```
