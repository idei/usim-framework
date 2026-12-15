# Meta-Prompt: Generador de Guiones, Slides y Snippets para Nuevos Tutoriales de YouTube

Copia y pega el prompt de abajo en una nueva conversación con cualquier IA (Antigravity, Gemini, ChatGPT, Claude) cada vez que quieras producir un nuevo tutorial compatible con `tutorials/studio/`.

---

```text
Asume el rol de ingeniero de software senior, diseñador UX, profesor universitario y experto en guiones de tutoriales técnicos para YouTube.

Voy a producir un nuevo video tutorial usando un pipeline automatizado en Python (`tutorials/studio/generar_guia.py` + `tutorials/studio/ensamblar_final.py`) basado en:
- Una carpeta dedicada por tutorial: `tutorials/<name>/`.
- Un guión declarativo en YAML (`tutorials/<name>/guion.yaml`) agrupado por escenas.
- 1 video guía corto por escena con briefing inicial de 22 segundos y marcas acústicas automáticas de inicio y fin.
- Grabación en OBS por escena (con el Hook grabado AL FINAL cuando el proyecto ya está terminado, para que el ensamblador lo mueva automáticamente al segundo 00:00).
- Incrustación automática de slides animadas a pantalla completa (`tutorials/<name>/output/slides/slide_1.mp4`, `slide_2.mp4`, ...).
- Snippets de código numerados en orden cronológico para copiar y pegar rápido durante la grabación.

---

### PASO 1 — ANTES DE ESCRIBIR NADA, HAZME ESTAS PREGUNTAS
No generes todavía el guión ni las slides. Primero pregúntame brevemente:
1. **Nombre (`name`) del tutorial** (en `snake_case` sin espacios ni acentos, ej. `workbench_slots`, `crud_table`, `usim_events`). Este nombre se usará para crear la carpeta `tutorials/<name>/` con sus archivos `guion.yaml`, `slides.html` y `snippets-<name>.zip`.
2. **Tema y objetivos técnicos** que debe cubrir el video (y si debo analizar código/documentación del repositorio actual antes de escribir).
3. **Ejemplo coherente / caso de uso** que quieres construir (o si prefieres que te proponga uno).
4. **Duración aproximada** (por defecto 6–8 minutos), **tono** (por defecto español neutro) y **voz TTS** (por defecto `Charon`).
5. **Si aplica**, cualquier detalle práctico del entorno (ej. levantar/detener servidor local `./usim.sh` / `.\usim.ps1`, botón `R` de reset, comandos previos de actualización, etc.).

Espera mis respuestas (y si te pido sugerencias, dámelas antes de escribir).

---

### PASO 2 — QUÉ DEBES GENERAR UNA VEZ QUE TE CONFIRME
Cuando te dé luz verde, entrega los siguientes artefactos limpios y atemporales (**sin mencionar números de versión específicos** salvo que yo te lo pida) dentro de `tutorials/<name>/`:

#### 1. Archivo `tutorials/<name>/guion.yaml`
Debe seguir exactamente este esquema compatible con `generar_guia.py`:
```yaml
name: "<name>"
titulo: "<Título del tutorial>"
voz_defecto: "Charon"
voz_director: "Aoede"
briefing_inicial_segundos: 22
resolucion_guia: "1280x720"

bloques:
  - id: e2_bloque_1
    escena: "Escena 2 — <Nombre corto>"
    preparacion: 10
    preparacion_texto: "Qué abrir, copiar o preparar antes de este bloque."
    indicacion: "Acción exacta en pantalla (TERMINAL / VS CODE / NAVEGADOR)."
    slide: 1                  # Opcional: número entero 1..N si en este tramo va una slide a pantalla completa
    pausa_extra: 2.0          # Segundos extra tras la locución para terminar el clic o demo
    mover_al_inicio: false    # Poner `true` SOLO en los bloques del HOOK colocados al final del YAML
    texto: "Texto exacto en español neutro, frases cortas y puntuación natural para Gemini TTS (Charon)."
```

**Reglas obligatorias del YAML:**
- **Hook al final:** Coloca los 2–3 bloques del **Hook inicial** al **FINAL** del YAML bajo `escena: "HOOK (Se moverá al 00:00)"` con `mover_al_inicio: true`, así grabo el resultado terminado sin construir el proyecto dos veces.
- **Redacción TTS-friendly:** Escribe términos técnicos de forma que `Charon` los pronuncie natural en español (ej. `yámel` en vez de `YAML`, `i dieciocho ene` en vez de `i18n`). **NUNCA digas "guion guion" para banderas CLI**: di siempre **"la opción ..."** (por ejemplo, `"con la opción i dieciocho ene"`, `"con la opción discover"`, `"con las opciones undo y dry run"`).
- **Tiempos cómodos + voz de director:** El pipeline usa una segunda voz pausada (`voz_director: "Aoede"` a velocidad `0.90x`) para leer en voz alta las indicaciones de `preparacion_texto` (solo en el video guía, nunca en el video final), y garantiza al menos 8 segundos libres después de terminar de hablar. Usa `preparacion` generosa (15–22s) en pasos con snippets, ventanas en split o reinicio de servidor, y `pausa_extra` realista (1.5–5.5s) para demos visuales.
- **Slides estratégicas (apertura y cierre obligatorios):**
  - **`slide: 1` (al principio, tras el Hook):** debe presentar el **objetivo y el resumen / mapa del tutorial** (qué vamos a construir y qué puntos clave se cubrirán).
  - **Slides intermedias (`slide: 2` … `slide: N-1`):** úsalas en los momentos conceptuales clave (arquitectura, tablas comparativas, flujos, comandos importantes).
  - **`slide: N` (al final, en el cierre):** debe presentar una **conclusión con los puntos más importantes** aprendidos en el tutorial (resumen ejecutivo + invitación al siguiente video).

#### 2. Archivo `tutorials/<name>/slides.html` (Slides animadas HTML/CSS → MP4 con Playwright)
Ya NO necesitas diseñar slides en Canva/Gamma. Genera directamente un único archivo autocontenido `tutorials/<name>/slides.html` en resolución `1920x1080` (tema oscuro developer `#0b1120`, alta legibilidad para YouTube/móvil y **sin números de versión**) que cumpla este contrato JS para `generar_slides.py`:
- Cada slide es `<section class="slide" data-slide="N">` (desde `1` hasta `N`, correspondiendo 1 a 1 con los `slide: N` del YAML).
- **Slide 1 (obligatoria):** portada/resumen con el **objetivo y mapa del tutorial**.
- **Última Slide (`Slide N`, obligatoria):** **conclusión con los puntos más importantes** aprendidos.
- Implementa `window.showSlide(slideNum, initialStep)` y `window.setStep(stepIdx)`.
- Usa animaciones CSS (`@keyframes` escalonadas `stagger-1..N`) y, para slides que abarquen varios bloques consecutivos del YAML, usa `data-step-target="0"`, `"1"`, `"2"` con clases `.focus` / `.dim` (efecto spotlight) para destacar cada columna o punto en el segundo exacto en que `Charon` habla de él.

#### 3. Snippets numerados en orden cronológico (en `tutorials/<name>/snippets-<name>.zip`)
Todos los comandos (`01_comandos_terminal.sh`) y fragmentos de código/archivos de idioma numerados (`02_...`, `03_...`) listos para copiar y pegar durante la grabación.

#### 4. Comandos finales de ejecución
Al terminar, muéstrame los comandos exactos listos para ejecutar (`generar_guia.py` detecta `slides.html` y renderiza automáticamente los `.mp4` animados en el mismo paso):
```bash
python3 tutorials/studio/generar_guia.py --name <name> --voice Charon
python3 tutorials/studio/ensamblar_final.py --name <name> --escena 01   # probar escena por escena
python3 tutorials/studio/ensamblar_final.py --name <name>               # ensamblaje final completo
```
```
